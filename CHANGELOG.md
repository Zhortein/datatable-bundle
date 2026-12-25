# Changelog

All notable changes to this project will be documented in this file.

This project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

_No unreleased changes have been collected yet._

## [2.7.2] - 2026-12-25

### Fixed

- Fixed the bundle failing to boot in an application that has Doctrine in `vendor/` without registering DoctrineBundle. The `doctrine` provider is now registered with DoctrineBundle only.

## [2.7.1] - 2026-12-19

### Security

- Fixed CSV exports letting a crafted text leave its cell, where the rest of it could run as a formula (CWE-1236). `export.csv.escape` is now empty by default, as PHP recommends: remove it from your configuration if you set it. Quotes are then always doubled, as RFC 4180 asks.
- CSV exports also neutralize the headers, and the texts starting with a line feed or a full-width `＝`, `＋`, `－` or `＠`.

## [2.7.0] - 2026-12-14

### Added

- Added the `multiple` argument of `DatatableDefinition::addFilter()`, which lets a choice or enum filter keep the rows matching any of several values, chosen in a multiple select or in checkboxes named `filters[name][]`. The active filter count counts each filter once.
- Added read-only named views, such as a view a provider shares with every owner, marked by the `readOnly` argument of `DatatableViewMetadata`. An owner may load one and make it their default, but never rename, update or delete it, and the controls disable the actions the selected view does not allow.
- Added the `savedViewsApplyDefault` render option. Set to false, the datatable opens on the state its page gives it, such as the filters of a link, which a reset then returns to, and still offers the named views.
- Added the `activeAdvancedFilters` target, the number of conditions the Search Builder applies, those of subgroups included, which the Bootstrap toolbar shows as a badge on its button.

### Fixed

- Fixed a name another view holds being reported as a view changed in another request. A provider throws the new `DatatableViewNameConflictException`, which answers `409` with the code `name_conflict`, and the controls say the name is taken. A provider still throwing `DatatableViewConflictException` for a name keeps the former message.
- Fixed the reset of a datatable opened with a URL state returning to the page's own state rather than to the named default view, which the view select now shows again.
- Fixed the reset button showing on a datatable that shows its default view, when the view's state was stored in another form than the controls read back.
- Fixed the empty choice of the view select doing nothing. Named "No view", it brings back the page's own state.

## [2.6.2] - 2026-12-10

### Fixed

- Fixed the date filters of a list that stores its times in UTC and shows them in a local timezone: the new `timezone` option names the timezone a filter reads its days in, and the date and time cells are shown and exported in. Without it, nothing changes.

## [2.6.1] - 2026-12-09

### Fixed

- Fixed the exports of a Doctrine datatable that asks for its entities through `setEntitySources()`: their rows had no source, and a resolver reading it failed. Each exported row now receives its entity, loaded batch by batch.

## [2.6.0] - 2026-12-09

### Added

- Added `DatatableDefinition::addSearch()` and `DoctrineSearchInterface`, a search of the application that widens the global search of a Doctrine datatable on the fields it names, such as a full-text search or a phone number read as it is dialled.

## [2.5.1] - 2026-12-08

### Fixed

- Fixed the endpoints of a datatable answering 500 to an address that names no datatable. The rows, the exports, the child tables, the saved views and the preferences now answer 404, and an asynchronous export answers `datatable_not_found`.

## [2.5.0] - 2026-12-08

### Added

- Added `DatatableDefinition::setPermission()`, the attribute a user must be granted to read the rows of the datatable. The fragment, child and export routes answer 403 to anyone else, and an asynchronous export is refused when submitted and when downloaded.

### Fixed

- Fixed the global search resolving a Doctrine type through the global registry, which DBAL 4.6 deprecates. It now reads the type provider of the connection, so that a type a connection alone declares is searched as its class tells.

## [2.4.0] - 2026-12-03

### Added

- Added `searchFields` to `DatatableDefinition::addComputedColumn()`, the fields the global search reads for the column without selecting them. A field of a joined collection, such as the lines of an order, does not repeat its entity in the list. A field that does not exist, or that the search cannot compare, fails when the definition is built.

### Fixed

- Fixed the global search skipping a field whose type extends a string, text or integer type, such as a custom type trimming a text.
- Fixed the global search failing on PostgreSQL for a GUID field, which has no `LOWER()`. A GUID field now matches a query that is the whole UUID, and no longer a part of it on other platforms.

## [2.3.0] - 2026-12-02

### Added

- Added `DatatableDefinition::addAdvancedFilterFieldsFromFilters()`, which offers the filters declared so far to the Search Builder, a range filter as a date or number field.
- Added the wording of a boolean filter by its `choices`, such as Active and Inactive instead of Yes and No, in the filters and in the Search Builder.
- Added `DatePartFormatterInterface`, which the default date formatter implements, and the `zhortein_datatable_date()` and `zhortein_datatable_time()` Twig functions. A replacement formatter that does not implement the interface shows a date or a time whole.

### Changed

- Doctrine `date` and `time` fields are now guessed as the `date` and `time` column types instead of `datetime`. A theme still receives them as `CellType::Datetime`, for its template and its cell class, so an existing theme needs no change.
- Tested on PHP 8.6 and Symfony 8.2, which the CI matrix now covers.
- Replaced twigcs, which no release installs on PHP 8.6, by Twig-CS-Fixer with the Twig coding standard. `composer twig:check` and `composer twig:fix` replace `composer twigcs`.

### Fixed

- Fixed an aggregate column typed as a date, a datetime or a time, such as the latest of dates, shown as the raw text SQL returns. The Doctrine provider reads it as a `DateTimeImmutable`.
- Fixed the Stimulus controller missing from AssetMapper on Symfony 8.2, where the AssetMapper component ships its own bundle instead of FrameworkBundle configuring it, which made every page rendering the datatable controller fail.
- Fixed a background CSV export reported as written when its file failed to close, which PHP 8.6 reports for a storage that refuses the data only then, such as NFS.
- Fixed CSV exports prefixing an apostrophe to a negative number held as text, such as a Doctrine decimal, and leaving unprefixed a text starting with a tab or a carriage return.
- Fixed Doctrine `date` and `time` columns shown as a date and time, such as a birth date at midnight or a time on January 1st, 1970. They show their date or their time alone, in cells, CSV and XLSX, without a timezone conversion that could move a date to the day before.
- Fixed a date whose timezone is an offset, such as a PostgreSQL `timestamptz` aggregate, failing to render with the Intl extension.
- Fixed an export in a format no writer supports, such as XLSX without `openspout/openspout`, failing with a server error. It answers 404 with a translated message.
- Fixed a choice filter or an advanced filter field failing to render when a choice label is numeric, such as a year, which PHP stores as an integer key.
- Fixed the Search Builder listing numeric choice labels first, and offering a text input instead of its cases for an enum field. `data-choices` now holds `[label, value]` pairs, and the controller still reads the former object a theme may render.
- Fixed a sorted column's button whose accessible name did not hold its visible text (WCAG 2.5.3), which axe-core 4.14 reports. The sort priority badge now sits beside the button, whose name already tells the priority.
- Fixed CSV and XLSX exports writing a value of an untyped column differently, or failing. An enum case is written as its presentation label, or its value when none is resolved, a duration as an ISO 8601 duration or a duration cell, and not a number or an infinity as text, without the warning PHP 8.6 raises for `NAN`.
- Fixed XLSX exports showing dates and durations as raw serial numbers.

### Security

- XLSX exports write every text as a text cell. A text starting with `=`, such as a user's comment, became a formula that the spreadsheet ran (CWE-1236).

## [2.2.1] - 2026-11-04

### Added

- Added the `deniedRowActions` option, which shows a row action its visibility checker denies as a disabled button instead of hiding it, and `deniedRowActionMessage`, the message such an action shows on hover.

### Fixed

- Fixed a row offering no action, all of them denied, which lost its actions cell and no longer lined up with the header.

## [2.2.0] - 2026-11-04

### Added

- Added `DatatableDefinition::setEntitySources()`, through which the Doctrine provider attaches to each row its entity as the row's source, loaded for the whole page in one query with the associations listed; `AuthorizationActionVisibilityChecker` decides a row action on its row's source when there is one, so that a voter reads what the row's columns do not hold, such as the roles of an account.

## [2.1.0] - 2026-11-03

### Added

- Added the `template` and `type` arguments of `DatatableDefinition::addAggregateColumn()`, so that an aggregate column is shown through a cell template, such as a sum of amounts, or typed as what it holds, such as the latest of dates; it stays numeric by default.
- Added the `resetState` action of the Stimulus controller, which brings a datatable back to its default state (search, filters, sorts, page size and columns) and clears its URL state; the Bootstrap toolbar offers it through the `resetStateButton` target, shown only while the datatable differs from its defaults.

## [2.0.2] - 2026-11-02

### Fixed

- Published the release metadata of 2.0.1, its `assets/package.json` version and its changelog section, which the 2.0.1 package on Packagist was built without; the code is the same as 2.0.1.

## [2.0.1] - 2026-11-02

### Added

- Added `DatatableDefinition::setDefaultRenderOptions()` so that a definition declares the render options it starts from, such as `search`, `export` or `pageSize`; the bundle configuration yields to them, and saved preferences and the options passed when rendering replace them. A child datatable, which its route renders without runtime options, declares its options this way.

## [2.0.0] - 2026-10-30

### Added

- Added `DatatableDefinition::setDefaultSorts()` to declare a datatable's default order once, checked against its sortable columns when the datatable is built.
- Added `FieldFilterValue` so that a permanent filter compares two fields of the same row, in the Doctrine and array providers.
- Added the `zhortein_datatable_path()` Twig function and `State\DatatableStateUrlGenerator` to link to a page whose datatable opens in a given filter state, with its default order and signed context.
- Added a real-world legacy migration guide and Doctrine regression coverage for association-based user scopes and signed context-scoped history tables.

### Changed

- Stabilized the theme extension contract introduced in `2.0.0-beta.1`.
- Required Doctrine ORM 3.7 or later: sorts pass `\SortDirection` and custom joins use `ON`, without deprecations.
- Made aggregate columns sortable by default; `sortable: false` keeps one fixed.
- Showed the Search Builder whenever a definition declares advanced filter fields; the `searchBuilder: false` option hides it.
- Passed the initial filters to the Stimulus controller through the shell's `filters-value` attribute, which an overridden shell must render.

### Fixed

- Applied Search Builder conditions through their declared field instead of their public name.
- Ignored a Search Builder condition whose value is blank or does not match its field type, instead of failing the refresh with a database error.
- Made a date-only bound cover its whole day in range filters and the Search Builder, so an end date includes its own day.
- Rebuilt the Search Builder value input when its operator changes, with several choices for `in` and `not in`.
- Kept filters that have no rendered control until the filters are cleared.
- Ended every Doctrine sort on the identifier, so that tied rows no longer repeat or go missing across pages and export batches.
- Listed and counted each entity once through a join following a collection, unless a column of that collection asks for a row per related entity.

See [Migrating from 1.x to 2.0](docs/migration-2.0.md) for the changes an application may need to make.

## [2.0.0-beta.1] - 2026-07-29

### Added

- Added a public theme registry with immutable metadata, explicit capabilities and asset ownership, plus fresh-host validation of a complete external theme package.

### Changed

- Made every shell, partial and typed-cell template resolve through the selected theme, and moved default cell presentation into `BootstrapTheme`.
- Decoupled the vanilla Stimulus controller from Bootstrap-specific imports and generated classes; confirmation now uses native `<dialog>` and dynamic controls use theme-supplied classes.
- Hardened dynamic Search Builder construction by using DOM nodes and `textContent` instead of HTML interpolation.

See [Migrating from 1.x to 2.0](docs/migration-2.0.md) for template override, asset and confirmation-dialog changes. Bootstrap remains the default maintained theme.

## [1.16.2] - 2026-07-29

### Changed

- Updated GitHub Actions to Node.js 24 runtimes and configured ordinary Composer, npm and GitHub Actions Dependabot version updates to target `develop`.

## [1.16.1] - 2026-07-28

### Fixed

- Prevented HTTP payloads from disabling pagination, allowlisted declared filters, sorts and columns before provider execution, bounded search/filter/Search Builder inputs, and neutralized spreadsheet formulas in CSV string cells.

## [1.16.0] - 2026-07-28

### Added

- Added a dependency-free icon renderer abstraction with safe CSS-class output, consistent control and cell rendering, and an optional Symfony UX Icons adapter with deterministic fallback behavior.

## [1.15.0] - 2026-07-28

### Added

- Added optional PSR-6-backed user preference persistence with opaque identity and collision-free table, route, locale, context and schema scopes.
- Added CSRF-protected save/reset controls and events for page size, ordered sorts, column visibility and explicitly preference-safe filters.

## [1.14.0] - 2026-07-28

### Added

- Added a generic HTTP/API data provider foundation with explicit capabilities, page/offset/cursor pagination, replaceable transport and mapping contracts, an optional Symfony HttpClient adapter, normalized remote failures and guarded streaming exports.

## [1.13.0] - 2026-07-28

### Added

- Added storage-agnostic asynchronous export jobs with immutable lifecycle contracts, owner isolation, idempotent submission, expiration, bounded CSV/XLSX artifacts and optional Symfony Messenger dispatch.

## [1.12.0] - 2026-07-28

### Added

- Added additive streaming provider and writer contracts, bounded Doctrine batches, direct CSV output, incremental OpenSpout XLSX generation, cancellation support and configurable export batch sizes.

## [1.11.0] - 2026-07-27

### Added

- Added configurable synchronous export row limits, preflight provider counting and a replaceable authorization context for CSV/XLSX, current/full and child datatable exports.

## [1.10.0] - 2026-07-27

### Added

- Added extensible, translatable enum presentations shared by cells, filters and CSV/XLSX exports, with optional Bootstrap badges, colors and icons.

## [1.9.0] - 2026-07-27

### Added

- Applied Doctrine metadata type enrichment in the normal datatable definition flow, including explicitly declared mapped, chained and custom joins.

## [1.8.1] - 2026-07-27

### Fixed

- Fixed default fragments, export and saved-view URLs when bundle routes use localized or custom import prefixes.

## [1.8.0] - 2026-07-27

### Added

- Added backward-compatible multi-column sorting across Array and Doctrine providers, URL state, saved views, exports and accessible Stimulus controls.

## [1.7.0] - 2026-07-27

### Added

- Added an explicit child datatable declaration and typed parent-row context mapping contract as the foundation for hierarchical tables.
- Added a signed lazy-loading endpoint and accessible Bootstrap row markup for hierarchical datatables.
- Added Array and Doctrine child scoping, recursive Symfony/Chromium coverage, and complete hierarchical datatable documentation.
- Added lazy Stimulus loading, retry and accessible focus management for hierarchical child datatables.
- Added signed child datatable instances, typed context resolution, recursion safeguards and an authorization extension point.

### Fixed

- Fixed Bootstrap confirmation modals in ESM applications by importing the modal component explicitly instead of relying on a global `window.bootstrap` object.

## [1.6.1] - 2026-07-27

### Fixed

- Applied each definition translation domain and current Symfony locale to CSV and XLSX column headers.
- Fixed named views with no regular or advanced filters by emitting stable JSON objects for empty map fields while accepting legacy empty arrays.

### Security

- Updated transitive frontend tooling dependencies with the current PostCSS source-map hardening and ws memory-exhaustion protections.

## [1.6.0] - 2026-07-27

### Added

- Added a stable server-side cell context, provider-aligned source values and reusable computed-column resolvers shared by Twig, CSV and XLSX exports.

## [1.5.0] - 2026-07-27

### Added

- Added opt-in named datatable views with canonical state reuse, collision-free scopes, replaceable ownership/authorization/storage contracts, optimistic concurrency, CSRF-protected JSON routes and Bootstrap/Stimulus controls.

## [1.4.0] - 2026-07-27

### Added

- Added versioned, per-instance URL state with browser history and Turbo restoration for search, filters, advanced expressions, sorting, pagination, page size and column visibility.

## [1.3.0] - 2026-07-27

### Added

- Added signed, per-instance propagation of explicitly browser-safe datatable context across fragments, exports and opt-in Ajax actions.

## [1.2.0] - 2026-07-26

### Added

- Added opt-in Ajax execution for row, global and bulk actions with a versioned response helper, CSRF-aware progressive fallback, confirmations, duplicate prevention, accessible feedback, lifecycle events and refresh-table, refresh-row, remove-row, no-op or redirect success strategies.

## [1.1.0] - 2026-07-26

### Added

- Added explicit row, literal and allowlisted context sources for action route parameters, including optional/default semantics, nested row paths, backed-enum and `Stringable` normalization, localized-route support and backward-compatible 1.x string declarations.

### Fixed

- Validated the documented minimal and complete bundle configuration in fresh Symfony 8 hosts against both `v1.0.0` and the current development version, including effective configuration, container parameters, rendered HTML and CSV output.

## [1.0.1] - 2026-07-26

### Fixed

- Applied each definition translation domain consistently to declarative column, filter, choice, Search Builder, action, confirmation, column visibility and derived accessibility labels on initial and Ajax rendering.

## [1.0.0] - 2026-07-23

### Added

- Added per-column `negate` support for rendering inverse boolean values.
- Added a nullable per-column `exportable` policy to include hidden columns or exclude visible columns from CSV and XLSX exports explicitly.
- Added a CI smoke test that installs the bundle in a fresh Symfony application and validates the current AssetMapper and StimulusBundle integration.
- Documented the supported PHP, Twig, routing, configuration and frontend compatibility surface for the 1.x series.

### Changed

- Added a dedicated action `permission` option and kept legacy permission attributes as non-rendered compatibility metadata.
- Reworked installation, quick-start, provider and route documentation into a verified end-to-end Symfony setup.
- Hardened release validation so tags must belong to `main`, match package metadata, consume changelog fragments and pass the complete QA matrix.

### Removed

- Removed the unused `DatatableExportResult` prototype; export writers return Symfony responses directly.

### Fixed

- Fixed provider selection so `#[AsDatatable(provider: ...)]` and `default_provider` are applied by the provider registry.
- Replaced ambiguous route-debug commands in the installation and quick-start guides with exact route lookups.
- Hid empty toolbar slots without removing their stable DOM targets.
- Centered boolean column headers and vertically aligned boolean cells and switches.
- Vertically centered Bootstrap dropdown carets.
- Loaded the bundled Stimulus controller lazily by default.

## [0.3.0-beta.1] - 2026-06-06

### Added
- Added Advanced filter expressions
- Added Icon system and visual consistency
- Added Bulk actions and row selection

### Documentation
- Added new features documentation
- Fixed few mistakes

## [0.2.0-alpha.1] - 2026-05-16

### Added

- Added action icon rendering improvements and icon positioning.
- Added row action display modes: inline, dropdown and list.
- Added boolean cell display modes: badge, icon, switch and text.
- Added configurable control layout and additional CSS class options.
- Added column header filter dropdown support.
- Added frontend tests with Vitest and jsdom.
- Added advanced Doctrine provider capabilities, including chained joins, safe custom joins, aggregate columns and count strategy review.
- Added optional XLSX export support based on OpenSpout.
- Added conditional XLSX export controls.
- Added Bootstrap modal action confirmation with native confirmation fallback.
- Added documentation overhaul and updated feature documentation.

### Changed

- Improved export URL generation to support per-format export links.
- Improved export filename generation to use the selected export format extension.
- Improved split control layout rendering.
- Improved row action dropdown overflow handling.
- Improved row action list rendering for non-GET actions.
- Improved sortable header state rendering after Ajax refresh.
- Improved documentation structure and navigation.

### Fixed

- Fixed XLSX export filename/format propagation.
- Fixed duplicated controls in split layout.
- Fixed row action dropdown overflow in short tables.
- Fixed non-GET action width in list display mode.
- Fixed sortable header indicator state after sorting.
- Fixed header filter dropdown rendering and behavior.
- Fixed documentation gaps found during smoke testing.

### Documentation

- Reworked README and documentation navigation.
- Reworked installation and quick-start documentation.
- Consolidated provider documentation.
- Consolidated feature documentation.
- Split architecture documentation into focused pages.
- Added XLSX usage and performance documentation.
- Added Doctrine provider performance guidance.
- Added frontend test strategy documentation.

### Known limitations

- The package remains alpha-quality.
- Public APIs may still change before stable 1.0.
- Async exports are not implemented.
- Streaming export provider contracts are not implemented.
- Bulk actions are not implemented yet.
- Hierarchical tables are not implemented yet.
- Advanced Doctrine collection-valued association support remains out of scope.


## [0.1.0-alpha.1] - 2026-05-11

### Added

#### Bundle foundation

- Symfony 8+ bundle skeleton.
- Composer package metadata for `zhortein/datatable-bundle`.
- `ZhorteinDatatableBundle`.
- Bundle configuration under the `zhortein_datatable` root key.
- GitHub Actions CI.
- PHPUnit, PHPStan max level, PHP-CS-Fixer and twigcs quality tooling.
- Local Docker/Makefile tooling for quality checks.
- GitHub labels and issue creation helper scripts.
- `AGENTS.md`.
- Sanitized legacy functional reference.

#### Datatable declaration API

- `#[AsDatatable]` PHP attribute.
- `DatatableInterface`.
- Datatable service discovery through Symfony autoconfiguration and service tags.
- `DatatableRegistry`.
- `DatatableDefinitionFactory`.
- `DatatableDefinition`.
- `ColumnDefinition`.
- `ActionDefinition`.
- Permanent filter definitions.
- User-facing filter definitions.
- Explicit Doctrine join definitions.
- Datatable options support.

#### Request and result model

- `DatatableRequest`.
- `DatatableRequestFactory`.
- `DatatableResult`.
- Pagination, search, sorting, filters, column visibility and runtime option state handling.
- Support for disabling pagination for full exports.

#### Providers

- `DataProviderInterface`.
- `DataProviderRegistry`.
- `ArrayDataProvider` for tests, demos and small in-memory datasets.
- User-facing filters, global search, sorting and pagination in `ArrayDataProvider`.

#### Doctrine ORM provider

- Doctrine ORM functional test foundation with SQLite.
- Doctrine test fixtures.
- `DoctrineFieldTypeGuesser`.
- `DoctrineFieldType`.
- `DoctrineDatatableDefinitionEnricher`.
- `DoctrineOrmDataProvider`.
- Doctrine provider service registration.
- Doctrine pagination.
- Doctrine permanent filters.
- Doctrine global search.
- Doctrine single-column sorting.
- Explicit Doctrine joins.
- Joined entity column support.
- Sorting on joined Doctrine fields.
- Search on joined Doctrine fields.
- Permanent filters on joined Doctrine fields.
- User-facing filters on Doctrine fields and joined Doctrine fields.

#### Rendering

- `DatatableRenderer`.
- Twig-first rendering strategy.
- Bootstrap-first template set.
- `zhortein_datatable()` Twig function.
- Datatable shell rendering.
- Table header rendering.
- Row and cell rendering.
- Empty state rendering.
- Pagination rendering.
- Typed cell templates.
- `CellType` enum.
- Custom column template rendering.
- Default column alignment by cell type.
- Bootstrap table display variants.
- Configurable Bootstrap rendering defaults.
- Template context documentation.

#### Ajax and frontend

- Ajax fragments endpoint.
- Vanilla Stimulus controller.
- Automatic initial datatable loading on Stimulus connect.
- Search, filter, page size, pagination, sorting and column visibility refresh.
- Table header refresh when column visibility changes.
- Loading and error state handling.
- Bootstrap-compatible `d-none` / `d-flex` state toggling.
- Symfony UX / AssetMapper-compatible Stimulus controller package exposure.
- Documentation for Stimulus and AssetMapper integration.

#### Actions and security

- Row action rendering.
- Global action rendering.
- `RowActionRouteParameterResolver`.
- CSRF-aware rendering for non-GET actions.
- Action confirmation metadata.
- Vanilla Stimulus confirmation behavior.
- `ActionVisibilityCheckerInterface`.
- `ActionVisibilityContext`.
- Default `AllowAllActionVisibilityChecker`.
- Row and global action visibility filtering.
- Optional Symfony authorization visibility adapter.
- Turbo prefetch prevention on datatable action links.

#### Filters

- `FilterType` enum.
- User-facing filter declarations.
- Filter request normalization.
- Filter toolbar rendering.
- Stimulus refresh on filter changes.
- Active filter summary.
- Clear filters action.
- Doctrine provider support for declared user filters.
- User filters on explicitly joined Doctrine fields.

#### Column visibility and preferences

- Runtime column visibility options.
- Column visibility toolbar controls.
- Column visibility request normalization.
- `DatatablePreference`.
- `DatatablePreferenceProviderInterface`.
- `NullDatatablePreferenceProvider`.
- Preferences applied to rendering defaults.

#### Exports

- `ExportFormat` enum.
- `ExportMode` enum.
- `DatatableExportRequest`.
- `DatatableExportResult`.
- `ExportWriterInterface`.
- `ExportWriterRegistry`.
- `CsvExportWriter`.
- CSV export endpoint.
- Current-view and full-dataset export modes.
- CSV export toolbar controls.
- Current datatable state propagation to CSV export links.
- Runtime column visibility support in CSV exports.
- Configurable CSV delimiter, enclosure, escape and UTF-8 BOM support.

#### Internationalization

- Built-in translation catalog.
- English translations.
- French translations.
- Translated labels for search, page size, filters, columns, exports, loading state, empty state, actions, sorting, pagination, boolean cells and result summaries.
- `DateTimeFormatterInterface`.
- Default datetime formatter.
- Locale-aware datetime formatting strategy.

#### Documentation

- Installation documentation.
- Configuration documentation.
- Basic usage documentation.
- Architecture documentation.
- Feature roadmap.
- Public API decisions.
- Doctrine provider documentation.
- Filters documentation.
- Actions and typed cell rendering documentation.
- Action security documentation.
- Exports documentation.
- Preferences documentation.
- Table controls documentation.
- Template override documentation.
- Template context reference.
- Cell template reference.
- Theming documentation.
- Icon strategy documentation.
- CI matrix and dependency strategy documentation.
- Changelog strategy documentation.
- Release workflow documentation.
- Packagist readiness checklist.
- Documentation review checklist.
- First pre-release checklist.
- Fresh Symfony smoke test plan.
- Smoke test report template.
- Smoke test findings report.
- Minimal array datatable example.
- Doctrine datatable example.

#### Release tooling

- Changelog fragment strategy.
- Changelog build script.
- GitHub release workflow.
- Release notes extraction script.
- First pre-release checklist.
- Packagist readiness documentation.

### Changed

- Reorganized architecture documentation by responsibility layers.
- Reorganized basic usage documentation as a progressive learning path.
- Reorganized documentation index by topic.
- Updated roadmap to reflect completed milestones.
- Changed result summary generation from hardcoded English strings to translated summary rendering.
- Changed transient loading/error UI state handling to use Bootstrap-compatible classes instead of relying on the `hidden` attribute with `d-flex`.
- Changed CSV export behavior so `full` means full filtered dataset without pagination, rather than unfiltered raw dataset.
- Changed datatable Stimulus controller integration from manual copying to UX-compatible package exposure.
- Changed column visibility controls so definition-hidden columns are no longer offered as toggleable UI controls.
- Changed export links to include the current datatable state.

### Fixed

- Fixed missing initial datatable data loading by adding Stimulus auto-load on connect.
- Fixed visible empty error alert and spinner in smoke application.
- Fixed user-facing filters not applying in `ArrayDataProvider`.
- Fixed table header not refreshing when column visibility changed.
- Fixed definition-hidden columns appearing in column visibility controls.
- Fixed CSV export links ignoring current frontend state.
- Fixed CSV exports not respecting runtime column visibility.
- Fixed CSV delimiter not being configurable.
- Fixed result summary wording and translation.
- Fixed Turbo prefetch triggering datatable action links on hover.
- Fixed several PHPStan issues around Symfony Config generics, PHPUnit mocks, enum single-case assertions and typed arrays.
- Fixed Doctrine functional test setup for SQLite and Symfony 8 dependency constraints.
- Fixed AssetMapper exposure for the bundle Stimulus controller.
- Fixed smoke-test documentation after real fresh Symfony integration.

### Security

- Added CSRF-aware form rendering for non-GET actions.
- Added optional Symfony authorization adapter for action visibility.
- Added action visibility extension point.
- Added safe default behavior for hidden actions: URLs are not generated for hidden actions.
- Added Turbo prefetch prevention for datatable action links.
- Documented that server-side routes must still enforce authorization even when actions are hidden in the UI.

### Known limitations

- The package is still an alpha-quality development preview.
- The public API may still change before a stable 1.0 release.
- Bootstrap is the only maintained theme.
- No Symfony Flex recipe exists yet.
- Host applications must still import routes manually.
- Host applications must enable the Stimulus controller through `assets/controllers.json`.
- Host applications must provide Bootstrap CSS and JavaScript.
- Doctrine provider supports explicit joins but not automatic deep association traversal.
- Collection-valued associations are not supported yet.
- ManyToMany and OneToMany aggregation are not supported yet.
- CSV is the only implemented export format.
- XLSX export is not implemented yet.
- Asynchronous exports are not implemented yet.
- Built-in preference persistence is not implemented.
- Frontend automated tests are not implemented yet.
- No built-in voters or action controllers are provided.
