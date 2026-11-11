<?php
/**
 * Storage, import/export and reset tests.
 *
 * @package RL_Options_Framework
 */

function rl_of_seed_fields( RL_Options_Framework $framework ): void {
	$framework->add_tab( 'general', [ 'label' => 'General' ] );
	$framework->add_field( 'general', 'display', [ 'id' => 'columns', 'type' => 'number', 'default' => 3, 'min' => 1, 'max' => 12 ] );
	$framework->add_field( 'general', 'display', [ 'id' => 'layout', 'type' => 'select', 'options' => [ 'grid' => 'Grid', 'list' => 'List' ], 'default' => 'grid' ] );
	$framework->add_field( 'general', 'display', [ 'id' => 'note', 'type' => 'html', 'html' => '<p>Read only</p>' ] );
}

test(
	'display-only fields are never stored',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );

		assert_true( $framework->is_storable_field( [ 'id' => 'columns', 'type' => 'number' ] ) );
		assert_false( $framework->is_storable_field( [ 'id' => 'note', 'type' => 'html' ] ) );
		assert_false( $framework->is_storable_field( [ 'id' => 'help', 'type' => 'info' ] ) );
		assert_false( $framework->is_storable_field( [ 'id' => 'export', 'type' => 'export' ] ) );
		assert_false( $framework->is_storable_field( [ 'id' => 'reset', 'type' => 'reset' ] ) );
		assert_true( $framework->is_storable_field( [ 'id' => 'custom', 'type' => 'html', 'store' => true ] ), 'Per-field opt-in must win.' );
	}
);

test(
	'non-storing types can be extended with a filter',
	function () {
		$framework = rl_of_framework();

		add_rl_of_filter(
			'rl_options_framework_non_storing_field_types',
			function ( $types ) {
				$types[] = 'color_palette_preview';
				return $types;
			}
		);

		assert_false( $framework->is_storable_field( [ 'id' => 'preview', 'type' => 'color_palette_preview' ] ) );
	}
);

test(
	'export produces a versioned JSON document',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );
		update_option( 'rl_test_settings', [ 'columns' => 4, 'layout' => 'list' ] );

		$decoded = json_decode( $framework->export_settings(), true );

		assert_true( is_array( $decoded ) );
		assert_same( RL_Options_Framework::VERSION, $decoded['version'] );
		assert_same( 4, $decoded['settings']['columns'] );
	}
);

test(
	'import sanitizes values against the schema',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );

		$payload = wp_json_encode(
			[
				'settings' => [
					'columns'     => '9',
					'layout'      => 'list',
					'unknown_key' => '<script>alert(1)</script>',
				],
			]
		);

		assert_true( $framework->import_settings( $payload ) );

		$saved = get_option( 'rl_test_settings', [] );
		assert_same( 9, $saved['columns'] );
		assert_same( 'list', $saved['layout'] );
		assert_false( array_key_exists( 'unknown_key', $saved ), 'Unknown keys must be dropped.' );
	}
);

test(
	'import rejects invalid payloads',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );

		$result = $framework->import_settings( 'not json' );
		assert_true( is_wp_error( $result ) );
		assert_same( 'invalid_json', $result->get_error_code() );

		$result = $framework->import_settings( wp_json_encode( [ 'settings' => [ 'nope' => 'x' ] ] ) );
		assert_true( is_wp_error( $result ) );
		assert_same( 'invalid_settings_payload', $result->get_error_code() );
	}
);

test(
	'import rejects values that fail validation',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'display', [ 'id' => 'tone', 'type' => 'select', 'options' => [ 'a' => 'A' ] ] );

		$result = $framework->import_settings( wp_json_encode( [ 'settings' => [ 'tone' => 'nope' ] ] ) );

		assert_true( is_wp_error( $result ) );
		assert_same( 'invalid_settings_payload', $result->get_error_code() );
	}
);

test(
	'reset restores schema defaults and keeps a backup',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );
		update_option( 'rl_test_settings', [ 'columns' => 8, 'layout' => 'list' ] );

		assert_true( $framework->reset_to_defaults() );

		$saved = get_option( 'rl_test_settings', [] );
		assert_same( 3, $saved['columns'] );
		assert_same( 'grid', $saved['layout'] );

		$backup = get_option( 'rl_test_settings_backup', [] );
		assert_same( 8, $backup['settings']['columns'] );

		assert_true( $framework->restore_backup() );
		assert_same( 8, get_option( 'rl_test_settings', [] )['columns'] );
	}
);

test(
	'reset section restores only that section',
	function () {
		$framework = rl_of_framework();
		rl_of_seed_fields( $framework );
		$framework->add_tab( 'advanced', [ 'label' => 'Advanced' ] );
		$framework->add_field( 'advanced', 'extra', [ 'id' => 'unit', 'type' => 'text', 'default' => 'px' ] );

		update_option( 'rl_test_settings', [ 'columns' => 6, 'layout' => 'list', 'unit' => 'em' ] );

		assert_true( $framework->get_storage_service()->reset_section_to_defaults( 'general', 'display' ) );

		$saved = get_option( 'rl_test_settings', [] );
		assert_same( 3, $saved['columns'] );
		assert_same( 'em', $saved['unit'], 'Fields outside the section must be preserved.' );
	}
);
