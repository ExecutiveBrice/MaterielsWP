<?php

declare(strict_types=1);

namespace MaterielsWP\Repository;

defined( 'ABSPATH' ) || exit;

final class InventoryRepository {
	private const STOCK_COLUMNS = "
		COALESCE(SUM(CASE kind WHEN 'loan' THEN quantity WHEN 'return' THEN -quantity END), 0) AS borrowed,
		COALESCE(SUM(CASE kind WHEN 'hs' THEN quantity END), 0) AS out_of_service";

	public function __construct( private \wpdb $db ) {}

	public function create_event( array $fields ): int|\WP_Error {
		$table = Schema::table( $this->db, 'events' );
		return $this->saved_id( $table, 0, $this->db->insert( $table, $fields, array( '%s', '%s', '%s', '%d', '%s' ) ) );
	}

	public function events(): array|\WP_Error {
		$rows = $this->db->get_results( $this->db->prepare(
			'SELECT * FROM %i ORDER BY start_at, id', Schema::table( $this->db, 'events' )
		), ARRAY_A );
		return $this->db->last_error ? $this->write_failed() : $rows;
	}

	public function event( int $id, bool $lock = false ): array|\WP_Error {
		$row = $this->db->get_row( $this->db->prepare(
			'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), Schema::table( $this->db, 'events' ), $id
		), ARRAY_A );
		return $this->db->last_error ? $this->write_failed() : ( $row ?: $this->not_found() );
	}

	public function update_event( int $id, callable $changes, callable $validate ): int|\WP_Error {
		return $this->transaction( function () use ( $id, $changes, $validate ): int|\WP_Error {
			$event = $this->event( $id, true );
			if ( is_wp_error( $event ) ) {
				return $event;
			}
			$fields = $changes( $event );
			if ( is_wp_error( $fields ) ) {
				return $fields;
			}
			$dates_changed = $event['start_at'] !== $fields['start_at'] || $event['end_at'] !== $fields['end_at'];
			$sync_reservations = $dates_changed || (int) $event['borrower_id'] !== $fields['borrower_id'];
			$operations = Schema::table( $this->db, 'operations' );
			if ( $sync_reservations ) {
				$items = $this->db->get_col( $this->db->prepare(
					"SELECT id FROM %i
					WHERE id IN (SELECT item_id FROM %i WHERE event_id = %d AND kind IN ('reserve', 'loan'))
					ORDER BY id FOR UPDATE",
					Schema::table( $this->db, 'items' ), $operations, $id
				) );
				if ( $this->db->last_error ) {
					return $this->write_failed();
				}
			}
			$table = Schema::table( $this->db, 'events' );
			$result = $this->db->update( $table, $fields, array( 'id' => $id ), array( '%s', '%s', '%s', '%d', '%s' ), array( '%d' ) );
			if ( false === $result ) {
				return $this->write_failed();
			}
			if ( ! $sync_reservations ) {
				return $id;
			}
			if ( $dates_changed ) {
				foreach ( $items as $item_id ) {
					$stock = $this->locked_stock( (int) $item_id );
					if ( is_wp_error( $stock ) ) {
						return $stock;
					}
					$check = $validate( (int) $item_id, $stock['quantity'] - $stock['out_of_service'] );
					if ( is_wp_error( $check ) ) {
						return $check;
					}
				}
			}
			// Closed reservations and recorded loans retain their original journal entries.
			$paris = new \DateTimeZone( 'Europe/Paris' );
			$utc = new \DateTimeZone( 'UTC' );
			$result = $this->db->query( $this->db->prepare(
				"UPDATE %i AS reservation LEFT JOIN %i AS transition ON transition.reservation_id = reservation.id
				SET reservation.start_date = %s, reservation.due_date = %s,
					reservation.borrower_id = %d, reservation.borrower_name = %s
				WHERE reservation.event_id = %d AND reservation.kind = 'reserve' AND transition.id IS NULL",
				$operations, $operations,
				( new \DateTimeImmutable( $fields['start_at'], $utc ) )->setTimezone( $paris )->format( 'Y-m-d' ),
				( new \DateTimeImmutable( $fields['end_at'], $utc ) )->setTimezone( $paris )->format( 'Y-m-d' ),
				$fields['borrower_id'], $fields['borrower_name'], $id
			) );
			return false === $result ? $this->write_failed() : $id;
		}, true );
	}

	/** Outstanding loans and reservations, including records predating events. */
	public function commitments( int $item_id ): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$rows = $this->db->get_results( $this->db->prepare(
			"SELECT op.id, op.kind, op.quantity - COALESCE(ret.returned, 0) AS quantity,
				op.start_date, op.due_date,
				CASE WHEN op.kind = 'loan' THEN LEAST(event.start_at, op.recorded_at) ELSE event.start_at END AS start_at,
				event.end_at
			FROM %i AS op
			LEFT JOIN %i AS event ON event.id = op.event_id
			LEFT JOIN (SELECT loan_id, SUM(quantity) AS returned FROM %i WHERE kind = 'return' GROUP BY loan_id) AS ret ON ret.loan_id = op.id
			WHERE op.item_id = %d AND (
				(op.kind = 'reserve' AND NOT EXISTS (SELECT 1 FROM %i AS transition WHERE transition.reservation_id = op.id))
				OR (op.kind = 'loan' AND op.quantity > COALESCE(ret.returned, 0))
			)", $table, Schema::table( $this->db, 'events' ), $table, $item_id, $table
		), ARRAY_A );
		return $this->db->last_error ? $this->write_failed() : $rows;
	}

	public function list_items(): ?array {
		$operations = Schema::table( $this->db, 'operations' );
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT item.id, item.name, item.quantity, item.photo IS NOT NULL AS has_photo,
					zone.id AS zone_id, zone.name AS zone_name, zone.color AS zone_color,
					stock.borrowed, stock.out_of_service, stock.reserved
				FROM %i AS item
				INNER JOIN %i AS zone ON zone.id = item.zone_id
				LEFT JOIN (
					SELECT item_id, ' . self::STOCK_COLUMNS . ",
						SUM(CASE WHEN kind = 'reserve' AND NOT EXISTS (
							SELECT 1 FROM %i AS transition WHERE transition.reservation_id = op.id
						) THEN quantity ELSE 0 END) AS reserved
					FROM %i AS op GROUP BY item_id
				) AS stock
					ON stock.item_id = item.id
				ORDER BY item.name, item.id",
				Schema::table( $this->db, 'items' ),
				Schema::table( $this->db, 'zones' ),
				$operations,
				$operations
			),
			ARRAY_A
		);
		if ( $this->db->last_error ) {
			return null;
		}

		return array_map(
			static fn ( array $row ): array => self::stock( $row ) + array(
				'id'       => (int) $row['id'],
				'name'     => $row['name'],
				'has_photo' => (bool) $row['has_photo'],
				'reserved' => (int) $row['reserved'],
				'zone'     => array(
					'id'    => (int) $row['zone_id'],
					'name'  => $row['zone_name'],
					'color' => $row['zone_color'],
				),
			),
			$rows
		);
	}

	public function journal( int $item_id ): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT operation.*, transition.kind AS transition_kind, event.name AS event_name
				FROM %i AS item
				LEFT JOIN %i AS operation ON operation.item_id = item.id
				LEFT JOIN %i AS transition ON transition.reservation_id = operation.id
				LEFT JOIN %i AS event ON event.id = operation.event_id
				WHERE item.id = %d ORDER BY operation.id DESC',
				Schema::table( $this->db, 'items' ),
				$table, $table, Schema::table( $this->db, 'events' ),
				$item_id
			),
			ARRAY_A
		);
		if ( $this->db->last_error ) {
			return $this->write_failed();
		}
		if ( ! $rows ) {
			return $this->not_found();
		}
		if ( null === $rows[0]['id'] ) {
			return array();
		}
		return array_map( array( self::class, 'operation_types' ), $rows );
	}

	public function active_borrowers(): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT op.item_id, op.borrower_id, op.borrower_name, op.kind
				FROM %i AS op
				WHERE (op.kind = 'loan' AND op.quantity > COALESCE(
					(SELECT SUM(ret.quantity) FROM %i AS ret WHERE ret.loan_id = op.id AND ret.kind = 'return'), 0
				)) OR (op.kind = 'reserve' AND NOT EXISTS (
					SELECT 1 FROM %i AS transition WHERE transition.reservation_id = op.id
				))
				ORDER BY op.id DESC",
				$table, $table, $table
			),
			ARRAY_A
		);
		return $this->db->last_error ? $this->write_failed() : $rows;
	}

	public function get_reservation( int $item_id, int $reservation_id ): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$row = $this->db->get_row(
			$this->db->prepare(
				"SELECT reservation.*, transition.kind AS transition_kind
				FROM %i AS reservation
				LEFT JOIN %i AS transition ON transition.reservation_id = reservation.id
				WHERE reservation.id = %d AND reservation.item_id = %d AND reservation.kind = 'reserve'",
				$table, $table, $reservation_id, $item_id
			),
			ARRAY_A
		);
		if ( $this->db->last_error ) {
			return $this->write_failed();
		}
		return $row ? self::operation_types( $row ) : $this->not_found();
	}

	public function calendar( string $start, string $end, string $today, string $utc_start, string $utc_end ): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT op.*, item.name AS item_name, event.name AS event_name, event.start_at AS event_start_at, event.end_at AS event_end_at, returns.returned, returns.last_return
				FROM %i AS op
				INNER JOIN %i AS item ON item.id = op.item_id
				LEFT JOIN %i AS event ON event.id = op.event_id
				LEFT JOIN (
					SELECT loan_id, SUM(quantity) AS returned, MAX(recorded_at) AS last_return
					FROM %i WHERE kind = 'return' GROUP BY loan_id
				) AS returns ON returns.loan_id = op.id
				WHERE (op.kind = 'return' AND op.recorded_at BETWEEN %s AND %s)
					OR (op.start_date <= %s AND (
						(op.kind = 'reserve' AND op.due_date >= %s AND NOT EXISTS (
							SELECT 1 FROM %i AS transition WHERE transition.reservation_id = op.id
						))
						OR (op.kind = 'loan' AND (
							(COALESCE(returns.returned, 0) < op.quantity AND (
								GREATEST(op.due_date, %s) >= %s OR event.end_at > %s
							))
							OR (returns.returned = op.quantity AND returns.last_return >= %s)
						))
					))",
				$table, Schema::table( $this->db, 'items' ), Schema::table( $this->db, 'events' ), $table,
				$utc_start, $utc_end, $end, $start, $table, $today, $start, $utc_start, $utc_start
			),
			ARRAY_A
		);
		return $this->db->last_error ? $this->write_failed() : array_map( array( self::class, 'operation_types' ), $rows );
	}

	public function get_loan( int $item_id, int $loan_id ): array|\WP_Error {
		$table = Schema::table( $this->db, 'operations' );
		$loan = $this->db->get_row(
			$this->db->prepare(
				"SELECT loan.*, loan.quantity - COALESCE(
					(SELECT SUM(ret.quantity) FROM %i AS ret WHERE ret.loan_id = loan.id AND ret.kind = 'return'), 0
				) AS remaining
				FROM %i AS loan WHERE loan.id = %d AND loan.item_id = %d AND loan.kind = 'loan'",
				$table, $table, $loan_id, $item_id
			),
			ARRAY_A
		);
		if ( $this->db->last_error ) {
			return $this->write_failed();
		}
		if ( ! $loan ) {
			return $this->not_found();
		}
		$loan['remaining'] = (int) $loan['remaining'];
		return self::operation_types( $loan );
	}

	public function append_operation( array $fields ): int|\WP_Error {
		$types = array_map( static fn ( $value ): string => is_int( $value ) ? '%d' : '%s', array_values( $fields ) );
		$result = $this->db->insert( Schema::table( $this->db, 'operations' ), $fields, $types );
		return $this->saved_id( Schema::table( $this->db, 'operations' ), 0, $result );
	}

	public function with_locked_item( int $id, callable $operation, int $event_id = 0 ): int|\WP_Error {
		return $this->transaction( function () use ( $id, $operation, $event_id ): int|\WP_Error {
			$event = $event_id ? $this->event( $event_id, true ) : null;
			if ( is_wp_error( $event ) ) {
				return $event;
			}
			// Event edits and reservations take the event lock before any item locks.
			$stock = $this->locked_stock( $id );
			return is_wp_error( $stock ) ? $stock : $operation( $stock, $event );
		} );
	}

	private function locked_stock( int $id ): array|\WP_Error {
		$quantity = $this->db->get_var(
			$this->db->prepare( 'SELECT quantity FROM %i WHERE id = %d FOR UPDATE', Schema::table( $this->db, 'items' ), $id )
		);
		if ( null === $quantity ) {
			return $this->db->last_error ? $this->write_failed() : $this->not_found();
		}
		$row = $this->db->get_row(
			$this->db->prepare(
				'SELECT ' . self::STOCK_COLUMNS . ' FROM %i WHERE item_id = %d',
				Schema::table( $this->db, 'operations' ), $id
			),
			ARRAY_A
		);
		return $row ? self::stock( $row + array( 'quantity' => $quantity ) ) : $this->write_failed();
	}

	private function transaction( callable $operation, bool $read_committed = false ): int|\WP_Error {
		// Rescheduling checks the ledger after acquiring all item locks, including concurrent handovers.
		if ( $read_committed && false === $this->db->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' ) ) {
			return $this->write_failed();
		}
		if ( false === $this->db->query( 'START TRANSACTION' ) ) {
			return $this->write_failed();
		}
		$committed = false;
		try {
			$result = $operation();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$committed = false !== $this->db->query( 'COMMIT' );
			return $committed ? $result : $this->write_failed();
		} finally {
			if ( ! $committed ) {
				$this->db->query( 'ROLLBACK' );
			}
		}
	}

	private static function stock( array $row ): array {
		$quantity = (int) $row['quantity'];
		$borrowed = (int) $row['borrowed'];
		$out_of_service = (int) $row['out_of_service'];
		return array(
			'quantity'       => $quantity,
			'available'      => $quantity - $borrowed - $out_of_service,
			'borrowed'       => $borrowed,
			'out_of_service' => $out_of_service,
		);
	}

	private static function operation_types( array $entry ): array {
		foreach ( array( 'id', 'item_id', 'event_id', 'loan_id', 'reservation_id', 'quantity', 'previous_quantity', 'borrower_id', 'actor_id' ) as $key ) {
			$entry[ $key ] = null === $entry[ $key ] ? null : (int) $entry[ $key ];
		}
		if ( 'reserve' === $entry['kind'] && array_key_exists( 'transition_kind', $entry ) ) {
			$entry['status'] = match ( $entry['transition_kind'] ) {
				'cancel' => 'cancelled',
				'loan'   => 'handed_over',
				default  => 'scheduled',
			};
		}
		unset( $entry['transition_kind'] );
		return $entry;
	}

	public function list_zones(): ?array {
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT id, name, color FROM %i ORDER BY name, id', Schema::table( $this->db, 'zones' ) ),
			ARRAY_A
		);
		if ( $this->db->last_error ) {
			return null;
		}

		return array_map(
			static fn ( array $row ): array => array(
				'id'    => (int) $row['id'],
				'name'  => $row['name'],
				'color' => $row['color'],
			),
			$rows
		);
	}

	public function get_photo( int $id ): string|null|false {
		$photo = $this->db->get_var(
			$this->db->prepare( 'SELECT photo FROM %i WHERE id = %d', Schema::table( $this->db, 'items' ), $id )
		);
		return $this->db->last_error ? false : $photo;
	}

	public function save_item( int $id, array $fields ): \WP_Error|int {
		$zones = Schema::table( $this->db, 'zones' );
		$items = Schema::table( $this->db, 'items' );
		$format = array( '%s', '%d', '%d' );
		if ( array_key_exists( 'photo', $fields ) ) {
			$format[] = '%s';
		}
		// The foreign key also checks the zone if it disappears during this write.
		$previous = $this->db->suppress_errors();
		try {
			$result = $id
				? $this->db->update( $items, $fields, array( 'id' => $id ), $format, array( '%d' ) )
				: $this->db->insert( $items, $fields, $format );
			if ( false === $result && false === $this->exists( $zones, $fields['zone_id'] ) ) {
				return new \WP_Error( 'materiels_wp_invalid_zone', __( 'Choisissez un zonage existant.', 'materiels-wp' ), array( 'status' => 400 ) );
			}
			return $this->saved_id( $items, $id, $result );
		} finally {
			$this->db->suppress_errors( $previous );
		}
	}

	public function save_zone( int $id, array $fields ): \WP_Error|int {
		$table = Schema::table( $this->db, 'zones' );
		$format = array( '%s', '%s' );
		$result = $id
			? $this->db->update( $table, $fields, array( 'id' => $id ), $format, array( '%d' ) )
			: $this->db->insert( $table, $fields, $format );
		return $this->saved_id( $table, $id, $result );
	}

	public function delete_zone( int $id ): true|\WP_Error {
		$previous = $this->db->suppress_errors();
		try {
			// InnoDB rejects this DELETE while any fiche references the zone.
			$result = $this->db->delete( Schema::table( $this->db, 'zones' ), array( 'id' => $id ), array( '%d' ) );
			if ( 1 === $result ) {
				return true;
			}
			if ( 0 === $result ) {
				return $this->not_found();
			}
			$used = $this->db->get_var(
				$this->db->prepare( 'SELECT id FROM %i WHERE zone_id = %d LIMIT 1', Schema::table( $this->db, 'items' ), $id )
			);
			return $used
				? new \WP_Error( 'materiels_wp_zone_in_use', __( 'Ce zonage est encore utilisé par une fiche de matériel.', 'materiels-wp' ), array( 'status' => 409 ) )
				: $this->write_failed();
		} finally {
			$this->db->suppress_errors( $previous );
		}
	}

	private function saved_id( string $table, int $id, int|false $result ): int|\WP_Error {
		if ( false === $result ) {
			return $this->write_failed();
		}
		if ( 0 === $result && $id ) {
			return match ( $this->exists( $table, $id ) ) {
				true => $id,
				false => $this->not_found(),
				null => $this->write_failed(),
			};
		}
		return $id ?: (int) $this->db->insert_id;
	}

	private function exists( string $table, int $id ): ?bool {
		$found = $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) );
		return $this->db->last_error ? null : null !== $found;
	}

	private function not_found(): \WP_Error {
		return new \WP_Error( 'materiels_wp_not_found', __( 'Cette entrée est introuvable.', 'materiels-wp' ), array( 'status' => 404 ) );
	}

	private function write_failed(): \WP_Error {
		return new \WP_Error( 'materiels_wp_write_failed', __( 'Impossible d’enregistrer la modification.', 'materiels-wp' ), array( 'status' => 503 ) );
	}
}
