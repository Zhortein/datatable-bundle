<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Tests\Unit\Export;

use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Zhortein\DatatableBundle\Cell\CellContext;
use Zhortein\DatatableBundle\Cell\CellContextFactory;
use Zhortein\DatatableBundle\Cell\CellValueResolverRegistry;
use Zhortein\DatatableBundle\Contract\CellValueResolverInterface;
use Zhortein\DatatableBundle\Contract\ExportCancellationInterface;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Enum\ExportFormat;
use Zhortein\DatatableBundle\EnumPresentation\DefaultEnumPresentationResolver;
use Zhortein\DatatableBundle\EnumPresentation\EnumPresentation;
use Zhortein\DatatableBundle\Export\DatatableExportRequest;
use Zhortein\DatatableBundle\Export\ExportColumnLabelResolver;
use Zhortein\DatatableBundle\Export\ExportRow;
use Zhortein\DatatableBundle\Export\ExportStreamContext;
use Zhortein\DatatableBundle\Export\ExportWriterRegistry;
use Zhortein\DatatableBundle\Export\XlsxExportWriter;
use Zhortein\DatatableBundle\Request\DatatableRequest;
use Zhortein\DatatableBundle\Result\DatatableResult;

final class XlsxExportWriterTest extends TestCase
{
    public function test_it_supports_xlsx_format_only(): void
    {
        $writer = new XlsxExportWriter();

        self::assertTrue($writer->supports(ExportFormat::Xlsx));
        self::assertFalse($writer->supports(ExportFormat::Csv));
    }

    public function test_it_writes_xlsx_response(): void
    {
        $writer = new XlsxExportWriter();

        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.email', label: 'Email')
            ->addColumn('e.displayName', label: 'Display name')
            ->addColumn('e.enabled', label: 'Enabled', type: 'boolean')
        ;

        $response = $writer->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [
                    [
                        'e_email' => 'alice@example.test',
                        'e_displayName' => 'Alice',
                        'e_enabled' => true,
                    ],
                ],
                totalItems: 1,
            ),
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );
        self::assertSame(
            'attachment; filename="users.xlsx"',
            $response->headers->get('Content-Disposition'),
        );

        $rows = $this->readXlsxRows((string) $response->getContent());

        self::assertSame([
            ['Email', 'Display name', 'Enabled'],
            ['alice@example.test', 'Alice', true],
        ], $rows);
    }

    public function test_it_translates_column_headers_in_the_definition_domain(): void
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource(
            'array',
            ['users.columns.email' => 'Adresse e-mail'],
            'fr',
            'users',
        );
        $definition = new DatatableDefinition('users');
        $definition
            ->setTranslationDomain('users')
            ->addColumn('e.email', label: 'users.columns.email')
        ;
        $writer = new XlsxExportWriter(
            columnLabelResolver: new ExportColumnLabelResolver($translator),
        );

        $response = $writer->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [['e_email' => 'alice@example.test']],
                totalItems: 1,
            ),
        );

        self::assertSame([
            ['Adresse e-mail'],
            ['alice@example.test'],
        ], $this->readXlsxRows((string) $response->getContent()));
    }

    public function test_it_respects_runtime_column_visibility(): void
    {
        $writer = new XlsxExportWriter();

        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.id', label: 'Identifier', visible: false)
            ->addColumn('e.email', label: 'Email')
            ->addColumn('e.displayName', label: 'Display name')
            ->addColumn('e.enabled', label: 'Enabled')
        ;

        $request = new DatatableExportRequest(
            datatableName: 'users',
            format: ExportFormat::Xlsx,
            datatableRequest: DatatableRequest::create(
                visibleColumns: ['e.email', 'e.displayName'],
                hiddenColumns: ['e.displayName'],
            ),
        );

        $response = $writer->write(
            request: $request,
            definition: $definition,
            result: new DatatableResult(
                rows: [
                    [
                        'e_id' => 1,
                        'e_email' => 'alice@example.test',
                        'e_displayName' => 'Alice',
                        'e_enabled' => true,
                    ],
                ],
                totalItems: 1,
            ),
        );

        self::assertSame([
            ['Email'],
            ['alice@example.test'],
        ], $this->readXlsxRows((string) $response->getContent()));
    }

    public function test_it_respects_explicit_column_export_policies(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.id', label: 'Identifier', visible: false, exportable: true)
            ->addColumn('e.email', label: 'Email')
            ->addColumn('e.token', label: 'Token', exportable: false)
        ;

        $request = new DatatableExportRequest(
            datatableName: 'users',
            format: ExportFormat::Xlsx,
            datatableRequest: DatatableRequest::create(hiddenColumns: ['e.email']),
        );

        $response = new XlsxExportWriter()->write(
            request: $request,
            definition: $definition,
            result: new DatatableResult(
                rows: [[
                    'e_id' => 1,
                    'e_email' => 'alice@example.test',
                    'e_token' => 'secret',
                ]],
                totalItems: 1,
            ),
        );

        self::assertSame([
            ['Identifier'],
            [1],
        ], $this->readXlsxRows((string) $response->getContent()));
    }

    public function test_it_exports_computed_values(): void
    {
        $resolver = new class implements CellValueResolverInterface {
            public function getName(): string
            {
                return 'summary';
            }

            public function resolve(CellContext $context): mixed
            {
                $email = $context->getRow()['e_email'] ?? null;

                if (!is_string($email)) {
                    throw new \UnexpectedValueException('Expected the email to be a string.');
                }

                return strtoupper($email);
            }
        };
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.email', visible: false)
            ->addComputedColumn('summary', valueResolver: 'summary', label: 'Summary')
        ;
        $writer = new XlsxExportWriter(
            cellContextFactory: new CellContextFactory(new CellValueResolverRegistry([$resolver])),
        );

        $response = $writer->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [['e_email' => 'alice@example.test']],
                totalItems: 1,
            ),
        );

        self::assertSame([
            ['Summary'],
            ['ALICE@EXAMPLE.TEST'],
        ], $this->readXlsxRows((string) $response->getContent()));
    }

    public function test_it_exports_the_translated_enum_label_without_presentation_markup(): void
    {
        $translator = new Translator('fr');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', ['status.active' => 'Actif'], 'fr', 'users');
        $definition = new DatatableDefinition('users');
        $definition
            ->setTranslationDomain('users')
            ->addColumn(
                name: 'status',
                label: 'Status',
                type: 'enum',
                enumClass: XlsxExportStatus::class,
                enumPresentations: [
                    XlsxExportStatus::Active->value => new EnumPresentation(
                        label: 'status.active',
                        badgeVariant: 'success',
                        icon: 'bi bi-check-circle',
                    ),
                ],
            )
        ;
        $writer = new XlsxExportWriter(
            enumPresentationResolver: new DefaultEnumPresentationResolver($translator),
        );

        $response = $writer->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [['status' => XlsxExportStatus::Active]],
                totalItems: 1,
            ),
        );

        self::assertSame(
            [['Status'], ['Actif']],
            $this->readXlsxRows((string) $response->getContent()),
        );
    }

    public function test_it_feeds_openspout_incrementally_and_streams_the_generated_file(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('email', label: 'Email')
            ->addColumn('enabled', label: 'Enabled', type: 'boolean')
        ;
        $consumption = new XlsxStreamConsumptionCounter();
        $rows = (static function () use ($consumption): \Generator {
            ++$consumption->rows;
            yield new ExportRow(['email' => 'alice@example.test', 'enabled' => true]);

            ++$consumption->rows;
            yield new ExportRow(['email' => 'bob@example.test', 'enabled' => false]);
        })();
        $response = new XlsxExportWriter()->writeStream(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            rows: $rows,
            context: new ExportStreamContext(
                batchSize: 100,
                expectedRowCount: 2,
                cancellation: new class implements ExportCancellationInterface {
                    public function isCancelled(): bool
                    {
                        return false;
                    }
                },
            ),
        );

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(0, $consumption->rows);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        self::assertIsString($content);
        self::assertSame(2, $consumption->rows);
        self::assertSame(
            [
                ['Email', 'Enabled'],
                ['alice@example.test', true],
                ['bob@example.test', false],
            ],
            $this->readXlsxRows($content),
        );
    }

    public function test_it_writes_a_background_xlsx_artifact(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('email', label: 'Email')
            ->addColumn('enabled', label: 'Enabled', type: 'boolean')
        ;
        $artifact = new XlsxExportWriter()->writeArtifact(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            rows: [
                new ExportRow(['email' => 'alice@example.test', 'enabled' => true]),
                new ExportRow(['email' => 'bob@example.test', 'enabled' => false]),
            ],
            context: new ExportStreamContext(
                batchSize: 100,
                expectedRowCount: 2,
                cancellation: new class implements ExportCancellationInterface {
                    public function isCancelled(): bool
                    {
                        return false;
                    }
                },
            ),
        );

        try {
            $content = file_get_contents($artifact->getPath());
            self::assertIsString($content);
            self::assertSame('users.xlsx', $artifact->getFilename());
            self::assertSame(
                [
                    ['Email', 'Enabled'],
                    ['alice@example.test', true],
                    ['bob@example.test', false],
                ],
                $this->readXlsxRows($content),
            );
        } finally {
            $artifact->delete();
        }
    }

    /**
     * @return list<list<mixed>>
     */
    private function readXlsxRows(string $content): array
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_xlsx_test_');

        self::assertIsString($temporaryFile);

        file_put_contents($temporaryFile, $content);

        $reader = new Reader();
        $reader->open($temporaryFile);

        $rows = [];
        $firstSheetRead = false;

        foreach ($reader->getSheetIterator() as $sheet) {
            if ($firstSheetRead) {
                break;
            }

            foreach ($sheet->getRowIterator() as $row) {
                $rowValues = [];

                foreach ($row->toArray() as $cellValue) {
                    $rowValues[] = $cellValue;
                }

                $rows[] = $rowValues;
            }

            $firstSheetRead = true;
        }

        $reader->close();
        @unlink($temporaryFile);

        return $rows;
    }

    public function test_it_resolves_xlsx_writer_when_registered(): void
    {
        $registry = new ExportWriterRegistry([
            XlsxExportWriter::WRITER_NAME => new XlsxExportWriter(),
        ]);

        self::assertInstanceOf(
            XlsxExportWriter::class,
            $registry->resolve(ExportFormat::Xlsx),
        );
    }

    public function test_it_writes_a_text_that_looks_like_a_formula_as_text(): void
    {
        $formula = '=HYPERLINK("https://example.test","x")';
        $definition = new DatatableDefinition('users');
        $definition->addColumn('e.comment', label: 'Comment');

        $content = (string) new XlsxExportWriter()->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(rows: [['e_comment' => $formula]], totalItems: 1),
        )->getContent();

        self::assertStringNotContainsString('<f>', $this->readXlsxPart($content, 'xl/worksheets/sheet1.xml'));
        self::assertSame([['Comment'], [$formula]], $this->readXlsxRows($content));
    }

    public function test_it_shares_one_style_between_the_dates_of_every_row(): void
    {
        $definition = new DatatableDefinition('users');
        $definition->addColumn('e.birthDate', type: 'date');
        $styleCount = function (int $rows) use ($definition): string {
            $content = (string) new XlsxExportWriter()->write(
                request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
                definition: $definition,
                result: new DatatableResult(
                    rows: array_fill(0, $rows, ['e_birthDate' => new \DateTimeImmutable('2026-05-09')]),
                    totalItems: $rows,
                ),
            )->getContent();
            preg_match('/<cellXfs count="(\d+)"/', $this->readXlsxPart($content, 'xl/styles.xml'), $match);

            return $match[1] ?? '';
        };

        self::assertSame($styleCount(1), $styleCount(5));
    }

    public function test_it_shows_dates_and_durations_as_such(): void
    {
        $at = new \DateTimeImmutable('2026-12-02 10:30:00');
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.at', type: 'datetime')
            ->addColumn('e.duration')
        ;

        $response = new XlsxExportWriter()->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [['e_at' => $at, 'e_duration' => new \DateInterval('PT1H30M')]],
                totalItems: 1,
            ),
        );

        [$readAt, $readDuration] = $this->readXlsxRows((string) $response->getContent())[1];

        self::assertEquals($at, $readAt);
        self::assertInstanceOf(\DateInterval::class, $readDuration);
        self::assertSame('01:30', $readDuration->format('%H:%I'));
    }

    public function test_it_shows_a_date_column_without_its_time_and_a_time_column_without_its_date(): void
    {
        $definition = new DatatableDefinition('users');
        $definition
            ->addColumn('e.birthDate', type: 'date')
            ->addColumn('e.availableFrom', type: 'time')
        ;

        $content = (string) new XlsxExportWriter()->write(
            request: new DatatableExportRequest('users', format: ExportFormat::Xlsx),
            definition: $definition,
            result: new DatatableResult(
                rows: [['e_birthDate' => new \DateTimeImmutable('2026-05-09'), 'e_availableFrom' => new \DateTimeImmutable('1970-01-01 14:30')]],
                totalItems: 1,
            ),
        )->getContent();

        $styles = $this->readXlsxPart($content, 'xl/styles.xml');

        self::assertStringContainsString('formatCode="yyyy-mm-dd"', $styles);
        self::assertStringContainsString('formatCode="hh:mm:ss"', $styles);
        self::assertStringNotContainsString('formatCode="yyyy-mm-dd hh:mm:ss"', $styles);
    }

    private function readXlsxPart(string $content, string $part): string
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_xlsx_test_');
        self::assertIsString($temporaryFile);
        file_put_contents($temporaryFile, $content);

        $archive = new \ZipArchive();
        $archive->open($temporaryFile);
        $xml = $archive->getFromName($part);
        $archive->close();
        @unlink($temporaryFile);

        self::assertIsString($xml);

        return $xml;
    }
}

enum XlsxExportStatus: string
{
    case Active = 'active';
}

final class XlsxStreamConsumptionCounter
{
    public int $rows = 0;
}
