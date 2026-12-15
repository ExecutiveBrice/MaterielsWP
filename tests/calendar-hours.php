<?php

use MaterielsWP\Repository\InventoryRepository;
use MaterielsWP\Repository\Schema;
use MaterielsWP\Service\Inventory;

global $wpdb;
$inventory = new Inventory( new InventoryRepository( $wpdb ) );
$utc = new DateTimeZone( 'UTC' );
$paris = new DateTimeZone( 'Europe/Paris' );
$now = new DateTimeImmutable( 'now', $utc );
$events = Schema::table( $wpdb, 'events' );
$operations = Schema::table( $wpdb, 'operations' );
$item_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i', Schema::table( $wpdb, 'items' ) ) );
$failure = null;
$wpdb->query( 'START TRANSACTION' );
try {
	foreach ( array(
		'overdue' => array( $now->modify( '-2 hours' ), $now->modify( '-1 hour' ) ),
		'midnight' => array( new DateTimeImmutable( 'tomorrow 20:00', $paris ), new DateTimeImmutable( 'tomorrow +1 day 00:00', $paris ) ),
	) as $case => list( $start, $end ) ) {
		$wpdb->insert( $events, array( 'name' => 'Calendar hours test', 'start_at' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), 'end_at' => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), 'borrower_id' => 1, 'borrower_name' => 'Test' ) );
		$event_id = (int) $wpdb->insert_id;
		$wpdb->insert( $operations, array( 'item_id' => $item_id, 'event_id' => $event_id, 'kind' => 'loan', 'quantity' => 1, 'borrower_id' => 1, 'borrower_name' => 'Test', 'actor_id' => 1, 'actor_name' => 'Test', 'start_date' => $start->setTimezone( $paris )->format( 'Y-m-d' ), 'due_date' => $end->setTimezone( $paris )->format( 'Y-m-d' ), 'recorded_at' => $now->format( 'Y-m-d H:i:s' ) ) );
		$id = (int) $wpdb->insert_id;
		$date = 'overdue' === $case ? $now->setTimezone( $paris )->format( 'Y-m-d' ) : $end->setTimezone( $paris )->format( 'Y-m-d' );
		$entries = $inventory->calendar( $date, $date );
		if ( is_wp_error( $entries ) ) {
			throw new RuntimeException( $entries->get_error_message() );
		}
		$by_id = array_column( $entries, null, 'id' );
		if ( ( 'overdue' === $case && 'overdue' !== ( $by_id[ $id ]['status'] ?? '' ) ) || ( 'midnight' === $case && isset( $by_id[ $id ] ) ) ) {
			throw new RuntimeException( $case );
		}
	}
} catch ( Throwable $error ) {
	$failure = $error->getMessage();
} finally {
	$wpdb->query( 'ROLLBACK' );
}
if ( null !== $failure ) {
	WP_CLI::error( $failure );
}
WP_CLI::success( 'Calendar respects hourly overdue status and midnight loan boundaries.' );
