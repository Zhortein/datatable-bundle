<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Provider;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Zhortein\DatatableBundle\Contract\DataProviderInterface;
use Zhortein\DatatableBundle\Contract\ExportRowCountProviderInterface;
use Zhortein\DatatableBundle\Contract\StreamingDataProviderInterface;
use Zhortein\DatatableBundle\Definition\AggregateColumnDefinition;
use Zhortein\DatatableBundle\Definition\ColumnDefinition;
use Zhortein\DatatableBundle\Definition\ContextFilterValue;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;
use Zhortein\DatatableBundle\Definition\FieldFilterValue;
use Zhortein\DatatableBundle\Definition\FilterDefinition;
use Zhortein\DatatableBundle\Definition\UserFilterDefinition;
use Zhortein\DatatableBundle\Doctrine\DoctrineCountExpressionFactory;
use Zhortein\DatatableBundle\Doctrine\DoctrineDayRange;
use Zhortein\DatatableBundle\Doctrine\DoctrineExpressionApplier;
use Zhortein\DatatableBundle\Doctrine\DoctrineFieldMetadataResolver;
use Zhortein\DatatableBundle\Doctrine\DoctrineFieldReferenceResolver;
use Zhortein\DatatableBundle\Doctrine\DoctrineJoinApplier;
use Zhortein\DatatableBundle\Doctrine\DoctrinePaginationApplier;
use Zhortein\DatatableBundle\Doctrine\DoctrineSearchComparison;
use Zhortein\DatatableBundle\Enum\CellType;
use Zhortein\DatatableBundle\Enum\FilterOperator;
use Zhortein\DatatableBundle\Enum\FilterType;
use Zhortein\DatatableBundle\Enum\SortDirection;
use Zhortein\DatatableBundle\Export\ExportRow;
use Zhortein\DatatableBundle\Export\ExportStreamContext;
use Zhortein\DatatableBundle\Request\DatatableRequest;
use Zhortein\DatatableBundle\Result\DatatableResult;

final readonly class DoctrineOrmDataProvider implements DataProviderInterface, ExportRowCountProviderInterface, StreamingDataProviderInterface
{
    public const string PROVIDER_NAME = 'doctrine';
    public const string MAIN_ALIAS = 'e';
    private const string IDENTIFIER_ALIAS = 'datatable_identifier_';
    private const string SOURCE_IDENTIFIER_ALIAS = 'datatable_source_identifier';
    private const string SOURCE_ASSOCIATION_ALIAS = 'datatable_source_';

    private DoctrineFieldReferenceResolver $fieldReferenceResolver;

    private DoctrineJoinApplier $joinApplier;

    private DoctrinePaginationApplier $paginationApplier;

    private DoctrineFieldMetadataResolver $fieldMetadataResolver;

    private DoctrineCountExpressionFactory $countExpressionFactory;

    private DoctrineExpressionApplier $expressionApplier;

    /**
     * @param string|null $timezone the timezone a date filter names its days in, PHP's default one when null
     */
    public function __construct(
        private ManagerRegistry $managerRegistry,
        ?DoctrineFieldReferenceResolver $fieldReferenceResolver = null,
        ?DoctrineFieldMetadataResolver $fieldMetadataResolver = null,
        ?DoctrineJoinApplier $joinApplier = null,
        ?DoctrinePaginationApplier $paginationApplier = null,
        ?DoctrineCountExpressionFactory $countExpressionFactory = null,
        ?DoctrineExpressionApplier $expressionApplier = null,
        private ?string $timezone = null,
    ) {
        $this->fieldReferenceResolver = $fieldReferenceResolver ?? new DoctrineFieldReferenceResolver();
        $this->fieldMetadataResolver = $fieldMetadataResolver ?? new DoctrineFieldMetadataResolver();
        $this->joinApplier = $joinApplier ?? new DoctrineJoinApplier();
        $this->paginationApplier = $paginationApplier ?? new DoctrinePaginationApplier();
        $this->countExpressionFactory = $countExpressionFactory ?? new DoctrineCountExpressionFactory();
        $this->expressionApplier = $expressionApplier ?? new DoctrineExpressionApplier(
            fieldReferenceResolver: $this->fieldReferenceResolver,
            fieldMetadataResolver: $this->fieldMetadataResolver,
            timezone: $timezone,
        );
    }

    public function supports(DatatableDefinition $definition): bool
    {
        return null !== $definition->getEntityClass();
    }

    public function getData(DatatableDefinition $definition, DatatableRequest $request): DatatableResult
    {
        $entityClass = $definition->getEntityClass();

        if (null === $entityClass) {
            throw new \InvalidArgumentException(sprintf('The datatable "%s" must define an entity class to use the Doctrine ORM provider.', $definition->getName()));
        }

        $entityManager = $this->getEntityManager($entityClass);
        $selectedColumns = $this->getSelectableColumns($definition);

        $rows = $this->loadRows($entityManager, $entityClass, $selectedColumns, $definition, $request);
        $sources = [];

        if ($definition->hasEntitySources()) {
            ['rows' => $rows, 'sources' => $sources] = $this->separateEntitySources($entityManager, $entityClass, $definition, $rows);
        }

        $totalItems = $this->countRows($entityManager, $entityClass, $definition);
        $filteredItems = $request->hasSearchQuery() || $request->hasFilters() || $request->hasAdvancedFilters()
            ? $this->countRows($entityManager, $entityClass, $definition, $request)
            : $totalItems;

        return new DatatableResult(
            rows: $rows,
            page: $request->getPage(),
            pageSize: $request->getPageSize(),
            totalItems: $totalItems,
            filteredItems: $filteredItems,
            sources: $sources,
        );
    }

    public function countExportRows(
        DatatableDefinition $definition,
        DatatableRequest $request,
    ): int {
        $entityClass = $definition->getEntityClass();

        if (null === $entityClass) {
            throw new \InvalidArgumentException(sprintf('The datatable "%s" must define an entity class to use the Doctrine ORM provider.', $definition->getName()));
        }

        return $this->countRows(
            $this->getEntityManager($entityClass),
            $entityClass,
            $definition,
            $request,
        );
    }

    /**
     * @return iterable<ExportRow>
     */
    public function streamExportRows(
        DatatableDefinition $definition,
        DatatableRequest $request,
        ExportStreamContext $context,
    ): iterable {
        $entityClass = $definition->getEntityClass();

        if (null === $entityClass) {
            throw new \InvalidArgumentException(sprintf('The datatable "%s" must define an entity class to use the Doctrine ORM provider.', $definition->getName()));
        }

        $entityManager = $this->getEntityManager($entityClass);
        $queryBuilder = $this->createRowQueryBuilder(
            entityManager: $entityManager,
            entityClass: $entityClass,
            columns: $this->getSelectableColumns($definition),
            definition: $definition,
            request: $request,
            applyPagination: false,
        );
        $offset = $request->isPaginationEnabled() ? $request->getOffset() : 0;
        $remaining = $context->getExpectedRowCount();

        while ($remaining > 0 && !$context->isCancelled()) {
            $batchLimit = min($context->getBatchSize(), $remaining);
            $batchQueryBuilder = clone $queryBuilder;
            $batchQueryBuilder
                ->setFirstResult($offset)
                ->setMaxResults($batchLimit)
            ;

            /**
             * Scalar projections keep Doctrine's unit of work stable. Clearing
             * the entity manager here would unexpectedly detach host objects.
             *
             * @var list<array<string, mixed>> $rows
             */
            $rows = $batchQueryBuilder->getQuery()->getArrayResult();
            $rows = $this->readAggregateDates($definition, $rows);

            if ([] === $rows) {
                return;
            }

            $sources = [];

            if ($definition->hasEntitySources()) {
                ['rows' => $rows, 'sources' => $sources] = $this->separateEntitySources($entityManager, $entityClass, $definition, $rows);
            }

            foreach ($rows as $index => $row) {
                if ($context->isCancelled()) {
                    return;
                }

                yield new ExportRow($row, $sources[$index] ?? null);
            }

            $loadedRows = count($rows);
            $offset += $loadedRows;
            $remaining -= $loadedRows;

            if ($loadedRows < $batchLimit) {
                return;
            }
        }
    }

    /**
     * @param class-string $entityClass
     */
    private function getEntityManager(string $entityClass): EntityManagerInterface
    {
        $manager = $this->managerRegistry->getManagerForClass($entityClass);

        if (!$manager instanceof EntityManagerInterface) {
            throw new \InvalidArgumentException(sprintf('No Doctrine ORM entity manager found for class "%s".', $entityClass));
        }

        return $manager;
    }

    /**
     * @return array<string, ColumnDefinition>
     */
    private function getSelectableColumns(DatatableDefinition $definition): array
    {
        return array_filter(
            $definition->getColumns(),
            static fn (ColumnDefinition $column): bool => !$column->isComputed(),
        );
    }

    /**
     * Whether a join follows a collection that no column shows: it repeats each entity once per related row, which only
     * a column of that collection asks for, so the list keeps one row per entity.
     *
     * @param class-string $entityClass
     */
    private function joinsUnshownCollection(
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
    ): bool {
        $collectionAliases = $this->fieldMetadataResolver->collectionAliases($entityManager, $entityClass, $definition);

        if ([] === $collectionAliases) {
            return false;
        }

        foreach ($this->getSelectableColumns($definition) as $name => $column) {
            if (isset($definition->getAggregateColumns()[$name])) {
                continue;
            }

            $alias = $this->fieldReferenceResolver->normalize($column->getName(), $definition)->getAlias();

            if (in_array($alias, $collectionAliases, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param class-string                    $entityClass
     * @param array<string, ColumnDefinition> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function loadRows(
        EntityManagerInterface $entityManager,
        string $entityClass,
        array $columns,
        DatatableDefinition $definition,
        DatatableRequest $request,
    ): array {
        $queryBuilder = $this->createRowQueryBuilder(
            entityManager: $entityManager,
            entityClass: $entityClass,
            columns: $columns,
            definition: $definition,
            request: $request,
        );

        /** @var list<array<string, mixed>> $rows */
        $rows = $queryBuilder->getQuery()->getArrayResult();

        return $this->readAggregateDates($definition, $rows);
    }

    /**
     * Reads the aggregate of a column typed as a date, a datetime or a time as a date, which SQL returns as text.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function readAggregateDates(DatatableDefinition $definition, array $rows): array
    {
        $names = array_filter(
            array_keys($definition->getAggregateColumns()),
            static fn (string $name): bool => in_array(
                CellType::fromNullableString($definition->getColumns()[$name]->getType()),
                [CellType::Date, CellType::Datetime, CellType::Time],
                true,
            ),
        );

        if ([] === $names) {
            return $rows;
        }

        return array_map(static function (array $row) use ($names): array {
            foreach ($names as $name) {
                if (is_string($row[$name] ?? null) && '' !== $row[$name]) {
                    $row[$name] = new \DateTimeImmutable($row[$name]);
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * Takes the identifier of its entity out of each row, and gives the entities in the order of the rows.
     *
     * @param class-string               $entityClass
     * @param list<array<string, mixed>> $rows
     *
     * @return array{rows: list<array<string, mixed>>, sources: list<object|null>}
     */
    private function separateEntitySources(EntityManagerInterface $entityManager, string $entityClass, DatatableDefinition $definition, array $rows): array
    {
        /** @var list<int|string> $identifiers */
        $identifiers = array_column($rows, self::SOURCE_IDENTIFIER_ALIAS);

        return [
            'rows' => array_map(static fn (array $row): array => array_diff_key($row, [self::SOURCE_IDENTIFIER_ALIAS => true]), $rows),
            'sources' => $this->loadEntitySources($entityManager, $entityClass, $definition, $identifiers),
        ];
    }

    /**
     * The entity of each row, by its identifier, loaded in one query with the associations the definition lists.
     *
     * @param class-string     $entityClass
     * @param list<int|string> $identifiers
     *
     * @return list<object|null>
     */
    private function loadEntitySources(EntityManagerInterface $entityManager, string $entityClass, DatatableDefinition $definition, array $identifiers): array
    {
        if ([] === $identifiers) {
            return [];
        }

        $identifierField = $this->getSourceIdentifierField($entityManager, $entityClass);
        $queryBuilder = $entityManager->createQueryBuilder()
            ->select(self::MAIN_ALIAS)
            ->from($entityClass, self::MAIN_ALIAS, $identifierField)
            ->where(sprintf('%s IN (:%s)', $identifierField, self::SOURCE_IDENTIFIER_ALIAS))
            ->setParameter(self::SOURCE_IDENTIFIER_ALIAS, $identifiers)
        ;

        foreach ($definition->getEntitySourceAssociations() as $index => $association) {
            $alias = self::SOURCE_ASSOCIATION_ALIAS.$index;
            $queryBuilder->leftJoin(self::MAIN_ALIAS.'.'.$association, $alias)->addSelect($alias);
        }

        /** @var array<int|string, object> $entities */
        $entities = $queryBuilder->getQuery()->getResult();

        return array_map(static fn (int|string $identifier): ?object => $entities[$identifier] ?? null, $identifiers);
    }

    /**
     * @param class-string $entityClass
     */
    private function getSourceIdentifierField(EntityManagerInterface $entityManager, string $entityClass): string
    {
        return self::MAIN_ALIAS.'.'.$entityManager->getClassMetadata($entityClass)->getSingleIdentifierFieldName();
    }

    /**
     * @param class-string                    $entityClass
     * @param array<string, ColumnDefinition> $columns
     */
    private function createRowQueryBuilder(
        EntityManagerInterface $entityManager,
        string $entityClass,
        array $columns,
        DatatableDefinition $definition,
        DatatableRequest $request,
        bool $applyPagination = true,
    ): QueryBuilder {
        $queryBuilder = $entityManager->createQueryBuilder()
            ->from($entityClass, self::MAIN_ALIAS)
        ;

        if ($applyPagination) {
            $this->paginationApplier->apply($queryBuilder, $request);
        }

        $this->joinApplier->apply($queryBuilder, $definition);
        $this->bindCustomJoinParameters($queryBuilder, $definition);

        $aggregateColumns = $definition->getAggregateColumns();
        $hasAggregateColumns = [] !== $aggregateColumns;
        $groupByFields = [];

        foreach ($columns as $column) {
            $aggregateColumn = $aggregateColumns[$column->getName()] ?? null;

            if ($aggregateColumn instanceof AggregateColumnDefinition) {
                $queryBuilder->addSelect($this->createAggregateSelect($definition, $aggregateColumn));
                continue;
            }

            $fieldReference = $this->fieldReferenceResolver->normalize($column->getName(), $definition);

            $queryBuilder->addSelect(sprintf(
                '%s AS %s',
                $fieldReference->toString(),
                $fieldReference->toResultAlias(),
            ));

            if ($hasAggregateColumns) {
                $groupByFields[] = $fieldReference->toString();
            }
        }

        if ([] === $columns) {
            $queryBuilder->select(sprintf('%s.id AS id', self::MAIN_ALIAS));
        }

        if ($definition->hasEntitySources()) {
            $queryBuilder->addSelect(sprintf('%s AS %s', $this->getSourceIdentifierField($entityManager, $entityClass), self::SOURCE_IDENTIFIER_ALIAS));
        }

        $identifierFields = $this->getIdentifierFields($entityManager, $entityClass);

        if (!$hasAggregateColumns && $this->joinsUnshownCollection($entityManager, $entityClass, $definition)) {
            // The identifier, selected but hidden, keeps two entities showing the same values apart and lets a
            // distinct query sort on it
            $queryBuilder->distinct();

            foreach ($identifierFields as $index => $identifierField) {
                $queryBuilder->addSelect(sprintf('%s AS HIDDEN %s', $identifierField, self::IDENTIFIER_ALIAS.$index));
            }
        }

        $this->applyPermanentFilters($queryBuilder, $definition);
        $this->applyUserFilters($queryBuilder, $entityManager, $entityClass, $definition, $request);
        $this->applyAdvancedFilters($queryBuilder, $entityManager, $entityClass, $definition, $request);
        $this->applySearch($queryBuilder, $entityManager, $entityClass, $definition, $request);
        $this->applySorting($queryBuilder, $entityManager, $entityClass, $definition, $request, $identifierFields);

        if ($hasAggregateColumns) {
            // A grouped query can only sort on a grouped field, and each row stays one entity
            $groupByFields = [...$groupByFields, ...$identifierFields];
        }

        foreach (array_values(array_unique($groupByFields)) as $groupByField) {
            $queryBuilder->addGroupBy($groupByField);
        }

        return $queryBuilder;
    }

    /**
     * @param class-string $entityClass
     */
    private function countRows(
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        ?DatatableRequest $request = null,
    ): int {
        $metadata = $entityManager->getClassMetadata($entityClass);
        $joinsUnshownCollection = $this->joinsUnshownCollection($entityManager, $entityClass, $definition);

        $queryBuilder = $entityManager->createQueryBuilder()
            ->select($this->countExpressionFactory->create($definition, $metadata, $joinsUnshownCollection))
            ->from($entityClass, self::MAIN_ALIAS)
        ;

        $this->joinApplier->apply($queryBuilder, $definition);
        $this->bindCustomJoinParameters($queryBuilder, $definition);

        $this->applyPermanentFilters($queryBuilder, $definition);

        if (null !== $request) {
            $this->applyUserFilters($queryBuilder, $entityManager, $entityClass, $definition, $request);
            $this->applyAdvancedFilters($queryBuilder, $entityManager, $entityClass, $definition, $request);
            $this->applySearch($queryBuilder, $entityManager, $entityClass, $definition, $request);
        }

        $result = $queryBuilder
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return (int) $result;
    }

    private function applyPermanentFilters(QueryBuilder $queryBuilder, DatatableDefinition $definition): void
    {
        foreach ($definition->getPermanentFilters() as $index => $filter) {
            $this->applyPermanentFilter($queryBuilder, $filter, $index, $definition);
        }
    }

    private function applyPermanentFilter(
        QueryBuilder $queryBuilder,
        FilterDefinition $filter,
        int $index,
        DatatableDefinition $definition,
    ): void {
        $field = $this->fieldReferenceResolver
            ->normalize($filter->getField(), $definition)
            ->toString();
        $parameterName = sprintf('permanent_filter_%d', $index);
        $operand = fn (mixed $value, string $name = ''): string => $this->bindPermanentFilterOperand(
            $queryBuilder,
            $definition,
            $value,
            $parameterName.$name,
        );

        $queryBuilder->andWhere(match ($filter->getOperator()) {
            FilterOperator::Equals => sprintf('%s = %s', $field, $operand($filter->getValue())),
            FilterOperator::NotEquals => sprintf('%s != %s', $field, $operand($filter->getValue())),
            FilterOperator::GreaterThan => sprintf('%s > %s', $field, $operand($filter->getValue())),
            FilterOperator::GreaterThanOrEquals => sprintf('%s >= %s', $field, $operand($filter->getValue())),
            FilterOperator::LessThan => sprintf('%s < %s', $field, $operand($filter->getValue())),
            FilterOperator::LessThanOrEquals => sprintf('%s <= %s', $field, $operand($filter->getValue())),
            FilterOperator::In => sprintf('%s IN (%s)', $field, $operand($filter->getValue())),
            FilterOperator::NotIn => sprintf('%s NOT IN (%s)', $field, $operand($filter->getValue())),
            FilterOperator::IsNull => sprintf('%s IS NULL', $field),
            FilterOperator::IsNotNull => sprintf('%s IS NOT NULL', $field),
            FilterOperator::Between => sprintf(
                '%s BETWEEN %s AND %s',
                $field,
                $operand($filter->getValue(), '_start'),
                $operand($filter->getSecondValue(), '_end'),
            ),
            FilterOperator::Like => sprintf('%s LIKE %s', $field, $operand($filter->getValue())),
            FilterOperator::NotLike => sprintf('%s NOT LIKE %s', $field, $operand($filter->getValue())),
        });
    }

    /**
     * The right-hand side of a permanent filter: the DQL path of the field it names, or the placeholder of its value,
     * bound under the name given.
     */
    private function bindPermanentFilterOperand(
        QueryBuilder $queryBuilder,
        DatatableDefinition $definition,
        mixed $value,
        string $parameterName,
    ): string {
        if ($value instanceof FieldFilterValue) {
            return $this->fieldReferenceResolver->normalize($value->getField(), $definition)->toString();
        }

        $queryBuilder->setParameter($parameterName, $this->resolvePermanentFilterValue($value, $definition));

        return ':'.$parameterName;
    }

    private function resolvePermanentFilterValue(mixed $value, DatatableDefinition $definition): mixed
    {
        if (!$value instanceof ContextFilterValue) {
            return $value;
        }

        $key = $value->getKey();
        $context = $definition->getContext();

        if (!$context->has($key)) {
            throw new \LogicException(sprintf('The permanent filter for datatable "%s" references missing context key "%s".', $definition->getName(), $key));
        }

        return $context->get($key);
    }

    /**
     * @param class-string $entityClass
     */
    private function applyUserFilters(
        QueryBuilder $queryBuilder,
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        DatatableRequest $request,
    ): void {
        if (!$request->hasFilters()) {
            return;
        }

        foreach ($definition->getFilters() as $filter) {
            if (!$request->hasFilter($filter->getName())) {
                continue;
            }

            $filterValue = $request->getFilter($filter->getName());

            if (null === $filterValue) {
                continue;
            }

            $this->applyUserFilter(
                queryBuilder: $queryBuilder,
                entityManager: $entityManager,
                entityClass: $entityClass,
                definition: $definition,
                filter: $filter,
                value: $filterValue,
            );
        }
    }

    /**
     * @param class-string $entityClass
     */
    private function applyAdvancedFilters(
        QueryBuilder $queryBuilder,
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        DatatableRequest $request,
    ): void {
        if (!$request->hasAdvancedFilters()) {
            return;
        }

        $expression = $request->getAdvancedFilterExpression();

        if (null === $expression) {
            return;
        }

        $this->expressionApplier->apply(
            queryBuilder: $queryBuilder,
            expression: $expression,
            definition: $definition,
            entityManager: $entityManager,
            entityClass: $entityClass,
        );
    }

    /**
     * @param class-string $entityClass
     */
    private function applyUserFilter(
        QueryBuilder $queryBuilder,
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        UserFilterDefinition $filter,
        mixed $value,
    ): void {
        $reference = $this->fieldReferenceResolver->normalize($filter->getField(), $definition);

        $fieldReference = $reference->toString();
        if (!$this->fieldMetadataResolver->hasField($entityManager, $entityClass, $definition, $reference)) {
            return;
        }

        $parameterName = sprintf('datatable_filter_%s', preg_replace('/[^a-zA-Z0-9_]+/', '_', $filter->getName()));
        $columnType = $this->fieldMetadataResolver->getTypeOfField(
            entityManager: $entityManager,
            mainEntityClass: $entityClass,
            definition: $definition,
            reference: $reference,
        );

        match ($filter->getType()) {
            FilterType::Text => $this->applyTextUserFilter($queryBuilder, $fieldReference, $parameterName, $value),
            FilterType::Choice, FilterType::Enum => $this->applyChoiceUserFilter(
                $queryBuilder,
                $fieldReference,
                $parameterName,
                $value,
            ),
            FilterType::Boolean => $this->applyBooleanUserFilter(
                $queryBuilder,
                $fieldReference,
                $parameterName,
                $value,
            ),
            FilterType::Date => $this->applyDateUserFilter(
                $queryBuilder,
                $fieldReference,
                $parameterName,
                $value,
                $columnType,
            ),
            FilterType::DateRange => $this->applyDateRangeUserFilter(
                $queryBuilder,
                $fieldReference,
                $parameterName,
                $value,
                $columnType,
            ),
            FilterType::Number => $this->applyNumberUserFilter($queryBuilder, $fieldReference, $parameterName, $value),
            FilterType::NumberRange => $this->applyNumberRangeUserFilter(
                $queryBuilder,
                $fieldReference,
                $parameterName,
                $value,
            ),
        };
    }

    private function applyTextUserFilter(QueryBuilder $queryBuilder, string $field, string $parameterName, mixed $value): void
    {
        if (!is_scalar($value)) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf('LOWER(%s) LIKE :%s', $field, $parameterName))
            ->setParameter($parameterName, '%'.mb_strtolower((string) $value).'%')
        ;
    }

    private function applyChoiceUserFilter(QueryBuilder $queryBuilder, string $field, string $parameterName, mixed $value): void
    {
        if (is_array($value)) {
            $queryBuilder
                ->andWhere(sprintf('%s IN (:%s)', $field, $parameterName))
                ->setParameter($parameterName, $value)
            ;

            return;
        }

        if (!is_scalar($value)) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf('%s = :%s', $field, $parameterName))
            ->setParameter($parameterName, $value)
        ;
    }

    private function applyBooleanUserFilter(QueryBuilder $queryBuilder, string $field, string $parameterName, mixed $value): void
    {
        $normalizedValue = $this->normalizeBooleanFilterValue($value);

        if (null === $normalizedValue) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf('%s = :%s', $field, $parameterName))
            ->setParameter($parameterName, $normalizedValue)
        ;
    }

    private function applyDateUserFilter(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameterName,
        mixed $value,
        ?string $columnType,
    ): void {
        $day = DoctrineDayRange::fromValue($value, $columnType, $this->timezone);

        if (null === $day) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf('%s >= %s', $field, $day->bindStart($queryBuilder, $parameterName.'_start')))
            ->andWhere(sprintf('%s < %s', $field, $day->bindNextDay($queryBuilder, $parameterName.'_end')))
        ;
    }

    private function applyDateRangeUserFilter(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameterName,
        mixed $value,
        ?string $columnType,
    ): void {
        if (!is_array($value)) {
            return;
        }

        $from = DoctrineDayRange::fromValue($value['from'] ?? null, $columnType, $this->timezone);
        $to = DoctrineDayRange::fromValue($value['to'] ?? null, $columnType, $this->timezone);

        if (null !== $from) {
            $start = $from->bindStart($queryBuilder, $parameterName.'_from');
            $queryBuilder->andWhere(sprintf('%s >= %s', $field, $start));
        }

        if (null !== $to) {
            $end = $to->bindNextDay($queryBuilder, $parameterName.'_to');
            $queryBuilder->andWhere(sprintf('%s < %s', $field, $end));
        }
    }

    private function applyNumberUserFilter(QueryBuilder $queryBuilder, string $field, string $parameterName, mixed $value): void
    {
        if (!is_numeric($value)) {
            return;
        }

        $queryBuilder
            ->andWhere(sprintf('%s = :%s', $field, $parameterName))
            ->setParameter($parameterName, $value)
        ;
    }

    private function applyNumberRangeUserFilter(
        QueryBuilder $queryBuilder,
        string $field,
        string $parameterName,
        mixed $value,
    ): void {
        if (!is_array($value)) {
            return;
        }

        $from = $value['from'] ?? null;
        $to = $value['to'] ?? null;

        if (is_scalar($from)) {
            $queryBuilder
                ->andWhere(sprintf('%s >= :%s_from', $field, $parameterName))
                ->setParameter(sprintf('%s_from', $parameterName), $from)
            ;
        }

        if (is_scalar($to)) {
            $queryBuilder
                ->andWhere(sprintf('%s <= :%s_to', $field, $parameterName))
                ->setParameter(sprintf('%s_to', $parameterName), $to)
            ;
        }
    }

    private function normalizeBooleanFilterValue(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return 1 === $value ? true : (0 === $value ? false : null);
        }

        if (!is_string($value)) {
            return null;
        }

        return match (strtolower(trim($value))) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => null,
        };
    }

    /**
     * @param class-string $entityClass
     */
    private function applySearch(
        QueryBuilder $queryBuilder,
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        DatatableRequest $request,
    ): void {
        if (!$request->hasSearchQuery()) {
            return;
        }

        $searchQuery = (string) $request->getSearchQuery();
        $expressions = [];
        $parameterIndex = 0;

        foreach ($definition->getSearchFields() as $field) {
            $reference = $this->fieldReferenceResolver->normalize($field, $definition);
            $doctrineType = $this->fieldMetadataResolver->getTypeOfField(
                entityManager: $entityManager,
                mainEntityClass: $entityClass,
                definition: $definition,
                reference: $reference,
            );

            if (null === $doctrineType) {
                continue;
            }

            $comparison = DoctrineSearchComparison::of($doctrineType, $entityManager->getConnection()->getConfiguration());
            $value = $comparison?->parameter($searchQuery);

            if (null === $comparison || null === $value) {
                continue;
            }

            $parameterName = sprintf('datatable_search_%d', $parameterIndex++);
            $expressions[] = $comparison->condition($reference->toString(), $parameterName);
            $queryBuilder->setParameter($parameterName, $value);
        }

        foreach ($definition->getSearches() as ['search' => $search, 'fields' => $fields]) {
            $paths = array_map(
                fn (string $field): string => $this->fieldReferenceResolver->normalize($field, $definition)->toString(),
                $fields,
            );
            $condition = $search->condition($queryBuilder, $paths, $searchQuery, sprintf('datatable_search_%d', $parameterIndex++));

            if (null !== $condition) {
                $expressions[] = $condition;
            }
        }

        if ([] === $expressions) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $queryBuilder->andWhere($queryBuilder->expr()->orX(...$expressions));
    }

    /**
     * Sorts as the request asks, then on the identifier: rows tied on the sorted values keep one order from a page, or
     * an export batch, to the next.
     *
     * @param class-string $entityClass
     * @param list<string> $identifierFields
     */
    private function applySorting(
        QueryBuilder $queryBuilder,
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        DatatableRequest $request,
        array $identifierFields,
    ): void {
        $sortedFields = [];

        foreach ($request->getSorts() as $criterion) {
            $field = $this->resolveSortField($entityManager, $entityClass, $definition, $criterion->getField());

            if (null === $field) {
                continue;
            }

            $sortedFields[] = $field;
            $queryBuilder->addOrderBy($field, match ($criterion->getDirection()) {
                SortDirection::Asc => \SortDirection::Ascending,
                SortDirection::Desc => \SortDirection::Descending,
            });
        }

        foreach (array_diff($identifierFields, $sortedFields) as $identifierField) {
            $queryBuilder->addOrderBy($identifierField, \SortDirection::Ascending);
        }
    }

    /**
     * What a sortable column sorts on: the result alias of its aggregate or its mapped field, or null when it has none.
     *
     * @param class-string $entityClass
     */
    private function resolveSortField(
        EntityManagerInterface $entityManager,
        string $entityClass,
        DatatableDefinition $definition,
        string $columnName,
    ): ?string {
        $column = $definition->getColumns()[$columnName] ?? null;

        if (!$column instanceof ColumnDefinition || !$column->isSortable()) {
            return null;
        }

        if (isset($definition->getAggregateColumns()[$columnName])) {
            return $columnName;
        }

        $reference = $this->fieldReferenceResolver->normalize($columnName, $definition);

        if (!$this->fieldMetadataResolver->hasField($entityManager, $entityClass, $definition, $reference)) {
            return null;
        }

        return $reference->toString();
    }

    /**
     * The identifier fields of the main entity, those an ORDER BY or a GROUP BY accepts.
     *
     * @param class-string $entityClass
     *
     * @return list<string>
     */
    private function getIdentifierFields(EntityManagerInterface $entityManager, string $entityClass): array
    {
        $metadata = $entityManager->getClassMetadata($entityClass);
        $fields = array_filter($metadata->getIdentifierFieldNames(), $metadata->hasField(...));

        return array_values(array_map(static fn (string $field): string => self::MAIN_ALIAS.'.'.$field, $fields));
    }

    private function bindCustomJoinParameters(QueryBuilder $queryBuilder, DatatableDefinition $definition): void
    {
        $parameters = $definition->getOption('customJoinParameters', []);

        if (!is_array($parameters)) {
            return;
        }

        foreach ($parameters as $name => $value) {
            if (!is_string($name) || '' === trim($name)) {
                continue;
            }

            $queryBuilder->setParameter($name, $value);
        }
    }

    private function createAggregateSelect(
        DatatableDefinition $definition,
        AggregateColumnDefinition $aggregateColumn,
    ): string {
        $fieldReference = $this->fieldReferenceResolver
            ->normalize($aggregateColumn->getField(), $definition)
            ->toString();

        $expression = sprintf(
            '%s(%s%s)',
            $aggregateColumn->getFunction()->getDqlFunction(),
            $aggregateColumn->isDistinct() ? 'DISTINCT ' : '',
            $fieldReference,
        );

        return sprintf('%s AS %s', $expression, $aggregateColumn->getName());
    }
}
