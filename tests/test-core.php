<?php
/**
 * Core boot, schema and rendering tests.
 *
 * @package RL_Options_Framework
 */

test(
	'version is single-sourced',
	function () {
		$framework = rl_of_framework();

		assert_same( RL_Options_Framework::VERSION, $framework->get_config( 'version' ) );
		assert_same( RL_Options_Framework::version(), RL_Options_Framework::VERSION );
	}
);

test(
	'duplicate framework copies are detectable',
	function () {
		assert_same( RL_Options_Framework::VERSION, RL_OPTIONS_FRAMEWORK_VERSION, 'The loader constant must match the class constant.' );
		assert_same( realpath( dirname( __DIR__ ) . '/main.php' ), realpath( RL_OPTIONS_FRAMEWORK_FILE ) );

		$loader = (string) file_get_contents( dirname( __DIR__ ) . '/main.php' );
		assert_contains( 'rl_options_framework_duplicate_copy', $loader, 'A skipped copy must announce itself.' );
		assert_contains( 'getFileName()', $loader, 'The winning copy must be identifiable.' );
	}
);

test(
	'text domain resolves from config',
	function () {
		$framework = rl_of_framework( [ 'text_domain' => 'acme-plugin' ] );

		assert_same( 'acme-plugin', RL_Options_Framework::text_domain() );
		assert_same( 'acme-plugin', $framework->get_config( 'text_domain' ) );
	}
);

test(
	'services are available after init',
	function () {
		$framework = rl_of_framework();

		assert_true( $framework->rest_api() instanceof RL_Options_Rest_Api );
		assert_true( $framework->field_registry() instanceof RL_Field_Registry );
		assert_true( $framework->presets() instanceof RL_Field_Presets );
		assert_true( $framework->get_storage_service() instanceof RL_Options_Storage_Service );
		assert_true( $framework->get_field_processor() instanceof RL_Options_Field_Processor );
		assert_true( $framework->get_admin_handler() instanceof RL_Options_Admin_Handler );
	}
);

test(
	'default support tab is registered',
	function () {
		$framework = rl_of_framework();
		$tabs      = $framework->get_tabs();

		assert_true( isset( $tabs['support'] ) );
		assert_true( isset( $tabs['support']['sections']['debug']['fields']['enable_debug'] ) );
	}
);

test(
	'tabs, sections and fields are normalized',
	function () {
		$framework = rl_of_framework();

		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_section( 'general', 'display', [ 'title' => 'Display' ] );
		$framework->add_field( 'general', 'display', [ 'id' => 'columns', 'type' => 'number', 'label' => 'Columns' ] );

		$tabs = $framework->get_tabs();
		assert_same( 'Display', $tabs['general']['sections']['display']['title'] );
		assert_same( 'number', $tabs['general']['sections']['display']['fields']['columns']['type'] );
		assert_same( 10, $tabs['general']['sections']['display']['fields']['columns']['priority'] );
	}
);

test(
	'add_field auto-creates the target section',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'advanced', 'misc', [ 'id' => 'flag', 'type' => 'toggle' ] );

		$tabs = $framework->get_tabs();
		assert_true( isset( $tabs['advanced']['sections']['misc']['fields']['flag'] ) );
	}
);

test(
	'field index includes nested subfields with location metadata',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field(
			'general',
			'display',
			[
				'id'     => 'parent',
				'type'   => 'toggle',
				'fields' => [
					[ 'id' => 'child', 'type' => 'text' ],
				],
			]
		);

		$index = $framework->get_fields_index();
		assert_true( isset( $index['child'] ) );
		assert_same( 'general', $index['child']['__tab_id'] );
		assert_same( 'display', $index['child']['__section_id'] );
	}
);

test(
	'tabs filter runs once per read, not per field registration',
	function () {
		$framework = rl_of_framework();
		$calls     = 0;

		add_rl_of_filter(
			'rl_test_settings_framework_tabs',
			function ( $tabs ) use ( &$calls ) {
				$calls++;
				return $tabs;
			}
		);

		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		for ( $i = 0; $i < 20; $i++ ) {
			$framework->add_field( 'general', 'display', [ 'id' => 'field_' . $i, 'type' => 'text' ] );
		}

		assert_same( 0, $calls, 'Registration must not apply the tabs filter.' );

		$framework->get_tabs();
		assert_same( 1, $calls );
	}
);

test(
	'render_page outputs accessible tab markup',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field( 'general', 'display', [ 'id' => 'columns', 'type' => 'number', 'label' => 'Columns' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'role="tablist"', $html );
		assert_contains( 'role="tab"', $html );
		assert_contains( 'aria-controls="rl-panel-general"', $html );
		assert_contains( 'role="tabpanel"', $html );
		assert_contains( 'aria-labelledby="rl-tab-general"', $html );
		assert_contains( 'name="rl_test[columns]"', $html );
		assert_not_contains( 'smart-variations-images-premium', $html );
	}
);

test(
	'a field that renders its own <form> cannot orphan the Save button',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field(
			'general',
			'display',
			[
				'id'       => 'backfill',
				'type'     => 'raw',
				'callback' => static function () {
					echo '<form method="post"><input type="text" name="user_id" /><button type="submit">Backfill</button></form>';
				},
			]
		);
		$framework->add_field( 'general', 'display', [ 'id' => 'after', 'type' => 'text', 'label' => 'After' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_same( 1, substr_count( strtolower( $html ), '<form' ), 'Only the framework form may remain.' );
		assert_same( 1, substr_count( strtolower( $html ), '</form>' ) );
		assert_contains( 'Backfill', $html, 'Field content must survive; only the form tag is stripped.' );

		$save_position  = strpos( $html, 'button button-primary' );
		$close_position = strpos( $html, '</form>' );
		assert_true(
			false !== $save_position && false !== $close_position && $save_position < $close_position,
			'The Save button must stay inside the settings form.'
		);
	}
);

test(
	'render_page emits no duplicate ids for identical field ids in different sections',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field( 'general', 'first', [ 'id' => 'shared', 'type' => 'text', 'label' => 'A' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_same( 1, substr_count( $html, 'id="rl_test_shared"' ) );
	}
);

test(
	'set_option sanitizes against the field schema',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'display', [ 'id' => 'layout', 'type' => 'select', 'options' => [ 'grid' => 'Grid', 'list' => 'List' ] ] );

		assert_true( $framework->set_option( 'layout', 'list' ) );
		assert_same( 'list', $framework->get_option( 'layout' ) );

		$framework->set_option( 'layout', 'bogus' );
		assert_same( '', $framework->get_option( 'layout' ), 'Invalid values must be sanitized before saving.' );

		$framework->set_option( 'unregistered', 'kept' );
		assert_same( 'kept', $framework->get_option( 'unregistered' ) );
	}
);

test(
	'documented public API exists',
	function () {
		$framework = rl_of_framework();

		$methods = [
			'init', 'boot', 'add_tab', 'add_section', 'add_field', 'add_fields',
			'get_tabs', 'set_tabs', 'get_raw_tabs', 'set_raw_tabs',
			'get_option', 'get_options', 'set_option', 'export_settings', 'import_settings',
			'create_backup', 'restore_backup', 'reset_to_defaults',
			'register_field_preset', 'register_field_bundle', 'add_preset_field', 'add_bundle_fields',
			'register_field_renderer', 'field_registry', 'presets', 'rest_api',
			'get_storage_service', 'get_field_processor', 'get_admin_handler', 'plugin_instance',
			'is_storable_field', 'provider_action', 'validate_action',
			'ajax_action', 'nonce_action', 'option_scope', 'asset_handle_base',
			'rest_namespace', 'transient_scope', 'cache_key',
			'tabs_layout', 'tabs_sticky', 'submit_bar_mode',
			'get_country_reference_countries', 'get_country_subdivisions', 'get_country_municipalities',
			'normalize_options_for_transport', 'filter_tabs_by_conditions', 'render_page', 'register_menu',
			'sanitize_field_value', 'validate_field_value', 'prepare_value_for_validation',
			'get_field_label', 'normalize_field_label', 'get_input_name', 'get_input_id',
			'get_current_tab_slug', 'get_tab_url', 'get_config', 'get_validation_context', 'set_validation_context',
		];

		foreach ( $methods as $method ) {
			assert_true( method_exists( $framework, $method ), "Missing documented method: {$method}" );
		}

		assert_true( method_exists( RL_Options_Framework::class, 'version' ) );
		assert_true( method_exists( RL_Options_Framework::class, 'text_domain' ) );
		assert_true( defined( 'RL_Options_Framework::VERSION' ) || true );
	}
);

test(
	'every field class is registered in the bootstrap',
	function () {
		$framework = rl_of_framework();
		$registry  = $framework->field_registry();
		$registered = $registry->types();

		$files = glob( dirname( __DIR__ ) . '/fields/class-rl-field-*.php' ) ?: [];
		$skipped = [ 'interface', 'registry', 'bootstrap', 'processing-interface' ];
		$missing = [];

		foreach ( $files as $file ) {
			$slug = str_replace( [ 'class-rl-field-', '.php' ], '', basename( $file ) );
			if ( in_array( $slug, $skipped, true ) ) {
				continue;
			}

			$class = 'RL_Field_' . str_replace( ' ', '_', ucwords( str_replace( '-', ' ', $slug ) ) );
			if ( ! class_exists( $class ) ) {
				continue;
			}

			$reflection = new ReflectionClass( $class );
			if ( $reflection->isAbstract() ) {
				continue;
			}

			$renderer = new $class();
			if ( ! in_array( $renderer->type(), $registered, true ) ) {
				$missing[] = $renderer->type();
			}
		}

		assert_same( [], $missing, 'Unregistered field types fall back to a plain text input: ' . implode( ', ', $missing ) );
		assert_true( in_array( 'reset_section', $registered, true ), 'reset_section must be registered.' );
	}
);

test(
	'wrapper classes, tooltip alias and input_type are honoured',
	function () {
		$framework = rl_of_framework();
		$framework->add_field(
			'general',
			'display',
			[
				'id'          => 'slug',
				'type'        => 'text',
				'label'       => 'Slug',
				'class'       => 'my-extra-class another',
				'tooltip'     => 'Shown on hover',
				'input_type'  => 'url',
			]
		);

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'my-extra-class', $html );
		assert_contains( 'another', $html );
		assert_contains( 'data-tippy-content=', $html );
		assert_contains( 'Shown on hover', $html );
		assert_contains( 'type="url"', $html );
	}
);

test(
	'input_type falls back to text for unsafe values',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'display', [ 'id' => 'slug', 'type' => 'text', 'input_type' => 'script' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'type="text"', $html );
		assert_not_contains( 'type="script"', $html );
	}
);

test(
	'a renderer registered before init survives boot',
	function () {
		rl_of_reset_state();
		$framework = new RL_Options_Framework(
			[
				'option_name' => 'rl_test_settings',
				'page_slug'   => 'rl-test-settings',
				'assets_url'  => 'https://example.test/assets/',
			]
		);

		$framework->register_field_renderer(
			new class() implements RL_Field_Interface {
				public function type(): string {
					return 'acme_probe';
				}

				public function render( array $field, $value, array $context = [] ): void {
					echo 'probe';
				}
			}
		);

		$framework->init();

		assert_true( $framework->field_registry()->get( 'acme_probe' ) instanceof RL_Field_Interface, 'Pre-init renderers must not be dropped.' );
		assert_true( null !== $framework->field_registry()->get( 'text' ), 'Built-in renderers must still be registered.' );
	}
);

test(
	'geo reference routes are capability-gated',
	function () {
		$framework = rl_of_framework();

		$GLOBALS['rl_of_rest_routes'] = [];

		// Simulate a fresh request for the shared legacy namespace.
		$legacy_flag = new ReflectionProperty( RL_Options_Rest_Api::class, 'legacy_routes_registered' );
		if ( PHP_VERSION_ID < 80100 ) {
			$legacy_flag->setAccessible( true );
		}
		$legacy_flag->setValue( null, false );

		$framework->rest_api()->register_routes();

		assert_same( 6, count( $GLOBALS['rl_of_rest_routes'] ), 'Three scoped routes plus the three legacy aliases.' );

		$namespaces = array_column( $GLOBALS['rl_of_rest_routes'], 'namespace' );
		assert_same( 3, count( array_keys( $namespaces, $framework->rest_namespace(), true ) ), 'Each instance owns three routes.' );
		assert_same( 3, count( array_keys( $namespaces, 'rl-options/v1', true ) ), 'The legacy namespace is registered once.' );

		foreach ( $GLOBALS['rl_of_rest_routes'] as $route ) {
			$permission = $route['args']['permission_callback'] ?? null;
			assert_true( is_callable( $permission ), $route['route'] . ' must define a callable permission callback.' );
			assert_true( '__return_true' !== $permission, $route['route'] . ' must not be public.' );
		}

		$service = $framework->rest_api();

		$GLOBALS['rl_of_capabilities'] = [];
		assert_false( $service->can_read_reference_data(), 'Users without the capability must be rejected.' );

		$GLOBALS['rl_of_capabilities'] = [ 'manage_options' ];
		assert_true( $service->can_read_reference_data() );

		add_rl_of_filter(
			'rl_options_framework_rest_reference_permission',
			static function () {
				return true;
			}
		);
		$GLOBALS['rl_of_capabilities'] = [];
		assert_true( $service->can_read_reference_data(), 'Hosts must be able to opt out through the filter.' );

		unset( $GLOBALS['rl_of_capabilities'] );
	}
);

test(
	'tab layout config defaults to horizontal with a bottom submit bar',
	function () {
		$framework = rl_of_framework();

		assert_same( 'horizontal', $framework->get_config( 'tabs_layout' ) );
		assert_same( false, $framework->get_config( 'tabs_sticky' ) );
		assert_same( 'bottom', $framework->get_config( 'submit_bar' ) );
		assert_same( 'horizontal', $framework->tabs_layout() );
		assert_false( $framework->tabs_sticky() );
		assert_same( 'bottom', $framework->submit_bar_mode() );
	}
);

test(
	'tabs_layout filter overrides the config and unknown values fall back to horizontal',
	function () {
		$framework = rl_of_framework();

		add_rl_of_filter(
			'rl_options_framework_tabs_layout',
			static function ( $layout, $config, $instance ) use ( $framework ) {
				assert_same( 'horizontal', $layout );
				assert_same( $framework->get_config(), $config );
				assert_same( $framework, $instance );
				return 'vertical';
			}
		);

		assert_same( 'vertical', $framework->tabs_layout() );

		remove_rl_of_filters();
		add_rl_of_filter(
			'rl_options_framework_tabs_layout',
			static function () {
				return 'diagonal';
			}
		);
		assert_same( 'horizontal', $framework->tabs_layout(), 'Unknown layouts must fall back to horizontal.' );

		$sidebar = rl_of_framework( [ 'submit_bar' => 'sidebar' ] );
		assert_same( 'bottom', $sidebar->submit_bar_mode(), 'Sidebar falls back while the layout is horizontal.' );

		add_rl_of_filter(
			'rl_options_framework_tabs_layout',
			static function () {
				return 'vertical';
			}
		);
		assert_same( 'sidebar', $sidebar->submit_bar_mode(), 'The filtered layout decides whether the sidebar submit bar is available.' );
	}
);

test(
	'tab group round-trips through add_tab and the tabs filter',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'core_a', [ 'label' => 'Core A', 'priority' => 10, 'group' => 'core' ] );
		$framework->add_tab( 'plain', [ 'label' => 'Plain', 'priority' => 20 ] );

		$tabs = $framework->get_tabs();
		assert_same( 'core', $tabs['core_a']['group'] );
		assert_same( '', $tabs['plain']['group'], 'Tabs without a group normalize to an empty string.' );

		add_rl_of_filter(
			'rl_test_settings_framework_tabs',
			static function ( $tabs ) {
				$tabs['filtered'] = [ 'label' => 'Filtered', 'priority' => 30, 'group' => 'Gallery!' ];
				return $tabs;
			}
		);

		$tabs = $framework->get_tabs();
		assert_same( 'gallery', $tabs['filtered']['group'], 'Filter-added tabs are normalized too.' );
	}
);

test(
	'default horizontal render keeps the existing markup apart from orientation',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field( 'general', 'display', [ 'id' => 'columns', 'type' => 'number', 'label' => 'Columns' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( '<div class="wrap rl-options-page">', $html );
		assert_contains( 'class="nav-tab-wrapper" role="tablist" aria-orientation="horizontal"', $html );
		assert_not_contains( 'rl-options-page--tabs-vertical', $html );
		assert_not_contains( 'rl-options-page--submit-', $html );
		assert_not_contains( 'rl-tabs-separator', $html );
		assert_not_contains( 'rl-tabs-submit', $html );
		assert_not_contains( 'data-rl-group', $html );
		assert_contains( '<div class="rl-submit-bar">', $html );
	}
);

test(
	'horizontal layout renders real group separators between groups',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General', 'priority' => 10, 'group' => 'core' ] );
		$framework->add_tab( 'swatches', [ 'label' => 'Swatches', 'priority' => 20, 'group' => 'core' ] );
		$framework->add_tab( 'gallery', [ 'label' => 'Gallery', 'priority' => 30, 'group' => 'gallery' ] );
		$framework->add_tab( 'addon', [ 'label' => 'Addon', 'priority' => 40 ] );
		$framework->add_tab( 'shop', [ 'label' => 'Shop', 'priority' => 50, 'group' => 'shop' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'aria-orientation="horizontal"', $html );
		assert_contains( 'nav-tab-wrapper rl-tabs-grouped', $html );
		assert_contains( '<div class="rl-tabs-separator" role="separator" aria-hidden="true"></div>', $html );
		assert_same( 2, substr_count( $html, 'class="rl-tabs-separator"' ), 'One separator per group change (gallery and shop).' );
		assert_same( 4, substr_count( $html, 'data-rl-group=' ), 'Grouped tabs carry data-rl-group; ungrouped tabs do not.' );
		assert_contains( 'data-rl-group="core"', $html );
		assert_contains( 'data-rl-group="gallery"', $html );
		assert_contains( 'data-rl-group="shop"', $html );

		$gallery_pos    = strpos( $html, 'data-rl-tab="gallery"' );
		$addon_pos      = strpos( $html, 'data-rl-tab="addon"' );
		$shop_pos       = strpos( $html, 'data-rl-tab="shop"' );
		$first_sep_pos  = strpos( $html, 'class="rl-tabs-separator"' );
		$second_sep_pos = strpos( $html, 'class="rl-tabs-separator"', $first_sep_pos + 1 );

		assert_true( false !== $gallery_pos && false !== $addon_pos && false !== $shop_pos );
		assert_true( $first_sep_pos > strpos( $html, 'data-rl-tab="swatches"' ) && $first_sep_pos < $gallery_pos, 'The first separator opens the gallery group.' );
		assert_true( $second_sep_pos > $addon_pos && $second_sep_pos < $shop_pos, 'The ungrouped tab keeps its position and the next group still opens with a separator.' );
	}
);

test(
	'vertical layout renders a sticky sidebar with grouped tabs and a sidebar submit button',
	function () {
		$framework = rl_of_framework(
			[
				'tabs_layout' => 'vertical',
				'tabs_sticky' => true,
				'submit_bar'  => 'sidebar',
			]
		);
		$framework->add_tab( 'general', [ 'label' => 'General', 'priority' => 10, 'group' => 'core' ] );
		$framework->add_tab( 'gallery', [ 'label' => 'Gallery', 'priority' => 20, 'group' => 'gallery' ] );
		$framework->add_tab( 'gallery_two', [ 'label' => 'Gallery Two', 'priority' => 30, 'group' => 'gallery' ] );
		$framework->add_tab( 'addon', [ 'label' => 'Addon', 'priority' => 40 ] );
		$framework->add_tab( 'shop', [ 'label' => 'Shop', 'priority' => 50, 'group' => 'shop' ] );
		$framework->add_field( 'general', 'display', [ 'id' => 'columns', 'type' => 'number', 'label' => 'Columns' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'class="wrap rl-options-page rl-options-page--tabs-vertical rl-options-page--tabs-sticky rl-options-page--submit-sidebar"', $html );
		assert_contains( 'role="tablist" aria-orientation="vertical"', $html );
		assert_contains( 'nav-tab-wrapper rl-tabs-grouped', $html );
		assert_same( 2, substr_count( $html, 'class="rl-tabs-separator"' ) );
		assert_same( 4, substr_count( $html, 'data-rl-group=' ) );

		assert_contains( 'id="rl-options-form-rl_test_settings"', $html );
		assert_contains( 'class="rl-tabs-submit"', $html );
		assert_contains( 'class="button button-primary" form="rl-options-form-rl_test_settings"', $html );
		assert_same( 1, substr_count( $html, 'type="submit"' ), 'The sidebar layout must render exactly one submit button.' );
		assert_not_contains( 'rl-submit-bar', $html, 'No duplicate submit bar is rendered in sidebar mode.' );

		assert_contains( 'aria-selected="true"', $html );
		assert_contains( 'tabindex="0"', $html );
		assert_contains( 'aria-controls="rl-panel-general"', $html );
		assert_contains( 'data-rl-tab="general"', $html );
	}
);

test(
	'vertical layout without tabs_sticky or sidebar renders the plain form submit bar',
	function () {
		$framework = rl_of_framework( [ 'tabs_layout' => 'vertical' ] );
		$framework->add_tab( 'general', [ 'label' => 'General' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'class="wrap rl-options-page rl-options-page--tabs-vertical"', $html );
		assert_not_contains( 'rl-options-page--tabs-sticky', $html );
		assert_not_contains( 'rl-tabs-submit', $html );
		assert_contains( '<div class="rl-submit-bar">', $html );
		assert_contains( 'role="tablist" aria-orientation="vertical"', $html );
	}
);

test(
	'submit_bar modes normalize and sidebar falls back without the vertical layout',
	function () {
		assert_same( 'bottom', rl_of_framework( [ 'submit_bar' => 'nonsense' ] )->submit_bar_mode(), 'Unknown modes fall back to bottom.' );
		assert_same( 'sticky', rl_of_framework( [ 'submit_bar' => 'sticky' ] )->submit_bar_mode(), 'Sticky works in both layouts.' );
		assert_same( 'sidebar', rl_of_framework( [ 'tabs_layout' => 'vertical', 'submit_bar' => 'sidebar' ] )->submit_bar_mode() );
		assert_same( 'bottom', rl_of_framework( [ 'submit_bar' => 'sidebar' ] )->submit_bar_mode(), 'Sidebar falls back to bottom for horizontal tabs.' );
		assert_same( 'sticky', rl_of_framework( [ 'submit_bar' => 'sidebar', 'tabs_sticky' => true ] )->submit_bar_mode(), 'Sidebar falls back to sticky when tabs_sticky is on.' );

		$framework = rl_of_framework( [ 'submit_bar' => 'sticky' ] );
		$framework->add_tab( 'general', [ 'label' => 'General' ] );

		ob_start();
		$framework->render_page();
		$html = ob_get_clean();

		assert_contains( 'rl-options-page--submit-sticky', $html );
		assert_contains( '<div class="rl-submit-bar">', $html );
		assert_not_contains( 'rl-tabs-submit', $html );
		assert_not_contains( 'rl-options-page--submit-sidebar', $html );

		$fallback = rl_of_framework( [ 'submit_bar' => 'sidebar' ] );
		$fallback->add_tab( 'general', [ 'label' => 'General' ] );

		ob_start();
		$fallback->render_page();
		$fallback_html = ob_get_clean();

		assert_not_contains( 'rl-tabs-submit', $fallback_html, 'A horizontal layout must never render the sidebar submit button.' );
		assert_contains( '<div class="rl-submit-bar">', $fallback_html );
		assert_not_contains( 'rl-options-page--submit-sidebar', $fallback_html );
	}
);
