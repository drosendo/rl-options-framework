<?php
/**
 * Geo helper, asset pipeline and integration surface tests.
 *
 * @package RL_Options_Framework
 */

test(
	'geo helpers work before init and after init',
	function () {
		rl_of_reset_state();
		$framework = new RL_Options_Framework( [ 'option_name' => 'rl_test_settings' ] );

		$countries = $framework->get_country_reference_countries();
		assert_true( is_array( $countries ) && count( $countries ) > 0, 'Countries must be available before init().' );
		assert_true( isset( $countries[0]['code'], $countries[0]['name'] ) );

		$subdivisions = $framework->get_country_subdivisions( 'PT' );
		assert_true( is_array( $subdivisions ) && count( $subdivisions ) > 0 );
		$subdivision_values = array_column( $subdivisions, 'value' );
		assert_true( in_array( 'porto', $subdivision_values, true ), 'Portugal must expose Porto.' );

		$municipalities = $framework->get_country_municipalities( 'PT', 'lisboa' );
		assert_true( is_array( $municipalities ) && count( $municipalities ) > 0 );
	}
);

test(
	'global geo helper functions resolve to real methods',
	function () {
		$framework = rl_of_framework();

		assert_true( method_exists( $framework, 'get_country_subdivisions' ) );
		assert_true( method_exists( $framework, 'get_country_municipalities' ) );

		$subdivisions = rl_options_framework_get_country_subdivisions( 'PT' );
		assert_true( is_array( $subdivisions ) && count( $subdivisions ) > 0 );

		$municipalities = rl_options_framework_get_country_municipalities( 'PT', 'porto' );
		assert_true( is_array( $municipalities ) && count( $municipalities ) > 0 );
	}
);

test(
	'assets url contains no relative path segments',
	function () {
		$framework = rl_of_framework( [ 'assets_url' => '' ] );
		$service   = new RL_Options_Assets_Service( $framework );

		$url = $service->resolve_assets_url();
		assert_not_contains( '..', $url );

		// The library folder is not always named rloptionsFramework (Composer installs
		// use the package name), so resolve the expectation from the actual root.
		$root = basename( dirname( __DIR__ ) );
		assert_true(
			(bool) preg_match( '#/' . preg_quote( $root, '#' ) . '/assets/$#', $url ),
			'Assets fallback must resolve to the framework root, got: ' . $url
		);
	}
);

test(
	'assets url honours an explicit override',
	function () {
		$framework = rl_of_framework( [ 'assets_url' => 'https://cdn.example.test/rl/' ] );
		$service   = new RL_Options_Assets_Service( $framework );

		assert_same( 'https://cdn.example.test/rl/', $service->resolve_assets_url() );
	}
);

test(
	'assets url honours context=plugin when a host object is supplied',
	function () {
		rl_of_reset_state();
		$host = new class() {
			public function get_plugin_url() {
				return 'https://example.test/wp-content/plugins/acme/';
			}
		};

		$framework = new RL_Options_Framework(
			[
				'option_name' => 'rl_test_settings',
				'assets_url'  => '',
				'context'     => 'plugin',
			]
		);
		$framework->init( $host );

		$service = new RL_Options_Assets_Service( $framework );
		assert_contains( 'plugins/acme/includes/library/rloptionsFramework/assets/', $service->resolve_assets_url() );
	}
);

test(
	'admin assets use instance-prefixed vendor handles and instance-scoped ajax actions',
	function () {
		$framework = rl_of_framework();
		$framework->enqueue_assets( 'toplevel_page_rl-test-settings' );

		$handles = array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' );
		assert_true( in_array( 'rl-test-settings-sweetalert2', $handles, true ), 'SweetAlert2 handle must be scoped to the options page.' );
		assert_true( in_array( 'rl-test-settings-tippy', $handles, true ) );
		assert_true( in_array( 'rl-test-settings-popper', $handles, true ) );
		assert_false( in_array( 'sweetalert2', $handles, true ), 'Unprefixed handle must not be registered.' );

		$styles = array_column( $GLOBALS['rl_of_enqueued_styles'], 0 );
		assert_true( in_array( 'rl-test-settings-sweetalert2', $styles, true ) );
		assert_true( in_array( 'rl-test-settings-tippy', $styles, true ) );

		$framework_script = null;
		foreach ( $GLOBALS['rl_of_enqueued_scripts'] as $script ) {
			if ( 'rl-test-settings-framework' === $script['handle'] ) {
				$framework_script = $script;
			}
		}
		assert_true( null !== $framework_script );
		assert_true( in_array( 'rl-test-settings-sweetalert2', $framework_script['deps'], true ) );
		assert_true( in_array( 'rl-test-settings-tippy', $framework_script['deps'], true ) );

		$localized = $GLOBALS['rl_of_localized']['rl-test-settings-framework']['rlFramework'];
		assert_same( $framework->provider_action(), $localized['provider_action'] );
		assert_same( $framework->validate_action(), $localized['validate_action'] );
		assert_contains( 'rl_test_settings', $localized['provider_action'] );
	}
);

test(
	'vendor handle prefix can be overridden per plugin',
	function () {
		$framework = rl_of_framework( [ 'asset_handle_prefix' => 'acme-settings' ] );
		assert_same( 'acme-settings', $framework->asset_handle_prefix() );

		$framework->enqueue_assets( 'toplevel_page_rl-test-settings' );

		$handles = array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' );
		assert_true( in_array( 'acme-settings-sweetalert2', $handles, true ) );
		assert_true( in_array( 'acme-settings-tippy', $handles, true ) );
		assert_false( in_array( 'rl-test-settings-sweetalert2', $handles, true ), 'Default prefix must not leak when overridden.' );

		$tippy = null;
		foreach ( $GLOBALS['rl_of_enqueued_scripts'] as $script ) {
			if ( 'acme-settings-tippy' === $script['handle'] ) {
				$tippy = $script;
			}
		}
		assert_true( null !== $tippy );
		assert_same( [ 'acme-settings-popper' ], $tippy['deps'] );
	}
);

test(
	'each framework instance registers its own ajax endpoints',
	function () {
		rl_of_reset_state();
		$GLOBALS['rl_of_hooks'] = [];

		// Simulate a fresh request: the legacy-endpoint guard is per request.
		$flag = new ReflectionProperty( RL_Options_Framework::class, 'legacy_ajax_registered' );
		if ( PHP_VERSION_ID < 80100 ) {
			$flag->setAccessible( true );
		}
		$flag->setValue( null, false );

		$first = new RL_Options_Framework( [ 'option_name' => 'first_settings', 'page_slug' => 'first-settings' ] );
		$first->init();
		$second = new RL_Options_Framework( [ 'option_name' => 'second_settings', 'page_slug' => 'second-settings' ] );
		$second->init();

		$hooks = array_map(
			static function ( $hook ) {
				return $hook[1];
			},
			$GLOBALS['rl_of_hooks']
		);

		assert_true( in_array( 'wp_ajax_' . $first->provider_action(), $hooks, true ) );
		assert_true( in_array( 'wp_ajax_' . $second->provider_action(), $hooks, true ) );
		assert_false( $first->provider_action() === $second->provider_action() );

		$legacy = array_filter(
			$hooks,
			static function ( $hook ) {
				return 'wp_ajax_rl_options_framework_field_options' === $hook;
			}
		);
		assert_same( 1, count( $legacy ), 'Legacy endpoint must only be registered once.' );
	}
);

test(
	'nonce and capability gates exist on every write endpoint',
	function () {
		$framework = rl_of_framework();
		$source    = file_get_contents( dirname( __DIR__ ) . '/services/class-rl-options-admin-handler.php' );

		assert_contains( 'check_admin_referer', $source );
		assert_contains( 'wp_verify_nonce', $source );
		assert_same( 4, substr_count( $source, 'current_user_can' ), 'Each handler must check the capability.' );
	}
);

test(
	'framework has no hardcoded host plugin strings',
	function () {
		$root   = dirname( __DIR__ );
		$files  = array_merge(
			glob( $root . '/*.php' ) ?: [],
			glob( $root . '/fields/*.php' ) ?: [],
			glob( $root . '/services/*.php' ) ?: []
		);

		foreach ( $files as $file ) {
			$contents = (string) file_get_contents( $file );
			assert_not_contains( 'smart-variations-images-premium', $contents, basename( $file ) . ' still hardcodes a host text domain.' );
			assert_not_contains( 'slider_position', $contents, basename( $file ) . ' still special-cases host field ids.' );
			assert_not_contains( "'gallery_type'", $contents, basename( $file ) . ' still special-cases host field ids.' );
		}
	}
);

test(
	'framework script never depends on an unregistered handle',
	function () {
		$framework = rl_of_framework();
		$GLOBALS['rl_of_registered_scripts'] = [];
		$GLOBALS['rl_of_enqueued_scripts']   = [];

		$framework->enqueue_assets( 'toplevel_page_rl-test-settings' );

		$framework_script = null;
		foreach ( $GLOBALS['rl_of_enqueued_scripts'] as $script ) {
			if ( 'rl-test-settings-framework' === $script['handle'] ) {
				$framework_script = $script;
				break;
			}
		}

		assert_true( null !== $framework_script, 'The main framework script must be enqueued.' );

		$enqueued_handles = array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' );
		$core_deps        = [ 'jquery', 'wp-color-picker', 'jquery-ui-datepicker' ];

		foreach ( $framework_script['deps'] as $dep ) {
			$known = in_array( $dep, $core_deps, true )
				|| in_array( $dep, $enqueued_handles, true )
				|| isset( $GLOBALS['rl_of_registered_scripts'][ $dep ] );

			assert_true( $known, "Unregistered dependency would be dropped by WordPress: {$dep}" );
		}
	}
);

test(
	'debug mode enqueues the logger and wires the dependency',
	function () {
		$framework = rl_of_framework( [ 'debug_level' => 'debug' ] );
		$GLOBALS['rl_of_registered_scripts'] = [];
		$GLOBALS['rl_of_enqueued_scripts']   = [];

		$framework->enqueue_assets( 'toplevel_page_rl-test-settings' );

		$handles = array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' );
		assert_true( in_array( 'rl-test-settings-rl-logger', $handles, true ), 'Logger must be enqueued in debug mode.' );

		foreach ( $GLOBALS['rl_of_enqueued_scripts'] as $script ) {
			if ( 'rl-test-settings-framework' === $script['handle'] ) {
				assert_true( in_array( 'rl-test-settings-rl-logger', $script['deps'], true ), 'Debug build must depend on the logger.' );
				return;
			}
		}

		throw new RuntimeException( 'Framework script missing.' );
	}
);

test(
	'saving shows one non-blocking toast instead of two blocking dialogs',
	function () {
		$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/options-framework.js' );

		assert_not_contains( 'Swal.showLoading', $js, 'The blocking "Saving..." modal must not come back.' );
		assert_not_contains( "title: 'Saving...'", $js );
		assert_not_contains( "icon: 'success'", $js, 'Success must use a toast, not a modal.' );
		assert_contains( 'toast: true', $js );
		assert_contains( 'function setButtonBusy(', $js );
		assert_contains( 'isSaving = true', $js, 'Concurrent submits must be guarded.' );
	}
);

test(
	'a second bundled copy reports the conflict instead of loading silently',
	function () {
		$root = dirname( __DIR__ );
		$temp = rtrim( sys_get_temp_dir(), '/' ) . '/rlof-copies-' . uniqid();

		$copy = static function ( string $from, string $to ) use ( &$copy ): void {
			if ( is_dir( $from ) ) {
				if ( ! is_dir( $to ) ) {
					mkdir( $to, 0777, true );
				}
				foreach ( scandir( $from ) ?: [] as $entry ) {
					if ( in_array( $entry, [ '.', '..', '.git', '.history', 'assets', 'demo', 'tests', 'vendor' ], true ) ) {
						continue;
					}
					$copy( $from . '/' . $entry, $to . '/' . $entry );
				}
				return;
			}
			copy( $from, $to );
		};

		$remove = static function ( string $path ) use ( &$remove ): void {
			if ( is_dir( $path ) ) {
				foreach ( scandir( $path ) ?: [] as $entry ) {
					if ( '.' !== $entry && '..' !== $entry ) {
						$remove( $path . '/' . $entry );
					}
				}
				rmdir( $path );
				return;
			}
			unlink( $path );
		};

		try {
			$copy( $root, $temp . '/a' );
			$copy( $root, $temp . '/b' );

			$probe = $temp . '/probe.php';
			file_put_contents(
				$probe,
				"<?php\ndefine('ABSPATH', '/');\n"
				. "\$GLOBALS['fired'] = [];\n"
				. "function do_action(...\$args) { \$GLOBALS['fired'][] = \$args[0] . ':' . (\$args[1] ?? ''); }\n"
				. "require " . var_export( $temp . '/a/main.php', true ) . ";\n"
				. "require " . var_export( $temp . '/b/main.php', true ) . ";\n"
				. "echo implode(',', \$GLOBALS['fired']);\n"
			);

			$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1' );

			assert_contains( 'rl_options_framework_duplicate_copy', $output, 'A skipped copy must fire the conflict action.' );
			assert_contains( 'another copy is already loaded', $output, 'The conflict must name the copy that won.' );
		} finally {
			$remove( $temp );
		}
	}
);

test(
	'ajax save validates, sanitizes and reports per-field errors',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General' ] );
		$framework->add_field( 'general', 'main', [ 'id' => 'limit', 'type' => 'number', 'min' => 1, 'max' => 10 ] );
		$framework->add_field( 'general', 'main', [ 'id' => 'title', 'type' => 'text', 'required' => true ] );

		$handler = $framework->get_admin_handler();

		try {
			$_POST = [
				'nonce'  => 'nonce',
				'rl_test' => [ 'limit' => '7', 'title' => 'Hello' ],
			];
			try {
				$handler->handle_ajax_save();
				throw new RuntimeException( 'Expected a JSON response.' );
			} catch ( RL_OF_Json_Response $response ) {
				assert_true( $response->success, 'A valid submission must save.' );
			}

			assert_same( 7, $framework->get_option( 'limit' ) );
			assert_same( 'Hello', $framework->get_option( 'title' ) );

			$_POST = [
				'nonce'  => 'nonce',
				'rl_test' => [ 'limit' => '10', 'title' => '' ],
			];
			try {
				$handler->handle_ajax_save();
				throw new RuntimeException( 'Expected a JSON response.' );
			} catch ( RL_OF_Json_Response $response ) {
				assert_false( $response->success );
				assert_contains( 'required', strtolower( (string) $response->payload['message'] ) );
				assert_same( 'title', $response->payload['field_errors']['title']['field_id'] ?? null );
				assert_same( 'main', $response->payload['field_errors']['title']['section_id'] ?? null );
			}

			assert_same( 'Hello', $framework->get_option( 'title' ), 'A rejected submission must not overwrite stored values.' );
		} finally {
			$_POST = [];
		}
	}
);
