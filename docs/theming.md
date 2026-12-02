# Theming and Templates

`zhortein/datatable-bundle` uses a Twig-first rendering strategy. Bootstrap 5
is the default maintained theme, while the 2.0 registry exposes an explicit
service contract for optional themes.

## Status

Currently implemented:
-   **Theme**: Bootstrap 5.
-   **Registry**: Autoconfigured `ThemeInterface` services with immutable metadata.
-   **Resolution**: Theme-aware nested partial and typed-cell templates.
-   **Frontend boundary**: Framework-neutral Stimulus behavior with presentation classes supplied by Twig.
-   **Overrides**: Standard Symfony bundle template overrides.
-   **Cells**: Typed cell templates (string, numeric, boolean, datetime, array, enum).
-   **Context**: Stable `CellContext` with normalized rows, optional provider sources, identifiers, definitions and explicit application context.
-   **Computed values**: Named PHP resolvers shared by custom cells and exports.
-   **Variants**: Runtime Bootstrap table options (striped, hover, bordered, etc.).
-   **Boolean Display Modes**: Configurable rendering for boolean columns (`badge`, `icon`, `switch`, `text`).
-   **Boolean Negation**: Per-column inversion of rendered boolean values.
-   **Enum Presentation**: Localized labels with optional Bootstrap badges, custom colors and icons.
-   **Icons**: Separate resolver and renderer contracts for common UI elements
    (sort, filter, export, actions), with dependency-free CSS and optional
    Symfony UX Icons providers.

Not implemented yet:
-   A maintained Tailwind theme. The architecture decision assigns it to an
    optional package instead of the core bundle.

See the [theme extension contract](theme-contract.md) for registration,
capabilities, asset ownership and the complete compatibility matrix.

## Bootstrap template override strategy

To customize the look and feel, use Symfony's bundle override mechanism. Place your custom templates in:

`templates/bundles/ZhorteinDatatableBundle/bootstrap/...`

### Recommended Path for Customization
1.  **Custom Column Template**: Use `template: '...'` in `addColumn()` for specific column needs.
2.  **Cell Templates**: Override `cell/*.html.twig` to change how specific types are rendered globally.
3.  **Partial Templates**: Override `_toolbar.html.twig`, `_header.html.twig`, etc., for layout changes.
4.  **Full Shell**: Override `datatable.html.twig` only if you need to restructure the entire component.

Nested overrides must resolve the current theme dynamically:

```twig
{% include theme.template('_pagination.html.twig') %}
```

This keeps an override usable when the application selects another complete
theme. There is no implicit fallback from an optional theme to Bootstrap.

## Typed Cell Rendering

The bundle automatically selects a template based on the column type.

| Type | Template | Default Alignment |
|---|---|---|
| `string` | `cell/string.html.twig` | `text-start` |
| `numeric` | `cell/numeric.html.twig` | `text-end` |
| `boolean` | `cell/boolean.html.twig` | `text-center` |
| `datetime`, `date`, `time` | `cell/datetime.html.twig`, which formats a `date` column through `zhortein_datatable_date()` and a `time` column through `zhortein_datatable_time()` | `text-start` |
| `array` | `cell/array.html.twig` | `text-start` |
| `enum` | `cell/enum.html.twig` | `text-center` |
| `default` | `cell/default.html.twig` | `text-start` |

### Custom Column Template Example
```php
$definition->addColumn(
    name: 'e.status',
    label: 'Status',
    template: 'admin/datatable/cell/status.html.twig'
);
```

In your Twig template:
```twig
{# templates/admin/datatable/cell/status.html.twig #}
<span class="badge text-bg-info">{{ value }}</span>
```

## Template Context Reference

### Global Context (`datatable.html.twig`)
Available variables: `theme`, `definition`, `visibleColumns`,
`columnClassNames`, `rowActions`, `globalActions`, `bulkActions`, `htmlId`,
`options` and `filters`.

### Cell Context (`_cell.html.twig` and `cell/*.html.twig`)
-   `cell`: Canonical server-side `CellContext` DTO.
-   `column`: The `ColumnDefinition` object.
-   `column_label`: Final column label, translated for the current locale when the definition has a translation domain.
-   `translation_domain`: Definition translation domain, or `null` when declarative strings are literal.
-   `value`: The provider or computed value, inverted when the boolean column enables `negate`.
-   `row`: Normalized provider row.
-   `source`: Optional provider source array/object, or `null`.
-   `row_identifier`: Normalized row identifier, or `null`.
-   `datatable`: Current `DatatableDefinition`.
-   `datatable_context`: Explicit server-side `DatatableContext`.
-   `boolean_display_mode`, `boolean_true_icon`, `boolean_false_icon`: Resolved typed-cell rendering options.
-   `enum_presentation`: Resolved `EnumPresentation` metadata for enum cells, or `null`.

The bundle never serializes these objects into browser attributes or JSON.
See [Cell Context and Computed Values](cell-context.md) for provider
capabilities, computed columns, export behavior and security guidance.

### Action Context (`_action.html.twig`)
-   `action`: Array containing `name`, `label`, `confirmationMessage`, `translationDomain`, `url`, `httpMethod`, `csrfToken`, `className`, `attributes` and `selectedRowsParameterName`; a row action also holds `denied` and `deniedMessage`.

A row action is `denied` only when the definition shows denied actions disabled ([denied row actions](actions.md#denied-row-actions)): its `url` is empty, and the templates render it as a disabled element, without link or form, holding `deniedMessage` as its title; `pe-auto` gives it back the pointer Bootstrap takes from a disabled element, so that the title shows on hover. `_row.html.twig` receives `hasRowActions` and keeps the actions cell of a row offering no action, so that the row stays aligned with the header.

`label` and `confirmationMessage` remain their declared values so an override
can inspect them. Resolve either value with the same semantics as the built-in
templates:

```twig
{% set label = zhortein_datatable_translate(
    action.label,
    action.translationDomain,
    action.name
) %}
```

The helper translates only when its domain argument is not `null`. Its optional
fourth argument accepts translation parameters. Custom cell templates should
prefer the already resolved `column_label`.

## Bootstrap Configuration

You can set global Bootstrap defaults in your configuration:

```yaml
zhortein_datatable:
    bootstrap:
        table:
            striped: true
            hover: true
            responsive: true
```

Or override them at runtime:

```twig
{{ zhortein_datatable('users', {
    tableSmall: true,
    tableBordered: true
}) }}
```

## Related documentation

- [Theme extension contract](theme-contract.md)
- [Migrating from 1.x to 2.0](migration-2.0.md)
- [Theme registry architecture decision](decisions/0010-theme-registry-and-tailwind-boundary.md)
- [Icon System](icons.md)
- [UI/UX Rendering](ui-ux.md)
- [Actions and Security](actions.md)
- [Cell Context and Computed Values](cell-context.md)
- [Enum Presentation](enum-presentation.md)
- [Architecture](architecture/overview.md)
