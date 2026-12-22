# Changelog

All notable changes to the RL Options Framework are documented here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) and
the project adheres to [Semantic Versioning](https://semver.org/).

## [2.7.0] - 2026-12-22

Settings pages can now render their tabs as a vertical sidebar card with grouped tabs, and choose where
the Save button lives. Everything is opt-in: the default output stays horizontal with a bottom submit
bar.

### Added

- **Vertical tabs.** `tabs_layout` config key (`'horizontal'` default, `'vertical'`). Vertical pages get
  the `rl-options-page--tabs-vertical` class and a two-column grid (220px tab card + form); the page
  header and notices span both columns.
- **Sticky sidebar.** `tabs_sticky` (`false` default) pins the vertical sidebar under the admin bar
  (`top: 32px`, `max-height: calc(100vh - 60px)`, `overflow-y: auto`).
- **Submit bar modes.** `submit_bar` (`'bottom'` default, `'sticky'`, `'sidebar'`). `'sticky'` pins the
  bar to the viewport bottom until the panel card ends. `'sidebar'` renders the Save button at the foot
  of the vertical tab card (`position: sticky; bottom: 0`, top border, background) and omits
  `.rl-submit-bar`; the button is associated with the form through its `form` attribute and unique
  form id. With horizontal tabs, `'sidebar'` falls back to `'sticky'` when `tabs_sticky` is on and to
  `'bottom'` otherwise.
- **Tab groups.** `add_tab($slug, ['group' => 'gallery'])` stores a sanitized group (default `''`),
  renders `data-rl-group` on grouped tabs and a real
  `<div class="rl-tabs-separator" role="separator" aria-hidden="true"></div>` before the first tab of
  each new non-empty group. Ungrouped tabs keep their priority position and never cause a separator.
- `RL_Options_Framework::tabs_layout()`, `tabs_sticky()` and `submit_bar_mode()` accessors.
- `rl_options_framework_tabs_layout` filter to override the layout for a page.
- Styles for horizontal separators (1px vertical rule at the group start, 8px top/bottom inset) and
  vertical separators (1px horizontal rule, 14px left/right inset, 8px breathing room).

### Changed

- **Accessibility and keyboard navigation.** Tablists expose `aria-orientation="vertical"` in vertical
  mode and `aria-orientation="horizontal"` otherwise. Arrow keys follow that orientation (`ArrowUp` /
  `ArrowDown` vertical, `ArrowLeft` / `ArrowRight` horizontal); `Home` / `End`, clicking, roving
  `tabindex`, `aria-selected`, `aria-controls`, `localStorage` restore and URL history sync are
  unchanged.
- **AJAX save busy state** now also finds the sidebar Save button rendered outside the form.
- Separators are hidden when tab conditions hide every tab in their group, and in the wrapping strip
  below 1200px separators that would land at the start of a row are hidden.
- Vertical layouts constrain WordPress's fixed-width inputs (`max-width: 100%`) so narrower columns and
  the wrapped strip cannot overflow horizontally.

### Tests

- 106 tests (11 new): config defaults, `rl_options_framework_tabs_layout` override and invalid-value
  fallback, `group` round-trip through `add_tab()` / `normalize_tabs()`, horizontal vs vertical rendered
  classes/attributes/separators, submit bar modes and fallbacks, JS keyboard orientation and sidebar
  save-button wiring, and the responsive CSS hooks. Layout verified in a browser at 1440, 1366, 1280,
  1200, 1199, 1150, 1024, 900 and 782px with 15 grouped tabs and several `.rl-sidebar-layout` tabs.

### Migration notes for hosts

- **No host code change is required.** The default config renders the same horizontal nav tabs and
  bottom submit bar as 2.6.0; the only markup addition is `aria-orientation="horizontal"` on the
  tablist.
- **Replacing a CSS-only vertical sidebar shim:** set `tabs_layout => 'vertical'`, `tabs_sticky => true`
  and `submit_bar => 'sidebar'` (or `'sticky'`); pass `group => 'core' | 'gallery' | 'shop' | 'help'`
  to `add_tab()`; delete the shim stylesheet block and its `[data-rl-tab="…"]` selectors.

## [2.6.0] - 2026-11-11

Bundled copies of the library now coexist safely: the newest copy of a major line always loads, and
two plugins can share one site without touching each other's AJAX actions, assets, caches or REST
routes.

### Added

- **Copy loader (`class-rl-options-framework-loader.php`).** Every bundled copy registers itself at
  include time and the winner is chosen once, on `plugins_loaded` (priority `-1000`), as the highest
  version of its family. Load order no longer decides which build runs; a copy that fails to load
  falls back to the next newest instead of taking the site down.
- **Families for major lines.** Copies compete only inside a family (2.x is `rl-options-framework`).
  A future major registers its own family and its own class names, so a major can coexist with the
  previous major instead of replacing it.
- `RL_OPTIONS_FRAMEWORK_DIR` (directory of the winning copy) and the
  `rl_options_framework_copy_loaded` action (winner, losers, family).
- `RL_Options_Framework::option_scope()`, `ajax_action()`, `nonce_action()`, `asset_handle_base()`,
  `rest_namespace()`, `transient_scope()` and `cache_key()` — the per-host identifiers behind the
  isolation below.
- `rl_options_framework_transient_scope` filter for hosts that want several plugins to share the geo
  reference cache.

### Changed

- **The newest copy wins, whatever the load order.** Previously the first copy to be included kept
  its classes and every later copy was skipped.
- **The save endpoint and its nonce are host-scoped.** The old default (`rl_save_options_ajax`) is
  now read as "not configured" and replaced by `rl_of_{option_name}_save`, so two hosts can no longer
  answer the same save request. An explicit `ajax_action` is kept unless another instance in the
  request already claimed it, in which case it is suffixed and a warning is logged.
- **Asset handles derive from `option_name`** — `rl_of_{option_name}-framework`, `-rl-logger`,
  `-builder`, `-builder-script` — and the shared vendor prefix defaults to the same base instead of
  `page_slug`.
- **Geo cache keys are host-scoped** (`rl_of_{option_name}_…`), so two plugins with different
  reference-data filters can no longer poison each other's cache.
- **REST routes are per host** under `rl-options-{option_name}/v1`. The legacy `rl-options/v1`
  namespace is still registered once per request for existing integrations.
- **The legacy shared AJAX endpoints are listened to by every instance**, and only the instance that
  owns the request (nonce plus field) answers it.
- `handle_ajax_field_options()` / `handle_ajax_field_validate()` take an optional
  `$shared_endpoint` flag; existing calls are unchanged.

### Fixed

- Two plugins using the default AJAX action could both handle one save request and write each other's
  options.
- A copy included after the winner had already loaded reported nothing.

### Migration notes for hosts

- **No host code change is required.** Copies from 2.5.x and older do not participate in the loader
  (they declare their classes at include time, as before), so update every bundled copy to 2.6.0 to
  get newest-wins.
- The framework now loads on `plugins_loaded`, priority `-1000`. Hosts that instantiate on
  `plugins_loaded` or later need no change. A host that instantiates *before* `plugins_loaded` still
  works — the loader resolves the winner on first use — but only the copies included so far can
  compete, so keep instantiation on `plugins_loaded` or later when you bundle a copy.
- Custom code that hardcoded the old names must be updated: AJAX action `rl_save_options_ajax` →
  `$framework->ajax_action()` (`rl_of_{option_name}_save`), nonce action `rl_save_options_ajax_nonce`
  → `$framework->nonce_action()`, asset handles `{page_slug}-framework` / `{page_slug}-rl-logger` →
  `$framework->asset_handle_base() . '-framework'` / `-rl-logger`, REST base
  `/wp-json/rl-options/v1/` → `/wp-json/rl-options-{option_name}/v1/` (the old namespace still
  answers).
- The old unscoped geo transients (`rl_of_country_reference_v1`, `rl_of_subdivisions_*`,
  `rl_of_municipalities_*`) are no longer read or written; delete them once if you want the space back.
- `RL_OPTIONS_FRAMEWORK_VERSION` / `RL_OPTIONS_FRAMEWORK_FILE` are defined when the winner loads, not
  when a copy is included. Read them on `plugins_loaded` or later.

### Out of scope

- Host plugin/theme code was not changed. A host only needs changes if it hardcoded one of the names
  listed above.

### Tests

- `tests/test-copies.php`: ten cases covering one-winner-per-family across include orders, a broken
  copy falling back, majors coexisting, stub copies in fake directories resolved through
  `plugins_loaded`, two full library copies in temporary directories, a host touching the framework
  before `plugins_loaded`, a copy included after the winner (including one that declared its classes
  first), and host isolation for actions, handles, transients, REST routes and the shared legacy
  endpoint — 95 tests total.

## [2.5.2] - 2026-11-11

### Fixed

- **Renderers registered before `init()` are no longer dropped.** `register_field_renderer()` returned
  silently when the registry did not exist yet, so a host registering a custom field on
  `plugins_loaded` lost it. The registry is now created on first use and reused when the framework
  boots; `field_registry()` never returns `null`.
- **Geo REST routes required no authentication.** All three `/wp-json/rl-options/v1/*` routes used
  `permission_callback => '__return_true'`. They now require the configured `capability`, with
  `rl_options_framework_rest_reference_permission` for hosts that publish the data elsewhere.
- **Malformed markup in the empty-tabs notice** — a duplicated `</p>` produced invalid HTML.
- **Capability failures on the AJAX save endpoint** returned HTTP 200; they now return 403 like the
  other endpoints, so the JS error path sees a real failure.

### Changed

- **One save pipeline.** `handle_save()` and `handle_ajax_save()` shared ~60 duplicated lines of input
  reading, validation and error collection; both now use `process_submission()`, and the four
  `do_action()` pairs moved into `dispatch_saved_hooks()` / `dispatch_reset_hooks()`. Behaviour is
  unchanged, but the two paths can no longer drift apart.
- **Reset flags are sanitized** before comparison instead of comparing raw `$_POST` values.
- **Import JSON is decoded with a nesting limit** (`json_decode(..., 32)`) so a hostile payload cannot
  exhaust the stack.
- **Media/gallery previews are built with DOM attributes** (`$('<img>', { src: … })`) instead of string
  concatenation, so an attachment URL can never break out of an attribute.
- Removed dead code: 13 unused `$text_domain` locals in field renderers, an orphaned docblock and an
  unused `$use_local_assets` local in the assets service.
- Documentation now states that vendor assets always ship locally (the `use_local_assets_toggle`
  setting is kept for host compatibility and does not switch delivery).

### Tests

- Renderer registered before `init()`, capability-gated REST routes (plus filter opt-out), and an
  end-to-end AJAX save covering sanitization, validation errors and non-destructive rejection — 86 tests.

## [2.5.1] - 2026-11-11

### Fixed

- **A blank optional `number` / `slider` field no longer aborts the save.** `validate()` rejected `''`
  as non-numeric, so an untouched optional number failed the whole settings save (hosts worked around it
  by declaring the field as `text`). Empty values are now left to the `required` / `required_if` rules,
  which already run first.
- **A field that renders its own `<form>` can no longer orphan the Save button.** Field output is scanned
  before it is echoed into the framework form; `<form>` / `</form>` are stripped (the browser drops the
  nested start tag but honours its end tag, closing the outer form) and the offending field is named in a
  `RL_Logger::warn()` entry.
- **Shared vendor handles can no longer collide between plugins.** `sweetalert2` / `popper` / `tippy`
  handles are prefixed per instance (defaults to `page_slug`) instead of being registered globally as
  `rl-sweetalert2` / `rl-popper` / `rl-tippy`.
- **A second bundled copy is reported instead of silently reused.** When `main.php` finds the classes
  already declared, it compares path and version, logs the winner (`WP_DEBUG` only) and fires
  `rl_options_framework_duplicate_copy` — previously the loser loaded nothing and quietly ran the other
  plugin's build.

### Added

- `asset_handle_prefix` config option for the vendor handle prefix.
- `RL_OPTIONS_FRAMEWORK_VERSION` / `RL_OPTIONS_FRAMEWORK_FILE` constants identifying the loaded copy.
- `rl_options_framework_duplicate_copy` action.

## [2.5.0] - 2026-10-26

The RL Builder becomes a live canvas: it renders the real field controls while you build, so what you
drag, rename and condition behaves like the finished settings page.

### Added

- **WYSIWYG canvas** — every field row is rendered server-side by the same renderer the settings page
  uses (`RL_Options_Render_Service::render_single_field()`, new public method) through the new
  `wp_ajax_rl_of_{option_name}_builder_field` endpoint. The endpoint accepts a `fields` batch (max 200)
  so the canvas hydrates in ~3 requests per 100 fields; responses are cached per field-definition hash
  and incremental edits are debounced at 140 ms.
- **Preview page mode** — one toolbar toggle hides the palette, the inspector and all builder chrome,
  expands the canvas to the full width and lays the fields out exactly like the settings page; the
  controls become interactive. Toggling back returns to edit mode.
- **Undo / redo** with a 60-snapshot history (`Ctrl/⌘+Z`, `Ctrl/⌘+Shift+Z`, toolbar buttons) and a
  dirty indicator (**All changes saved** / **Unsaved changes**) compared against the last saved draft.
- **Inline quick add** — each section ends with **+ Add field**, a searchable picker (arrow keys +
  `Enter`); the palette gained a filter box.
- **Row tools** — duplicate (`Ctrl/⌘+D`) and delete per field, keyboard `Delete` for the current
  selection, collapsible tabs/sections, and conditional fields dimmed with an explanatory title when
  their rules do not match the current defaults.
- `raw`/callback fields show a muted *Rendered by PHP* note, because their markup cannot be
  transported over JSON.

### Changed

- **Composite fields now use the block-editor (Gutenberg) visual language**: uppercase sub-labels with
  hairline separators, 40px controls with the admin accent focus ring, the unit rendered inside the
  number box (`0` `px`) and kept in sync with the unit select, a swatch-only colour picker, and an
  opt-in range slider (`'range' => true` on a sub-field) that mirrors the number input. Composites with
  `top`/`right`/`bottom`/`left` (dimensions, spacing) gained a per-row **link sides** toggle. The markup
  moved from `.rl-composite-row`/`.rl-composite-label` to `.rl-gb-*`; stored values and `name`
  attributes are unchanged.
- The builder canvas now enqueues `options-framework.css` (plus `wp-color-picker`), so field previews
  look exactly like the real settings page.
- The canvas preview is `pointer-events: none` in edit mode so it never steals a drag, and fully
  interactive in preview mode.
- Asset version (`RL_Options_Framework::VERSION`) bumped to `2.5.0`, which also busts the browser
  cache for `options-builder.js` / `options-builder.css`.

### Tests

- 5 new builder tests (preview action registration, `render_single_field()` output, preview endpoint
  happy path, batch preview, invalid payload rejection) and 1 composite-markup test — 77 total.

## [2.4.0] - 2026-10-25

Redux-parity field expansion: 24 new renderers (47 total) plus 6 compatibility aliases.

### Added

- **RL Builder** (opt-in via `'builder' => true`): drag-and-drop schema designer at
  `admin.php?page={page_slug}-builder` — palette of all 47 types, canvas with tabs/sections/fields,
  inspector with per-type properties, `conditions` (AND/OR) and `required_if` rule editors, draft
  persistence (`{option_name}_builder_draft`) and PHP export in two formats (`add_tab()`/`add_field()`
  calls or a `{option_name}_framework_tabs` filter array). New service: `RL_Options_Builder`
  (`services/class-rl-options-builder.php`), assets `assets/js/options-builder.js` +
  `assets/css/options-builder.css`, public `sanitize_schema()` whitelist, config keys `builder` and
  `builder_page_slug`.
- Layout & containers: `divider`, `raw` (callback/markup), `info` parity.
- Inputs: `button_set`, `switch`, `slider`, `spinner`, `password`.
- Editors: `code` (WordPress CodeMirror, enqueued only when used) and `editor` (`wp_editor()` with
  TinyMCE sync on save).
- Media: `media` (image/video/audio/file) and `gallery` (ordered attachment IDs).
- Composite styling fields stored as arrays: `border`, `box_shadow`, `dimensions`, `spacing`,
  `link_color`, `background`, `typography`, `color_gradient`.
- Collections: `multi_text`, `sortable`, `sorter`.
- `icon_select` with searchable Dashicons grid (filter: `rl_options_framework_icons`).
- Compatibility aliases: `select_image`, `color_rgba`, `palette_color`, `content`, `ace_editor`,
  `select2`.
- New filter `rl_options_framework_font_families` for the typography field.
- Front-end JS/CSS for every new control (slider sync, spinner buttons, password reveal, media and
  gallery pickers, drag-sorting, live gradient preview, CodeMirror init).

### Fixed

- `number`/`slider`/`spinner` returned floats for integer steps (`step="1"`); integer steps now
  store integers.
- Composite (array-valued) fields were rejected by the scalar array-payload guard; the guard now
  recognises composite renderers and collection types.
- `color_palette` emitted undefined-index warnings when `size`/`shape` were omitted.

### Documentation

- Full type contract (47 types + aliases), per-type property tables, composite value-key reference
  and a Redux core-field/extension parity map.
- Section 24 documents the RL Builder (screen map, export formats, draft key, service API, security).
- Added `demo/` — an activatable showcase plugin rendering every field type with copy-ready code.

## [2.3.0] - 2026-10-24

Drop-in hardening release. No host-side migration is required.

### Added

- `RL_Options_Framework::VERSION`, `::version()` and `::text_domain()` as the single source of truth
  for the version and text domain (field renderers are stateless and resolve the domain statically).
- `RL_Options_Framework::get_country_subdivisions()` and `::get_country_municipalities()` so the
  documented `rl_options_framework_get_country_*()` helper functions no longer hit undefined methods.
- `RL_Options_Framework::is_storable_field()` plus the `rl_options_framework_non_storing_field_types`
  filter; display-only field types (`html`, `info`, `export`, `import`, `reset`, `reset_section`) are
  no longer validated or persisted.
- `RL_Options_Framework::provider_action()` / `::validate_action()` with instance-scoped AJAX
  endpoints, so several frameworks can live on the same site.
- `get_raw_tabs()` / `set_raw_tabs()`: registration no longer re-applies the tabs filter (and
  re-sorts the tree) on every `add_field()` call.
- Dependency-free test suite: `php tests/run.php` (also `composer test`).
- WAI-ARIA tab semantics (`role`, `aria-selected`, `aria-controls`, `aria-labelledby`, roving
  `tabindex`) and arrow/Home/End keyboard navigation.
- `strip`-free assets URL resolution, `context => plugin` support via the host object passed to `init()`.

### Fixed

- **`reset_section` field type was never registered** and rendered as a plain text input; it is now
  bootstrapped like every other renderer.
- Documented `required_if` operators `contains` and `match` were not implemented; all documented
  operators now work (`equals`, `not_equals`, `in`, `not_in`, `empty`, `not_empty`, `truthy`,
  `falsy`, `contains`, `match`) with type-tolerant comparisons.
- Documented field options `class`, `tooltip`, `input_type`, `fallback` and the `visibility_rules`
  alias were ignored; they are now honoured (`input_type` is whitelisted to safe HTML types).
- The `description` key is always present after normalization, so a `desc`/`tooltip` value was
  silently ignored in the info tooltip.
- `color_palette` is now a declared config key (default `[]`) instead of an implicit one.

- **Backward compatibility:** the legacy `show_if` key is accepted again for tabs, sections and
  fields and is normalized into the conditions engine.
- Canonical `['relation' => 'OR', 'rules' => [...]]` groups are normalized correctly (previously the
  `rules` key itself was treated as a nested group, silently changing OR semantics to AND).
- Condition comparisons are type-tolerant: `'3'` matches `3`, `'1'` matches `true`, `''` matches `false`.
- Array payloads (`field[]=x`) are rejected with a validation error instead of raising a `TypeError`
  (HTTP 500) in `text`/`textarea` validation and sanitization.
- `RL_Options_Framework::get_storage_service()` was referenced by the import/reset handlers but never
  defined; the accessors (`get_storage_service()`, `get_field_processor()`, `get_admin_handler()`,
  `plugin_instance()`) now exist.
- Validation-notice errors are no longer double URL-encoded (`%20`/`+` leaking into the UI).
- `select` sanitization never persists a default that is not part of the option list.
- `number` sanitization falls back to the default and clamps to `min`/`max`.
- Provider-backed selects keep a previously saved value that is missing from the refreshed option
  list instead of silently clearing it on the next save.
- Vendor asset handles are namespaced (`rl-sweetalert2`, `rl-tippy`, `rl-popper`) to avoid collisions.
- The assets URL no longer contains a `../` path segment (blocked by some WAFs).
- Removed host-specific strings: the hardcoded `smart-variations-images-premium` text domain and the
  `slider_position` / `gallery_type` debug special-cases.

### Changed

- Saving no longer opens two dialogs: the blocking "Saving..." modal is replaced by a busy state on
  the submit button, and success is reported with a single auto-dismissing toast anchored above the admin bar
  (errors keep their blocking modal so they cannot be missed). Concurrent submits are guarded.
- Framework version bumped to `2.3.0` in `main.php`, `composer.json` and all docblocks; the default
  `version` config value now derives from `RL_Options_Framework::VERSION`.
- `composer test` runs the bundled suite; the unused PHPUnit dev dependency was dropped.

## [2.2.0] - 2026-08-24

- Native export, import, reset and reset-section field types.
- Color palette support in the color field plus the `color_palette` swatch selector.
- Standalone JS logger (`assets/js/rl-logger.js`) auto-enqueued when debug mode is enabled.
- Strict nested conditions schema (`relation` + `rules`) replacing the legacy `show_if` alias.
- GPL-2.0 `LICENSE`, RTL-friendly logical CSS properties, documentation restructure.

## [2.1.x] - 2026-03-25

- Service extraction (render, admin handler, schema, REST, storage, field processor, assets).
- Field preset and bundle registries, typed field aliases (`email`, `phone`, `postal_code`, `url`, `nif`).

## [2.0.0] - 2025-12-15

- Nested fields with automatic indentation, tabbed UI with conditionals, backup/restore.
