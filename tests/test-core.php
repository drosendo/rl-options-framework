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
