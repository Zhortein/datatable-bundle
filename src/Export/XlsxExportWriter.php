<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Export;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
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

final readonly class XlsxExportWriter implements ExportWriterInterface, StreamingExportWriterInterface, ExportArtifactWriterInterface
{
    public const string WRITER_NAME = 'xlsx';

    private const string DURATION_FORMAT = '[h]:mm:ss';

    private ExportValueNormalizer $valueNormalizer;

    /**
     * @param string|null $timezone the timezone a date and time is written in, its own one when null
     */
    public function __construct(
        private ExportableColumnResolver $columnResolver = new ExportableColumnResolver(),
        ?CellContextFactory $cellContextFactory = null,
        private ExportColumnLabelResolver $columnLabelResolver = new ExportColumnLabelResolver(),
        ?EnumPresentationResolverInterface $enumPresentationResolver = null,
        ?string $timezone = null,
    ) {
        $this->valueNormalizer = new ExportValueNormalizer(
            $cellContextFactory ?? new CellContextFactory(),
            $enumPresentationResolver ?? new DefaultEnumPresentationResolver(),
            $timezone,
        );
    }

    public function supports(ExportFormat $format): bool
    {
        return ExportFormat::Xlsx === $format;
    }

    public function write(
        DatatableExportRequest $request,
        DatatableDefinition $definition,
        DatatableResult $result,
    ): Response {
        if (!class_exists(Writer::class)) {
            throw new \RuntimeException('XLSX export requires the optional "openspout/openspout" package.');
        }

        $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_xlsx_');

        if (false === $temporaryFile) {
            throw new \RuntimeException('Unable to create temporary XLSX file.');
        }

        try {
            $writer = new Writer();
            $writer->openToFile($temporaryFile);

            $columns = $this->columnResolver->resolve($request, $definition);

            $writer->addRow($this->headerRow($definition, $columns));

            foreach ($result->getRows() as $rowIndex => $row) {
                $writer->addRow($this->row($this->valueNormalizer->normalizeRow(
                    definition: $definition,
                    columns: $columns,
                    row: $row,
                    source: $result->getSource($rowIndex),
                ), $columns));
            }

            $writer->close();

            $content = file_get_contents($temporaryFile);

            if (false === $content) {
                throw new \RuntimeException('Unable to read generated XLSX file.');
            }

            return new Response(
                content: $content,
                status: Response::HTTP_OK,
                headers: [
                    'Content-Type' => ExportFormat::Xlsx->getContentType(),
                    'Content-Disposition' => sprintf('attachment; filename="%s"', $request->getFilename()),
                    'Content-Length' => (string) strlen($content),
                ],
            );
        } finally {
            if (is_file($temporaryFile)) {
                @unlink($temporaryFile);
            }
        }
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
        if (!class_exists(Writer::class)) {
            throw new \RuntimeException('XLSX export requires the optional "openspout/openspout" package.');
        }

        return new StreamedResponse(
            function () use ($request, $definition, $rows, $context): void {
                if ($context->isCancelled()) {
                    return;
                }

                $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_xlsx_');

                if (false === $temporaryFile) {
                    throw new \RuntimeException('Unable to create temporary XLSX file.');
                }

                $writer = null;

                try {
                    $writer = new Writer();
                    $writer->openToFile($temporaryFile);

                    $columns = $this->columnResolver->resolve($request, $definition);

                    $writer->addRow($this->headerRow($definition, $columns));

                    foreach ($rows as $row) {
                        if ($context->isCancelled()) {
                            break;
                        }

                        $writer->addRow($this->row($this->valueNormalizer->normalizeRow(
                            definition: $definition,
                            columns: $columns,
                            row: $row->getValues(),
                            source: $row->getSource(),
                        ), $columns));
                    }

                    $writer->close();
                    $writer = null;

                    if ($context->isCancelled()) {
                        return;
                    }

                    $handle = fopen($temporaryFile, 'rb');

                    if (false === $handle) {
                        throw new \RuntimeException('Unable to open generated XLSX file.');
                    }

                    try {
                        while (!feof($handle) && !$context->isCancelled()) {
                            $chunk = fread($handle, 8192);

                            if (false === $chunk) {
                                throw new \RuntimeException('Unable to read generated XLSX file.');
                            }

                            echo $chunk;
                        }
                    } finally {
                        fclose($handle);
                    }
                } finally {
                    if ($writer instanceof Writer) {
                        try {
                            $writer->close();
                        } catch (\Throwable) {
                            // Preserve the exception that interrupted generation.
                        }
                    }

                    if (is_file($temporaryFile)) {
                        @unlink($temporaryFile);
                    }
                }
            },
            Response::HTTP_OK,
            [
                'Content-Type' => ExportFormat::Xlsx->getContentType(),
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
        if (!class_exists(Writer::class)) {
            throw new \RuntimeException('XLSX export requires the optional "openspout/openspout" package.');
        }

        $temporaryFile = tempnam(sys_get_temp_dir(), 'zhortein_datatable_xlsx_');

        if (false === $temporaryFile) {
            throw new \RuntimeException('Unable to create temporary XLSX file.');
        }

        $writer = null;

        try {
            $writer = new Writer();
            $writer->openToFile($temporaryFile);

            $columns = $this->columnResolver->resolve($request, $definition);

            $writer->addRow($this->headerRow($definition, $columns));

            foreach ($rows as $row) {
                if ($context->isCancelled()) {
                    throw new ExportException('The background XLSX export was cancelled.');
                }

                $writer->addRow($this->row($this->valueNormalizer->normalizeRow(
                    definition: $definition,
                    columns: $columns,
                    row: $row->getValues(),
                    source: $row->getSource(),
                ), $columns));
            }

            $writer->close();
            $writer = null;

            return new ExportArtifact(
                path: $temporaryFile,
                filename: $request->getFilename(),
                contentType: ExportFormat::Xlsx->getContentType(),
            );
        } catch (\Throwable $exception) {
            if ($writer instanceof Writer) {
                try {
                    $writer->close();
                } catch (\Throwable) {
                    // Preserve the exception that interrupted generation.
                }
            }

            @unlink($temporaryFile);

            throw $exception;
        }
    }

    /**
     * @param list<ColumnDefinition> $columns
     */
    private function headerRow(DatatableDefinition $definition, array $columns): Row
    {
        return new Row(array_map(
            fn (ColumnDefinition $column): Cell => new StringCell($this->columnLabelResolver->resolve($definition, $column)),
            $columns,
        ));
    }

    /**
     * @param list<\DateInterval|\DateTimeInterface|bool|float|int|string|null> $values
     * @param list<ColumnDefinition>                                            $columns
     */
    private function row(array $values, array $columns): Row
    {
        return new Row(array_map($this->cell(...), $values, $columns));
    }

    private function cell(\DateInterval|\DateTimeInterface|bool|float|int|string|null $value, ColumnDefinition $column): Cell
    {
        return match (true) {
            // OpenSpout would write a text starting with "=" as a formula.
            is_string($value) && '' !== $value => new StringCell($value),
            $value instanceof \DateTimeInterface => Cell::fromValue($value, self::style(self::dateTimeFormat($column))),
            $value instanceof \DateInterval => Cell::fromValue($value, self::style(self::DURATION_FORMAT)),
            default => Cell::fromValue($value),
        };
    }

    /**
     * The number format showing a date, a time or both, as the column holds.
     *
     * @return non-empty-string
     */
    private static function dateTimeFormat(ColumnDefinition $column): string
    {
        return match (CellType::fromNullableString($column->getType())) {
            CellType::Date => 'yyyy-mm-dd',
            CellType::Time => 'hh:mm:ss',
            default => 'yyyy-mm-dd hh:mm:ss',
        };
    }

    /**
     * The one style of a number format, since OpenSpout writes each style object it meets into the file.
     *
     * @param non-empty-string $format
     */
    private static function style(string $format): Style
    {
        /** @var array<string, Style> $styles */
        static $styles = [];

        return $styles[$format] ??= new Style(format: $format);
    }
}
