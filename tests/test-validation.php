<?php
/**
 * Validation and sanitization tests.
 *
 * @package RL_Options_Framework
 */

test(
	'array payloads are rejected instead of raising a TypeError',
	function () {
		$framework = rl_of_framework();

		$error = '';
		$valid = $framework->validate_field_value(
			[ 'id' => 'title', 'type' => 'text', 'maxlength' => 5 ],
			[ 'injected' ],
			$error
		);

		assert_false( $valid );
		assert_contains( 'invalid', strtolower( $error ) );
		assert_same( '', $framework->sanitize_field_value( [ 'id' => 'title', 'type' => 'text' ], [ 'injected' ] ) );
	}
);

test(
	'array payloads are rejected by the text and textarea renderers directly',
	function () {
		$error = '';

		assert_false( ( new RL_Field_Text() )->validate( [ 'id' => 'a', 'type' => 'text', 'pattern' => '/^[a-z]+$/' ], [ 'x' ], $error ) );
		assert_false( ( new RL_Field_Textarea() )->validate( [ 'id' => 'b', 'type' => 'textarea', 'maxlength' => 5 ], [ 'x' ], $error ) );
	}
);

test(
	'multiselect keeps array values',
	function () {
		$framework = rl_of_framework();
		$field     = [ 'id' => 'tags', 'type' => 'multiselect', 'options' => [ 'a' => 'A', 'b' => 'B', 'c' => 'C' ] ];

		$error = '';
		assert_true( $framework->validate_field_value( $field, [ 'a', 'c' ], $error ), $error );
		assert_same( [ 'a', 'c' ], $framework->sanitize_field_value( $field, [ 'a', 'c', 'zzz' ] ) );
	}
);

test(
	'required and required_if rules are enforced',
	function () {
		$framework = rl_of_framework();

		$error = '';
		assert_false( $framework->validate_field_value( [ 'id' => 'name', 'type' => 'text', 'required' => true ], '', $error ) );
		assert_contains( 'required', strtolower( $error ) );

		$field = [
			'id'          => 'vat',
			'type'        => 'text',
			'required_if' => [ 'field' => 'country', 'operator' => 'equals', 'value' => 'PT' ],
		];

		$framework->set_validation_context( [ 'country' => 'PT' ] );
		$error = '';
		assert_false( $framework->validate_field_value( $field, '', $error ) );

		$framework->set_validation_context( [ 'country' => 'ES' ] );
		$error = '';
		assert_true( $framework->validate_field_value( $field, '', $error ) );
	}
);

test(
	'number fields clamp to min and max',
	function () {
		$framework = rl_of_framework();
		$field     = [ 'id' => 'cols', 'type' => 'number', 'min' => 1, 'max' => 10, 'default' => 3 ];

		assert_same( 1, $framework->prepare_value_for_validation( $field, '0' ) );
		assert_same( 10, $framework->prepare_value_for_validation( $field, '99' ) );
		assert_same( 7, $framework->sanitize_field_value( $field, '7' ) );
		assert_same( 3, $framework->sanitize_field_value( $field, '' ), 'Empty input falls back to the default.' );
	}
);

test(
	'select sanitization never stores a value outside the option list',
	function () {
		$framework = rl_of_framework();
		$field     = [ 'id' => 'layout', 'type' => 'select', 'options' => [ 'grid' => 'Grid', 'list' => 'List' ], 'default' => 'grid' ];

		assert_same( 'list', $framework->sanitize_field_value( $field, 'list' ) );
		assert_same( 'grid', $framework->sanitize_field_value( $field, 'bogus' ) );

		$no_valid_default = [ 'id' => 'layout', 'type' => 'select', 'options' => [ 'grid' => 'Grid' ], 'default' => 'missing' ];
		assert_same( '', $framework->sanitize_field_value( $no_valid_default, 'bogus' ) );
	}
);

test(
	'typed aliases expand into validated base types',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'contact', [ 'id' => 'email', 'type' => 'email', 'label' => 'Email' ] );

		$tabs  = $framework->get_tabs();
		$field = $tabs['general']['sections']['contact']['fields']['email'];

		assert_same( 'text', $field['type'] );
		assert_same( 'email', $field['type_alias'] );

		$error = '';
		assert_true( $framework->validate_field_value( $field, 'user@example.com', $error ), $error );
	}

);

test(
	'typed alias validation rejects malformed values',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'contact', [ 'id' => 'email', 'type' => 'email' ] );

		$tabs  = $framework->get_tabs();
		$field = $tabs['general']['sections']['contact']['fields']['email'];

		$error = '';
		assert_false( $framework->validate_field_value( $field, 'not-an-email', $error ) );
	}
);

test(
	'pattern normalization anchors non-delimited patterns',
	function () {
		$framework = rl_of_framework();
		$framework->add_field( 'general', 'misc', [ 'id' => 'postcode', 'type' => 'text', 'pattern' => '[0-9]{4}-[0-9]{3}' ] );

		$tabs  = $framework->get_tabs();
		$field = $tabs['general']['sections']['misc']['fields']['postcode'];

		assert_same( '/^[0-9]{4}-[0-9]{3}$/', $field['pattern'] );

		$error = '';
		assert_true( $framework->validate_field_value( $field, '1000-001', $error ) );
		assert_false( $framework->validate_field_value( $field, 'x1000-001x', $error ) );
	}
);

test(
	'required_if implements every documented operator',
	function () {
		$framework = rl_of_framework();
		$processor = $framework->get_field_processor();

		// equals / not_equals are type tolerant
		assert_true( $processor->match_dependency_rule( '3', 'equals', 3 ) );
		assert_true( $processor->match_dependency_rule( '1', '==', true ) );
		assert_true( $processor->match_dependency_rule( '', 'falsy', null ) );
		assert_true( $processor->match_dependency_rule( 'a', 'not_equals', 'b' ) );

		// in / not_in
		assert_true( $processor->match_dependency_rule( 'b', 'in', [ 'a', 'b' ] ) );
		assert_false( $processor->match_dependency_rule( 'c', 'in', [ 'a', 'b' ] ) );
		assert_true( $processor->match_dependency_rule( 'c', 'not_in', [ 'a', 'b' ] ) );

		// empty / not_empty
		assert_true( $processor->match_dependency_rule( '', 'empty', true ) );
		assert_true( $processor->match_dependency_rule( 'x', 'not_empty', true ) );

		// contains (string + array)
		assert_true( $processor->match_dependency_rule( 'hello world', 'contains', 'world' ) );
		assert_false( $processor->match_dependency_rule( 'hello', 'contains', 'world' ) );
		assert_true( $processor->match_dependency_rule( [ 'a', 'b' ], 'contains', 'b' ) );

		// match (pattern with or without delimiters)
		assert_true( $processor->match_dependency_rule( 'user@example.com', 'match', '^[^@]+@[^@]+$' ) );
		assert_false( $processor->match_dependency_rule( 'nope', 'match', '^[^@]+@[^@]+$' ) );
		assert_true( $processor->match_dependency_rule( 'abc-123', 'match', '/^[a-z]+-\d+$/' ) );

		// truthy
		assert_true( $processor->match_dependency_rule( '1', 'truthy', true ) );
		assert_false( $processor->match_dependency_rule( '', 'truthy', true ) );
	}
);

test(
	'required_if honours scalar and list rule shapes',
	function () {
		$framework = rl_of_framework();
		$field     = [
			'id'          => 'vat',
			'type'        => 'text',
			'required_if' => [
				[ 'field' => 'country', 'operator' => 'equals', 'value' => 'PT' ],
				[ 'field' => 'company', 'operator' => 'truthy' ],
			],
		];

		$parent = new ReflectionMethod( RL_Options_Field_Processor::class, 'is_required_by_rules' );
		if ( PHP_VERSION_ID < 80100 ) {
			$parent->setAccessible( true );
		}

		assert_true( $parent->invoke( $framework->get_field_processor(), $field['required_if'], [ 'country' => 'PT', 'company' => true ] ) );
		assert_false( $parent->invoke( $framework->get_field_processor(), $field['required_if'], [ 'country' => 'ES', 'company' => true ] ) );

		$single = [ 'field' => 'country', 'operator' => 'equals', 'value' => 'PT' ];
		assert_true( $parent->invoke( $framework->get_field_processor(), $single, [ 'country' => 'PT' ] ) );
	}
);

test(
	'blank optional numbers do not abort the settings save',
	function () {
		$framework = rl_of_framework();
		$error     = '';

		$number = [ 'id' => 'limit', 'type' => 'number', 'min' => 1, 'max' => 10 ];
		assert_true( $framework->validate_field_value( $number, '', $error ), 'A blank optional number must validate.' );
		assert_same( '', $error );
		assert_true( $framework->validate_field_value( $number, null, $error ) );

		assert_true( $framework->validate_field_value( [ 'id' => 'ratio', 'type' => 'slider' ], '', $error ), 'A blank slider must validate.' );

		$error = '';
		assert_false( $framework->validate_field_value( $number, 'abc', $error ), 'Non-numeric input must still fail.' );
		assert_contains( 'valid number', $error );
	}
);

test(
	'blank required numbers still report the required error',
	function () {
		$framework = rl_of_framework();
		$error     = '';

		assert_false( $framework->validate_field_value( [ 'id' => 'limit', 'type' => 'number', 'required' => true ], '', $error ) );
		assert_contains( 'required', strtolower( $error ) );
	}
);

test(
	'number fields honour the fallback value',
	function () {
		$framework = rl_of_framework();

		$field = [ 'id' => 'qty', 'type' => 'number', 'default' => 5, 'fallback' => 2, 'min' => 0, 'max' => 10 ];
		assert_same( 2, $framework->sanitize_field_value( $field, 'abc' ), 'Invalid input must use fallback.' );
		assert_same( 2, $framework->sanitize_field_value( $field, '' ), 'Empty input must use fallback.' );
		assert_same( 7, $framework->sanitize_field_value( $field, '7' ) );

		$no_fallback = [ 'id' => 'qty', 'type' => 'number', 'default' => 5, 'min' => 0, 'max' => 10 ];
		assert_same( 5, $framework->sanitize_field_value( $no_fallback, 'abc' ), 'Default applies when no fallback is set.' );
	}
);
