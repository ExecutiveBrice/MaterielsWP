<?php

declare(strict_types=1);

namespace MaterielsWP\Repository;

defined( 'ABSPATH' ) || exit;

final class InventoryRepository {
	private const STOCK_COLUMNS = "
		COALESCE(SUM(CASE kind WHEN 'loan' THEN quantity WHEN 'return' THEN -quantity END), 0) AS borrowed,
		COALESCE(SUM(CASE kind WHEN 'hs' THEN quantity END), 0) AS out_of_service";

	public function __construct( private \wpdb $db ) {}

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
				'SELECT operation.*, transition.kind AS transition_kind
				FROM %i AS item
				LEFT JOIN %i AS operation ON operation.item_id = item.id
				LEFT JOIN %i AS transition ON transition.reservation_id = operation.id
				WHERE item.id = %d ORDER BY operation.id DESC',
				Schema::table( $this->db, 'items' ),
				$table, $table,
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
				"SELECT op.*, item.name AS item_name, returns.returned, returns.last_return
				FROM %i AS op
				INNER JOIN %i AS item ON item.id = op.item_id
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
							(COALESCE(returns.returned, 0) < op.quantity AND GREATEST(op.due_date, %s) >= %s)
							OR (returns.returned = op.quantity AND returns.last_return >= %s)
						))
					))",
				$table, Schema::table( $this->db, 'items' ), $table,
				$utc_start, $utc_end, $end, $start, $table, $today, $start, $utc_start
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

	public function with_locked_item( int $id, callable $operation ): int|\WP_Error {
		if ( false === $this->db->query( 'START TRANSACTION' ) ) {
			return $this->write_failed();
		}
		$committed = false;
		try {
			// All stock mutations lock the same fiche before reading the ledger.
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
			if ( ! $row ) {
				return $this->write_failed();
			}
			$result = $operation( self::stock( $row + array( 'quantity' => $quantity ) ) );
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
		foreach ( array( 'id', 'item_id', 'loan_id', 'reservation_id', 'quantity', 'previous_quantity', 'borrower_id', 'actor_id' ) as $key ) {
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
