<?php
/**
 * REST routes for the client preview links.
 *
 * @package Jcore\Tulossa
 */

namespace Jcore\Tulossa\Rest;

use Jcore\Tulossa\Links;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GET and POST /links, DELETE /links/<id>.
 */
final class Links_Controller extends Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/links',
			array(
				$this->route( WP_REST_Server::READABLE, 'get_links' ),
				$this->route(
					WP_REST_Server::CREATABLE,
					'create_link',
					array(
						'name' => array(
							'type'      => 'string',
							'required'  => true,
							'minLength' => 1,
						),
						'days' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'maximum' => 365,
							'default' => 0,
						),
					)
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/links/(?P<id>[a-f0-9]{12})',
			array(
				$this->route( WP_REST_Server::DELETABLE, 'delete_link' ),
			)
		);
	}

	/**
	 * Handles GET /links.
	 *
	 * @return WP_REST_Response
	 */
	public function get_links(): WP_REST_Response {
		return rest_ensure_response( Links::all() );
	}

	/**
	 * Handles POST /links. The response carries the link's address, the only time it is shown.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public function create_link( WP_REST_Request $request ) {
		$name = trim( (string) $request->get_param( 'name' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'jcore_tulossa_name', __( 'Give the link a name.', 'jcore-tulossa' ), array( 'status' => 400 ) );
		}
		$created = Links::create( $name, (int) $request->get_param( 'days' ) );

		return rest_ensure_response(
			array(
				'url'   => $created['url'],
				'links' => Links::all(),
			)
		);
	}

	/**
	 * Handles DELETE /links/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public function delete_link( WP_REST_Request $request ) {
		if ( ! Links::revoke( (string) $request['id'] ) ) {
			return new \WP_Error( 'jcore_tulossa_not_found', __( 'No such link.', 'jcore-tulossa' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( Links::all() );
	}
}
