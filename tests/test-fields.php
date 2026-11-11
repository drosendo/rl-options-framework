<?php
/**
 * Every registered field type: render + sanitize smoke tests.
 *
 * @package RL_Options_Framework
 */

/**
 * Minimal valid definition for each field type.
 */
function rl_of_field_fixture( string $type ): array {
	$options = [ 'a' => 'Option A', 'b' => 'Option B', 'c' => 'Option C' ];

	$fixtures = [
		'select'      => [ 'options' => $options ],
		'multiselect' => [ 'options' => $options ],
		'radio'       => [ 'options' => $options ],
		'button_set'  => [ 'options' => $options ],
		'sortable'    => [ 'options' => $options ],
		'sorter'      => [ 'options' => $options ],
		'image_select' => [ 'options' => [ 'a' => [ 'src' => 'https://example.test/a.png', 'label' => 'A' ] ] ],
		'image'       => [],
		'media'       => [ 'media_type' => 'image' ],
		'gallery'     => [],
		'html'        => [ 'html' => '<p>Hi</p>' ],
		'raw'         => [ 'html' => '<p>Raw</p>' ],
		'content'     => [ 'html' => '<p>Content</p>' ],
		'info'        => [ 'description' => 'Info text' ],
		'divider'     => [ 'heading' => 'Section' ],
		'export'      => [],
		'import'      => [],
		'reset'       => [],
		'reset_section' => [],
		'editor'      => [],
		'code'        => [],
		'icon_select' => [],
		'background'  => [],
		'typography'  => [],
		'border'      => [],
		'box_shadow'  => [],
		'dimensions'  => [],
		'spacing'     => [],
		'link_color'  => [],
		'color_gradient' => [],
		'color'       => [],
		'color_palette' => [ 'options' => [ '#000' => 'Black' ] ],
		'date'        => [],
		'datetime'    => [],
		'number'      => [ 'min' => 0, 'max' => 100 ],
		'slider'      => [ 'min' => 0, 'max' => 100 ],
		'spinner'     => [ 'min' => 0, 'max' => 100 ],
		'password'    => [],
		'toggle'      => [],
		'switch'      => [],
		'checkbox'    => [ 'text' => 'Check me' ],
		'text'        => [],
		'textarea'    => [],
		'country'     => [],
		'state'       => [],
		'city'        => [],
		'country_state_city' => [],
	];

	return array_merge( [ 'id' => 'fixture_' . $type, 'type' => $type, 'label' => 'Fixture' ], $fixtures[ $type ] ?? [] );
}

test(
	'every registered field type renders without errors',
	function () {
		$framework = rl_of_framework();
		$registry  = $framework->field_registry();
		$failures  = [];

		foreach ( $registry->types() as $type ) {
			$renderer = $registry->get( $type );
			$field    = rl_of_field_fixture( $type );

			try {
				ob_start();
				$renderer->render(
					$field,
					'',
					[
						'input_id'     => 'fx_' . $type,
						'field_name'   => 'fx[' . $type . ']',
						'text_domain'  => 'rl-options-framework',
						'framework'    => $framework,
						'options_state' => [],
						'geo_options_callback' => static function ( array $geo_field, string $geo_type, array $state = [] ) use ( $framework ) {
							return $framework->get_geo_field_options( $geo_field, $geo_type, $state );
						},
					]
				);
				$markup = (string) ob_get_clean();
			} catch ( Throwable $e ) {
				ob_end_clean();
				$failures[] = $type . ': ' . $e->getMessage();
				continue;
			}

			$non_output = in_array( $type, [ 'export', 'import', 'reset', 'reset_section' ], true ) === false && '' === trim( $markup );
			if ( $non_output ) {
				$failures[] = $type . ': empty markup';
			}
		}

		assert_same( [], $failures, 'Field render failures: ' . implode( ' | ', $failures ) );
	}
);

test(
	'composite fields sanitize nested values',
	function () {
		$framework = rl_of_framework();

		$border = $framework->sanitize_field_value(
			[ 'id' => 'b', 'type' => 'border' ],
			[ 'width' => '999', 'style' => 'dashed', 'color' => '#ff0000', 'unit' => 'rem', 'junk' => 'x' ]
		);
		assert_same( 100, $border['width'], 'Width is clamped to max.' );
		assert_same( 'dashed', $border['style'] );
		assert_same( '#ff0000', $border['color'] );
		assert_same( 'rem', $border['unit'] );
		assert_false( array_key_exists( 'junk', $border ), 'Unknown keys are dropped.' );

		$shadow = $framework->sanitize_field_value(
			[ 'id' => 's', 'type' => 'box_shadow' ],
			[ 'x' => '2', 'y' => '-4', 'blur' => 'x', 'color' => 'not-a-color', 'inset' => '1' ]
		);
		assert_same( 2, $shadow['x'] );
		assert_same( -4, $shadow['y'] );
		assert_same( 0, $shadow['blur'], 'Non numeric falls back to default.' );
		assert_same( 'rgba(0,0,0,0.15)', $shadow['color'], 'Invalid color falls back to default.' );
		assert_true( $shadow['inset'] );

		$dims = $framework->sanitize_field_value(
			[ 'id' => 'd', 'type' => 'dimensions' ],
			[ 'top' => '10', 'right' => '', 'bottom' => '5', 'left' => 'x', 'unit' => 'vh' ]
		);
		assert_same( 10, $dims['top'] );
		assert_same( 0, $dims['right'] );
		assert_same( 'vh', $dims['unit'] );

		$typo = $framework->sanitize_field_value(
			[ 'id' => 't', 'type' => 'typography' ],
			[ 'font_family' => 'Roboto, sans-serif', 'font_size' => '18', 'font_size_unit' => 'rem', 'font_weight' => '700', 'color' => '#123456' ]
		);
		assert_same( 'Roboto, sans-serif', $typo['font_family'] );
		assert_same( 18.0, $typo['font_size'] );
		assert_same( 'rem', $typo['font_size_unit'] );
		assert_same( '#123456', $typo['color'] );

		$invalid = $framework->sanitize_field_value( [ 'id' => 'b', 'type' => 'border' ], 'not-an-array' );
		assert_same( 0, $invalid['width'], 'Non-array input falls back to defaults.' );
	}
);

test(
	'collection fields sanitize arrays',
	function () {
		$framework = rl_of_framework();

		assert_same( [ '3', '1' ], $framework->sanitize_field_value(
			[ 'id' => 's', 'type' => 'sortable', 'options' => [ '1' => 'One', '2' => 'Two', '3' => 'Three' ] ],
			[ '3', '9', '1', '3' ]
		), 'Sortable keeps allowed keys, order and uniqueness.' );

		assert_same( [ 12, 7 ], $framework->sanitize_field_value( [ 'id' => 'g', 'type' => 'gallery' ], [ '12', 'x', '7', '12' ] ) );

		assert_same( [ 'one', 'two' ], $framework->sanitize_field_value( [ 'id' => 'm', 'type' => 'multi_text' ], [ 'one', '<b>two</b>', '' ] ) );

		assert_same( [ 'a', 'c' ], $framework->sanitize_field_value(
			[ 'id' => 'b', 'type' => 'button_set', 'options' => [ 'a' => 'A', 'b' => 'B', 'c' => 'C' ], 'multiple' => true ],
			[ 'a', 'zzz', 'c' ]
		) );

		assert_same( 'b', $framework->sanitize_field_value(
			[ 'id' => 'b', 'type' => 'button_set', 'options' => [ 'a' => 'A', 'b' => 'B' ] ],
			'b'
		) );

		assert_same( '', $framework->sanitize_field_value(
			[ 'id' => 'b', 'type' => 'button_set', 'options' => [ 'a' => 'A' ] ],
			'nope'
		) );
	}
);

test(
	'scalar output fields sanitize safely',
	function () {
		$framework = rl_of_framework();

		assert_same( 'dashicons-star-filled', $framework->sanitize_field_value( [ 'id' => 'i', 'type' => 'icon_select' ], 'dashicons-star-filled' ) );
		assert_same( '', $framework->sanitize_field_value( [ 'id' => 'i', 'type' => 'icon_select' ], 'javascript:alert(1)' ) );

		assert_same( 'https://example.test/a.jpg', $framework->sanitize_field_value( [ 'id' => 'm', 'type' => 'media' ], 'https://example.test/a.jpg' ) );

		$slider = $framework->sanitize_field_value( [ 'id' => 's', 'type' => 'slider', 'min' => 0, 'max' => 10 ], '99' );
		assert_same( 10, $slider );

		assert_same( 'secret', $framework->sanitize_field_value( [ 'id' => 'p', 'type' => 'password' ], 'secret' ) );

		$code = $framework->sanitize_field_value( [ 'id' => 'c', 'type' => 'code' ], 'body { color: red; }' );
		assert_same( 'body { color: red; }', $code, 'Code is preserved verbatim.' );
	}
);

test(
	'display-only field types are not stored',
	function () {
		$framework = rl_of_framework();

		foreach ( [ 'divider', 'raw', 'html', 'info' ] as $type ) {
			assert_false( $framework->is_storable_field( [ 'id' => $type, 'type' => $type ] ), $type . ' must not be stored.' );
		}
	}
);

test(
	'composite fields render block-editor (Gutenberg) controls',
	function () {
		$framework = rl_of_framework();
		$renderer  = new RL_Options_Render_Service( $framework );

		$spacing = $renderer->render_single_field(
			[
				'id'      => 'box_spacing',
				'type'    => 'spacing',
				'label'   => 'Spacing',
				'default' => [ 'top' => 0, 'right' => 0, 'bottom' => 0, 'left' => 0, 'unit' => 'rem' ],
			],
			[]
		);

		assert_contains( 'rl-gb-row', $spacing );
		assert_contains( 'rl-gb-number-suffixed', $spacing, 'Numbers carry the unit inside the box.' );
		assert_contains( '>rem</span>', $spacing, 'The suffix reflects the stored unit.' );
		assert_contains( 'rl-gb-unit-select', $spacing );
		assert_same( 4, substr_count( $spacing, 'rl-gb-link' ), 'Each side gets a link toggle.' );
		assert_same( 4, substr_count( $spacing, 'data-rl-side="' ) );

		$border = $renderer->render_single_field(
			[
				'id'      => 'box_border',
				'type'    => 'border',
				'default' => [ 'width' => 12, 'unit' => 'px', 'style' => 'dashed', 'color' => '#2271b1' ],
			],
			[]
		);

		assert_contains( 'rl-gb-range', $border, 'Width opts into a range slider.' );
		assert_contains( 'data-rl-range-for', $border );
		assert_contains( 'value="12"', $border );
		assert_false( str_contains( $border, 'rl-gb-link' ), 'Only box-side composites expose the link toggle.' );

		$typography = $renderer->render_single_field( [ 'id' => 'typo', 'type' => 'typography' ], [] );

		assert_contains( 'rl-gb-row-font_family', $typography );
		assert_contains( 'rl-gb-range', $typography, 'Font size / line height opt into sliders.' );
	}
);
