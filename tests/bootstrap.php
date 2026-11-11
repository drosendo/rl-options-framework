<?php
/**
 * Minimal WordPress stubs so the framework can be booted outside WordPress.
 *
 * The suite is intentionally dependency-free: `php tests/run.php`.
 *
 * @package RL_Options_Framework
 */

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['rl_of_options']    = [];
$GLOBALS['rl_of_hooks']      = [];
$GLOBALS['rl_of_transients'] = [];
$GLOBALS['rl_of_filters']    = [];
$GLOBALS['rl_of_menu_pages'] = [];
$GLOBALS['rl_of_rest_routes']  = [];
$GLOBALS['rl_of_actions']      = [];

function rl_of_reset_state(): void {
	$GLOBALS['rl_of_options']    = [];
	$GLOBALS['rl_of_hooks']      = [];
	$GLOBALS['rl_of_transients'] = [];
	$GLOBALS['rl_of_menu_pages'] = [];
	$GLOBALS['rl_of_rest_routes']  = [];
	$GLOBALS['rl_of_actions']      = [];
}

function wp_parse_args( $args, $defaults = [] ) {
	return array_merge( (array) $defaults, (array) $args );
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['rl_of_hooks'][] = [ 'action', $hook, $callback, $priority ];
	return true;
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['rl_of_hooks'][] = [ 'filter', $hook, $callback, $priority ];
	return true;
}

function do_action( ...$args ) {
	if ( isset( $GLOBALS['rl_of_actions'] ) && is_array( $GLOBALS['rl_of_actions'] ) ) {
		$GLOBALS['rl_of_actions'][] = $args;
	}
}

function did_action( $hook ) {
	return 0;
}

function apply_filters( $hook, $value, ...$args ) {
	if ( ! empty( $GLOBALS['rl_of_filters'][ $hook ] ) ) {
		foreach ( $GLOBALS['rl_of_filters'][ $hook ] as $callback ) {
			$value = call_user_func( $callback, $value, ...$args );
		}
	}

	return $value;
}

function add_rl_of_filter( string $hook, callable $callback ): void {
	$GLOBALS['rl_of_filters'][ $hook ][] = $callback;
}

function remove_rl_of_filters(): void {
	$GLOBALS['rl_of_filters'] = [];
}

function __( $text, $domain = null ) {
	return $text;
}

function esc_html__( $text, $domain = null ) {
	return $text;
}

function esc_attr__( $text, $domain = null ) {
	return $text;
}

function esc_html_e( $text, $domain = null ) {
	echo $text;
}

function esc_attr_e( $text, $domain = null ) {
	echo $text;
}

function esc_attr_x( $text, $context = '', $domain = null ) {
	return $text;
}

function wp_nonce_field( $action, $name, $referer = true, $echo = true ) {
	$field = '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce" />';
	if ( $echo ) {
		echo $field;
	}

	return $field;
}

function wp_localize_jquery_ui_datepicker() {}

function wp_localize_script( $handle, $object_name, $data ) {
	$GLOBALS['rl_of_localized'][ $handle ][ $object_name ] = $data;
	return true;
}

function wp_add_inline_script( $handle, $data, $position = 'after' ) {
	$GLOBALS['rl_of_inline_scripts'][ $handle ][] = $data;
	return true;
}

function wp_add_inline_style( $handle, $data ) {
	$GLOBALS['rl_of_inline_styles'][ $handle ][] = $data;
	return true;
}

function wp_register_style( $handle, $src = false, $deps = [], $ver = false, $media = 'all' ) {
	$GLOBALS['rl_of_registered_styles'][] = [ $handle, $src ];
	return true;
}

function wp_enqueue_style( $handle, $src = '', $deps = [], $ver = false, $media = 'all' ) {
	$GLOBALS['rl_of_enqueued_styles'][] = [ $handle, $src ];
	return true;
}

function wp_register_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
	$GLOBALS['rl_of_registered_scripts'][ $handle ] = [ 'handle' => $handle, 'src' => $src, 'deps' => $deps ];
	return true;
}

function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
	$GLOBALS['rl_of_enqueued_scripts'][] = [ 'handle' => $handle, 'src' => $src, 'deps' => $deps ];
	return true;
}

function wp_script_is( $handle, $status = 'enqueued' ) {
	if ( 'registered' === $status ) {
		return isset( $GLOBALS['rl_of_registered_scripts'][ $handle ] );
	}

	foreach ( $GLOBALS['rl_of_enqueued_scripts'] as $script ) {
		if ( $script['handle'] === $handle ) {
			return true;
		}
	}

	return false;
}

function wp_dequeue_script( $handle ) {
	$GLOBALS['rl_of_enqueued_scripts'] = array_values(
		array_filter(
			$GLOBALS['rl_of_enqueued_scripts'],
			static function ( $script ) use ( $handle ) {
				return $script['handle'] !== $handle;
			}
		)
	);
}

function wp_enqueue_media() {}

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function esc_url( $url ) {
	return $url;
}

function esc_url_raw( $url ) {
	return $url;
}

function wp_kses_post( $text ) {
	return $text;
}

function wp_kses( $text, $allowed = [] ) {
	return $text;
}

function wp_kses_allowed_html( $context = 'post' ) {
	return [ 'p' => [], 'strong' => [], 'em' => [], 'a' => [ 'href' => true ] ];
}

function wp_strip_all_tags( $text, $remove_breaks = false ) {
	return trim( (string) strip_tags( (string) $text ) );
}

function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

function sanitize_html_class( $class, $fallback = '' ) {
	$class = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $class );
	return '' === $class ? $fallback : $class;
}

function sanitize_text_field( $text ) {
	if ( ! is_scalar( $text ) ) {
		return '';
	}

	$text = strip_tags( (string) $text );
	$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );

	return trim( (string) $text );
}

function sanitize_email( $email ) {
	return (string) $email;
}

function is_email( $email, $is_quiet = true ) {
	return (bool) filter_var( (string) $email, FILTER_VALIDATE_EMAIL );
}

function wp_http_validate_url( $url ) {
	return filter_var( (string) $url, FILTER_VALIDATE_URL ) ? $url : false;
}

function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['rl_of_options'] ) ? $GLOBALS['rl_of_options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['rl_of_options'][ $name ] = $value;
	return true;
}

function get_transient( $key ) {
	return $GLOBALS['rl_of_transients'][ $key ] ?? false;
}

function set_transient( $key, $value, $expiration = 0 ) {
	$GLOBALS['rl_of_transients'][ $key ] = $value;
	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['rl_of_transients'][ $key ] );
	return true;
}

function current_time( $type ) {
	return '2026-01-01 00:00:00';
}

function wp_json_encode( $data, $flags = 0 ) {
	return json_encode( $data, $flags );
}

function plugin_dir_url( $file ) {
	return 'https://example.test/wp-content/plugins/sample/' . basename( dirname( $file ) ) . '/';
}

function get_template_directory() {
	return __DIR__ . '/nonexistent-theme';
}

function get_template_directory_uri() {
	return 'https://example.test/theme';
}

function get_stylesheet_directory() {
	return __DIR__ . '/nonexistent-theme';
}

function get_stylesheet_directory_uri() {
	return 'https://example.test/theme';
}

function is_child_theme() {
	return false;
}

function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}

function add_query_arg( ...$args ) {
	if ( count( $args ) >= 2 && is_array( $args[0] ) ) {
		$query = http_build_query( $args[0] );
		$url   = (string) $args[1];
	} elseif ( count( $args ) >= 3 ) {
		$query = http_build_query( [ $args[0] => $args[1] ] );
		$url   = (string) $args[2];
	} else {
		return '';
	}

	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $query;
}

function wp_unslash( $value ) {
	if ( is_array( $value ) ) {
		return array_map( 'wp_unslash', $value );
	}

	return is_string( $value ) ? stripslashes( $value ) : $value;
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . $path;
}

function register_rest_route( $namespace, $route, $args = [], $override = false ) {
	$GLOBALS['rl_of_rest_routes'][] = [ 'namespace' => $namespace, 'route' => $route, 'args' => $args ];
}

function rest_ensure_response( $value ) {
	return $value;
}

function wp_verify_nonce( $nonce, $action ) {
	return 1;
}

function wp_create_nonce( $action ) {
	return 'nonce';
}

function current_user_can( $capability ) {
	if ( isset( $GLOBALS['rl_of_capabilities'] ) ) {
		return in_array( (string) $capability, (array) $GLOBALS['rl_of_capabilities'], true );
	}

	return true;
}

function selected( $a, $b, $echo = true ) {
	return (string) $a === (string) $b ? ' selected' : '';
}

function checked( $a, $b = true, $echo = true ) {
	return (bool) $a === (bool) $b ? ' checked' : '';
}

function wp_is_numeric_array( $data ) {
	if ( ! is_array( $data ) ) {
		return false;
	}

	return array_keys( $data ) === range( 0, count( $data ) - 1 );
}

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}


function absint( $value ) {
	return abs( (int) $value );
}

function esc_textarea( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES );
}

function sanitize_textarea_field( $text ) {
	return is_scalar( $text ) ? trim( strip_tags( (string) $text ) ) : '';
}

function wp_check_invalid_utf8( $text, $strip = false ) {
	return (string) $text;
}

function wp_get_attachment_image( $attachment_id, $size = 'thumbnail', $icon = false, $attr = '' ) {
	return '<img src="https://example.test/uploads/' . absint( $attachment_id ) . '.jpg" alt="" />';
}

function wp_safe_remote_get( $url, $args = [] ) {
	return new WP_Error( 'no_network', 'Network disabled in tests.' );
}

function wp_remote_retrieve_response_code( $response ) {
	return 0;
}

function wp_remote_retrieve_body( $response ) {
	return '';
}

/**
 * Captures wp_send_json_*() calls so AJAX handlers can be asserted.
 */
class RL_OF_Json_Response extends Exception {

	/** @var bool */
	public $success;

	/** @var mixed */
	public $payload;

	public function __construct( bool $success, $payload ) {
		parent::__construct( $success ? 'json_success' : 'json_error' );
		$this->success = $success;
		$this->payload = $payload;
	}
}

function wp_send_json_success( $data = null, $status_code = null ) {
	throw new RL_OF_Json_Response( true, $data );
}

function wp_send_json_error( $data = null, $status_code = null ) {
	throw new RL_OF_Json_Response( false, $data );
}

function wp_die( $message = '', $title = '', $args = [] ) {
	throw new RuntimeException( 'wp_die: ' . ( is_string( $message ) ? $message : '' ) );
}

function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = null, $position = null ) {
	$GLOBALS['rl_of_menu_pages'][] = [
		'parent'     => $parent_slug,
		'title'      => $page_title,
		'menu_title' => $menu_title,
		'capability' => $capability,
		'slug'       => $menu_slug,
		'callback'   => $callback,
	];

	return 'admin_page_' . $menu_slug;
}

require_once dirname( __DIR__ ) . '/main.php';
