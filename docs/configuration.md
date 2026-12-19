# Configuration

This document describes bundle configuration.

The bundle configuration root key is:

```yaml
zhortein_datatable:
```

## Full default configuration

```yaml
zhortein_datatable:
    default_provider: doctrine
    default_theme: bootstrap
    default_page_size: 25
    max_page_size: 500
    search_enabled: false
    search_builder_enabled: false
    icon_provider: css
    icons: { }
    timezone: null
    bootstrap:
        table:
            striped: true
            hover: true
            bordered: false
            borderless: false
            small: false
            responsive: true
    export:
        max_rows: 10000
        batch_size: 500
        format_limits:
            csv: null
            xlsx: null
        csv:
            delimiter: ','
            enclosure: '"'
            escape: ''
            bom: false
        async:
            enabled: false
            max_rows: 250000
            ttl: 86400
            max_attempts: 3
            format_limits:
                csv: null
                xlsx: null
```

This configuration is intentionally small.

It focuses on global defaults that can be overridden at runtime.

## `default_provider`

Type:

```text
string
```

Allowed values:

```text
array
doctrine
http
```

Default:

```yaml
default_provider: doctrine
```

The default provider is preferred when no provider is declared explicitly and it supports the datatable definition. If it does not support the definition, the registry falls back to another compatible provider.

An explicit provider declared with `#[AsDatatable(provider: '...')]` always takes precedence.

Current providers:

- `array`;
- `doctrine`.
- `http`.

The array provider is mostly intended for tests and demos.

Doctrine is the first production-oriented provider.

The HTTP provider requires an explicit per-datatable
`HttpProviderConfiguration`. Symfony HttpClient is optional; see the
[HTTP/API provider guide](http-provider.md).

## `default_theme`

Type:

```text
string
```

Default:

```yaml
default_theme: bootstrap
```

The name must be non-empty and match a registered `ThemeInterface` service.
`bootstrap` is provided by the bundle. Optional themes register their own
names through the `zhortein_datatable.theme` service tag.

Selecting an unregistered name fails when the renderer resolves the theme.

## `default_page_size`

Type:

```text
integer
```

Default:

```yaml
default_page_size: 25
```

Minimum:

```text
1
```

This value is injected into:

- `DatatableRenderer`;
- `DatatableRequestFactory`.

It is used when no runtime page size is provided.

Runtime options can override it:

```twig
{{ zhortein_datatable('users', {
    pageSize: 50
}) }}
```

Ajax requests can also pass:

```text
pageSize=50
```

## `max_page_size`

Type:

```text
integer
```

Default:

```yaml
max_page_size: 500
```

Minimum:

```text
1
```

This value protects request parsing from excessive page sizes.

If the frontend requests a page size larger than the configured maximum, `DatatableRequestFactory` caps it.

Example:

```yaml
zhortein_datatable:
    max_page_size: 100
```

A request with:

```text
pageSize=1000
```

will be normalized to:

```text
100
```

## `search_enabled`

Type:

```text
boolean
```

Default:

```yaml
search_enabled: false
```

When enabled, datatables render the search input by default.

Example:

```yaml
zhortein_datatable:
    search_enabled: true
```

A runtime option can still override it:

```twig
{{ zhortein_datatable('users', {
    search: false
}) }}
```

## `search_builder_enabled`

Type:

```text
boolean
```

Default:

```yaml
search_builder_enabled: false
```

A datatable whose definition declares advanced filter fields renders the Search Builder in any case. When enabled, every other datatable renders it too. A runtime option can still override it:

```twig
{{ zhortein_datatable('users', {
    searchBuilder: false
}) }}
```

## `icon_provider`

Type: `css|ux_icons`

Default: `css`

The dependency-free `css` provider renders the configured icon value as escaped
CSS classes. Set `ux_icons` to render the same values as server-side SVG icon
names through the optional `symfony/ux-icons` package. If the adapter is not
installed or an icon cannot be rendered, the bundle falls back to the CSS
renderer.

```yaml
zhortein_datatable:
    icon_provider: ux_icons
    icons:
        action_view: 'bi:eye'
        action_edit: 'bi:pencil'
```

## `icons`

Type: `array<string, string>`

The bundle uses a lightweight icon resolver to map internal icon keys to
provider-specific strings. The default values remain Bootstrap Icons CSS
classes for backward compatibility.

See [Icon System documentation](icons.md) for the full list of available keys and detailed strategy.

Example:

```yaml
zhortein_datatable:
    icons:
        action_view: "fas fa-eye"
        action_edit: "fas fa-edit"
```

## `timezone`

Type: `string|null`

Default: `null`, PHP's default timezone

The timezone date and time cells are shown and exported in, and the one a `Date` or `DateRange` filter, simple or advanced, names its days in. An application that stores its times in UTC and shows them in a local timezone sets it, so that a filter on a day finds the rows shown on that day:

```yaml
zhortein_datatable:
    timezone: Europe/Paris
```

A Doctrine column without timezone is compared as PHP reads it back, in its default timezone. A `date` or a `time` column keeps its value whatever the timezone. The array provider compares the day of a value in the value's own timezone.

## `bootstrap.table`

These booleans configure the default Bootstrap table variants:

```yaml
zhortein_datatable:
    bootstrap:
        table:
            striped: true
            hover: true
            bordered: false
            borderless: false
            small: false
            responsive: true
```

Each value can still be overridden through the corresponding runtime rendering option.

## `export.max_rows`, `export.format_limits` and `export.batch_size`

Synchronous exports are guarded before the provider loads their rows:

```yaml
zhortein_datatable:
    export:
        max_rows: 10000
        batch_size: 500
        format_limits:
            csv: 10000
            xlsx: 5000
```

`max_rows` is the global fallback. Each non-null format limit overrides it for
that writer. All configured limits must be greater than or equal to `1`.

A trusted PHP datatable definition can override the configured limit for every
format or one format:

```php
use Zhortein\DatatableBundle\Enum\ExportFormat;

$definition
    ->setExportLimit(2500)
    ->setExportLimit(1000, ExportFormat::Xlsx)
;
```

Resolution order:

1. per-format datatable limit;
2. default datatable limit;
3. global per-format limit;
4. global `max_rows`.

These values are server-side configuration. Query parameters named `limit`,
`maxRows` or similar never influence the safeguard.

`batch_size` controls how many scalar rows a streaming provider may fetch at
once. It defaults to `500` and accepts values from `1` through `10000`.
Providers remain free to use a smaller internal batch, but must never treat a
client query parameter as the batch size.

The display-oriented `max_page_size` remains independent. It caps request page
sizes, while export limits cap the number of rows a synchronous writer may
receive.

See [server-side exports](exports.md) for provider capability and authorization
details.

## `export.async`

Background export jobs are disabled by default:

```yaml
zhortein_datatable:
    export:
        async:
            enabled: false
            max_rows: 250000
            ttl: 86400
            max_attempts: 3
            format_limits:
                csv: null
                xlsx: null
```

- `enabled` exposes job submission, status and download behavior;
- `max_rows` is the background fallback row limit;
- `format_limits` optionally narrows CSV or XLSX jobs;
- `ttl` controls job/result retention in seconds;
- `max_attempts` bounds application-level retries.

All integer values must be at least `1`; `max_attempts` is capped at `100`.
Enabling the endpoints also requires persistent repository/storage services and
an owner resolver. See [asynchronous export jobs](async-exports.md).

## `preferences`

Persistent user preferences are disabled by default:

```yaml
zhortein_datatable:
    preferences:
        enabled: false
        cache_pool: cache.app
        ttl: 31536000
        schema_version: '1'
```

- `enabled` selects the built-in PSR-6 cache provider;
- `cache_pool` references a `Psr\Cache\CacheItemPoolInterface` service;
- `ttl` controls entry lifetime in seconds;
- `schema_version` provides explicit application-level invalidation.

The host must also implement
`DatatablePreferenceIdentityResolverInterface`. No security service, user
entity or session is inspected implicitly. See
[persistent datatable preferences](preferences.md).

## `export.csv`

The CSV writer uses the following defaults:

```yaml
zhortein_datatable:
    export:
        csv:
            delimiter: ','
            enclosure: '"'
            escape: ''
            bom: false
```

Set `delimiter` to the separator your users' spreadsheets expect, often a semicolon in French and other European locales. With another one, a text holding that separator spreads over several cells, and the rest of it may run as a formula. `bom: true` makes Excel read accented characters.

Leave `escape` empty, as [PHP recommends](https://www.php.net/manual/en/function.fputcsv.php): an escape character lets a crafted text leave its cell.

## Runtime options

The Twig function accepts runtime options:

```twig
{{ zhortein_datatable('users', {
    search: true,
    pageSize: 25,
    fragmentsUrl: path('custom_fragments_route')
}) }}
```

Current options:

| Option | Type | Description |
|---|---:|---|
| `search` | boolean | Displays or hides the search input |
| `pageSize` | integer | Defines the initial page size |
| `instance` | string | Identifies one occurrence for HTML IDs, signed context and namespaced URL state |
| `fragmentsUrl` | string | Overrides the default Ajax fragments URL |
| `booleanDisplayMode` | string | Defines how boolean values are rendered (`badge`, `icon`, `switch`, `text`) |
| `savedViews` | boolean | Enables the opt-in named-view controls |
| `savedViewsUrl` | string | Overrides the named-view JSON endpoint |
| `savedViewsScope` | string | Defines an application namespace such as a route name |
| `savedViewsLocale` | string | Defines the named-view locale scope |
| `savedViewsIncludePage` | boolean | Explicitly persists the current page instead of resetting it to 1 |
| `savedViewsApplyDefault` | boolean | Opens the datatable on the named default view, `true` by default |
| `preferences` | boolean | Enables save/reset controls for the configured scoped preference provider |
| `preferencesUrl` | string | Overrides the preference save/reset JSON endpoint |
| `preferencesScope` | string | Adds an application or tenant namespace to the preference key |
| `preferencesLocale` | string | Overrides the current request locale in the preference key |

A definition can declare the render options it starts from. They replace the bundle configuration, a user's saved preferences replace them, and an option passed when rendering replaces both:

```php
$definition->setDefaultRenderOptions(['search' => false, 'pageSize' => 10]);
```

A [child datatable](hierarchical-datatables.md) is rendered by the bundle's child route, without runtime options: its definition's are the only ones it receives.

## `booleanDisplayMode`

Type: `string`

Default: `badge`

Available modes:
- `badge`: Renders a Bootstrap badge (Success/Secondary).
- `icon`: Renders an icon from the `IconResolver` (defaults to `bi bi-check-lg` and `bi bi-x-lg`).
- `switch`: Renders a Bootstrap switch (checkbox). **Note**: This mode is display-only; inline editing is not supported.
- `text`: Renders translated "Yes" or "No" text.

Example:

```twig
{{ zhortein_datatable('users', {
    booleanDisplayMode: 'switch'
}) }}
```

Runtime options take precedence over global configuration and application preferences. An enabled [named default view](saved-views.md) takes precedence over those initial values, unless `savedViewsApplyDefault` is false. Valid [URL state](url-state.md) takes precedence over all other sources for shareable state fields.

## Boolean column negation

Boolean columns can invert their rendered value with the `negate` argument:

```php
$definition->addColumn(
    name: 'e.disabled',
    label: 'Enabled',
    type: 'boolean',
    negate: true,
);
```

This is useful when the stored field expresses the opposite of the value that should be presented. With the example above, `disabled = false` is rendered as `Yes`.

Negation is disabled by default and applies only to columns whose resolved type is `boolean`. Doctrine type detection is supported, so the explicit `type` argument can be omitted for mapped boolean fields.

The rendered values follow these rules:

- `true` becomes `false`;
- `false` becomes `true`;
- `null` remains `null`.

The transformed value is also passed to a custom column template. Negation is a rendering concern: it does not mutate provider data or change filtering, sorting, action parameters, or exported values.

## Routes

Bundle routes are defined in:

```text
config/routes.php
```

Current route:

```text
zhortein_datatable_fragments
/_zhortein/datatable/{name}/fragments
```

Import the routes in the host application.

PHP example:

```php
<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $routes->import('@ZhorteinDatatableBundle/config/routes.php');
};
```

YAML example:

```yaml
zhortein_datatable:
    resource: '@ZhorteinDatatableBundle/config/routes.php'
```

More details are available in [`routes.md`](routes.md).

## Translations

Built-in messages use the `zhortein_datatable` translation domain.

Translation files are provided for:

- English;
- French.

Current keys include:

```text
zhortein_datatable.search.label
zhortein_datatable.search.placeholder
zhortein_datatable.loading
zhortein_datatable.empty
zhortein_datatable.actions.row
zhortein_datatable.actions.more
zhortein_datatable.pagination.label
zhortein_datatable.pagination.previous
zhortein_datatable.pagination.next
zhortein_datatable.boolean.yes
zhortein_datatable.boolean.no
```

Host applications can override these translations through Symfony translation mechanisms.

### Translating declarative labels

Call `setTranslationDomain()` when column, filter, Search Builder and action
texts are translation keys:

```php
$definition
    ->setTranslationDomain('admin')
    ->addColumn('e.email', label: 'users.columns.email')
    ->addFilter(
        name: 'status',
        field: 'e.status',
        label: 'users.filters.status',
        type: FilterType::Choice,
        choices: [
            'users.status.enabled' => 'enabled',
            'users.status.disabled' => 'disabled',
        ],
        placeholder: 'users.filters.all_statuses',
    )
    ->addAdvancedFilterField(
        name: 'status',
        field: 'e.status',
        label: 'users.filters.status',
        type: FilterType::Choice,
        choices: [
            'users.status.enabled' => 'enabled',
            'users.status.disabled' => 'disabled',
        ],
    )
    ->addRowAction(
        name: 'view',
        route: 'app_user_show',
        label: 'users.actions.view',
        confirmationMessage: 'users.confirmations.open',
        routeParameters: ['id' => 'e.id'],
    )
;
```

The definition domain is applied at render time to:

- column labels and the sort/filter accessibility labels derived from them;
- simple-filter labels, placeholders and choice labels;
- Search Builder field and choice labels;
- row, global and bulk action labels;
- action confirmation messages;
- column visibility labels.
- CSV and XLSX column headers.

The current Symfony translator locale is used for both the initial table shell
and Ajax fragments, and for exports generated during the same request. Built-in
controls remain in the separate `zhortein_datatable` domain.

When `translationDomain` is `null` (the default), all application-provided
strings are treated as final literal text. Fallback names used when a label is
omitted are also literal and are never looked up as translation keys. This
allows an application to opt out cleanly and avoids translating final text a
second time.

Applications that translated labels inside their datatable service can migrate
by:

1. keeping or adding `setTranslationDomain('your_domain')`;
2. replacing injected-translator calls with their original translation keys;
3. removing `TranslatorInterface` from the datatable service;
4. checking both the initial page and an Ajax refresh in each supported locale.

Do not mix pre-translated strings and translation keys in a definition that has
a domain. Keep the domain `null` until that definition has been migrated.

Template overrides can resolve the same contract with
`zhortein_datatable_translate(message, translation_domain, fallback,
parameters)`. See the [template context reference](theming.md#template-context-reference).

## Datetime cell formatting

Datetime cells are formatted through `DateTimeFormatterInterface`.

The default implementation:

- uses the current Symfony request locale when available;
- uses `IntlDateFormatter` when the PHP Intl extension is installed;
- falls back to a deterministic PHP date format otherwise;
- shows a date and time in the [`timezone`](#timezone) of the configuration when one is set.

A `date` column shows its date alone and a `time` column its time alone, through
`DatePartFormatterInterface`, which the default implementation also provides.
Both keep the value's own timezone, since converting a date at midnight could
move it to the day before. A replacement formatter that does not implement this
interface shows them whole.

Applications with user-specific timezones or advanced localization needs can replace the formatter service.

Example service override direction:

```yaml
services:
    App\Datatable\UserAwareDateTimeFormatter:
        decorates: Zhortein\DatatableBundle\DateTime\DateTimeFormatterInterface
```

Exact override strategy may evolve as the formatter extension point stabilizes.

## Providers

Providers are Symfony services tagged with:

```text
zhortein_datatable.data_provider
```

The tag requires a `name` attribute.

Example:

```php
$services
    ->set(ArrayDataProvider::class)
    ->tag('zhortein_datatable.data_provider', [
        'name' => ArrayDataProvider::PROVIDER_NAME,
    ])
;
```

The provider registry receives these tagged services and resolves providers by name or support check.

## Doctrine provider

Doctrine-specific services are registered conditionally when Doctrine is available.

Current Doctrine services include:

- `DoctrineFieldTypeGuesser`;
- `DoctrineDatatableDefinitionEnricher`;
- `DoctrineOrmDataProvider`.

Doctrine documentation is available in [`doctrine-provider.md`](doctrine-provider.md).

## Theme templates

The default theme is:

```text
bootstrap
```

Templates live under:

```text
templates/bootstrap
```

Host applications can override bundle templates through Symfony bundle
template override mechanisms. Complete optional themes are registered as
services and own their Twig prefix.

Expected override path:

```text
templates/bundles/ZhorteinDatatableBundle/bootstrap/...
```

Custom column templates can also be defined per column:

```php
$definition->addColumn(
    name: 'e.status',
    template: 'admin/datatable/cell/status.html.twig',
);
```
## Bootstrap rendering defaults

Bootstrap table display variants can be configured globally:

```yaml
zhortein_datatable:
    bootstrap:
        table:
            striped: true
            hover: true
            bordered: false
            borderless: false
            small: false
            responsive: true
```

Runtime options override configuration:

```twig
{{ zhortein_datatable('users', {
    tableBordered: true,
    tableSmall: true
}) }}
```

Current defaults preserve the standard rendering:

```text
table table-striped table-hover align-middle mb-0
```

with a responsive wrapper enabled by default.

## Theming

The bundle currently supports one maintained theme:

```yaml
zhortein_datatable:
    default_theme: bootstrap
```

Bootstrap table variants can be configured globally:

```yaml
zhortein_datatable:
    bootstrap:
        table:
            striped: true
            hover: true
            bordered: false
            borderless: false
            small: false
            responsive: true
```

Runtime Twig options can override these defaults.

Other registered theme names may be selected with `default_theme`. More details
are available in [`theming.md`](theming.md) and
[`theme-contract.md`](theme-contract.md).

## Configuration validation

Invalid configuration values are rejected during Symfony container configuration.

Examples of invalid values:

```yaml
zhortein_datatable:
    default_provider: invalid
```

```yaml
zhortein_datatable:
    default_page_size: 0
```

```yaml
zhortein_datatable:
    max_page_size: 0
```

## XLSX export configuration

XLSX export is enabled at rendering level through `exportFormats`.

```twig
{{ zhortein_datatable('users', {
    exportFormats: ['csv', 'xlsx']
}) }}
```

Custom export URLs can be provided per format:

```twig
{{ zhortein_datatable('users', {
    exportUrls: {
        csv: path('custom_users_csv_export'),
        xlsx: path('custom_users_xlsx_export')
    }
}) }}
```

The XLSX writer requires the optional OpenSpout dependency.

## Current limitations

The configuration surface is intentionally small.

Not configurable yet:

- route prefix;
- route names;
- per-provider defaults;
- runtime selection of different themes per datatable;
- date/time styles;
- a timezone per user;
- action defaults;
- export options.
