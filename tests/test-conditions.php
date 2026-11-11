<?php
/**
 * Condition engine tests (conditions schema + legacy show_if alias).
 *
 * @package RL_Options_Framework
 */

test(
	'legacy show_if on a tab maps onto conditions',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab(
			'general',
			[
				'label'   => 'General',
				'show_if' => [ 'field' => 'enable_svi', 'value' => true ],
			]
		);

		$tabs = $framework->get_tabs();
		assert_true( ! empty( $tabs['general']['conditions']['rules'] ) );

		$hidden = $framework->filter_tabs_by_conditions( $tabs, [ 'enable_svi' => false ] );
		assert_true( ! empty( $hidden['general']['_hidden'] ), 'Tab should be hidden when the dependency is off.' );

		$visible = $framework->filter_tabs_by_conditions( $tabs, [ 'enable_svi' => true ] );
		assert_true( empty( $visible['general']['_hidden'] ), 'Tab should be visible when the dependency is on.' );
	}
);

test(
	'legacy show_if tolerates toggle values stored as 1/0/empty string',
	function () {
		$framework = rl_of_framework();
		$framework->add_tab( 'general', [ 'label' => 'General', 'show_if' => [ 'field' => 'flag', 'value' => true ] ] );
		$tabs = $framework->get_tabs();

		assert_true( empty( $framework->filter_tabs_by_conditions( $tabs, [ 'flag' => '1' ] )['general']['_hidden'] ) );
		assert_true( ! empty( $framework->filter_tabs_by_conditions( $tabs, [ 'flag' => '0' ] )['general']['_hidden'] ) );
		assert_true( ! empty( $framework->filter_tabs_by_conditions( $tabs, [ 'flag' => '' ] )['general']['_hidden'] ) );
	}
);

test(
	'legacy show_if on a field maps onto conditions',
	function () {
		$framework = rl_of_framework();
		$framework->add_field(
			'general',
			'display',
			[
				'id'      => 'width',
				'type'    => 'text',
				'show_if' => [ 'field' => 'mode', 'value' => 'grid' ],
			]
		);

		$tabs = $framework->get_tabs();
		$field = $tabs['general']['sections']['display']['fields']['width'];

		assert_true( ! empty( $field['conditions']['rules'] ) );
		assert_same( 'mode', $field['conditions']['rules'][0]['field'] );
	}
);

test(
	'native conditions support nested AND/OR groups',
	function () {
		$framework = rl_of_framework();
		$framework->add_field(
			'general',
			'display',
			[
				'id'         => 'advanced',
				'type'       => 'text',
				'conditions' => [
					'relation' => 'OR',
					'rules'    => [
						[ 'field' => 'mode', 'operator' => 'equals', 'value' => 'grid' ],
						[
							'relation' => 'AND',
							'rules'    => [
								[ 'field' => 'mode', 'operator' => 'equals', 'value' => 'list' ],
								[ 'field' => 'compact', 'operator' => 'equals', 'value' => true ],
							],
						],
					],
				],
			]
		);

		$tabs  = $framework->get_tabs();
		$field = $tabs['general']['sections']['display']['fields']['advanced'];

		assert_same( 'OR', $field['conditions']['relation'] );
		assert_same( 2, count( $field['conditions']['rules'] ) );
		assert_same( 'AND', $field['conditions']['rules'][1]['relation'] );
	}
);

test(
	'condition comparisons coerce numeric and boolean types',
	function () {
		$projection = new ReflectionMethod( RL_Options_Schema_Manager::class, 'evaluate_condition_group' );
		if ( PHP_VERSION_ID < 80100 ) {
			$projection->setAccessible( true );
		}

		$framework = rl_of_framework();
		$manager   = new RL_Options_Schema_Manager( $framework );

		$group = [
			'relation' => 'AND',
			'rules'    => [ [ 'field' => 'columns', 'operator' => 'equals', 'value' => 3 ] ],
		];

		assert_true( $projection->invoke( $manager, $group, [ 'columns' => '3' ] ), 'Stored "3" must equal int 3.' );
		assert_true( $projection->invoke( $manager, $group, [ 'columns' => 3 ] ) );
		assert_true( ! $projection->invoke( $manager, $group, [ 'columns' => '4' ] ) );

		$comparison = new ReflectionMethod( RL_Options_Schema_Manager::class, 'values_equal' );
		if ( PHP_VERSION_ID < 80100 ) {
			$comparison->setAccessible( true );
		}
		assert_true( $comparison->invoke( $manager, '1', true ) );
		assert_true( $comparison->invoke( $manager, '', false ) );
		assert_true( $comparison->invoke( $manager, '10', 10.0 ) );
		assert_true( ! $comparison->invoke( $manager, 'abc', 0 ) );
	}
);

test(
	'condition operators are enforced',
	function () {
		$projection = new ReflectionMethod( RL_Options_Schema_Manager::class, 'evaluate_condition_group' );
		if ( PHP_VERSION_ID < 80100 ) {
			$projection->setAccessible( true );
		}

		$framework = rl_of_framework();
		$manager   = new RL_Options_Schema_Manager( $framework );

		$in = [
			'relation' => 'AND',
			'rules'    => [ [ 'field' => 'mode', 'operator' => 'in', 'value' => [ 'grid', 'masonry' ] ] ],
		];
		assert_true( $projection->invoke( $manager, $in, [ 'mode' => 'grid' ] ) );
		assert_true( ! $projection->invoke( $manager, $in, [ 'mode' => 'list' ] ) );

		$greater = [
			'relation' => 'AND',
			'rules'    => [ [ 'field' => 'columns', 'operator' => '>=', 'value' => 3 ] ],
		];
		assert_true( $projection->invoke( $manager, $greater, [ 'columns' => '4' ] ) );
		assert_true( ! $projection->invoke( $manager, $greater, [ 'columns' => '2' ] ) );
	}
);

test(
	'tabs supplied through the framework_tabs filter are normalized too',
	function () {
		$framework = rl_of_framework();

		add_rl_of_filter(
			'rl_test_settings_framework_tabs',
			function ( $tabs ) {
				$tabs['filtered'] = [
					'label'    => 'Filtered',
					'show_if'  => [ 'field' => 'flag', 'value' => true ],
					'sections' => [
						'body' => [
							'id'     => 'body',
							'fields' => [
								'child' => [
									'id'      => 'child',
									'type'    => 'text',
									'show_if' => [ 'field' => 'mode', 'value' => 'x' ],
								],
							],
						],
					],
				];

				return $tabs;
			}
		);

		$tabs = $framework->get_tabs();

		assert_true( ! empty( $tabs['filtered']['conditions']['rules'] ), 'Tab-level show_if must be normalized.' );
		assert_same( 'flag', $tabs['filtered']['conditions']['rules'][0]['field'] );
		assert_true( ! empty( $tabs['filtered']['sections']['body']['fields']['child']['conditions']['rules'] ), 'Field-level show_if must be normalized.' );

		$hidden = $framework->filter_tabs_by_conditions( $tabs, [ 'flag' => false ] );
		assert_true( ! empty( $hidden['filtered']['_hidden'] ) );
	}
);

test(
	'visibility_rules is accepted as a legacy alias for conditions',
	function () {
		$framework = rl_of_framework();
		$framework->add_field(
			'general',
			'display',
			[
				'id'              => 'advanced',
				'type'            => 'text',
				'visibility_rules' => [ [ 'field' => 'mode', 'operator' => 'equals', 'value' => 'grid' ] ],
			]
		);

		$tabs  = $framework->get_tabs();
		$field = $tabs['general']['sections']['display']['fields']['advanced'];

		assert_true( ! empty( $field['conditions']['rules'] ) );
		assert_same( 'mode', $field['conditions']['rules'][0]['field'] );
	}
);
