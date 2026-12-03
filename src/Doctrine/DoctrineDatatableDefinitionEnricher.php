<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Doctrine;

use Zhortein\DatatableBundle\Definition\DatatableDefinition;

final readonly class DoctrineDatatableDefinitionEnricher
{
    public function __construct(
        private DoctrineFieldTypeGuesser $fieldTypeGuesser,
    ) {
    }

    public function enrich(DatatableDefinition $definition): DatatableDefinition
    {
        $entityClass = $definition->getEntityClass();

        if (null === $entityClass) {
            return $definition;
        }

        $this->checkSearchFields($definition);

        foreach ($definition->getColumns() as $column) {
            if (null !== $column->getType() || $column->isComputed()) {
                continue;
            }

            try {
                $fieldType = $this->fieldTypeGuesser->guessForDefinition($definition, $column->getName());
            } catch (\InvalidArgumentException) {
                continue;
            }

            $definition->replaceColumn($column->withType(
                $fieldType->getCellType(),
                $fieldType->getEnumClass(),
            ));
        }

        return $definition;
    }

    /**
     * Fails on a search field of a computed column that the global search cannot compare, which it would otherwise skip unseen.
     */
    private function checkSearchFields(DatatableDefinition $definition): void
    {
        foreach ($definition->getColumns() as $column) {
            if (!$column->isComputed()) {
                continue;
            }

            foreach ($column->getSearchFields() as $field) {
                if (!$this->fieldTypeGuesser->guessForDefinition($definition, $field)->isSearchable()) {
                    throw new \InvalidArgumentException(sprintf('The global search cannot compare the field "%s" of column "%s", whose Doctrine type is neither text, an integer nor a UUID.', $field, $column->getName()));
                }
            }
        }
    }
}
