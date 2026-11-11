<?php
/**
 * Dependency-free test runner.
 *
 * Usage: php tests/run.php
 *
 * @package RL_Options_Framework
 */

require_once __DIR__ . '/bootstrap.php';

$GLOBALS['rl_of_results'] = [ 'pass' => 0, 'fail' => 0, 'failures' => [] ];

function test( string $name, callable $callback ): void {
	try {
		$callback();
		$GLOBALS['rl_of_results']['pass']++;
		echo "  \033[32mok\033[0m   {$name}\n";
	} catch ( Throwable $e ) {
		$GLOBALS['rl_of_results']['fail']++;
		$GLOBALS['rl_of_results']['failures'][] = $name;
		echo "  \033[31mFAIL\033[0m {$name}\n";
		echo '       ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() . "\n";
	}
}

function assert_true( $condition, string $message = 'Expected condition to be true.' ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function assert_false( $condition, string $message = 'Expected condition to be false.' ): void {
	if ( $condition ) {
		throw new RuntimeException( $message );
	}
}

function assert_same( $expected, $actual, string $message = '' ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException(
			( $message !== '' ? $message . ' ' : '' ) .
			'Expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true )
		);
	}
}

function assert_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( false === strpos( $haystack, $needle ) ) {
		throw new RuntimeException( ( $message !== '' ? $message . ' ' : '' ) . "Expected to find '{$needle}'." );
	}
}

function assert_not_contains( string $needle, string $haystack, string $message = '' ): void {
	if ( false !== strpos( $haystack, $needle ) ) {
		throw new RuntimeException( ( $message !== '' ? $message . ' ' : '' ) . "Did not expect to find '{$needle}'." );
	}
}

/**
 * Build an initialized framework instance for a test.
 */
function rl_of_framework( array $config = [] ): RL_Options_Framework {
	rl_of_reset_state();
	remove_rl_of_filters();
	$GLOBALS['rl_of_localized']        = [];
	$GLOBALS['rl_of_enqueued_scripts'] = [];
	$GLOBALS['rl_of_enqueued_styles']  = [];

	$config = array_merge(
		[
			'option_name'       => 'rl_test_settings',
			'form_field_prefix' => 'rl_test',
			'page_slug'         => 'rl-test-settings',
			'menu_title'        => 'RL Test',
			'page_title'        => 'RL Test',
			'text_domain'       => 'rl-options-framework',
			'assets_url'        => 'https://example.test/assets/',
		],
		$config
	);

	$framework = new RL_Options_Framework( $config );
	$framework->init();

	return $framework;
}

$test_files = glob( __DIR__ . '/test-*.php' ) ?: [];
sort( $test_files );

foreach ( $test_files as $file ) {
	echo "\n" . basename( $file ) . "\n";
	require $file;
}

$results = $GLOBALS['rl_of_results'];
$total   = $results['pass'] + $results['fail'];

echo "\n" . str_repeat( '-', 60 ) . "\n";
printf( "%d tests, %d passed, %d failed\n", $total, $results['pass'], $results['fail'] );

if ( $results['fail'] > 0 ) {
	echo "\nFailed:\n";
	foreach ( $results['failures'] as $failure ) {
		echo '  - ' . $failure . "\n";
	}
	exit( 1 );
}

echo "All tests passed.\n";
exit( 0 );
