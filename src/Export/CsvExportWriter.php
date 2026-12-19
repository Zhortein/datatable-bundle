<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Export;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Zhortein\DatatableBundle\Cell\CellContextFactory;
use Zhortein\DatatableBundle\Contract\EnumPresentationResolverInterface;
use Zhortein\DatatableBundle\Contract\ExportArtifactWriterInterface;
use Zhortein\DatatableBundle\Contract\ExportWriterInterface;
use Zhortein\DatatableBundle\Contract\StreamingExportWriterInterface;
use Zhortein\DatatableBundle\Definition\ColumnDefinition;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Enum\CellType;
use Zhortein\DatatableBundle\Enum\ExportFormat;
use Zhortein\DatatableBundle\EnumPresentation\DefaultEnumPresentationResolver;
use Zhortein\DatatableBundle\Exception\ExportException;
use Zhortein\DatatableBundle\Export\Job\ExportArtifact;
use Zhortein\DatatableBundle\Result\DatatableResult;

final readonly class CsvExportWriter implements ExportWriterInterface, StreamingExportWriterInterface, ExportArtifactWriterInterface
{
    public const string WRITER_NAME = 'csv';

    private const string ISO_8601_DURATION = '%rP%yY%mM%dDT%hH%iM%sS';

    /**
     * The starts of a cell OWASP lists as dangerous, also after control characters or spaces a spreadsheet may skip.
     *
     * @see https://owasp.org/www-community/attacks/CSV_Injection
     */
    private const string FORMULA_START = '/^(?:[\t\r\n]|[\x00-\x20]*(?:[=+\-@]|＝|＋|－|＠))/';

    private ExportValueNormalizer $valueNormalizer;

    /**
     * @param string      $escape   to leave empty, since an escape character lets a crafted text leave its cell
     * @param string|null $timezone the timezone a date and time is written in, its own one when null
     */
    public function __construct(
        private string $delimiter = ',',
        private string $enclosure = '"',
        private string $escape = '',
        private bool $withBom = false,
        private ExportableColumnResolver $columnResolver = new ExportableColumnResolver(),
        ?CellContextFactory $cellContextFactory = null,
        private ExportColumnLabelResolver $columnLabelResolver = new ExportColumnLabelResolver(),
        ?EnumPresentationResolverInterface $enumPresentationResolver = null,
        ?string $timezone = null,
    ) {
        if (1 !== strlen($this->delimiter)) {
            throw new \InvalidArgumentException('The CSV delimiter must be exactly one character.');
        }

        if (1 !== strlen($this->enclosure)) {
            throw new \InvalidArgumentException('The CSV enclosure must be exactly one character.');
        }

        if ('' !== $this->escape && 1 !== strlen($this->escape)) {
            throw new \InvalidArgumentException('The CSV escape character must be empty or exactly one character.');
        }

        $this->valueNormalizer = new ExportValueNormalizer(
            $cellContextFactory ?? new CellContextFactory(),
            $enumPresentationResolver ?? new DefaultEnumPresentationResolver(),
            $timezone,
        );
    }

    public function supports(ExportFormat $format): bool
    {
        return ExportFormat::Csv === $format;
    }

    public function write(
        DatatableExportRequest $request,
        DatatableDefinition $definition,
        DatatableResult $result,
    ): Response {
        $content = $this->createCsvContent($request, $definition, $result);

        return new Response(
            content: $content,
            status: Response::HTTP_OK,
            headers: [
                'Content-Type' => ExportFormat::Csv->getContentType(),
                'Content-Disposition' => sprintf('attachment; filename="%s"', $request->getFilename()),
            ],
        );
    }

    /**
     * @param iterable<ExportRow> $rows
     */
    public function writeStream(
        DatatableExportRequest $request,
        DatatableDefinition $definition,
        iterable $rows,
        ExportStreamContext $context,
    ): Response {
        return new StreamedResponse(
            function () use ($request, $definition, $rows, $context): void {
                $handle = fopen('php://output', 'wb');

                if (false === $handle) {
                    throw new \RuntimeException('Unable to open the CSV output stream.');
                }

                try {
                    if ($context->isCancelled()) {
                        return;
                    }

                    if ($this->withBom) {
                        fwrite($handle, "\xEF\xBB\xBF");
                    }

                    $columns = $this->columnResolver->resolve($request, $definition);

                    $this->writeRow($handle, array_map(
                        fn (ColumnDefinition $column): string => $this->columnLabelResolver->resolve($definition, $column),
                        $columns,
                    ));

                    foreach ($rows as $row) {
                        if ($context->isCancelled()) {
                            return;
                        }

                        $this->writeRow($handle, $this->normalizeRow(
                            definition: $definition,
                            columns: $columns,
                            row: $row->getValues(),
                            source: $row->getSource(),
                        ));
                    }
                } finally {
                    fclose($handle);
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type' => ExportFormat::Csv->getContentType(),
                'Content-Disposition' => sprintf('attachment; filename="%s"', $request->getFilename()),
            ],
        );
    }

    public function writeArtifact(
        DatatableExportRequest $request,
        DatatableDefinition $definition,
        iterable $rows,
        ExportStreamContext $context,
    ): ExportArtifact {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_csv_');

        if (false === $temporaryFile) {
            throw new \RuntimeException('Unable to create temporary CSV file.');
        }

        $handle = fopen($temporaryFile, 'wb');

        if (false === $handle) {
            @unlink($temporaryFile);

            throw new \RuntimeException('Unable to open the temporary CSV file.');
        }

        try {
            if ($this->withBom) {
                fwrite($handle, "\xEF\xBB\xBF");
            }

            $columns = $this->columnResolver->resolve($request, $definition);

            $this->writeRow($handle, array_map(
                fn (ColumnDefinition $column): string => $this->columnLabelResolver->resolve($definition, $column),
                $columns,
            ));

            foreach ($rows as $row) {
                if ($context->isCancelled()) {
                    throw new ExportException('The background CSV export was cancelled.');
                }

                $this->writeRow($handle, $this->normalizeRow(
                    definition: $definition,
                    columns: $columns,
                    row: $row->getValues(),
                    source: $row->getSource(),
                ));
            }
        } catch (\Throwable $exception) {
            fclose($handle);
            @unlink($temporaryFile);

            throw $exception;
        }

        // A storage that refuses the data only when the file closes, such as NFS, makes fclose() fail.
        if (false === fclose($handle)) {
            @unlink($temporaryFile);

            throw new \RuntimeException('Unable to write the temporary CSV file.');
        }

        return new ExportArtifact(
            path: $temporaryFile,
            filename: $request->getFilename(),
            contentType: ExportFormat::Csv->getContentType(),
        );
    }

    private function createCsvContent(
        DatatableExportRequest $request,
        DatatableDefinition $definition,
        DatatableResult $result,
    ): string {
        $handle = fopen('php://temp', 'rb+');

        if (false === $handle) {
            throw new \RuntimeException('Unable to open temporary CSV stream.');
        }

        if ($this->withBom) {
            fwrite($handle, "\xEF\xBB\xBF");
        }

        $columns = $this->columnResolver->resolve($request, $definition);

        $this->writeRow($handle, array_map(
            fn (ColumnDefinition $column): string => $this->columnLabelResolver->resolve($definition, $column),
            $columns,
        ));

        foreach ($result->getRows() as $rowIndex => $row) {
            $this->writeRow($handle, $this->normalizeRow(
                definition: $definition,
                columns: $columns,
                row: $row,
                source: $result->getSource($rowIndex),
            ));
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        if (false === $content) {
            throw new \RuntimeException('Unable to read temporary CSV stream.');
        }

        return $content;
    }

    /**
     * @param list<ColumnDefinition> $columns
     * @param array<string, mixed>   $row
     *
     * @return list<string>
     */
    private function normalizeRow(
        DatatableDefinition $definition,
        array $columns,
        array $row,
        mixed $source,
    ): array {
        return array_map(
            $this->toText(...),
            $this->valueNormalizer->normalizeRow($definition, $columns, $row, $source),
            $columns,
        );
    }

    private function toText(\DateInterval|\DateTimeInterface|bool|float|int|string|null $value, ColumnDefinition $column): string
    {
        return match (true) {
            null === $value => '',
            is_bool($value) => $value ? '1' : '0',
            $value instanceof \DateTimeInterface => $value->format(self::dateTimeFormat($column)),
            $value instanceof \DateInterval => $value->format(self::ISO_8601_DURATION),
            default => (string) $value,
        };
    }

    /**
     * The ISO 8601 form of a date, a time or both, as the column holds.
     */
    private static function dateTimeFormat(ColumnDefinition $column): string
    {
        return match (CellType::fromNullableString($column->getType())) {
            CellType::Date => 'Y-m-d',
            CellType::Time => 'H:i:s',
            default => \DATE_ATOM,
        };
    }

    /**
     * Prefixes an apostrophe to a text that a spreadsheet would run as a formula (CWE-1236).
     */
    private function neutralizeFormula(string $value): string
    {
        // A number, whatever its sign, is never run as a formula.
        if (is_numeric($value) || 1 !== preg_match(self::FORMULA_START, $value)) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * @param resource     $handle
     * @param list<string> $values
     */
    private function writeRow(mixed $handle, array $values): void
    {
        $cells = array_map($this->neutralizeFormula(...), $values);

        if (false === fputcsv($handle, $cells, $this->delimiter, $this->enclosure, $this->escape)) {
            throw new \RuntimeException('Unable to write CSV row.');
        }
    }
}
