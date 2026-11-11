<?php
/**
 * Multi-copy coexistence.
 *
 * Covers the acceptance rules: any number of bundled copies, one winner per
 * family, the newest version winning regardless of load order, no fatals from a
 * broken copy, majors coexisting through separate families, and no cross-host
 * collisions on AJAX actions, asset handles, transients or REST routes.
 *
 * @package RL_Options_Framework
 */

/**
 * Build a temporary directory tree and return its path.
 */
function rl_of_temp_dir( string $prefix ): string {
	$dir = rtrim( sys_get_temp_dir(), '/' ) . '/' . $prefix . '-' . uniqid();
	mkdir( $dir, 0777, true );

	return $dir;
}

/**
 * Remove a directory recursively.
 */
function rl_of_remove_dir( string $path ): void {
	if ( ! is_dir( $path ) ) {
		unlink( $path );
		return;
	}

	foreach ( scandir( $path ) ?: [] as $entry ) {
		if ( '.' !== $entry && '..' !== $entry ) {
			rl_of_remove_dir( $path . '/' . $entry );
		}
	}

	rmdir( $path );
}

/**
 * Copy the library into $to so it can be loaded as an independent bundled copy.
 */
function rl_of_copy_library( string $from, string $to ): void {
	if ( ! is_dir( $to ) ) {
		mkdir( $to, 0777, true );
	}

	$skip = [ '.', '..', '.git', '.history', 'assets', 'demo', 'tests', 'vendor' ];

	foreach ( scandir( $from ) ?: [] as $entry ) {
		if ( in_array( $entry, $skip, true ) ) {
			continue;
		}

		$source = $from . '/' . $entry;
		$target = $to . '/' . $entry;

		if ( is_dir( $source ) ) {
			rl_of_copy_library( $source, $target );
			continue;
		}

		copy( $source, $target );
	}
}

/**
 * WordPress hook stubs for a probe process: hooks actually run, in priority order.
 */
function rl_of_probe_wp_bootstrap(): string {
	return <<<'PHP'
<?php
define( 'ABSPATH', '/' );
$GLOBALS['probe_hooks'] = [];
$GLOBALS['probe_did']   = [];

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['probe_hooks'][ $hook ][] = [ $callback, $priority ];
	return true;
}

function did_action( $hook ) {
	return $GLOBALS['probe_did'][ $hook ] ?? 0;
}

function do_action( ...$args ) {
	$hook = $args[0];
	$GLOBALS['probe_did'][ $hook ] = ( $GLOBALS['probe_did'][ $hook ] ?? 0 ) + 1;

	$callbacks = $GLOBALS['probe_hooks'][ $hook ] ?? [];
	usort( $callbacks, static function ( $a, $b ) { return $a[1] <=> $b[1]; } );

	foreach ( $callbacks as $callback ) {
		call_user_func_array( $callback[0], array_slice( $args, 1 ) );
	}
}

function apply_filters( $hook, $value, ...$args ) {
	return $value;
}

function sanitize_key( $key ) {
	return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $key ) );
}

PHP;
}

test(
	'the newest copy wins regardless of registration order',
	function () {
		$orders = [
			[ '2.4.0', '2.6.0', '2.5.0' ],
			[ '2.6.0', '2.5.0', '2.4.0' ],
			[ '2.5.0', '2.4.0', '2.6.0' ],
		];

		foreach ( $orders as $index => $order ) {
			$family = 'probe-order-' . $index . '-' . uniqid();

			$loaded = [];
			$winner = null;

			foreach ( $order as $version ) {
				RL_Options_Framework_Loader::register(
					[
						'family'  => $family,
						'version' => $version,
						'file'    => '/bundled/' . $version . '/main.php',
						'classes' => [ 'RL_Nothing_' . $index . '_' ],
						'load'    => static function () use ( &$loaded, $version ) {
							$loaded[] = $version;
						},
					]
				);
			}

			$GLOBALS['rl_of_actions'] = [];
			$winner                   = RL_Options_Framework_Loader::resolve( $family );

			assert_true( is_array( $winner ), 'A winner must be selected.' );
			assert_same( '2.6.0', $winner['version'], 'The newest copy must win for order ' . implode( ',', $order ) . '.' );
			assert_same( [ '2.6.0' ], $loaded, 'Only the winning copy may load.' );

			$reported = array_values(
				array_filter(
					$GLOBALS['rl_of_actions'],
					static function ( $action ) {
						return 'rl_options_framework_duplicate_copy' === $action[0];
					}
				)
			);

			assert_same( count( $order ) - 1, count( $reported ), 'Every losing copy must be reported.' );
			assert_same( '/bundled/2.6.0/main.php', $reported[0][2], 'The report must name the winner.' );
			assert_same( '2.6.0', $reported[0][3] );
		}
	}
);

test(
	'a broken copy falls back to the next newest instead of fataling',
	function () {
		$family = 'probe-broken-' . uniqid();
		$loaded = [];

		RL_Options_Framework_Loader::register(
			[
				'family'  => $family,
				'version' => '2.6.0',
				'file'    => '/bundled/broken-2.6.0/main.php',
				'classes' => [ 'RL_Nothing_Broken_' ],
				'load'    => static function () {
					throw new RuntimeException( 'boom' );
				},
			]
		);

		RL_Options_Framework_Loader::register(
			[
				'family'  => $family,
				'version' => '2.5.0',
				'file'    => '/bundled/stable-2.5.0/main.php',
				'classes' => [ 'RL_Nothing_Broken_' ],
				'load'    => static function () use ( &$loaded ) {
					$loaded[] = '2.5.0';
				},
			]
		);

		$winner = RL_Options_Framework_Loader::resolve( $family );

		assert_same( '2.5.0', $winner['version'], 'A copy that cannot load must not win.' );
		assert_same( [ '2.5.0' ], $loaded );
	}
);

test(
	'a major coexists with the previous major through separate families',
	function () {
		$family_2 = 'probe-major-2-' . uniqid();
		$family_3 = 'probe-major-3-' . uniqid();
		$loaded   = [];

		RL_Options_Framework_Loader::register(
			[
				'family'  => $family_2,
				'version' => '2.6.0',
				'file'    => '/bundled/v2/main.php',
				'classes' => [ 'RL_Major2_' ],
				'load'    => static function () use ( &$loaded ) {
					$loaded[] = '2.6.0';
				},
			]
		);

		RL_Options_Framework_Loader::register(
			[
				'family'  => $family_3,
				'version' => '3.0.0',
				'file'    => '/bundled/v3/main.php',
				'classes' => [ 'RL_Major3_' ],
				'load'    => static function () use ( &$loaded ) {
					$loaded[] = '3.0.0';
				},
			]
		);

		assert_same( '2.6.0', RL_Options_Framework_Loader::resolve( $family_2 )['version'] );
		assert_same( '3.0.0', RL_Options_Framework_Loader::resolve( $family_3 )['version'] );
		assert_same( [ '2.6.0', '3.0.0' ], $loaded, 'Families must not compete with each other.' );
	}
);

test(
	'registering the same copy twice keeps a single entry',
	function () {
		$family = 'probe-dup-' . uniqid();
		$file   = '/bundled/single-' . uniqid() . '/main.php';

		RL_Options_Framework_Loader::register(
			[
				'family'  => $family,
				'version' => '2.6.0',
				'file'    => $file,
				'classes' => [ 'RL_Nothing_Dup_' ],
				'load'    => static function () {},
			]
		);
		RL_Options_Framework_Loader::register(
			[
				'family'  => $family,
				'version' => '2.6.0',
				'file'    => $file,
				'classes' => [ 'RL_Nothing_Dup_' ],
				'load'    => static function () {},
			]
		);

		assert_same( 1, count( RL_Options_Framework_Loader::copies( $family ) ) );
	}
);

test(
	'stub copies in fake directories pick the newest regardless of include order',
	function () {
		$temp = rl_of_temp_dir( 'rlof-stubs' );
		$repo = dirname( __DIR__ );

		$copies = [
			'copy-a' => '2.4.0',
			'copy-b' => '2.6.0',
			'copy-c' => '2.5.0',
		];

		foreach ( $copies as $dir => $version ) {
			mkdir( $temp . '/' . $dir, 0777, true );
			file_put_contents(
				$temp . '/' . $dir . '/main.php',
				"<?php\n"
				. 'require_once ' . var_export( $repo . '/class-rl-options-framework-loader.php', true ) . ";\n"
				. "RL_Options_Framework_Loader::register( [\n"
				. "\t'family'  => 'stub-probe',\n"
				. "\t'version' => " . var_export( $version, true ) . ",\n"
				. "\t'file'    => __FILE__,\n"
				. "\t'classes' => [ 'RL_Stub_' ],\n"
				. "\t'load'    => static function () { echo 'loaded:" . $version . "\\n'; },\n"
				. "] );\n"
				. "RL_Options_Framework_Loader::schedule();\n"
			);
		}

		$orders = [
			[ 'copy-a', 'copy-b', 'copy-c' ],
			[ 'copy-b', 'copy-c', 'copy-a' ],
			[ 'copy-c', 'copy-a', 'copy-b' ],
		];

		try {
			foreach ( $orders as $index => $order ) {
				$probe = $temp . '/probe-' . $index . '.php';

				$requires = '';
				foreach ( $order as $dir ) {
					$requires .= 'require ' . var_export( $temp . '/' . $dir . '/main.php', true ) . ";\n";
				}

				file_put_contents(
					$probe,
					rl_of_probe_wp_bootstrap()
					. $requires
					. "do_action( 'plugins_loaded' );\n"
					. "\$winner = RL_Options_Framework_Loader::winner( 'stub-probe' );\n"
					. "echo 'winner:' . ( \$winner['version'] ?? 'none' ) . \"\\n\";\n"
				);

				$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1' );

				assert_contains( 'winner:2.6.0', $output, 'Order ' . implode( ',', $order ) . ' must resolve to the newest stub.' );
				assert_same( 1, substr_count( $output, 'loaded:' ), 'Exactly one stub copy may load, got: ' . $output );
				assert_contains( 'loaded:2.6.0', $output );
			}
		} finally {
			rl_of_remove_dir( $temp );
		}
	}
);

test(
	'two bundled library copies load one winner, newest first, in either include order',
	function () {
		$temp = rl_of_temp_dir( 'rlof-live' );
		$root = dirname( __DIR__ );

		try {
			rl_of_copy_library( $root, $temp . '/a' );
			rl_of_copy_library( $root, $temp . '/b' );

			// Make copy b the newer build, the way a plugin update would.
			foreach ( [ '/main.php', '/class-rl-options-framework.php' ] as $file ) {
				$contents = (string) file_get_contents( $temp . '/b' . $file );
				$contents = str_replace( "'" . RL_Options_Framework::VERSION . "'", "'9.9.9'", $contents );
				file_put_contents( $temp . '/b' . $file, $contents );
			}

			$orders = [
				[ 'a', 'b' ],
				[ 'b', 'a' ],
			];

			foreach ( $orders as $index => $order ) {
				$probe = $temp . '/probe-live-' . $index . '.php';

				$requires = '';
				foreach ( $order as $dir ) {
					$requires .= 'require ' . var_export( $temp . '/' . $dir . '/main.php', true ) . ";\n";
				}

				file_put_contents(
					$probe,
					rl_of_probe_wp_bootstrap()
					. $requires
					. "do_action( 'plugins_loaded' );\n"
					. "echo 'version:' . ( defined( 'RL_OPTIONS_FRAMEWORK_VERSION' ) ? RL_OPTIONS_FRAMEWORK_VERSION : 'none' ) . \"\\n\";\n"
					. "echo 'loader:' . ( new ReflectionClass( 'RL_Options_Framework' ) )->getFileName() . \"\\n\";\n"
					. "echo 'constant:' . ( defined( 'RL_OPTIONS_FRAMEWORK_FILE' ) ? RL_OPTIONS_FRAMEWORK_FILE : 'none' ) . \"\\n\";\n"
				);

				$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1' );

				$canonical = (string) realpath( $temp );

				assert_contains( 'version:9.9.9', $output, 'Order ' . implode( ',', $order ) . ' must load the newest copy. Output: ' . $output );
				assert_contains( 'loader:' . $canonical . '/b/class-rl-options-framework.php', $output );
				assert_contains( 'constant:' . $canonical . '/b/main.php', $output );
				assert_not_contains( $canonical . '/a/class-rl-options-framework.php', $output );
			}
		} finally {
			rl_of_remove_dir( $temp );
		}
	}
);

test(
	'a host that uses the framework before plugins_loaded resolves the winner',
	function () {
		$temp = rl_of_temp_dir( 'rlof-early' );
		$root = dirname( __DIR__ );

		try {
			rl_of_copy_library( $root, $temp . '/a' );

			$probe = $temp . '/probe-early.php';
			file_put_contents(
				$probe,
				rl_of_probe_wp_bootstrap()
				. 'require ' . var_export( $temp . '/a/main.php', true ) . ";\n"
				. "echo 'deferred:' . ( class_exists( 'RL_Options_Framework', false ) ? 'no' : 'yes' ) . \"\\n\";\n"
				. "echo 'resolved:' . ( class_exists( 'RL_Options_Framework' ) ? 'yes' : 'no' ) . \"\\n\";\n"
				. "echo 'version:' . RL_OPTIONS_FRAMEWORK_VERSION . \"\\n\";\n"
				. "echo 'services:' . ( class_exists( 'RL_Options_Admin_Handler' ) ? 'yes' : 'no' ) . \"\\n\";\n"
			);

			$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1' );

			assert_contains( 'deferred:yes', $output, 'Classes must not be declared at include time. Output: ' . $output );
			assert_contains( 'resolved:yes', $output, 'Touching a framework class must resolve the copy. Output: ' . $output );
			assert_contains( 'version:' . RL_Options_Framework::VERSION, $output );
			assert_contains( 'services:yes', $output );
		} finally {
			rl_of_remove_dir( $temp );
		}
	}
);

test(
	'a copy included after the winner reports instead of fataling',
	function () {
		$temp = rl_of_temp_dir( 'rlof-late' );
		$root = dirname( __DIR__ );

		try {
			rl_of_copy_library( $root, $temp . '/a' );
			rl_of_copy_library( $root, $temp . '/b' );

			$canonical = (string) realpath( $temp );
			$reporter  = "add_action( 'rl_options_framework_duplicate_copy', static function ( \$message ) { echo 'dup:' . \$message . \"\\n\"; } );\n";

			// A second copy included after the winner resolved.
			$probe = $temp . '/probe-late.php';
			file_put_contents(
				$probe,
				rl_of_probe_wp_bootstrap()
				. $reporter
				. 'require ' . var_export( $temp . '/a/main.php', true ) . ";\n"
				. "do_action( 'plugins_loaded' );\n"
				. 'require ' . var_export( $temp . '/b/main.php', true ) . ";\n"
				. "echo 'ok';\n"
			);

			$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $probe ) . ' 2>&1' );

			assert_contains( 'dup:RL Options Framework', $output, 'The late copy must be reported. Output: ' . $output );
			assert_contains( 'ok', $output, 'The late copy must not fatal. Output: ' . $output );

			// Classes declared before any 2.6.0 loader ran (a 2.5.x copy that got there first).
			$legacy = $temp . '/probe-legacy.php';
			file_put_contents(
				$legacy,
				rl_of_probe_wp_bootstrap()
				. $reporter
				. 'require ' . var_export( $temp . '/a/class-rl-logger.php', true ) . ";\n"
				. 'require ' . var_export( $temp . '/a/class-rl-options-framework.php', true ) . ";\n"
				. 'require ' . var_export( $temp . '/b/main.php', true ) . ";\n"
				. "echo 'ok';\n"
			);

			$output = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $legacy ) . ' 2>&1' );

			assert_contains( 'classes are already loaded', $output, 'An older copy loading first must be reported. Output: ' . $output );
			assert_contains( 'ok', $output );
		} finally {
			rl_of_remove_dir( $temp );
		}
	}
);

test(
	'two hosts never collide on actions, handles, transients or routes',
	function () {
		rl_of_reset_state();

		$GLOBALS['rl_of_localized']       = [];
		$GLOBALS['rl_of_enqueued_scripts'] = [];
		$GLOBALS['rl_of_enqueued_styles']  = [];

		$first  = new RL_Options_Framework( [ 'option_name' => 'host_a_settings', 'page_slug' => 'host-a', 'assets_url' => 'https://example.test/a/' ] );
		$second = new RL_Options_Framework( [ 'option_name' => 'host_b_settings', 'page_slug' => 'host-b', 'assets_url' => 'https://example.test/b/' ] );
		$first->init();
		$second->init();

		assert_same( 'rl_of_host_a_settings_save', $first->ajax_action(), 'The default save action must be scoped to the host.' );
		assert_same( 'rl_of_host_b_settings_save', $second->ajax_action() );
		assert_false( $first->nonce_action() === $second->nonce_action() );
		assert_false( $first->provider_action() === $second->provider_action() );
		assert_false( $first->validate_action() === $second->validate_action() );
		assert_false( $first->builder()->save_action() === $second->builder()->save_action() );

		// Asset handles.
		$first->enqueue_assets( 'toplevel_page_host-a' );
		$handles_a = array_merge(
			array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' ),
			array_column( $GLOBALS['rl_of_enqueued_styles'], 0 )
		);

		$GLOBALS['rl_of_enqueued_scripts'] = [];
		$GLOBALS['rl_of_enqueued_styles']  = [];

		$second->enqueue_assets( 'toplevel_page_host-b' );
		$handles_b = array_merge(
			array_column( $GLOBALS['rl_of_enqueued_scripts'], 'handle' ),
			array_column( $GLOBALS['rl_of_enqueued_styles'], 0 )
		);

		assert_true( in_array( 'rl_of_host_a_settings-framework', $handles_a, true ), 'Framework assets must be host-scoped.' );
		assert_true( in_array( 'rl_of_host_b_settings-framework', $handles_b, true ) );

		$framework_handles_a = array_values(
			array_filter(
				$handles_a,
				static function ( $handle ) {
					return 0 === strpos( (string) $handle, 'rl_of_' );
				}
			)
		);
		$framework_handles_b = array_values(
			array_filter(
				$handles_b,
				static function ( $handle ) {
					return 0 === strpos( (string) $handle, 'rl_of_' );
				}
			)
		);

		assert_true( count( $framework_handles_a ) > 0 );
		assert_same( [], array_values( array_intersect( $framework_handles_a, $framework_handles_b ) ), 'Two hosts must not share an asset handle.' );

		// Transient cache keys.
		$first->rest_api()->get_country_subdivisions_data( 'PT' );
		$second->rest_api()->get_country_subdivisions_data( 'PT' );

		assert_true( isset( $GLOBALS['rl_of_transients']['rl_of_host_a_settings_subdivisions_pt'] ), 'Cache keys must be scoped per host.' );
		assert_true( isset( $GLOBALS['rl_of_transients']['rl_of_host_b_settings_subdivisions_pt'] ) );
		assert_false( isset( $GLOBALS['rl_of_transients']['rl_of_subdivisions_pt'] ), 'The unscoped key must not be written anymore.' );

		// REST routes.
		$GLOBALS['rl_of_rest_routes'] = [];

		$legacy_flag = new ReflectionProperty( RL_Options_Rest_Api::class, 'legacy_routes_registered' );
		if ( PHP_VERSION_ID < 80100 ) {
			$legacy_flag->setAccessible( true );
		}
		$legacy_flag->setValue( null, false );

		$first->rest_api()->register_routes();
		$second->rest_api()->register_routes();

		$pairs = [];
		foreach ( $GLOBALS['rl_of_rest_routes'] as $route ) {
			$pairs[] = $route['namespace'] . $route['route'];
		}

		assert_same( count( $pairs ), count( array_unique( $pairs ) ), 'No route may be registered twice.' );
		assert_same( 3, count( array_keys( array_column( $GLOBALS['rl_of_rest_routes'], 'namespace' ), 'rl-options-host_a_settings/v1', true ) ) );
		assert_same( 3, count( array_keys( array_column( $GLOBALS['rl_of_rest_routes'], 'namespace' ), 'rl-options-host_b_settings/v1', true ) ) );
		assert_same( 3, count( array_keys( array_column( $GLOBALS['rl_of_rest_routes'], 'namespace' ), 'rl-options/v1', true ) ), 'The legacy namespace is registered once.' );
	}
);

test(
	'the shared legacy endpoint is answered only by the owning host',
	function () {
		rl_of_reset_state();

		$GLOBALS['rl_of_localized']        = [];
		$GLOBALS['rl_of_enqueued_scripts'] = [];
		$GLOBALS['rl_of_enqueued_styles']  = [];

		$first  = new RL_Options_Framework( [ 'option_name' => 'legacy_a', 'page_slug' => 'legacy-a' ] );
		$second = new RL_Options_Framework( [ 'option_name' => 'legacy_b', 'page_slug' => 'legacy-b' ] );
		$first->init();
		$second->init();

		$second->add_tab( 'general', [ 'label' => 'General' ] );
		$second->add_field( 'general', 'main', [ 'id' => 'second_only', 'type' => 'text', 'label' => 'Second only' ] );

		try {
			$_POST = [
				'nonce'    => 'nonce',
				'field_id' => 'second_only',
			];

			// WordPress calls every callback on the shared hook: the first host must
			// step aside instead of answering for the second one, which would throw
			// an unexpected JSON response here.
			$first->handle_ajax_field_options( true );

			try {
				$second->handle_ajax_field_options( true );
				throw new RuntimeException( 'The owning host must answer.' );
			} catch ( RL_OF_Json_Response $response ) {
				assert_true( $response->success );
				assert_same( 'second_only', $response->payload['field_id'] );
			}
		} finally {
			$_POST = [];
		}
	}
);
