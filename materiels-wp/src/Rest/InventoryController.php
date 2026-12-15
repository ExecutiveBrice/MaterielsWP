<?php

declare(strict_types=1);

namespace MaterielsWP\Rest;

use MaterielsWP\Security\Access;
use MaterielsWP\Security\PrivateResponse;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class InventoryController {
	public const NAMESPACE = 'materiels-wp/v1';

	public function __construct( private Inventory $inventory ) {}

	public function register(): void {
		register_rest_route( self::NAMESPACE, '/evenements', array(
			array(
				'methods' => \WP_REST_Server::READABLE,
				'callback' => fn () => $this->inventory->events(),
				'permission_callback' => array( $this, 'can_view' ),
			),
			array(
				'methods' => \WP_REST_Server::CREATABLE,
				'callback' => function ( \WP_REST_Request $request ) {
					$result = $this->inventory->create_event( $request->get_params() );
					return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'event_id' => $result ), 201 );
				},
				'permission_callback' => static fn (): bool => current_user_can( Access::MANAGE_EVENTS ),
			),
		) );
		register_rest_route( self::NAMESPACE, '/evenements/(?P<event_id>[1-9][0-9]*)/materiels', array(
			'methods' => \WP_REST_Server::READABLE,
			'callback' => fn ( \WP_REST_Request $request ) => $this->inventory->event_items( self::url_id( $request, 'event_id' ) ),
			'permission_callback' => array( $this, 'can_view' ),
		) );
		register_rest_route(
			self::NAMESPACE,
			'/materiels',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_items' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/materiels/(?P<id>[1-9][0-9]*)/photo',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_photo' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/zonages',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this->inventory, 'list_zones' ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/membres-ca',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_borrowers' ),
				'permission_callback' => array( $this, 'can_list_borrowers' ),
			)
		);

		$item = '/materiels/(?P<id>[1-9][0-9]*)';
		register_rest_route(
			self::NAMESPACE,
			'/calendrier',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn ( \WP_REST_Request $request ) => $this->inventory->calendar( $request->get_param( 'start_date' ), $request->get_param( 'end_date' ) ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$item . '/journal',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => fn ( \WP_REST_Request $request ) => $this->inventory->journal( self::url_id( $request, 'id' ) ),
				'permission_callback' => array( $this, 'can_view' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$item . '/emprunts',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn ( \WP_REST_Request $request ) => $this->operation_response(
					$this->inventory->borrow( self::url_id( $request, 'id' ), $request->get_params() )
				),
				'permission_callback' => static fn (): bool => current_user_can( Access::MANAGE_LOAN, get_current_user_id() ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$item . '/emprunts/(?P<loan_id>[1-9][0-9]*)/retours',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn ( \WP_REST_Request $request ) => $this->operation_response(
					$this->inventory->return_loan( self::url_id( $request, 'id' ), self::url_id( $request, 'loan_id' ), $request->get_params() )
				),
				'permission_callback' => static fn (): bool => current_user_can( Access::MANAGE_LOAN, get_current_user_id() ),
			)
		);
		foreach ( array( 'remise' => true, 'annulation' => false ) as $action => $handover ) {
			register_rest_route(
				self::NAMESPACE,
				$item . '/reservations/(?P<reservation_id>[1-9][0-9]*)/' . $action,
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => fn ( \WP_REST_Request $request ) => $this->operation_response(
						$this->inventory->transition_reservation( self::url_id( $request, 'id' ), self::url_id( $request, 'reservation_id' ), $handover )
					),
					'permission_callback' => static fn (): bool => current_user_can( Access::MANAGE_LOAN, get_current_user_id() ),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			$item . '/hors-service',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => fn ( \WP_REST_Request $request ) => $this->operation_response(
					$this->inventory->change_out_of_service( self::url_id( $request, 'id' ), $request->get_params() )
				),
				'permission_callback' => static fn (): bool => current_user_can( Access::CHANGE_OUT_OF_SERVICE ),
			)
		);
	}

	public function can_view(): bool {
		return current_user_can( Access::VIEW );
	}

	public function list_items(): array|\WP_Error {
		$items = $this->inventory->list_items();
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		foreach ( $items as &$item ) {
			$item['photo_url'] = $item['has_photo'] ? self::photo_url( $item['id'] ) : null;
			unset( $item['has_photo'] );
		}
		return $items;
	}

	public static function photo_url( int $id ): string {
		return rest_url( self::NAMESPACE . "/materiels/$id/photo" );
	}

	public function get_photo( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id = filter_var( $request->get_url_params()['id'], FILTER_VALIDATE_INT );
		$photo = $this->inventory->get_photo( $id ?: 0 );
		if ( is_wp_error( $photo ) ) {
			return $photo;
		}
		return new \WP_REST_Response(
			$photo,
			200,
			array( 'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff' )
		);
	}

	public function serve_photo( bool $served, \WP_HTTP_Response $response, \WP_REST_Request $request ): bool {
		if ( ! $served && str_starts_with( $request->get_route(), '/' . self::NAMESPACE . '/materiels/' )
			&& 'image/jpeg' === ( $response->get_headers()['Content-Type'] ?? '' ) && is_string( $response->get_data() ) ) {
			echo $response->get_data(); // JPEG generated by the WordPress image editor.
			return true;
		}
		return $served;
	}

	public function can_list_borrowers(): bool {
		return current_user_can( Access::LIST_BORROWERS );
	}

	public function list_borrowers(): array {
		return Access::borrowers();
	}

	private static function url_id( \WP_REST_Request $request, string $key ): int {
		return filter_var( $request->get_url_params()[ $key ], FILTER_VALIDATE_INT ) ?: 0;
	}

	private function operation_response( int|\WP_Error $result ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( array( 'operation_id' => $result ?: null ), $result ? 201 : 200 );
	}

	public function prevent_cache( \WP_HTTP_Response $response, \WP_REST_Server $server, \WP_REST_Request $request ): \WP_HTTP_Response {
		$route = $request->get_route();
		$root  = '/' . self::NAMESPACE;
		if ( $root === $route || str_starts_with( $route, $root . '/' ) ) {
			$response->header( 'Cache-Control', PrivateResponse::CACHE_CONTROL );
		}
		return $response;
	}
}
