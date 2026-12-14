# Filters

This document explains how to declare and use filters in `zhortein/datatable-bundle`.

The bundle distinguishes between **permanent filters** (backend-defined, non-removable) and **user-facing filters** (rendered in the UI, controlled by users).

## Status

Currently implemented:
-   **Types**: Text, Choice, Enum, Boolean, Date, Date Range, Number, Number Range.
-   **Layouts**: Toolbar (default) and Column Header Dropdowns.
-   **Features**: Active filter summary, clear filters action, Stimulus-powered refresh with debouncing.
-   **Advanced Filters**: [Advanced search builder](advanced-filters.md) for complex `AND`/`OR` logic.

Not implemented yet:
-   Nested filter groups (simple filters only).
-   Persisted filter presets.
-   Custom filter widgets (Select2, datepickers).
-   Collection-valued association filters.

## Declaring filters

Filters are declared in your datatable class using the `addFilter()` method.

```php
use Zhortein\DatatableBundle\Enum\FilterType;

$definition->addFilter(
    name: 'email',
    field: 'e.email',
    label: 'Email',
    type: FilterType::Text,
    placeholder: 'Search an email',
);
```

### Options

| Option | Description |
|---|---|
| `name` | Public filter name used in request parameters (`filters[email]`). |
| `field` | Provider field targeted (e.g., `e.email` or `organization.name`). |
| `label` | Label or translation key rendered in the UI. |
| `type` | `FilterType` enum value. |
| `choices` | Label-to-value map for `Choice` filters. Labels are translated when the definition has a translation domain. |
| `placeholder` | Placeholder text or translation key for the input or empty option. |
| `required` | Adds HTML `required` attribute. |
| `enumClass` | Optional backed or pure enum class. It selects `FilterType::Enum` and derives choices when `choices` is empty. |
| `enumPresentations` | Optional rich presentation map shared with cells, advanced filters and exports. |
| `multiple` | Lets a `Choice` or `Enum` filter keep the rows matching any of several values. |

When the definition calls `setTranslationDomain()`, filter labels,
placeholders and choice labels are resolved in that domain during every render.
Without a domain, they remain literal. See
[declarative translations](configuration.md#translating-declarative-labels).

## Filter Types

### Text
Applies `LOWER(field) LIKE :value` (case-insensitive) in Doctrine.

### Choice / Enum / Boolean
Choice and Enum render a `<select>`. Enum choices use backed values or pure
case names and share translated labels with enum cells and exports. Explicit
`choices` remain authoritative. Boolean renders a `<select>` with Yes/No, or
with its `choices` when it declares them, such as
`['Active' => '1', 'Inactive' => '0']`, in the filters and in the Search
Builder alike. Doctrine applies equality for scalars or `IN` for arrays.

With `multiple: true`, a Choice or Enum filter renders a multiple `<select>` named `filters[name][]` and keeps the rows matching any chosen value. A theme may render checkboxes of that name instead.

See [enum presentation](enum-presentation.md) for rich labels, badges and custom
resolvers.

### Date / Date Range
Date interprets a single date as a full-day range. Date range provides `from` and `to` inputs, both included as whole days, so a time of day on the `to` date still matches. A day starts at midnight in the [`timezone`](configuration.md#timezone) of the configuration.
Expected format: `Y-m-d`; any other value is ignored.

### Number / Number Range
Applies equality or range comparisons. Non-numeric values are ignored.

## Filter Layouts

You can control where filters are rendered using the `filterLayout` option:

```twig
{{ zhortein_datatable('users', {
    filterLayout: 'toolbar'
}) }}
```

| Value | Behavior |
|---|---|
| `toolbar` | (Default) Render filters in a dedicated toolbar section. |
| `header` | Render filters as Bootstrap dropdowns in column headers. |
| `none` | Hide filter controls entirely. |

A filter without a rendered control, under `none` or in `header` when no column matches its field, still applies the value given by the `filters` option or by a URL state, on every refresh and export, until the filters are cleared.

### Column Header Filters
When `filterLayout: 'header'` is used, filters are matched to columns by their `field` name. The column header will display a small button to open the filter dropdown.

## Stimulus and Interaction

The frontend controller (`datatable_controller.js`) handles filter changes:
1.  Resets page to 1.
2.  Debounces the refresh (300ms).
3.  Appends filter values to the Ajax fragments URL.

A **Clear Filters** button is automatically displayed when at least one filter is active.

## Security

The bundle only applies filters explicitly declared in the `DatatableDefinition`. This prevents users from injecting arbitrary DQL fields or expressions via the frontend.

## Related documentation

- [Doctrine provider](doctrine-provider.md)
- [UI/UX customization](ui-ux.md)
- [Architecture](architecture/overview.md)
