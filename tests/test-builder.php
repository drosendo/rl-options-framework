<?php
/**
 * RL Builder service tests.
 *
 * @package RL_Options_Framework
 */

/**
 * Collect hook callbacks registered for a hook by a specific object.
 *
 * @param string $hook   Hook name.
 * @param object $object Owning instance.
 */
function rl_of_hook_registered( string $hook, $object ): bool {
	foreach ( $GLOBALS['rl_of_hooks'] as $entry ) {
		if ( $entry[1] !== $hook ) {
			continue;
		}
		if ( is_array( $entry[2] ) && isset( $entry[2][0] ) && $entry[2][0] === $object ) {
			return true;
		}
	}

	return false;
}

test(
	'builder is disabled unless the config flag is set',
	function () {
		$framework = rl_of_framework();
		$builder   = $framework->builder();

		assert_true( $builder instanceof RL_Options_Builder, 'The builder service must always be available.' );
		assert_false( $builder->is_enabled(), 'Builder must default to disabled.' );
		assert_false( rl_of_hook_registered( 'admin_menu', $builder ), 'Disabled builder must not register a menu.' );
		assert_false(
			rl_of_hook_registered( 'wp_ajax_rl_of_rl_test_settings_builder_save', $builder ),
			'Disabled builder must not register its AJAX action.'
		);
	}
);

test(
	'builder registers an instance-scoped menu and AJAX action when enabled',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$builder   = $framework->builder();

		assert_true( $builder->is_enabled() );
		assert_true( rl_of_hook_registered( 'admin_menu', $builder ) );
		assert_true( rl_of_hook_registered( 'admin_enqueue_scripts', $builder ) );
		assert_true( rl_of_hook_registered( 'wp_ajax_rl_of_rl_test_settings_builder_save', $builder ) );
		assert_same( 'rl_of_rl_test_settings_builder_save', $builder->save_action() );
		assert_same( 'rl_test_settings_builder_draft', $builder->draft_key() );
	}
);

test(
	'builder derives its page slug and honours an override',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		assert_same( 'rl-test-settings-builder', $framework->builder()->page_slug() );

		$framework = rl_of_framework( [ 'builder' => true, 'builder_page_slug' => 'My Builder!!' ] );
		assert_same( 'mybuilder', $framework->builder()->page_slug(), 'The slug must be sanitized with sanitize_key().' );
	}
);

test(
	'builder registers the submenu next to the options page',
	function () {
		$framework = rl_of_framework( [ 'builder' => true, 'parent_menu' => 'options-general.php' ] );
		$framework->builder()->register_menu();

		assert_same( 1, count( $GLOBALS['rl_of_menu_pages'] ) );
		$page = $GLOBALS['rl_of_menu_pages'][0];

		assert_same( 'options-general.php', $page['parent'] );
		assert_same( 'rl-test-settings-builder', $page['slug'] );
		assert_same( 'manage_options', $page['capability'] );
		assert_true( is_array( $page['callback'] ) && $page['callback'][1] === 'render_page' );
	}
);

test(
	'builder localizes its model on its own screen only',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$builder   = $framework->builder();

		$builder->enqueue_assets( 'options-general_page_something-else' );
		assert_false( isset( $GLOBALS['rl_of_localized']['rl_of_rl_test_settings-builder-script'] ), 'Assets must not load on other screens.' );

		$builder->enqueue_assets( 'admin_page_rl-test-settings-builder' );
		assert_true( isset( $GLOBALS['rl_of_localized']['rl_of_rl_test_settings-builder-script']['rlBuilder'] ), 'Assets must load on the builder screen.' );

		$data = $GLOBALS['rl_of_localized']['rl_of_rl_test_settings-builder-script']['rlBuilder'];

		foreach ( [ 'nonce', 'saveAction', 'ajaxUrl', 'optionName', 'draft', 'currentTabs', 'catalog', 'operators' ] as $key ) {
			assert_true( array_key_exists( $key, $data ), 'Missing localized key: ' . $key );
		}

		assert_same( 'rl_of_rl_test_settings_builder_save', $data['saveAction'] );
		assert_same( [ 'tabs' => [] ], $data['draft'] );
		assert_true( is_array( $data['currentTabs'] ) );

		$catalog_types = array_keys( $data['catalog']['types'] );
		assert_true( count( $catalog_types ) >= 45, 'The palette must expose the full field catalogue.' );
		assert_true( in_array( 'typography', $catalog_types, true ) );
		assert_true( in_array( 'icon_select', $catalog_types, true ) );
		assert_true( isset( $data['operators']['contains'] ) );
	}
);

test(
	'builder exports the live schema as a JS model',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );

		$framework->add_tab( 'general', [ 'label' => 'General', 'priority' => 5 ] );
		$framework->add_section( 'general', 'main', [ 'title' => 'Main', 'accordion' => true ] );
		$framework->add_field(
			'general',
			'main',
			[
				'id'         => 'mode',
				'type'       => 'select',
				'label'      => 'Mode',
				'default'    => 'auto',
				'options'    => [
					'auto'   => 'Automatic',
					'manual' => 'Manual',
				],
				'conditions' => [
					'relation' => 'AND',
					'rules'    => [
						[ 'field' => 'enabled', 'operator' => 'equals', 'value' => '1' ],
					],
				],
			]
		);

		$framework->builder()->enqueue_assets( 'admin_page_rl-test-settings-builder' );
		$data = $GLOBALS['rl_of_localized']['rl_of_rl_test_settings-builder-script']['rlBuilder'];

		$exported = array_values(
			array_filter(
				$data['currentTabs'],
				static function ( $tab ) {
					return 'general' === $tab['id'];
				}
			)
		);

		assert_same( 1, count( $exported ), 'The general tab must be exported.' );
		$tab = $exported[0];

		assert_same( 'general', $tab['id'] );
		assert_same( 'General', $tab['label'] );
		assert_same( 5, $tab['priority'] );
		assert_same( 'main', $tab['sections'][0]['id'] );
		assert_true( $tab['sections'][0]['accordion'] );

		$field = $tab['sections'][0]['fields'][0];
		assert_same( 'mode', $field['id'] );
		assert_same( 'select', $field['type'] );
		assert_same( 'auto', $field['default'] );
		assert_same( [ [ 'auto', 'Automatic' ], [ 'manual', 'Manual' ] ], $field['options'] );
		assert_same( 'AND', $field['conditions']['relation'] );
		assert_same( 'enabled', $field['conditions']['rules'][0]['field'] );
		assert_same( 'equals', $field['conditions']['rules'][0]['operator'] );
		assert_same( '1', $field['conditions']['rules'][0]['value'] );
	}
);

test(
	'builder sanitize_schema whitelists keys and normalizes conditions',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$schema    = $framework->builder()->sanitize_schema(
			[
				'junk' => 'nope',
				'tabs' => [
					'not-an-array',
					[
						'id'            => 'General Tab',
						'label'         => '<b>General</b>',
						'priority'      => '7',
						'unexpected'    => 'drop me',
						'conditions'    => [
							'relation' => 'or',
							'rules'    => [
								[ 'field' => 'Mode', 'operator' => 'equals', 'value' => 'auto' ],
								[ 'operator' => 'equals', 'value' => 'ignored' ],
							],
						],
						'sections' => [
							[
								'id'          => 'main',
								'title'       => 'Main',
								'accordion'   => '1',
								'weird'       => true,
								'conditions'  => [ 'relation' => 'AND', 'rules' => [] ],
								'fields'      => [
									[
										'id'          => 'headline',
										'type'        => 'text',
										'label'       => 'Headline',
										'default'     => 'Hello',
										'width'       => 'half',
										'options'     => [ [ 'a', 'A' ], 'junk' ],
										'min'         => '2',
										'required_if' => [
											[ 'field' => 'show', 'operator' => 'equals', 'value' => '1' ],
										],
										'conditions'  => [
											'relation' => 'AND',
											'rules'    => [ [ 'field' => 'enabled', 'operator' => 'truthy' ] ],
										],
										'rogue'       => 'drop me',
									],
								],
							],
						],
					],
				],
			]
		);

		assert_same( [ 'tabs' ], array_keys( $schema ), 'Only the tabs key may survive.' );
		assert_same( 1, count( $schema['tabs'] ), 'Non-array tabs must be dropped.' );

		$tab = $schema['tabs'][0];
		assert_same( 'generaltab', $tab['id'] );
		assert_same( 'General', $tab['label'] );
		assert_same( 7, $tab['priority'] );
		assert_false( array_key_exists( 'unexpected', $tab ), 'Unknown tab keys must be dropped.' );
		assert_same( 'OR', $tab['conditions']['relation'] );
		assert_same( 1, count( $tab['conditions']['rules'] ), 'Rules without a field must be dropped.' );
		assert_same( 'mode', $tab['conditions']['rules'][0]['field'] );

		$section = $tab['sections'][0];
		assert_false( array_key_exists( 'weird', $section ) );
		assert_true( $section['accordion'] );

		$field = $section['fields'][0];
		assert_false( array_key_exists( 'rogue', $field ) );
		assert_same( 'half', $field['width'] );
		assert_same( [ [ 'a', 'A' ] ], $field['options'], 'Non-array options must be dropped.' );
		assert_same( '2', $field['min'] );
		assert_same( 'show', $field['required_if'][0]['field'] );
		assert_same( 'enabled', $field['conditions']['rules'][0]['field'] );
		assert_same( 'truthy', $field['conditions']['rules'][0]['operator'] );
	}
);

test(
	'builder save persists a sanitized draft',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$builder   = $framework->builder();

		$_POST = [
			'nonce'  => 'nonce',
			'schema' => wp_json_encode(
				[
					'tabs' => [
						[
							'id'       => 'general',
							'label'    => 'General',
							'sections' => [
								[ 'id' => 'main', 'title' => 'Main', 'fields' => [ [ 'id' => 'headline', 'type' => 'text' ] ] ],
							],
						],
					],
				]
			),
		];

		$error = null;
		try {
			$builder->handle_save();
		} catch ( RL_OF_Json_Response $response ) {
			$error = $response;
		} finally {
			$_POST = [];
		}

		assert_true( $error instanceof RL_OF_Json_Response, 'handle_save() must respond with JSON.' );
		assert_true( $error->success, 'Saving must succeed.' );
		assert_same( 1, $error->payload['tabs'] );

		$stored = $builder->get_draft();
		assert_same( 1, count( $stored['tabs'] ) );
		assert_same( 'general', $stored['tabs'][0]['id'] );
		assert_same( 'headline', $stored['tabs'][0]['sections'][0]['fields'][0]['id'] );
	}
);

test(
	'builder save rejects a missing nonce and malformed payloads',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$builder   = $framework->builder();

		$cases = [
			'missing nonce'  => [ 'schema' => '{"tabs":[]}' ],
			'bad payload'    => [ 'nonce' => 'nonce', 'schema' => 'not-json' ],
			'missing schema' => [ 'nonce' => 'nonce' ],
			'tabs not array' => [ 'nonce' => 'nonce', 'schema' => '{"tabs":"nope"}' ],
		];

		foreach ( $cases as $label => $post ) {
			$_POST = $post;
			$error = null;

			try {
				$builder->handle_save();
			} catch ( RL_OF_Json_Response $response ) {
				$error = $response;
			} finally {
				$_POST = [];
			}

			assert_true( $error instanceof RL_OF_Json_Response, $label . ': expected a JSON response.' );
			assert_false( $error->success, $label . ': expected a failure response.' );
		}

		assert_same( [ 'tabs' => [] ], $builder->get_draft(), 'Rejected payloads must not be stored.' );
	}
);

test(
	'builder page renders the shell and blocks users without the capability',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );

		ob_start();
		$framework->builder()->render_page();
		$html = ob_get_clean();

		assert_contains( 'id="rl-builder"', $html );
		assert_contains( 'data-builder-canvas', $html );
		assert_contains( 'data-builder-palette', $html );
		assert_contains( 'data-builder-inspector', $html );
		assert_contains( 'data-builder-code', $html );
		assert_contains( 'data-builder-action="export"', $html );
	}
);

test(
	'builder page denies users without the configured capability',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );

		$GLOBALS['rl_of_capabilities'] = [];
		$message                       = '';

		try {
			$framework->builder()->render_page();
		} catch ( RuntimeException $exception ) {
			$message = $exception->getMessage();
		} finally {
			unset( $GLOBALS['rl_of_capabilities'] );
		}

		assert_contains( 'wp_die', $message );
		assert_contains( 'not allowed', $message );
	}
);

test(
	'builder registers a field-preview AJAX action when enabled',
	function () {
		$framework = rl_of_framework( [ 'builder' => true ] );
		$builder   = $framework->builder();

		assert_same( 'rl_of_rl_test_settings_builder_field', $builder->field_action() );
		assert_true(
			rl_of_hook_registered( 'wp_ajax_rl_of_rl_test_settings_builder_field', $builder ),
			'The preview endpoint must be registered on the builder screen.'
		);

		$framework = rl_of_framework();
		assert_false(
			rl_of_hook_registered( 'wp_ajax_rl_of_rl_test_settings_builder_field', $framework->builder() ),
			'A disabled builder must not expose the preview endpoint.'
		);
	}
);

test(
	'render_single_field() returns the real field markup for a definition',
	function () {
		$framework = rl_of_framework();
		$renderer  = new RL_Options_Render_Service( $framework );

		$html = $renderer->render_single_field(
			[
				'id'      => 'preview_text',
				'type'    => 'text',
				'label'   => 'Preview me',
				'default' => 'hello',
			]
		);

		assert_contains( 'rl-field', $html );
		assert_contains( 'rl-field-control', $html );
		assert_contains( 'Preview me', $html );
		assert_contains( 'value="hello"', $html );
	}
);

test(
	'builder preview endpoint renders the posted field definition',
	function () {
		$framework                                = rl_of_framework( [ 'builder' => true ] );
		$_POST['nonce']                           = 'nonce';
		$_POST['field']                           = wp_json_encode(
			[
				'id'      => 'preview_select',
				'type'    => 'select',
				'label'   => 'Pick one',
				'default' => 'b',
				'options' => [
					[ 'a', 'Alpha' ],
					[ 'b', 'Beta' ],
				],
			]
		);

		$response = null;

		try {
			$framework->builder()->handle_render_field();
		} catch ( RL_OF_Json_Response $json ) {
			$response = $json;
		} finally {
			unset( $_POST['nonce'], $_POST['field'] );
		}

		assert_true( $response instanceof RL_OF_Json_Response, 'The endpoint must answer with JSON.' );
		assert_true( $response->success, 'A valid payload must succeed.' );
		assert_contains( 'rl-field-select', $response->payload['html'] );
		assert_contains( 'Pick one', $response->payload['html'] );
		assert_contains( 'Beta', $response->payload['html'] );
	}
);

test(
	'builder preview endpoint rejects fields without an id or type',
	function () {
		$framework      = rl_of_framework( [ 'builder' => true ] );
		$_POST['nonce'] = 'nonce';
		$_POST['field'] = wp_json_encode( [ 'label' => 'No type' ] );

		$response = null;

		try {
			$framework->builder()->handle_render_field();
		} catch ( RL_OF_Json_Response $json ) {
			$response = $json;
		} finally {
			unset( $_POST['nonce'], $_POST['field'] );
		}

		assert_true( $response instanceof RL_OF_Json_Response );
		assert_false( $response->success, 'An incomplete field must be rejected.' );
	}
);

test(
	'builder preview endpoint renders a batch of fields in one request',
	function () {
		$framework      = rl_of_framework( [ 'builder' => true ] );
		$_POST['nonce'] = 'nonce';
		$_POST['fields'] = wp_json_encode(
			[
				[
					'id'    => 'batch_text',
					'type'  => 'text',
					'label' => 'Batch text',
				],
				[
					'id'      => 'batch_toggle',
					'type'    => 'toggle',
					'label'   => 'Batch toggle',
					'default' => '1',
				],
			]
		);

		$response = null;

		try {
			$framework->builder()->handle_render_field();
		} catch ( RL_OF_Json_Response $json ) {
			$response = $json;
		} finally {
			unset( $_POST['nonce'], $_POST['fields'] );
		}

		assert_true( $response instanceof RL_OF_Json_Response );
		assert_true( $response->success );
		assert_true( isset( $response->payload['fields']['batch_text'] ), 'The batch must be keyed by field id.' );
		assert_true( isset( $response->payload['fields']['batch_toggle'] ) );
		assert_contains( 'Batch text', $response->payload['fields']['batch_text'] );
		assert_contains( 'rl-field-toggle', $response->payload['fields']['batch_toggle'] );
	}
);
