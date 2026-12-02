<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Export;

use Zhortein\DatatableBundle\Cell\CellContextFactory;
use Zhortein\DatatableBundle\Contract\EnumPresentationResolverInterface;
use Zhortein\DatatableBundle\Definition\ColumnDefinition;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;

/**
 * Reads the values a row exports, as a spreadsheet holds them whatever the format.
 *
 * @internal
 */
final readonly class ExportValueNormalizer
{
    public function __construct(
        private CellContextFactory $cellContextFactory,
        private EnumPresentationResolverInterface $enumPresentationResolver,
    ) {
    }

    /**
     * @param list<ColumnDefinition> $columns
     * @param array<string, mixed>   $row
     *
     * @return list<\DateInterval|\DateTimeInterface|bool|float|int|string|null>
     */
    public function normalizeRow(DatatableDefinition $definition, array $columns, array $row, mixed $source): array
    {
        return array_map(
            fn (ColumnDefinition $column): \DateInterval|\DateTimeInterface|bool|float|int|string|null => $this->normalize(
                $definition,
                $column,
                $this->cellContextFactory->create($definition, $column, $row, $source)->getValue(),
            ),
            $columns,
        );
    }

    private function normalize(
        DatatableDefinition $definition,
        ColumnDefinition $column,
        mixed $value,
    ): \DateInterval|\DateTimeInterface|bool|float|int|string|null {
        if ($value instanceof \UnitEnum || 'enum' === $column->getType() || null !== $column->getEnumClass()) {
            $presentation = $this->enumPresentationResolver->resolve(
                value: $value,
                enumClass: $column->getEnumClass(),
                presentations: $column->getEnumPresentations(),
                translationDomain: $definition->getTranslationDomain(),
            );

            if (null !== $presentation) {
                return $presentation->getLabel();
            }
        }

        return match (true) {
            null === $value, is_bool($value), is_int($value), is_string($value) => $value,
            $value instanceof \DateTimeInterface, $value instanceof \DateInterval => $value,
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            // A spreadsheet holds no number for them, and PHP 8.6 warns when it turns NAN into text by itself.
            is_float($value) && is_nan($value) => 'NAN',
            is_float($value) && is_infinite($value) => $value > 0 ? 'INF' : '-INF',
            is_float($value) => $value,
            $value instanceof \Stringable => (string) $value,
            default => json_encode($value, \JSON_THROW_ON_ERROR),
        };
    }
}
