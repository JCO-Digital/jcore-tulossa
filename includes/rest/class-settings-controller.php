<?php
/**
 * REST routes for the settings.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa\Rest;

use Jcore\Tulossa\Admin_Bar;
use Jcore\Tulossa\Content;
use Jcore\Tulossa\Gate;
use Jcore\Tulossa\Ip;
use Jcore\Tulossa\Settings;
use Jcore\Tulossa\Templates;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET and POST /settings: the stored settings, plus what the screen needs to explain them.
 */
final class Settings_Controller extends Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				$this->route( WP_REST_Server::READABLE, 'get_settings' ),
				$this->route(
					WP_REST_Server::EDITABLE,
					'update_settings',
					array(
						'mode'       => array(
							'type' => 'string',
							'enum' => Settings::MODES,
						),
						'capability' => array(
							'type' => 'string',
						),
						'launch'     => array(
							'type' => 'string',
						),
						'close'      => array(
							'type' => 'string',
						),
						'ips'        => array(
							'type' => 'string',
						),
						'paths'      => array(
							'type' => 'string',
						),
					)
				),
			)
		);
	}

	/**
	 * Handles GET /settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_settings(): WP_REST_Response {
		// The screen links to the page's content, so make sure it is there to edit.
		Content::ensure();

		return rest_ensure_response( self::payload( Settings::get() ) );
	}

	/**
	 * Handles POST /settings. Only the keys present in the request change.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public function update_settings( WP_REST_Request $request ) {
		$changes = array();
		foreach ( array( 'mode', 'capability', 'launch', 'close', 'ips', 'paths' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}

		if ( isset( $changes['launch'] ) && '' !== $changes['launch'] ) {
			$launch = Settings::local_to_timestamp( (string) $changes['launch'] );
			if ( ! $launch ) {
				return new \WP_Error( 'jcore_tulossa_launch', __( 'The launch time is not a valid date and time.', 'jcore-tulossa' ), array( 'status' => 400 ) );
			}
			if ( $launch <= time() ) {
				return new \WP_Error( 'jcore_tulossa_launch', __( 'The launch time must be in the future.', 'jcore-tulossa' ), array( 'status' => 400 ) );
			}
		}

		if ( isset( $changes['close'] ) && '' !== $changes['close'] ) {
			$close = Settings::local_to_timestamp( (string) $changes['close'] );
			if ( ! $close ) {
				return new \WP_Error( 'jcore_tulossa_close', __( 'The closing time is not a valid date and time.', 'jcore-tulossa' ), array( 'status' => 400 ) );
			}
			if ( $close <= time() ) {
				return new \WP_Error( 'jcore_tulossa_close', __( 'The closing time must be in the future.', 'jcore-tulossa' ), array( 'status' => 400 ) );
			}
		}
		$times = array_merge( Settings::get(), $changes );
		if ( '' !== $times['close'] && $times['close'] === $times['launch'] ) {
			return new \WP_Error( 'jcore_tulossa_close', __( 'The launch time and the closing time can’t be the same.', 'jcore-tulossa' ), array( 'status' => 400 ) );
		}

		$invalid = array();
		foreach ( explode( "\n", (string) ( $changes['ips'] ?? '' ) ) as $rule ) {
			$rule = trim( $rule );
			if ( '' !== $rule && ! Ip::valid_rule( $rule ) ) {
				$invalid[] = $rule;
			}
		}
		if ( $invalid ) {
			return new \WP_Error(
				'jcore_tulossa_ips',
				/* translators: %s: the invalid lines, comma separated. */
				sprintf( __( 'Not an IP address or range: %s', 'jcore-tulossa' ), implode( ', ', $invalid ) ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( self::payload( Settings::update( $changes ) ) );
	}

	/**
	 * The capabilities of an account anyone can create on their own: the default role's when
	 * registration is open (Settings → General, or the network's registration on its main
	 * site), and WooCommerce's customer role when the shop lets customers create an account.
	 * Empty when no one can sign up. The screen warns when the chosen capability is one of
	 * these, since anyone could then register and see the closed site.
	 *
	 * @return string[]
	 */
	private static function signup_capabilities(): array {
		$roles = array();
		$open  = is_multisite()
			? is_main_site() && in_array( get_site_option( 'registration' ), array( 'user', 'all' ), true )
			: (bool) get_option( 'users_can_register' );
		if ( $open ) {
			$roles[] = (string) get_option( 'default_role' );
		}
		if ( class_exists( 'WooCommerce' ) && ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) || 'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout' ) ) ) {
			$roles[] = 'customer';
		}
		$capabilities = array();
		foreach ( array_unique( $roles ) as $name ) {
			$role = get_role( $name );
			if ( $role ) {
				$capabilities = array_merge( $capabilities, array_keys( array_filter( $role->capabilities ) ) );
			}
		}

		return array_values( array_unique( $capabilities ) );
	}

	/**
	 * The settings and the context the screen shows with them.
	 *
	 * @param array<string, mixed> $settings The settings.
	 *
	 * @return array<string, mixed>
	 */
	private static function payload( array $settings ): array {
		unset( $settings['since'] );

		return array_merge(
			$settings,
			array(
				'forced_mode' => Settings::forced_mode(),
				'your_ip'     => Ip::visitor(),
				'ip_is_proxy' => Ip::visitor_is_proxy(),
				'signup_caps' => self::signup_capabilities(),
				'timezone'    => wp_timezone_string(),
				'block_theme' => wp_is_block_theme(),
				'admin_bar'   => Admin_Bar::state(),
				'pages'       => array(
					Settings::COMING_SOON => array(
						'preview'  => Gate::preview_url( Settings::COMING_SOON ),
						'content'  => Content::edit_url( Settings::COMING_SOON ),
						'template' => Templates::edit_url( Settings::COMING_SOON ),
					),
					Settings::MAINTENANCE => array(
						'preview'  => Gate::preview_url( Settings::MAINTENANCE ),
						'content'  => Content::edit_url( Settings::MAINTENANCE ),
						'template' => Templates::edit_url( Settings::MAINTENANCE ),
					),
				),
			)
		);
	}
}
