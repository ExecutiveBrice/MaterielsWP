<?php

declare(strict_types=1);

namespace MaterielsWP\Frontend;

use MaterielsWP\Rest\InventoryController;
use MaterielsWP\Security\Access;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class Operations {
	private const ACTION = 'materiels_wp_operation';
	public const ITEM_PARAM = 'materiels_wp_item';
	private const CALENDAR_START = 'materiels_wp_calendar_start';
	private const CALENDAR_END = 'materiels_wp_calendar_end';

	public function __construct( private Inventory $inventory ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'submit' ) );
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
		$destination = add_query_arg( array( self::ITEM_PARAM => $item_id, 'materiels_wp_recorded' => $result ? '1' : '0' ), $destination );
		wp_safe_redirect( $destination . '#materiels-wp-operations', 303 );
		exit;
	}

	private static function nonce_action( string $kind, int $item_id, int $loan_id ): string {
		return self::ACTION . "_{$kind}_{$item_id}_{$loan_id}";
	}

	private static function open_form( bool $workspace, string $kind, int $item_id, int $loan_id = 0 ): void {
		$route = $workspace ? rest_url( InventoryController::NAMESPACE . "/materiels/$item_id/" . match ( $kind ) {
			'loan'     => 'emprunts',
			'return'   => "emprunts/$loan_id/retours",
			'handover' => "reservations/$loan_id/remise",
			'cancel'   => "reservations/$loan_id/annulation",
			'hs'       => 'hors-service',
		} ) : '';
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php if ( $route ) : ?> class="mwp-fields" data-mwp-route="<?php echo esc_url( $route ); ?>"<?php endif; ?>>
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
