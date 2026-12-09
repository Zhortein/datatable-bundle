<?php

declare(strict_types=1);

namespace Zhortein\DatatableBundle\Contract;

use Doctrine\ORM\QueryBuilder;

/**
 * A search of the application that widens the global search of a Doctrine datatable, such as a full-text search or a
 * phone number read as it is dialled.
 */
interface DoctrineSearchInterface
{
    /**
     * The DQL condition on which a row matches the query through these fields, its parameters bound on the query builder
     * under names starting with $parameter, or null when the query cannot match them.
     *
     * @param non-empty-list<string> $fields the DQL paths of the fields the definition names
     */
    public function condition(QueryBuilder $queryBuilder, array $fields, string $query, string $parameter): ?string;
}
