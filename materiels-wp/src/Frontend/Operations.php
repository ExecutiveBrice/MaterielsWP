<?php

declare(strict_types=1);

namespace MaterielsWP\Frontend;

use MaterielsWP\Rest\InventoryController;
use MaterielsWP\Security\Access;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class Operations {
	private const ACTION = 'materiels_wp_operation';
	public const SAVE_EVENT_ACTION = 'materiels_wp_save_event';
	public const ITEM_PARAM = 'materiels_wp_item';
	public const EVENT_PARAM = 'materiels_wp_event';
	private const CALENDAR_START = 'materiels_wp_calendar_start';
	private const CALENDAR_END = 'materiels_wp_calendar_end';

	public function __construct( private Inventory $inventory ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'submit' ) );
		add_action( 'admin_post_' . self::SAVE_EVENT_ACTION, array( $this, 'save_event' ) );
	}

	public function render( array $item, bool $workspace = false ): void {
		$journal = $this->inventory->journal( $item['id'] );
		if ( is_wp_error( $journal ) ) {
			echo '<p>' . esc_html( $journal->get_error_message() ) . '</p>';
			return;
		}

		$returned = array();
		$loans = array();
		$reservations = array();
		foreach ( $journal as $entry ) {
			if ( 'return' === $entry['kind'] ) {
				$loan_id = $entry['loan_id'];
				$returned[ $loan_id ] = ( $returned[ $loan_id ] ?? 0 ) + $entry['quantity'];
			} elseif ( 'loan' === $entry['kind'] ) {
				$entry['remaining'] = $entry['quantity'] - ( $returned[ $entry['id'] ] ?? 0 );
				$loans[ $entry['id'] ] = $entry;
			} elseif ( 'reserve' === $entry['kind'] && 'scheduled' === $entry['status'] ) {
				$reservations[] = $entry;
			}
		}

		$admin = current_user_can( Access::LIST_BORROWERS );
		$members = $admin ? Access::borrowers() : array();
		$actor = get_current_user_id();
		$can_borrow = $admin ? (bool) $members : current_user_can( Access::BORROW, $actor );
		$today = Inventory::today();
		$events = $this->inventory->events();
		$event_id = is_string( $_GET[ self::EVENT_PARAM ] ?? null ) ? wp_unslash( $_GET[ self::EVENT_PARAM ] ) : '';
		$time_zone = $today->getTimezone();
		$rest_nonce = $workspace ? wp_create_nonce( 'wp_rest' ) : '';
		require __DIR__ . '/../../templates/operations.php';
	}

	public function render_calendar( ?array $operations_item ): void {
		$today = Inventory::today();
		$first = $today->modify( 'first day of this month' );
		$start = $_GET[ self::CALENDAR_START ] ?? $first->format( 'Y-m-d' );
		$end = $_GET[ self::CALENDAR_END ] ?? $first->modify( '+2 months -1 day' )->format( 'Y-m-d' );
		$entries = $this->inventory->calendar( $start, $end );
		require __DIR__ . '/../../templates/calendar.php';
	}

	public function submit(): void {
		if ( ! current_user_can( Access::MANAGE_LOAN, get_current_user_id() ) ) {
			wp_die( esc_html__( 'Vous ne pouvez pas enregistrer cette opération.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}

		$input = wp_unslash( $_POST );
		$options = array( 'options' => array( 'min_range' => 1 ) );
		$item_id = filter_var( $input['item_id'] ?? null, FILTER_VALIDATE_INT, $options );
		$loan_id = filter_var( $input['loan_id'] ?? null, FILTER_VALIDATE_INT, $options );
		$kind = $input['operation'] ?? null;
		if ( 'event_create' === $kind ) {
			$this->authorize_event_management();
			check_admin_referer( self::nonce_action( 'event_create', 0, 0 ) );
			$result = $this->inventory->create_event( self::event_dates( $input ) );
			if ( is_wp_error( $result ) ) {
				wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data()['status'], 'back_link' => true ) );
			}
			$destination = remove_query_arg( array( self::ITEM_PARAM, 'materiels_wp_recorded' ), wp_get_referer() ?: home_url( '/' ) );
			wp_safe_redirect( add_query_arg( self::EVENT_PARAM, $result, $destination ) . '#materiels-wp-event-materials', 303 );
			exit;
		}
		if ( ! $item_id || ! in_array( $kind, array( 'loan', 'return', 'hs', 'handover', 'cancel' ), true )
			|| ( in_array( $kind, array( 'return', 'handover', 'cancel' ), true ) && ! $loan_id ) ) {
			wp_die( esc_html__( 'Opération invalide.', 'materiels-wp' ), '', array( 'response' => 400 ) );
		}

		check_admin_referer( self::nonce_action( $kind, $item_id, $loan_id ?: 0 ) );
		$result = match ( $kind ) {
			'loan'   => $this->inventory->borrow( $item_id, $input ),
			'return' => $this->inventory->return_loan( $item_id, $loan_id, $input ),
			'hs'     => $this->inventory->change_out_of_service( $item_id, $input ),
			'handover', 'cancel' => $this->inventory->transition_reservation( $item_id, $loan_id, 'handover' === $kind ),
		};
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data()['status'], 'back_link' => true ) );
		}

		$destination = wp_get_referer() ?: admin_url( 'admin.php?page=materiels-wp' );
		if ( 'loan' === $kind && '1' === ( $input['event_materials'] ?? null ) ) {
			$destination = remove_query_arg( self::ITEM_PARAM, $destination );
			$destination = add_query_arg( array( self::EVENT_PARAM => (int) $input['event_id'], 'materiels_wp_recorded' => $result ? '1' : '0' ), $destination );
			wp_safe_redirect( $destination . '#materiels-wp-event-materials', 303 );
			exit;
		}
		$destination = add_query_arg( array( self::ITEM_PARAM => $item_id, 'materiels_wp_recorded' => $result ? '1' : '0' ), $destination );
		wp_safe_redirect( $destination . '#materiels-wp-operations', 303 );
		exit;
	}

	public function save_event(): void {
		$this->authorize_event_management();

		$input = wp_unslash( $_POST );
		$id = filter_var( $input['event_id'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( ! $id ) {
			wp_die( esc_html__( 'Action de gestion invalide.', 'materiels-wp' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::event_edit_nonce( $id ) );
		$result = $this->inventory->update_event( $id, self::event_dates( $input ) );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data()['status'], 'back_link' => true ) );
		}

		$destination = wp_get_referer() ?: home_url( '/' );
		wp_safe_redirect( add_query_arg( 'event_updated', '1', $destination ) . '#materiels-wp-settings-events', 303 );
		exit;
	}

	private function authorize_event_management(): void {
		if ( ! current_user_can( Access::MANAGE_EVENTS ) ) {
			wp_die( esc_html__( 'La gestion des évènements est réservée aux administrateurs Matériel.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}
	}

	public static function event_edit_nonce( int $id ): string {
		return self::SAVE_EVENT_ACTION . '_' . $id;
	}

	private static function event_dates( array $input ): array {
		foreach ( array( 'start', 'end' ) as $boundary ) {
			$day = $input[ $boundary . '_day' ] ?? null;
			$time = $input[ $boundary . '_time' ] ?? null;
			$input[ $boundary . '_at' ] = is_string( $day ) && is_string( $time ) ? $day . 'T' . $time : '';
		}
		return $input;
	}

	private static function nonce_action( string $kind, int $item_id, int $loan_id ): string {
		return self::ACTION . "_{$kind}_{$item_id}_{$loan_id}";
	}

	public static function event_form(): void {
		echo '<form class="mwp-fields" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::nonce_action( 'event_create', 0, 0 ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="operation" value="event_create">';
	}

	public static function open_form( bool $workspace, string $kind, int $item_id, int $loan_id = 0 ): void {
		$route = $workspace ? rest_url( InventoryController::NAMESPACE . "/materiels/$item_id/" . match ( $kind ) {
			'loan'     => 'emprunts',
			'return'   => "emprunts/$loan_id/retours",
			'handover' => "reservations/$loan_id/remise",
			'cancel'   => "reservations/$loan_id/annulation",
			'hs'       => 'hors-service',
		} ) : '';
		?>
		<form class="mwp-fields" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php if ( $route ) : ?> data-mwp-route="<?php echo esc_url( $route ); ?>"<?php endif; ?>>
		<?php
		wp_nonce_field( self::nonce_action( $kind, $item_id, $loan_id ) );
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="operation" value="<?php echo esc_attr( $kind ); ?>">
		<input type="hidden" name="item_id" value="<?php echo esc_attr( (string) $item_id ); ?>">
		<?php if ( $loan_id ) : ?>
			<input type="hidden" name="loan_id" value="<?php echo esc_attr( (string) $loan_id ); ?>">
		<?php endif; ?>
		<?php
	}
}
