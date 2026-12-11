<?php

declare(strict_types=1);

namespace MaterielsWP\Service;

use MaterielsWP\Repository\InventoryRepository;
use MaterielsWP\Repository\Schema;
use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;

final class Inventory {
	public const MAX_QUANTITY = 4294967295;

	public function __construct( private InventoryRepository $repository ) {}

	public function list_items(): array|\WP_Error {
		$items = Schema::is_current() ? $this->repository->list_items() : null;
		return $items ?? $this->unavailable();
	}

	public function list_zones(): array|\WP_Error {
		$zones = Schema::is_current() ? $this->repository->list_zones() : null;
		return $zones ?? $this->unavailable();
	}

	public function save_zone( int $id, array $input ): int|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$name = $this->name( $input['name'] ?? '' );
		$color = sanitize_hex_color( is_string( $input['color'] ?? null ) ? $input['color'] : '' );
		if ( null === $name || ! $color || strlen( $color ) !== 7 ) {
			return new \WP_Error( 'materiels_wp_invalid_zone', __( 'Indiquez un nom de 1 à 150 caractères et une couleur hexadécimale à six chiffres.', 'materiels-wp' ), array( 'status' => 400 ) );
		}
		return $this->repository->save_zone( $id, array( 'name' => $name, 'color' => strtolower( $color ) ) );
	}

	public function delete_zone( int $id ): true|\WP_Error {
		return Schema::is_current() ? $this->repository->delete_zone( $id ) : $this->unavailable();
	}

	public function save_item( int $id, array $input, array $upload ): int|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$name = $this->name( $input['name'] ?? '' );
		$quantity = $this->positive_integer( $input['quantity'] ?? '', self::MAX_QUANTITY );
		$zone_id = $this->positive_integer( $input['zone_id'] ?? '', PHP_INT_MAX );
		if ( null === $name || ! $quantity || ! $zone_id ) {
			return new \WP_Error( 'materiels_wp_invalid_item', __( 'Indiquez un nom de 1 à 150 caractères, un zonage et une quantité entière strictement positive (maximum 4 294 967 295).', 'materiels-wp' ), array( 'status' => 400 ) );
		}
		$fields = array( 'name' => $name, 'quantity' => $quantity, 'zone_id' => $zone_id );
		if ( ( $upload['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_NO_FILE ) {
			$photo = Photo::crop( $upload, $input );
			if ( is_wp_error( $photo ) ) {
				return $photo;
			}
			$fields['photo'] = $photo;
		} elseif ( '1' === ( $input['remove_photo'] ?? '' ) ) {
			$fields['photo'] = null;
		}
		if ( ! $id ) {
			return $this->repository->save_item( $id, $fields );
		}
		return $this->repository->with_locked_item(
			$id,
			function ( array $stock ) use ( $id, $fields ): int|\WP_Error {
				if ( $fields['quantity'] < $stock['borrowed'] + $stock['out_of_service'] ) {
					return $this->conflict( __( 'La quantité totale doit couvrir les unités empruntées et hors service.', 'materiels-wp' ) );
				}
				return $this->repository->save_item( $id, $fields );
			}
		);
	}

	public function journal( int $id ): array|\WP_Error {
		return Schema::is_current() ? $this->repository->journal( $id ) : $this->unavailable();
	}

	public function active_borrowers(): array|\WP_Error {
		return Schema::is_current() ? $this->repository->active_borrowers() : $this->unavailable();
	}

	public static function today(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'today', new \DateTimeZone( 'Europe/Paris' ) );
	}

	public function calendar( mixed $start, mixed $end ): array|\WP_Error {
		if ( ! $this->valid_date( $start ) || ! $this->valid_date( $end ) || $end < $start ) {
			return $this->invalid( __( 'Indiquez une période de calendrier dont la fin est égale ou postérieure au début.', 'materiels-wp' ) );
		}
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}

		$today = self::today();
		$paris = $today->getTimezone();
		$utc = new \DateTimeZone( 'UTC' );
		$utc_start = ( new \DateTimeImmutable( $start, $paris ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$utc_end = ( new \DateTimeImmutable( $end . ' 23:59:59', $paris ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$today_iso = $today->format( 'Y-m-d' );
		$entries = $this->repository->calendar( $start, $end, $today_iso, $utc_start, $utc_end );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}

		foreach ( $entries as &$entry ) {
			$entry['remaining'] = null;
			if ( 'return' === $entry['kind'] ) {
				$entry['status'] = 'returned';
				$entry['start_date'] = $entry['end_date'] = self::paris_date( $entry['recorded_at'], $paris );
			} elseif ( 'reserve' === $entry['kind'] ) {
				$entry['status'] = 'scheduled';
				$entry['end_date'] = $entry['due_date'];
			} else {
				$entry['remaining'] = $entry['quantity'] - (int) $entry['returned'];
				if ( 0 === $entry['remaining'] ) {
					$entry['status'] = 'completed';
					$entry['end_date'] = self::paris_date( $entry['last_return'], $paris );
				} else {
					$entry['status'] = $entry['due_date'] < $today_iso ? 'overdue' : 'in_progress';
					$entry['end_date'] = max( $entry['due_date'], $today_iso );
				}
			}
			unset( $entry['returned'], $entry['last_return'], $entry['previous_quantity'], $entry['reason'] );
		}
		unset( $entry );
		usort( $entries, static fn ( array $a, array $b ): int => array( $a['start_date'], $a['item_name'], $a['id'] ) <=> array( $b['start_date'], $b['item_name'], $b['id'] ) );
		return $entries;
	}

	private static function paris_date( string $utc_timestamp, \DateTimeZone $paris ): string {
		return ( new \DateTimeImmutable( $utc_timestamp, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $paris )->format( 'Y-m-d' );
	}

	public function borrow( int $id, array $input ): int|\WP_Error {
		$borrower_id = $this->integer( $input['borrower_id'] ?? get_current_user_id(), 1, PHP_INT_MAX );
		if ( false === $borrower_id || ! current_user_can( Access::BORROW, $borrower_id ) ) {
			return $this->forbidden();
		}
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$borrower = get_userdata( $borrower_id );
		$quantity = $this->integer( $input['quantity'] ?? null, 1, self::MAX_QUANTITY );
		$today = self::today();
		$start = $input['start_date'] ?? $today->format( 'Y-m-d' );
		$due = $input['due_date'] ?? $today->modify( '+1 day' )->format( 'Y-m-d' );
		if ( false === $quantity || ! $this->valid_date( $start ) || ! $this->valid_date( $due ) || $due < $start ) {
			return $this->invalid( __( 'Indiquez une quantité positive et une date de retour au moins égale au début.', 'materiels-wp' ) );
		}

		return $this->repository->with_locked_item(
			$id,
			function ( array $stock ) use ( $id, $borrower, $quantity, $start, $due ): int|\WP_Error {
				$reservation = $start > self::today()->format( 'Y-m-d' );
				$limit = $reservation ? $stock['quantity'] - $stock['out_of_service'] : $stock['available'];
				if ( $quantity > $limit ) {
					return $this->conflict( $reservation
						? __( 'La quantité demandée dépasse le stock en service.', 'materiels-wp' )
						: __( 'La quantité demandée dépasse le stock disponible.', 'materiels-wp' ) );
				}
				return $this->record( $id, $reservation ? 'reserve' : 'loan', $quantity, array(
					'borrower_id'   => (int) $borrower->ID,
					'borrower_name' => $borrower->display_name,
					'start_date'    => $start,
					'due_date'      => $due,
				) );
			}
		);
	}

	public function transition_reservation( int $id, int $reservation_id, bool $handover ): int|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		return $this->repository->with_locked_item(
			$id,
			function ( array $stock ) use ( $id, $reservation_id, $handover ): int|\WP_Error {
				$reservation = $this->repository->get_reservation( $id, $reservation_id );
				if ( is_wp_error( $reservation ) ) {
					return $reservation;
				}
				if ( ! current_user_can( Access::MANAGE_LOAN, $reservation['borrower_id'] ) ) {
					return $this->forbidden();
				}
				if ( 'scheduled' !== $reservation['status'] ) {
					return $this->conflict( __( 'Cette réservation n’est plus ouverte.', 'materiels-wp' ) );
				}
				if ( $handover && $reservation['start_date'] > self::today()->format( 'Y-m-d' ) ) {
					return $this->conflict( __( 'La remise peut être enregistrée à partir de la date de début.', 'materiels-wp' ) );
				}
				if ( $handover && $reservation['quantity'] > $stock['available'] ) {
					return $this->conflict( __( 'Le stock disponible est insuffisant pour remettre toute la quantité réservée.', 'materiels-wp' ) );
				}
				return $this->record( $id, $handover ? 'loan' : 'cancel', $reservation['quantity'], array(
					'reservation_id' => $reservation_id,
					'borrower_id'    => $reservation['borrower_id'],
					'borrower_name'  => $reservation['borrower_name'],
					'start_date'     => $reservation['start_date'],
					'due_date'       => $reservation['due_date'],
				) );
			}
		);
	}

	public function return_loan( int $id, int $loan_id, array $input ): int|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		return $this->repository->with_locked_item(
			$id,
			function () use ( $id, $loan_id, $input ): int|\WP_Error {
				$loan = $this->repository->get_loan( $id, $loan_id );
				if ( is_wp_error( $loan ) ) {
					return $loan;
				}
				if ( ! current_user_can( Access::MANAGE_LOAN, $loan['borrower_id'] ) ) {
					return $this->forbidden();
				}
				$quantity = $this->integer( $input['quantity'] ?? $loan['remaining'], 1, self::MAX_QUANTITY );
				if ( 0 === $loan['remaining'] ) {
					return $this->conflict( __( 'Cet emprunt est déjà entièrement rapporté.', 'materiels-wp' ) );
				}
				if ( false === $quantity ) {
					return $this->invalid( __( 'Indiquez une quantité entière strictement positive.', 'materiels-wp' ) );
				}
				if ( $quantity > $loan['remaining'] ) {
					return $this->conflict( __( 'La quantité rapportée dépasse le solde de cet emprunt.', 'materiels-wp' ) );
				}
				return $this->record( $id, 'return', $quantity, array(
					'loan_id'       => $loan_id,
					'borrower_id'   => $loan['borrower_id'],
					'borrower_name' => $loan['borrower_name'],
				) );
			}
		);
	}

	public function change_out_of_service( int $id, array $input ): int|\WP_Error {
		if ( ! current_user_can( Access::CHANGE_OUT_OF_SERVICE ) ) {
			return $this->forbidden();
		}
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$quantity = $this->integer( $input['quantity'] ?? null, 0, self::MAX_QUANTITY );
		if ( false === $quantity ) {
			return $this->invalid( __( 'Indiquez une quantité hors service entière et positive ou nulle.', 'materiels-wp' ) );
		}
		$reason = is_string( $input['reason'] ?? null ) ? sanitize_text_field( $input['reason'] ) : '';
		return $this->repository->with_locked_item(
			$id,
			function ( array $stock ) use ( $id, $quantity, $reason ): int|\WP_Error {
				$previous = $stock['out_of_service'];
				if ( $quantity === $previous ) {
					return 0;
				}
				if ( $quantity > $stock['quantity'] - $stock['borrowed'] ) {
					return $this->conflict( __( 'Seules les unités non empruntées peuvent être mises hors service.', 'materiels-wp' ) );
				}
				if ( ! preg_match( '/^.{1,500}$/u', $reason ) ) {
					return $this->invalid( __( 'Indiquez un motif de 1 à 500 caractères.', 'materiels-wp' ) );
				}
				return $this->record( $id, 'hs', $quantity - $previous, array(
					'previous_quantity' => $previous,
					'reason'            => $reason,
				) );
			}
		);
	}

	public function get_photo( int $id ): string|\WP_Error {
		$photo = Schema::is_current() ? $this->repository->get_photo( $id ) : false;
		if ( false === $photo ) {
			return $this->unavailable();
		}
		return $photo ?? new \WP_Error( 'materiels_wp_photo_not_found', __( 'Cette photo est introuvable.', 'materiels-wp' ), array( 'status' => 404 ) );
	}

	private function name( mixed $value ): ?string {
		$name = is_string( $value ) ? sanitize_text_field( $value ) : '';
		return preg_match( '/^.{1,150}$/us', $name ) ? $name : null;
	}

	private function positive_integer( mixed $value, int $max ): int|false {
		return is_string( $value ) && ctype_digit( $value )
			? filter_var( ltrim( $value, '0' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1, 'max_range' => $max ) ) )
			: false;
	}

	private function integer( mixed $value, int $min, int $max ): int|false {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! ctype_digit( $value ) ) ) {
			return false;
		}
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => $min, 'max_range' => $max ) ) );
	}

	private function valid_date( mixed $value ): bool {
		return is_string( $value )
			&& preg_match( '/^([1-9][0-9]{3})-([0-9]{2})-([0-9]{2})$/D', $value, $parts )
			&& checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}

	private function record( int $id, string $kind, int $quantity, array $details ): int|\WP_Error {
		$actor = wp_get_current_user();
		return $this->repository->append_operation( array(
			'item_id'     => $id,
			'kind'        => $kind,
			'quantity'    => $quantity,
			'actor_id'    => (int) $actor->ID,
			'actor_name'  => $actor->display_name,
			'recorded_at' => current_time( 'mysql', true ),
		) + $details );
	}

	private function forbidden(): \WP_Error {
		return new \WP_Error( 'materiels_wp_forbidden', __( 'Vous ne pouvez pas enregistrer cette opération.', 'materiels-wp' ), array( 'status' => 403 ) );
	}

	private function conflict( string $message ): \WP_Error {
		return new \WP_Error( 'materiels_wp_stock_conflict', $message, array( 'status' => 409 ) );
	}

	private function invalid( string $message ): \WP_Error {
		return new \WP_Error( 'materiels_wp_invalid_operation', $message, array( 'status' => 400 ) );
	}

	private function unavailable(): \WP_Error {
		return new \WP_Error(
			'materiels_wp_inventory_unavailable',
			__( 'L’inventaire est temporairement indisponible.', 'materiels-wp' ),
			array( 'status' => 503 )
		);
	}
}
