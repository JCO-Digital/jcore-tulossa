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
		foreach ( array( 'mode', 'capability', 'launch', 'ips', 'paths' ) as $key ) {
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
