<?php
/**
 * Plugin Name:       RL Options Fields Demo
 * Plugin URI:        https://rosendolabs.com
 * Description:       Live showcase of every RL Options Framework field type, with copy-ready sample code next to each field.
 * Version:           1.0.0
 * Requires at least: 5.0
 * Requires PHP:      7.4
 * Author:            RosendoLabs
 * License:           GPL-2.0-or-later
 * Text Domain:       rl-options-demo
 *
 * Drop this folder into wp-content/plugins (or symlink it) and activate.
 * It is a demo only: it never touches other plugins' settings.
 *
 * @package RL_Options_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

define( 'RLDEMO_VERSION', '1.0.0' );

/**
 * Locate the framework entry point (works from the library or a copied folder).
 */
function rldemo_framework_path(): string {
	$candidates = [
		dirname( __DIR__ ) . '/main.php',            // library/demo/..
		dirname( __DIR__, 3 ) . '/rloptionsFramework/main.php',
		WP_PLUGIN_DIR . '/smart-variations-images/includes/library/rloptionsFramework/main.php',
	];

	foreach ( $candidates as $candidate ) {
		if ( file_exists( $candidate ) ) {
			return $candidate;
		}
	}

	return '';
}

add_action( 'init', 'rldemo_boot' );

/**
 * Boot the framework and register the demo page.
 */
function rldemo_boot(): void {
	$path = rldemo_framework_path();

	if ( '' === $path ) {
		add_action(
			'admin_notices',
			static function () {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'RL Options Fields Demo: the RL Options Framework could not be located.', 'rl-options-demo' ) . '</p></div>';
			}
		);
		return;
	}

	require_once $path;

	if ( ! class_exists( 'RL_Options_Framework' ) ) {
		return;
	}

	$framework = new RL_Options_Framework(
		[
			'option_name'       => 'rl_fields_demo',
			'form_field_prefix' => 'rldemo',
			'page_slug'         => 'rl-fields-demo',
			'menu_title'        => __( 'Fields Demo', 'rl-options-demo' ),
			'page_title'        => __( 'RL Options — Field Showcase', 'rl-options-demo' ),
			'capability'        => 'manage_options',
			'parent_menu'       => 'options-general.php',
			'text_domain'       => 'rl-options-demo',
			'ajax_action'       => 'rl_fields_demo_save',
			'version'           => RLDEMO_VERSION,
			'debug_level'       => 'error',
			'color_palette'     => [ '#2271b1', '#135e96', '#d63638', '#00a32a', '#dba617', '#8c8f94' ],
			'builder'           => true,
			'builder_page_slug' => 'rl-fields-demo-builder',
		]
	);

	$framework->init();
	rldemo_register_fields( $framework );

}

/**
 * Add a field plus a collapsible sample-code block under it.
 *
 * @param RL_Options_Framework $framework Framework instance.
 * @param string               $tab       Tab slug.
 * @param string               $section   Section slug.
 * @param array                $field     Field definition.
 * @param string               $why       Short explanation shown above the code.
 */
function rldemo_add( RL_Options_Framework $framework, string $tab, string $section, array $field, string $why = '' ): void {
	$framework->add_field( $tab, $section, $field );

	$snippet = rldemo_snippet( $field, $tab, $section );
	$why     = '' !== $why ? $why : (string) ( $field['description'] ?? $field['desc'] ?? '' );

	$framework->add_field(
		$tab,
		$section,
		[
			'id'       => $field['id'] . '__code',
			'type'     => 'raw',
			'callback' => static function () use ( $snippet, $why ) {
				printf(
					'<details class="rldemo-snippet"><summary>%1$s</summary>%2$s<pre><code>%3$s</code></pre></details>',
					esc_html__( 'Sample code', 'rl-options-demo' ),
					'' !== $why ? '<p class="rldemo-why">' . esc_html( $why ) . '</p>' : '',
					esc_html( $snippet )
				);
			},
		]
	);
}

/**
 * Build a copy-ready PHP snippet for a field definition.
 */
function rldemo_snippet( array $field, string $tab = 'demo_tab', string $section = 'demo_section' ): string {
	unset( $field['__tab_id'], $field['__section_id'] );

	$lines = [];
	foreach ( $field as $key => $value ) {
		if ( is_callable( $value ) ) {
			$lines[] = "\t'" . $key . "' => static function () { /* … */ },";
			continue;
		}

		$export = var_export( $value, true );
		$export = str_replace( "\n", "\n\t", (string) $export );
		$lines[] = "\t'" . $key . "' => " . $export . ',';
	}

	return "\$framework->add_field(\n\t'" . $tab . "',\n\t'" . $section . "',\n\t[\n" . implode( "\n", $lines ) . "\n\t]\n);";
}

/**
 * Build an inline `<pre>` block for prose snippets.
 */
function rldemo_code_block( string $code ): string {
	return '<pre class="rldemo-code"><code>' . esc_html( $code ) . '</code></pre>';
}

/**
 * Register every demonstrated field.
 */
function rldemo_register_fields( RL_Options_Framework $framework ): void {
	$options = [
		'grid'    => __( 'Grid', 'rl-options-demo' ),
		'list'    => __( 'List', 'rl-options-demo' ),
		'masonry' => __( 'Masonry', 'rl-options-demo' ),
	];
	$colors = [
		'#2271b1' => __( 'WordPress Blue', 'rl-options-demo' ),
		'#00a32a' => __( 'Green', 'rl-options-demo' ),
		'#d63638' => __( 'Red', 'rl-options-demo' ),
	];

	/* ---------------------------------------------------------------- overview */
	$framework->add_tab( 'overview', [ 'label' => __( 'Overview', 'rl-options-demo' ), 'priority' => 5 ] );
	$framework->add_section( 'overview', 'intro', [ 'title' => __( 'Getting started', 'rl-options-demo' ) ] );

	$framework->add_field(
		'overview',
		'intro',
		[
			'id'       => 'overview_intro',
			'type'     => 'raw',
			'callback' => static function () {
				echo '<p>' . esc_html__( 'Every field below is live: change values and hit "Save changes"; the values persist like any options page. Each field is followed by a collapsible sample-code block you can copy into your own plugin.', 'rl-options-demo' ) . '</p>';
				echo rldemo_code_block(
					"\$framework = new RL_Options_Framework( [\n" .
					"\t'option_name'       => 'my_plugin_settings',\n" .
					"\t'form_field_prefix' => 'my_plugin',\n" .
					"\t'page_slug'         => 'my-plugin-settings',\n" .
					"\t'menu_title'        => 'My Plugin',\n" .
					"\t'page_title'        => 'My Plugin Settings',\n" .
					"\t'text_domain'       => 'my-plugin',\n" .
					"] );\n" .
					"\$framework->init();\n\n" .
					"\$framework->add_tab( 'general', [ 'label' => 'General' ] );\n" .
					"\$framework->add_section( 'general', 'main', [ 'title' => 'Main' ] );\n" .
					"\$framework->add_field( 'general', 'main', [ 'id' => 'headline', 'type' => 'text', 'label' => 'Headline' ] );"
				);
			},
		]
	);

	$framework->add_field(
		'overview',
		'intro',
		[
			'id'       => 'overview_types',
			'type'     => 'raw',
			'callback' => static function () {
				$types = [
					'Text'        => 'text, textarea, password, number, slider, spinner',
					'Choice'      => 'select, multiselect, radio, checkbox, toggle, switch, button_set',
					'Media'       => 'image, image_select, media, gallery',
					'Design'      => 'color, color_palette, color_gradient, link_color, border, box_shadow, dimensions, spacing, typography, background',
					'Collections' => 'multi_text, sortable, sorter',
					'Editors'     => 'code, editor',
					'Geo & date'  => 'country, state, city, country_state_city, date, datetime',
					'System'      => 'html, raw, info, divider, icon_select, export, import, reset, reset_section',
					'Aliases'     => 'select_image, color_rgba, palette_color, content, ace_editor, select2',
				];

				echo '<table class="widefat striped rldemo-table"><thead><tr><th>' . esc_html__( 'Group', 'rl-options-demo' ) . '</th><th>' . esc_html__( 'Field types', 'rl-options-demo' ) . '</th></tr></thead><tbody>';
				foreach ( $types as $group => $list ) {
					echo '<tr><td><strong>' . esc_html( $group ) . '</strong></td><td><code>' . esc_html( $list ) . '</code></td></tr>';
				}
				echo '</tbody></table>';
			},
		]
	);

	/* ------------------------------------------------------------------- basic */
	$framework->add_tab( 'basic', [ 'label' => __( 'Text & Numbers', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_text', 'type' => 'text', 'label' => __( 'Text', 'rl-options-demo' ), 'description' => __( 'Standard single-line input. Supports placeholder, pattern, maxlength and input_type.', 'rl-options-demo' ), 'placeholder' => __( 'Type something…', 'rl-options-demo' ), 'default' => 'Hello world' ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_textarea', 'type' => 'textarea', 'label' => __( 'Textarea', 'rl-options-demo' ), 'description' => __( 'Multi-line text, sanitized with wp_kses_post().', 'rl-options-demo' ), 'default' => 'A longer piece of text.' ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_password', 'type' => 'password', 'label' => __( 'Password', 'rl-options-demo' ), 'description' => __( 'Masked input with a reveal toggle and optional minlength.', 'rl-options-demo' ), 'minlength' => 4 ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_number', 'type' => 'number', 'label' => __( 'Number', 'rl-options-demo' ), 'description' => __( 'Clamped to min/max; empty input falls back to the default.', 'rl-options-demo' ), 'min' => 1, 'max' => 24, 'default' => 6 ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_slider', 'type' => 'slider', 'label' => __( 'Slider', 'rl-options-demo' ), 'description' => __( 'Range control synced with a numeric input. Great for columns, opacity, radius.', 'rl-options-demo' ), 'min' => 0, 'max' => 100, 'step' => 5, 'default' => 40, 'unit' => '%' ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_spinner', 'type' => 'spinner', 'label' => __( 'Spinner', 'rl-options-demo' ), 'description' => __( 'Number input with -/+ buttons.', 'rl-options-demo' ), 'min' => 1, 'max' => 60, 'step' => 1, 'default' => 12, 'unit' => 'px' ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_date', 'type' => 'date', 'label' => __( 'Date', 'rl-options-demo' ), 'description' => __( 'jQuery UI datepicker; stored as Y-m-d.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'basic', 'fields', [ 'id' => 'demo_datetime', 'type' => 'datetime', 'label' => __( 'Date & time', 'rl-options-demo' ), 'description' => __( 'Datepicker plus time input; stored as Y-m-d H:i.', 'rl-options-demo' ) ] );

	/* ------------------------------------------------------------------ choice */
	$framework->add_tab( 'choice', [ 'label' => __( 'Choice', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_select', 'type' => 'select', 'label' => __( 'Select', 'rl-options-demo' ), 'description' => __( 'Values are checked against the option list on save.', 'rl-options-demo' ), 'options' => $options, 'default' => 'grid' ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_multiselect', 'type' => 'multiselect', 'label' => __( 'Multiselect', 'rl-options-demo' ), 'description' => __( 'Stores an array; unknown values are dropped.', 'rl-options-demo' ), 'options' => $options, 'default' => [ 'grid', 'list' ] ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_radio', 'type' => 'radio', 'label' => __( 'Radio', 'rl-options-demo' ), 'description' => __( 'Classic radio group.', 'rl-options-demo' ), 'options' => $options, 'default' => 'list' ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_checkbox', 'type' => 'checkbox', 'label' => __( 'Checkbox', 'rl-options-demo' ), 'text' => __( 'Enable the thing', 'rl-options-demo' ), 'default' => true ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_toggle', 'type' => 'toggle', 'label' => __( 'Toggle', 'rl-options-demo' ), 'text' => __( 'On/off switch', 'rl-options-demo' ), 'default' => true ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_switch', 'type' => 'switch', 'label' => __( 'Switch', 'rl-options-demo' ), 'text' => __( 'Redux-style switch with inline label', 'rl-options-demo' ), 'default' => false ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_button_set', 'type' => 'button_set', 'label' => __( 'Button set', 'rl-options-demo' ), 'description' => __( 'Segmented control. Add multiple => true for multi-select.', 'rl-options-demo' ), 'options' => $options, 'default' => 'grid' ] );
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_button_set_multi', 'type' => 'button_set', 'label' => __( 'Button set (multiple)', 'rl-options-demo' ), 'options' => $options, 'multiple' => true, 'default' => [ 'grid', 'masonry' ] ] );
	rldemo_add(
		$framework,
		'choice',
		'fields',
		[
			'id'      => 'demo_image_select',
			'type'    => 'image_select',
			'label'   => __( 'Image select', 'rl-options-demo' ),
			'description' => __( 'Visual option picker; each option needs src + label.', 'rl-options-demo' ),
			'options' => [
				'one' => [ 'src' => 'https://placehold.co/120x80/eef4fb/2271b1?text=One+column', 'label' => __( 'One column', 'rl-options-demo' ) ],
				'two' => [ 'src' => 'https://placehold.co/120x80/f0f6fc/135e96?text=Two+columns', 'label' => __( 'Two columns', 'rl-options-demo' ) ],
			],
			'default' => 'two',
		]
	);
	rldemo_add( $framework, 'choice', 'fields', [ 'id' => 'demo_icon_select', 'type' => 'icon_select', 'label' => __( 'Icon select', 'rl-options-demo' ), 'description' => __( 'Searchable Dashicons picker; stores the dashicons-* class.', 'rl-options-demo' ), 'default' => 'dashicons-star-filled' ] );

	/* ------------------------------------------------------------------- media */
	$framework->add_tab( 'media', [ 'label' => __( 'Media', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'media', 'fields', [ 'id' => 'demo_image', 'type' => 'image', 'label' => __( 'Image', 'rl-options-demo' ), 'description' => __( 'Single image from the media library (stores the URL).', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'media', 'fields', [ 'id' => 'demo_media', 'type' => 'media', 'label' => __( 'Media', 'rl-options-demo' ), 'description' => __( 'Any media type: image, video, audio or file.', 'rl-options-demo' ), 'media_type' => 'video' ] );
	rldemo_add( $framework, 'media', 'fields', [ 'id' => 'demo_gallery', 'type' => 'gallery', 'label' => __( 'Gallery', 'rl-options-demo' ), 'description' => __( 'Ordered list of attachment IDs with thumbnails and removal.', 'rl-options-demo' ) ] );

	/* ------------------------------------------------------------------ design */
	$framework->add_tab( 'design', [ 'label' => __( 'Design', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_color', 'type' => 'color', 'label' => __( 'Color', 'rl-options-demo' ), 'description' => __( 'WP Color Picker; accepts hex, rgb() and rgba().', 'rl-options-demo' ), 'default' => '#2271b1' ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_color_palette', 'type' => 'color_palette', 'label' => __( 'Color palette', 'rl-options-demo' ), 'description' => __( 'Swatch selector with labels; size/shape are configurable.', 'rl-options-demo' ), 'options' => $colors, 'default' => '#00a32a' ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_gradient', 'type' => 'color_gradient', 'label' => __( 'Color gradient', 'rl-options-demo' ), 'description' => __( 'Composite array with a live CSS preview.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_link_color', 'type' => 'link_color', 'label' => __( 'Link colors', 'rl-options-demo' ), 'description' => __( 'link / hover / active / visited - stored as an array.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_border', 'type' => 'border', 'label' => __( 'Border', 'rl-options-demo' ), 'description' => __( 'width + unit + style + color.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_box_shadow', 'type' => 'box_shadow', 'label' => __( 'Box shadow', 'rl-options-demo' ), 'description' => __( 'x, y, blur, spread, color and inset.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_dimensions', 'type' => 'dimensions', 'label' => __( 'Dimensions', 'rl-options-demo' ), 'description' => __( 'Top / right / bottom / left + unit.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_spacing', 'type' => 'spacing', 'label' => __( 'Spacing', 'rl-options-demo' ), 'description' => __( 'Same payload as dimensions, separate slug.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_typography', 'type' => 'typography', 'label' => __( 'Typography', 'rl-options-demo' ), 'description' => __( 'Family, weight, size, line-height, letter-spacing, transform, style, color.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'design', 'fields', [ 'id' => 'demo_background', 'type' => 'background', 'label' => __( 'Background', 'rl-options-demo' ), 'description' => __( 'Color + image + repeat + position + size + attachment.', 'rl-options-demo' ) ] );

	/* ----------------------------------------------------------- content/editor */
	$framework->add_tab( 'content', [ 'label' => __( 'Content', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'content', 'fields', [ 'id' => 'demo_code', 'type' => 'code', 'label' => __( 'Code', 'rl-options-demo' ), 'description' => __( 'CodeMirror editor (WordPress core); value stored verbatim.', 'rl-options-demo' ), 'language' => 'text/css', 'rows' => 10, 'default' => ".demo-card {\n\tborder-radius: 8px;\n}" ] );
	rldemo_add( $framework, 'content', 'fields', [ 'id' => 'demo_editor', 'type' => 'editor', 'label' => __( 'Rich text', 'rl-options-demo' ), 'description' => __( 'TinyMCE via wp_editor(); content is synced to the textarea on save.', 'rl-options-demo' ), 'rows' => 8 ] );

	$framework->add_field( 'content', 'fields', [ 'id' => 'demo_divider', 'type' => 'divider', 'heading' => __( 'Static content fields', 'rl-options-demo' ), 'description' => __( 'divider, html, info and raw are display-only and never saved.', 'rl-options-demo' ) ] );
	$framework->add_field( 'content', 'fields', [ 'id' => 'demo_html', 'type' => 'html', 'html' => '<p><strong>html</strong> renders trusted markup (set <code>sanitize_html => true</code> for dynamic content).</p>' ] );
	$framework->add_field( 'content', 'fields', [ 'id' => 'demo_info', 'type' => 'info', 'description' => 'The <code>info</code> field shows a kses-filtered description block.' ] );
	$framework->add_field(
		'content',
		'fields',
		[
			'id'       => 'demo_raw',
			'type'     => 'raw',
			'callback' => static function () {
				echo '<p><strong>raw</strong> runs your callback: ' . esc_html( gmdate( 'Y-m-d H:i' ) ) . '</p>';
			},
		]
	);

	/* ------------------------------------------------------------- collections */
	$framework->add_tab( 'collections', [ 'label' => __( 'Collections', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'collections', 'fields', [ 'id' => 'demo_multi_text', 'type' => 'multi_text', 'label' => __( 'Multi text', 'rl-options-demo' ), 'description' => __( 'Repeatable rows; empty rows are discarded on save.', 'rl-options-demo' ), 'max_rows' => 10, 'default' => [ 'First row', 'Second row' ] ] );
	rldemo_add( $framework, 'collections', 'fields', [ 'id' => 'demo_sortable', 'type' => 'sortable', 'label' => __( 'Sortable', 'rl-options-demo' ), 'description' => __( 'Enable + drag to sort; stores enabled keys in order.', 'rl-options-demo' ), 'options' => $options, 'default' => [ 'grid', 'masonry' ] ] );
	rldemo_add( $framework, 'collections', 'fields', [ 'id' => 'demo_sorter', 'type' => 'sorter', 'label' => __( 'Sorter', 'rl-options-demo' ), 'description' => __( 'Same payload as sortable.', 'rl-options-demo' ), 'options' => $options, 'default' => [ 'list' ] ] );

	/* --------------------------------------------------------------------- geo */
	$framework->add_tab( 'geo', [ 'label' => __( 'Geo & Dates', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'geo', 'fields', [ 'id' => 'demo_country', 'type' => 'country', 'label' => __( 'Country', 'rl-options-demo' ), 'description' => __( 'Options come from the REST reference service (cached).', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'geo', 'fields', [ 'id' => 'demo_state', 'type' => 'state', 'label' => __( 'State / district', 'rl-options-demo' ), 'description' => __( 'Linked to the country field above via country_field.', 'rl-options-demo' ), 'country_field' => 'demo_country' ] );
	rldemo_add( $framework, 'geo', 'fields', [ 'id' => 'demo_city', 'type' => 'city', 'label' => __( 'City / municipality', 'rl-options-demo' ), 'description' => __( 'Linked to country + state fields.', 'rl-options-demo' ), 'country_field' => 'demo_country', 'subdivision_field' => 'demo_state' ] );
	rldemo_add( $framework, 'geo', 'fields', [ 'id' => 'demo_csc', 'type' => 'country_state_city', 'label' => __( 'Country / State / City', 'rl-options-demo' ), 'description' => __( 'Combined location payload stored as one array.', 'rl-options-demo' ) ] );

	/* ------------------------------------------------------------------ system */
	$framework->add_tab( 'system', [ 'label' => __( 'System', 'rl-options-demo' ) ] );

	rldemo_add( $framework, 'system', 'fields', [ 'id' => 'demo_export', 'type' => 'export', 'label' => __( 'Export', 'rl-options-demo' ), 'description' => __( 'Downloads the current settings as JSON.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'system', 'fields', [ 'id' => 'demo_import', 'type' => 'import', 'label' => __( 'Import', 'rl-options-demo' ), 'description' => __( 'Uploads a JSON export; values are re-validated against the schema.', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'system', 'fields', [ 'id' => 'demo_reset', 'type' => 'reset', 'label' => __( 'Reset all', 'rl-options-demo' ), 'description' => __( 'Restores defaults (a backup is kept).', 'rl-options-demo' ) ] );
	rldemo_add( $framework, 'system', 'fields', [ 'id' => 'demo_reset_section', 'type' => 'reset_section', 'label' => __( 'Reset this section', 'rl-options-demo' ), 'description' => __( 'Restores only the fields in the current section.', 'rl-options-demo' ) ] );

	/* ------------------------------------------------------------------- logic */
	$framework->add_tab( 'logic', [ 'label' => __( 'Logic', 'rl-options-demo' ) ] );

	rldemo_add(
		$framework,
		'logic',
		'fields',
		[
			'id'      => 'demo_show_advanced',
			'type'    => 'switch',
			'label'   => __( 'Show advanced options', 'rl-options-demo' ),
			'text'    => __( 'Toggle to reveal the fields below', 'rl-options-demo' ),
			'default' => false,
		]
	);
	rldemo_add(
		$framework,
		'logic',
		'fields',
		[
			'id'         => 'demo_advanced_note',
			'type'       => 'text',
			'label'      => __( 'Advanced note', 'rl-options-demo' ),
			'conditions' => [
				'relation' => 'AND',
				'rules'    => [ [ 'field' => 'demo_show_advanced', 'operator' => 'equals', 'value' => true ] ],
			],
		]
	);
	rldemo_add(
		$framework,
		'logic',
		'fields',
		[
			'id'          => 'demo_required_note',
			'type'        => 'text',
			'label'       => __( 'Required when advanced is on', 'rl-options-demo' ),
			'required_if' => [ [ 'field' => 'demo_show_advanced', 'operator' => 'equals', 'value' => true ] ],
		]
	);
}

/**
 * Demo-only styling for the inline snippets.
 */
add_action(
	'admin_head',
	static function () {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'rl-fields-demo' !== $page ) {
			return;
		}
		?>
		<style>
			.rldemo-snippet { margin: 4px 0 22px; border: 1px solid #dcdcde; border-radius: 4px; background: #fff; }
			.rldemo-snippet > summary { cursor: pointer; padding: 8px 12px; font-weight: 600; color: #2271b1; }
			.rldemo-snippet[open] > summary { border-bottom: 1px solid #dcdcde; }
			.rldemo-snippet .rldemo-why { margin: 10px 12px 0; color: #646970; }
			.rldemo-snippet pre, .rldemo-code { margin: 0; padding: 12px; overflow: auto; background: #f6f7f7; font-size: 12px; line-height: 1.5; }
			.rldemo-code { border: 1px solid #dcdcde; border-radius: 4px; margin: 12px 0; }
			.rldemo-table { max-width: 900px; margin: 12px 0 18px; }
			.rl-options-page .rl-field-raw { padding-block: 0; }
			.rl-options-page .rl-field-raw .rl-field-control { width: 100%; }
		</style>
		<?php
	}
);
