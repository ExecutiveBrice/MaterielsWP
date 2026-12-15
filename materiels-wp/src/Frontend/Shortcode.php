<?php

declare(strict_types=1);

namespace MaterielsWP\Frontend;

use MaterielsWP\Security\Access;
use MaterielsWP\Security\PrivateResponse;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class Shortcode {
	public const TAG = 'materiels_wp';
	public const CATALOGUE_TAG = 'materiels_wp_catalogue';
	public const CALENDAR_TAG = 'materiels_wp_calendrier';
	private const MONTH = 'materiels_wp_month';
	private const FILTERS = array(
		'search'   => 'materiels_wp_search',
		'item'     => 'materiels_wp_filter_item',
		'zone'     => 'materiels_wp_filter_zone',
		'status'   => 'materiels_wp_filter_status',
		'borrower' => 'materiels_wp_filter_borrower',
	);

	public function __construct( private Inventory $inventory, private Operations $operations, private string $plugin_file ) {}

	public function register(): void {
		foreach ( array( self::TAG, self::CATALOGUE_TAG, self::CALENDAR_TAG ) as $tag ) {
			add_shortcode( $tag, array( $this, 'render' ) );
		}
		add_action( 'send_headers', array( $this, 'protect_shortcode_pages' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_for_page' ) );
	}

	public function protect_shortcode_pages(): void {
		if ( $this->page_has_shortcode() ) {
			PrivateResponse::prevent_page_cache();
		}
	}

	public function enqueue_for_page(): void {
		if ( current_user_can( Access::VIEW ) && $this->page_has_shortcode() ) {
			$this->enqueue_assets();
		}
	}

	private function page_has_shortcode(): bool {
		global $wp_query;

		foreach ( $wp_query->posts ?? array() as $post ) {
			if ( $post instanceof \WP_Post ) {
				foreach ( array( self::TAG, self::CATALOGUE_TAG, self::CALENDAR_TAG ) as $tag ) {
					if ( has_shortcode( $post->post_content, $tag ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	private function enqueue_assets(): void {
		$assets = dirname( $this->plugin_file ) . '/assets/';
		wp_enqueue_style( self::TAG, plugins_url( 'assets/workspace.css', $this->plugin_file ), array(), (string) filemtime( $assets . 'workspace.css' ) );
		wp_enqueue_script( self::TAG, plugins_url( 'assets/workspace.js', $this->plugin_file ), array(), (string) filemtime( $assets . 'workspace.js' ), true );
	}

	public function render( $attributes = array(), $content = null, string $tag = self::TAG ): string {
		$calendar_only = self::CALENDAR_TAG === $tag;
		$show_calendar = self::CATALOGUE_TAG !== $tag;
		PrivateResponse::prevent_page_cache();

		if ( ! current_user_can( Access::VIEW ) ) {
			return '<p>' . esc_html__( 'Cet inventaire est réservé aux comptes autorisés.', 'materiels-wp' ) . '</p>';
		}

		$this->enqueue_assets();
		$today = Inventory::today();
		$month = $this->query_value( self::MONTH );
		$first = preg_match( '/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $month )
			? new \DateTimeImmutable( $month . '-01', $today->getTimezone() )
			: $today->modify( 'first day of this month' );
		$last = $first->modify( 'last day of this month' );
		$entries = $show_calendar ? $this->inventory->calendar( $first->format( 'Y-m-d' ), $last->format( 'Y-m-d' ) ) : array();

		if ( $calendar_only ) {
			$events = $this->inventory->events();
			ob_start();
			require __DIR__ . '/../../templates/month.php';
			return (string) ob_get_clean();
		}

		$items = $this->inventory->list_items();
		if ( is_wp_error( $items ) ) {
			return '<p role="alert">' . esc_html( $items->get_error_message() ) . '</p>';
		}
		$events = $this->inventory->events();
		$can_manage_events = current_user_can( Access::MANAGE_EVENTS );
		if ( $can_manage_events ) {
			$editable_events = $this->inventory->editable_events( $events );
			$editor_asset = dirname( $this->plugin_file ) . '/assets/event-editor.js';
			wp_enqueue_script( 'materiels-wp-event-editor', plugins_url( 'assets/event-editor.js', $this->plugin_file ), array(), (string) filemtime( $editor_asset ), true );
		}
		$event_id = $this->query_value( Operations::EVENT_PARAM );
		$selected_event = is_wp_error( $events ) ? null : ( array_column( $events, null, 'id' )[ $event_id ] ?? null );
		$event_error = is_wp_error( $events ) ? $events : null;
		if ( $selected_event ) {
			$event_items = $this->inventory->event_items( $selected_event['id'] );
			if ( is_wp_error( $event_items ) ) {
				$event_error = $event_items;
			} else {
				$items = $event_items;
			}
		}

		$by_id = array_column( $items, null, 'id' );
		$operations_item = $by_id[ $this->query_value( Operations::ITEM_PARAM ) ] ?? null;
		$activity = $this->inventory->active_borrowers();
		$borrowers = array();
		$active_by_item = array();
		foreach ( is_wp_error( $activity ) ? array() : $activity as $operation ) {
			$borrowers[ $operation['borrower_id'] ] ??= $operation['borrower_name'];
			$active_by_item[ $operation['item_id'] ][ $operation['borrower_id'] ][ $operation['kind'] ] = true;
		}
		foreach ( is_wp_error( $entries ) ? array() : $entries as $entry ) {
			$borrowers[ $entry['borrower_id'] ] ??= $entry['borrower_name'];
		}
		foreach ( is_wp_error( $events ) ? array() : $events as $event ) {
			$borrowers[ $event['borrower_id'] ] ??= $event['borrower_name'];
		}
		natcasesort( $borrowers );
		$zones = array();
		foreach ( $items as $item ) {
			$zones[ $item['zone']['id'] ] = $item['zone']['name'];
		}
		natcasesort( $zones );

		$statuses = array(
			'available'      => __( 'Disponible', 'materiels-wp' ),
			'borrowed'       => __( 'Emprunté', 'materiels-wp' ),
			'reserved'       => __( 'Réservé', 'materiels-wp' ),
			'out_of_service' => __( 'Hors service', 'materiels-wp' ),
		);
		$filters = array_map( array( $this, 'query_value' ), self::FILTERS );
		$status = isset( $statuses[ $filters['status'] ] ) ? $filters['status'] : '';
		$borrower = filter_var( $filters['borrower'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( $borrower ) {
			$borrowers[ $borrower ] ??= __( 'Emprunteur sélectionné', 'materiels-wp' );
		}
		$matches_item = static fn ( array $item ): bool =>
			( '' === trim( $filters['search'] ) || str_contains(
				strtolower( remove_accents( $item['name'] ) ), strtolower( remove_accents( trim( $filters['search'] ) ) )
			) )
			&& ( '' === $filters['item'] || (string) $item['id'] === $filters['item'] )
			&& ( '' === $filters['zone'] || (string) $item['zone']['id'] === $filters['zone'] )
			&& ( '' === $status || ( 'available' === $status && isset( $item['available_for_event'] ) ? $item['available_for_event'] : $item[ $status ] ) > 0 );
		$visible = array_filter(
			$items,
			static function ( array $item ) use ( $matches_item, $active_by_item, $borrower, $status ): bool {
				$activity = $active_by_item[ $item['id'] ][ $borrower ] ?? array();
				return $matches_item( $item ) && ( ! $borrower || match ( $status ) {
					'borrowed' => isset( $activity['loan'] ),
					'reserved' => isset( $activity['reserve'] ),
					default    => (bool) $activity,
				} );
			}
		);
		if ( ! is_wp_error( $entries ) ) {
			$entries = array_filter(
				$entries,
				static fn ( array $entry ): bool => isset( $by_id[ $entry['item_id'] ] )
					&& $matches_item( $by_id[ $entry['item_id'] ] )
					&& ( ! $borrower || $entry['borrower_id'] === $borrower )
					&& match ( $status ) {
						'borrowed' => in_array( $entry['status'], array( 'in_progress', 'overdue' ), true ),
						'reserved' => 'scheduled' === $entry['status'],
						default    => true,
					}
			);
		}

		ob_start();
		require __DIR__ . '/../../templates/workspace.php';
		return (string) ob_get_clean();
	}

	private function query_value( string $name ): string {
		return is_string( $_GET[ $name ] ?? null ) ? wp_unslash( $_GET[ $name ] ) : '';
	}

	private static function fiche_url( int $item_id ): string {
		return add_query_arg( Operations::ITEM_PARAM, $item_id, remove_query_arg( 'materiels_wp_recorded' ) ) . '#materiels-wp-operations';
	}
}
