# Doctrine ORM Provider

The Doctrine ORM provider is the primary production-oriented data provider for `zhortein/datatable-bundle`. It allows you to build powerful, searchable, and sortable datatables backed by your database entities.

## Requirements

- **Doctrine ORM**: 3.4+ or 4.0+
- **DoctrineBundle**: 3.2+

## Basic Setup

To use the Doctrine provider, specify `provider: 'doctrine'` (optional if it's your default) and set the entity class.

```php
use App\Entity\User;
use Zhortein\DatatableBundle\Attribute\AsDatatable;
use Zhortein\DatatableBundle\Contract\DatatableInterface;
use Zhortein\DatatableBundle\Definition\DatatableDefinition;

#[AsDatatable(name: 'users', provider: 'doctrine')]
final class UserDatatable implements DatatableInterface
{
    public function buildDatatable(DatatableDefinition $definition): void
    {
        $definition->setEntityClass(User::class);
        
        // Add columns using the main alias 'e'
        $definition->addColumn('e.id', visible: false);
        $definition->addColumn('e.email', label: 'Email');
    }
}
```

## Main Alias: `e`

The Doctrine provider always uses the alias `e` for the main entity. All scalar fields from the main entity must be prefixed with `e.`.

## Columns

### Scalar Columns
```php
$definition->addColumn('e.username', label: 'Username');
```

### Metadata-based Guessing
The bundle automatically detects Doctrine types (`string`, `numeric`,
`boolean`, `date`, `datetime`, `time`, `array` and backed `enum`) and applies
the matching cell templates and alignments. A `date` column shows its date
alone and a `time` column its time alone.

Enrichment runs when the datatable definition is created, before the same
definition is consumed by initial Twig rendering, Ajax fragments, filters and
exports. It covers:

- fields on the main `e` alias;
- fields below explicitly declared mapped joins;
- chained mapped joins;
- fields below custom joins, using the declared target entity metadata.

An explicit column `type` always takes priority:

```php
$definition->addColumn(
    'organization.enabled',
    label: 'Organization status',
    type: 'string',
);
```

Computed columns, unknown fields and fields using undeclared aliases are left
untouched. Metadata enrichment never creates a join or traverses an
association implicitly.

### Computed Columns

`addComputedColumn()` derives a display/export value in PHP without selecting
the virtual column name:

```php
$definition
    ->addColumn('e.email', visible: false)
    ->addColumn('e.displayName', visible: false)
    ->addComputedColumn(
        name: 'account_summary',
        valueResolver: 'account_summary',
        label: 'Account',
        template: 'datatable/cell/account_summary.html.twig',
    )
;
```

Every dependency must remain in the scalar projection as a regular column. A computed column is non-sortable because its resolver cannot be translated into DQL, and the global search reads only the fields it names in `searchFields`.

The Doctrine provider does not hydrate the root entity as a cell source unless
the definition asks for it ([entity sources](#entity-sources)). This is
deliberate: custom templates receive the selected scalar row and `source =
null`, so traversing a lazy association cannot introduce one hidden query per
row.

See [Cell Context and Computed Values](cell-context.md) and the [complete
computed-cell example](examples/computed-cell.md).

## Joins

Associations must be declared explicitly. The provider does not automatically traverse associations.

### Explicit Joins
```php
use Zhortein\DatatableBundle\Enum\JoinType;

$definition->addJoin(
    alias: 'org',
    join: 'e.organization',
    type: JoinType::Left
);

$definition->addColumn('org.name', label: 'Organization');
```

A join may follow a collection, so that a filter reaches its related rows; each entity is still listed and counted once:

```php
$definition
    ->addJoin(alias: 'role', join: 'e.roles', type: JoinType::Left)
    ->addFilter('role', 'role.id', type: FilterType::Choice, choices: $roleChoices);
```

A column of such a join, or of a join chained to it, asks for the related rows instead: the list then shows and counts one row per related entity.

### Chained Joins
You can chain joins by referencing previous aliases.
```php
$definition->addJoin('org', 'e.organization', JoinType::Left);
$definition->addJoin('grp', 'org.group', JoinType::Left);

$definition->addColumn('grp.name', label: 'Group Name');
```

The type of `org.name` and `grp.name` is inferred from the target entity
metadata after the declared aliases have been resolved.

### Safe Custom Joins
Custom joins allow joining entities without a mapped Doctrine association.
```php
$definition->addCustomJoin(
    alias: 'audit',
    targetEntityClass: AuditLog::class,
    condition: 'audit.objectId = e.id AND audit.className = :audit_class',
    type: JoinType::Left
);
$definition->setOption('customJoinParameters', ['audit_class' => User::class]);
$definition->addColumn('audit.createdAt', label: 'Last audit');
```

The type of `audit.createdAt` is inferred from `AuditLog` metadata. The join
condition and parameters remain explicit application responsibilities.

## Aggregate Columns

You can add aggregate columns (COUNT, SUM, AVG, MIN, MAX).
```php
use Zhortein\DatatableBundle\Enum\AggregateFunction;

$definition->addAggregateColumn(
    name: 'loginCount',
    field: 'e.logins',
    function: AggregateFunction::Sum,
    label: 'Total Logins'
);
```

An aggregate column sorts on its result like any column; pass `sortable: false` to keep its header fixed.

It is numeric unless told otherwise: `template` shows it through a cell template, such as the one formatting the entity's own amounts, and `type` names what it holds, such as `datetime` for the latest of dates. An aggregate typed `date`, `datetime` or `time` is read as a `DateTimeImmutable`, which SQL returns as text.

```php
$definition->addAggregateColumn(
    name: 'lastLogin',
    field: 'e.lastLogin',
    function: AggregateFunction::Max,
    label: 'Last login',
    template: 'datatable/cell/day.html.twig',
    type: 'datetime',
);
```

## Entity Sources

The provider returns scalar projections, so a voter deciding a row action sees only the columns of the row. When the decision needs the entity itself, such as an account's roles, `setEntitySources()` attaches to each row its entity as the row's source, loaded for the whole page in one query with the associations listed:

```php
$definition
    ->setEntityClass(User::class)
    ->setEntitySources(['roles'])
    ->addRowAction('edit', 'app_user_edit', label: 'Edit', routeParameters: ['id' => 'e.id'], permission: 'USER_EDIT');
```

The `USER_EDIT` voter then receives the `User`, its roles already loaded: reading them queries nothing more. A cell template or resolver reads the same entity as `cell.source`. List every association the voter or a template reads, since any other is loaded once per row.

The entity needs a single identifier field. An export attaches the entities the same way, one query per batch, so that a resolver exports what its cell shows. They stay in the entity manager until the export ends.

## Filtering

### Permanent Filters
Backend-defined filters that are always applied and cannot be changed by the user.
```php
use Zhortein\DatatableBundle\Enum\FilterOperator;

$definition->addPermanentFilter('e.enabled', FilterOperator::Equals, true);
```

For a signed child datatable, defer the permanent-filter value until the
request context has been restored:

```php
use Zhortein\DatatableBundle\Definition\ContextFilterValue;

$definition->addPermanentFilter(
    'e.orderId',
    FilterOperator::Equals,
    ContextFilterValue::from('orderId'),
);
```

See [hierarchical datatables](hierarchical-datatables.md) for the required
context allowlist and authorization boundary.

To compare two fields of the same row, name the second one with `FieldFilterValue`; it may belong to a declared join:

```php
use Zhortein\DatatableBundle\Definition\FieldFilterValue;

$definition->addPermanentFilter('e.stock', FilterOperator::LessThanOrEquals, FieldFilterValue::from('e.stockAlert'));
```

The Array provider compares the two values of each row; the HTTP provider rejects such a filter, which a remote API cannot receive.

### User-facing Filters
Filters rendered in the UI for user interaction.
```php
use Zhortein\DatatableBundle\Enum\FilterType;

$definition->addFilter('email', 'e.email', type: FilterType::Text);
```

## Global Search
Searchable columns participate in the global search, as do the fields a computed column names in `searchFields`. Each field is compared by the DBAL type its type is or extends, so a custom type extending `TextType` is searched as text.

| Type | Matches when |
|---|---|
| String, text | the field contains the query, case-insensitively (`LIKE`) |
| Integer, small integer, big integer | the query is a number equal to the field |
| GUID | the query is a UUID equal to the field |

A field of any other type, such as JSON, a date or a boolean, is skipped. Named in `searchFields`, it fails when the definition is built, as does a field that does not exist.

An application widens the search with its own, such as a full-text search or a phone number read as it is dialled: a row matches the comparisons above or the condition of one of its searches. The datatable, a service, receives its search by injection:

```php
use Doctrine\ORM\QueryBuilder;
use Zhortein\DatatableBundle\Contract\DoctrineSearchInterface;

final class PhoneSearch implements DoctrineSearchInterface
{
    public function condition(QueryBuilder $queryBuilder, array $fields, string $query, string $parameter): ?string
    {
        $digits = preg_replace('/\D/', '', $query);

        if ('' === $digits) {
            return null; // the query cannot match a phone number
        }

        $queryBuilder->setParameter($parameter, '%'.$digits.'%');

        return implode(' OR ', array_map(static fn (string $field): string => sprintf('%s LIKE :%s', $field, $parameter), $fields));
    }
}

$definition->addSearch($this->phoneSearch, ['e.phone']);
```

The search receives the DQL paths of the fields it names, and binds its parameters under names starting with the one it is given.

## Sorting

Columns marked as `sortable: true` can be sorted by clicking the header.
Ordered multi-column sorting works across main-entity and explicitly joined
fields. Unsupported criteria are skipped independently instead of disabling
later valid criteria. See [multi-column sorting](sorting.md).

Every query then sorts on the main entity's identifier, ascending, unless a criterion already does: rows tied on the sorted values keep the same order from one page or export batch to the next. A query with aggregate columns groups by that identifier too, so each row stays one entity.

## Performance

The Doctrine provider handles pagination and filtering at the database level. For detailed tuning, see **[Doctrine Performance Guidance](doctrine-performance.md)**.

### Count and Distinct Strategy
The provider counts with `COUNT(DISTINCT e.id)` when custom joins, aggregates or a join following a collection that no column shows are present, so that a join repeating the main entity does not inflate the count. Such a join also makes the row query distinct, its identifier selected but hidden, so that each entity takes one row.

## Current Limitations

- **Automatic Joins**: No automatic association traversal (all joins must be explicit).
- **Deep Nesting**: Complex deep association paths may require multiple explicit joins.
- **Collection Aggregations**: ManyToMany or OneToMany collections are not fully supported for direct column display.
- **Async Exports**: Large exports are currently synchronous.
- **Streaming exports**: Synchronous exports use bounded scalar batches; configure `export.batch_size` according to row width and query cost.
- **Source objects**: Doctrine uses scalar projections and exposes root entities only to a definition asking for them through `setEntitySources()`.
- **Computed filtering/sorting**: PHP-resolved columns cannot participate in DQL filtering or sorting.

See [Roadmap](roadmap.md) for planned improvements.
