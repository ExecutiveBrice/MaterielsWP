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
				$check = $this->check_capacity( $id, $fields['quantity'] - $stock['out_of_service'] );
				if ( is_wp_error( $check ) ) {
					return $check;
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
			$planned_end = $entry['event_end_at']
				? ( new \DateTimeImmutable( $entry['event_end_at'], $utc ) )->modify( '-1 second' )->setTimezone( $paris )->format( 'Y-m-d' )
				: $entry['due_date'];
			if ( 'return' === $entry['kind'] ) {
				$entry['status'] = 'returned';
				$entry['start_date'] = $entry['end_date'] = self::paris_date( $entry['recorded_at'], $paris );
			} elseif ( 'reserve' === $entry['kind'] ) {
				$entry['status'] = 'scheduled';
				$entry['end_date'] = $planned_end;
			} else {
				$entry['remaining'] = $entry['quantity'] - (int) $entry['returned'];
				if ( 0 === $entry['remaining'] ) {
					$entry['status'] = 'completed';
					$entry['end_date'] = self::paris_date( $entry['last_return'], $paris );
				} else {
					$overdue = $entry['event_end_at'] ? $entry['event_end_at'] <= gmdate( 'Y-m-d H:i:s' ) : $entry['due_date'] < $today_iso;
					$entry['status'] = $overdue ? 'overdue' : 'in_progress';
					$entry['end_date'] = max( $planned_end, $today_iso );
				}
			}
			unset( $entry['returned'], $entry['last_return'], $entry['previous_quantity'], $entry['reason'] );
		}
		unset( $entry );
		$entries = array_values( array_filter( $entries, static fn ( array $entry ): bool => $entry['start_date'] <= $end && $entry['end_date'] >= $start ) );
		usort( $entries, static fn ( array $a, array $b ): int => array( $a['start_date'], $a['item_name'], $a['id'] ) <=> array( $b['start_date'], $b['item_name'], $b['id'] ) );
		return $entries;
	}

	private static function paris_date( string $utc_timestamp, \DateTimeZone $paris ): string {
		return ( new \DateTimeImmutable( $utc_timestamp, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $paris )->format( 'Y-m-d' );
	}

	public function events(): array|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$events = $this->repository->events();
		return is_wp_error( $events ) ? $events : array_map( array( $this, 'event_types' ), $events );
	}

	private function event_types( array $event ): array {
		$event['id'] = (int) $event['id'];
		$event['borrower_id'] = (int) $event['borrower_id'];
		foreach ( array( 'start', 'end' ) as $key ) {
			$event[ $key . '_local' ] = ( new \DateTimeImmutable( $event[ $key . '_at' ], new \DateTimeZone( 'UTC' ) ) )->setTimezone( new \DateTimeZone( 'Europe/Paris' ) )->format( 'Y-m-d\TH:i' );
		}
		return $event;
	}

	public function create_event( array $input ): int|\WP_Error {
		if ( ! current_user_can( Access::MANAGE_EVENTS ) ) {
			return $this->forbidden();
		}
		$borrower_id = $this->integer( $input['borrower_id'] ?? get_current_user_id(), 1, PHP_INT_MAX );
		if ( ! $borrower_id || ! current_user_can( Access::BORROW, $borrower_id ) ) {
			return $this->forbidden();
		}
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$fields = $this->event_fields( $input );
		return is_wp_error( $fields ) ? $fields : $this->repository->create_event( $fields + array(
			'borrower_id' => $borrower_id, 'borrower_name' => get_userdata( $borrower_id )->display_name,
		) );
	}

	public function editable_events( array|\WP_Error $events ): array|\WP_Error {
		if ( ! current_user_can( Access::MANAGE_EVENTS ) ) {
			return $this->forbidden();
		}
		$actor = get_current_user_id();
		$now = gmdate( 'Y-m-d H:i:s' );
		return is_wp_error( $events ) ? $events : array_filter(
			$events,
			static fn ( array $event ): bool => self::owns_upcoming_event( $event, $actor, $now )
		);
	}

	private static function owns_upcoming_event( array $event, int $actor, string $now ): bool {
		return (int) $event['borrower_id'] === $actor && $event['start_at'] > $now;
	}

	public function update_event( int $id, array $input ): int|\WP_Error {
		if ( ! current_user_can( Access::MANAGE_EVENTS ) ) {
			return $this->forbidden();
		}
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$borrower_id = $this->integer( $input['borrower_id'] ?? null, 1, PHP_INT_MAX );
		return $this->repository->update_event(
			$id,
			function ( array $event ) use ( $borrower_id, $input ): array|\WP_Error {
				$now = gmdate( 'Y-m-d H:i:s' );
				if ( ! self::owns_upcoming_event( $event, get_current_user_id(), $now ) ) {
					return $this->forbidden();
				}
				$fields = $this->event_fields( $input, $this->event_types( $event ) );
				if ( is_wp_error( $fields ) ) {
					return $fields;
				}
				if ( $fields['start_at'] <= $now ) {
					return $this->invalid( __( 'Choisissez une date et une heure de début à venir.', 'materiels-wp' ) );
				}
				$borrower_name = $event['borrower_name'];
				if ( $borrower_id !== (int) $event['borrower_id'] ) {
					if ( ! $borrower_id || ! current_user_can( Access::BORROW, $borrower_id ) ) {
						return $this->forbidden();
					}
					$borrower_name = get_userdata( $borrower_id )->display_name;
				}
				return $fields + array( 'borrower_id' => $borrower_id, 'borrower_name' => $borrower_name );
			},
			$this->check_capacity(...)
		);
	}

	private function event_fields( array $input, array $original = array() ): array|\WP_Error {
		$name = $this->name( $input['name'] ?? '' );
		$fields = array( 'name' => $name );
		foreach ( array( 'start', 'end' ) as $boundary ) {
			$value = $input[ $boundary . '_at' ] ?? null;
			// Preserve the original UTC offset when a repeated local time was left as is.
			$fields[ $boundary . '_at' ] = isset( $original[ $boundary . '_local' ] ) && $value === $original[ $boundary . '_local' ]
				? $original[ $boundary . '_at' ]
				: $this->local_datetime( $value );
		}
		if ( ! $name || ! $fields['start_at'] || ! $fields['end_at'] || $fields['end_at'] <= $fields['start_at'] ) {
			return $this->invalid( __( 'Indiquez un nom et des dates avec horaires valides (minutes 00 ou 30), avec une fin après le début (heure de Paris).', 'materiels-wp' ) );
		}
		return $fields;
	}

	private function local_datetime( mixed $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:(00|30)$/D', $value ) ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i', $value, new \DateTimeZone( 'Europe/Paris' ) );
		return $date && $date->format( 'Y-m-d\TH:i' ) === $value
			? $date->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : null;
	}

	public function event_items( int $event_id ): array|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$event = $this->repository->event( $event_id );
		$items = $this->list_items();
		if ( is_wp_error( $event ) || is_wp_error( $items ) ) {
			return is_wp_error( $event ) ? $event : $items;
		}
		foreach ( $items as &$item ) {
			$remaining = $this->available_for_event( $item['id'], $item['quantity'] - $item['out_of_service'], $event );
			if ( is_wp_error( $remaining ) ) {
				return $remaining;
			}
			$item['available_for_event'] = $remaining;
			$journal = $this->journal( $item['id'] );
			if ( is_wp_error( $journal ) ) {
				return $journal;
			}
			$item['event_operations'] = array_values( array_filter( $journal, static fn ( array $op ): bool => $op['event_id'] === $event_id
				&& ( 'loan' === $op['kind'] || ( 'reserve' === $op['kind'] && 'handed_over' !== $op['status'] ) ) ) );
		}
		unset( $item );
		return $items;
	}

	private function available_for_event( int $item_id, int $capacity, array $event ): int|\WP_Error {
		if ( $event['end_at'] <= gmdate( 'Y-m-d H:i:s' ) ) {
			return 0;
		}
		$commitments = $this->repository->commitments( $item_id );
		return is_wp_error( $commitments ) ? $commitments : Availability::remaining(
			$capacity, $commitments, $event['start_at'], $event['end_at'], gmdate( 'Y-m-d H:i:s' )
		);
	}

	private function check_capacity( int $item_id, int $capacity ): true|\WP_Error {
		$commitments = $this->repository->commitments( $item_id );
		if ( is_wp_error( $commitments ) ) {
			return $commitments;
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$peak = PHP_INT_MAX - Availability::remaining( PHP_INT_MAX, $commitments, $now, '9999-12-31 23:59:59', $now );
		return $peak <= $capacity ? true : $this->conflict( __( 'Le stock doit couvrir le matériel déjà affecté aux évènements.', 'materiels-wp' ) );
	}

	public function borrow( int $id, array $input ): int|\WP_Error {
		if ( ! Schema::is_current() ) {
			return $this->unavailable();
		}
		$event_id = $this->integer( $input['event_id'] ?? null, 1, PHP_INT_MAX );
		$quantity = $this->integer( $input['quantity'] ?? null, 1, self::MAX_QUANTITY );
		if ( ! $event_id || ! $quantity ) {
			return $this->invalid( __( 'Choisissez un évènement et une quantité entière positive.', 'materiels-wp' ) );
		}
		return $this->repository->with_locked_item( $id, function ( array $stock, array $event ) use ( $id, $quantity ): int|\WP_Error {
			if ( ! current_user_can( Access::BORROW, (int) $event['borrower_id'] ) ) {
				return $this->forbidden();
			}
			if ( $event['end_at'] <= gmdate( 'Y-m-d H:i:s' ) ) {
				return $this->conflict( __( 'Cet évènement est terminé.', 'materiels-wp' ) );
			}
			$available = $this->available_for_event( $id, $stock['quantity'] - $stock['out_of_service'], $event );
			if ( is_wp_error( $available ) ) {
				return $available;
			}
			if ( $quantity > $available ) {
				return $this->conflict( __( 'La quantité demandée est indisponible sur le créneau de cet évènement.', 'materiels-wp' ) );
			}
			$local = $this->event_types( $event );
			return $this->record( $id, 'reserve', $quantity, array(
				'event_id' => (int) $event['id'],
				'borrower_id' => (int) $event['borrower_id'], 'borrower_name' => $event['borrower_name'],
				'start_date' => substr( $local['start_local'], 0, 10 ), 'due_date' => substr( $local['end_local'], 0, 10 ),
			) );
		}, $event_id );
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
				if ( $handover && $reservation['event_id'] ) {
					$event = $this->repository->event( $reservation['event_id'] );
					if ( is_wp_error( $event ) ) {
						return $event;
					}
					$now = gmdate( 'Y-m-d H:i:s' );
					if ( $now < $event['start_at'] || $now >= $event['end_at'] ) {
						return $this->conflict( __( 'La remise doit avoir lieu pendant le créneau de l’évènement.', 'materiels-wp' ) );
					}
				}
				if ( $handover && $reservation['start_date'] > self::today()->format( 'Y-m-d' ) ) {
					return $this->conflict( __( 'La remise peut être enregistrée à partir de la date de début.', 'materiels-wp' ) );
				}
				if ( $handover && $reservation['quantity'] > $stock['available'] ) {
					return $this->conflict( __( 'Le stock disponible est insuffisant pour remettre toute la quantité réservée.', 'materiels-wp' ) );
				}
				return $this->record( $id, $handover ? 'loan' : 'cancel', $reservation['quantity'], array(
					'reservation_id' => $reservation_id,
					'event_id'       => $reservation['event_id'],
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
					'event_id'      => $loan['event_id'],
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
				$check = $this->check_capacity( $id, $stock['quantity'] - $quantity );
				if ( is_wp_error( $check ) ) {
					return $check;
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
