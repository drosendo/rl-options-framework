# RL Options Framework — Fields Demo

A standalone WordPress plugin that renders **every field type** the framework ships, each followed by a
collapsible, copy-ready PHP snippet.

## Install

The demo lives inside the library. WordPress only scans `wp-content/plugins`, so either:

**Symlink (recommended for development)**

```bash
ln -s "/path/to/rloptionsFramework/demo" "/path/to/wp-content/plugins/rl-options-fields-demo"
wp plugin activate rl-options-fields-demo
```

**Copy**

```bash
cp -R demo /path/to/wp-content/plugins/rl-options-fields-demo
wp plugin activate rl-options-fields-demo
```

Then open **Settings → Fields Demo** (`/wp-admin/admin.php?page=rl-fields-demo`).

The demo also enables the **RL Builder** (`'builder' => true`), so the drag-and-drop designer is
available at **Settings → RL Builder** (`/wp-admin/admin.php?page=rl-fields-demo-builder`). It loads
the demo's own 11 tabs / 102 fields as a starting canvas and exports them as PHP.

## What it shows

| Tab | Fields |
|-----|--------|
| Overview | Intro, quick-start snippet, field-type matrix |
| Text & Numbers | `text`, `textarea`, `password`, `number`, `slider`, `spinner`, `date`, `datetime` |
| Choice | `select`, `multiselect`, `radio`, `checkbox`, `toggle`, `switch`, `button_set` (single + multiple), `image_select`, `icon_select` |
| Media | `image`, `media`, `gallery` |
| Design | `color`, `color_palette`, `color_gradient`, `link_color`, `border`, `box_shadow`, `dimensions`, `spacing`, `typography`, `background` |
| Content | `code`, `editor`, `divider`, `html`, `info`, `raw` |
| Collections | `multi_text`, `sortable`, `sorter` |
| Geo & Dates | `country`, `state`, `city`, `country_state_city` |
| System | `export`, `import`, `reset`, `reset_section` |
| Logic | `switch` + `conditions` + `required_if` |

Values are stored in the `rl_fields_demo` option, so you can hit **Save changes** and reload to confirm
persistence, validation and sanitization.

## Notes

- `image_select` uses [placehold.co](https://placehold.co) placeholder images (swap them for your own).
- `media`/`gallery` fields read from your own media library.
- The demo never reads or writes another plugin's settings.
- Builder drafts are stored in the `rl_fields_demo_builder_draft` option; delete it to reset the canvas.
- Remove it with: `wp plugin deactivate rl-options-fields-demo` and delete the symlink/folder.
