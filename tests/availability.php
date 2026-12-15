<?php

use MaterielsWP\Service\Availability;

$now = '2027-01-01 00:00:00';
$booking = static fn ( string $start, string $end, int $quantity, string $kind = 'reserve' ): array => array(
	'start_at' => $start, 'end_at' => $end, 'quantity' => $quantity, 'kind' => $kind,
);
$a = $booking( '2027-02-01 08:00:00', '2027-02-01 10:00:00', 3 );
$b = $booking( '2027-02-01 10:00:00', '2027-02-01 12:00:00', 3 );
$cases = array(
	'peak rather than sum' => array( 7, array( $a, $b ), '2027-02-01 09:00:00', '2027-02-01 11:00:00', 4 ),
	'adjacent boundary' => array( 7, array( $a ), '2027-02-01 10:00:00', '2027-02-01 11:00:00', 7 ),
	'one-minute overlap' => array( 7, array( $a ), '2027-02-01 09:59:00', '2027-02-01 11:00:00', 4 ),
	'multi-day' => array( 7, array( $booking( '2027-02-01 08:00:00', '2027-02-04 18:00:00', 5 ) ), '2027-02-02 18:00:00', '2027-02-03 08:00:00', 2 ),
	'late physical loan' => array( 7, array( $booking( '2026-12-01 08:00:00', '2026-12-02 08:00:00', 5, 'loan' ) ), '2027-02-01 08:00:00', '2027-02-01 10:00:00', 2 ),
	'legacy Paris dates' => array( 7, array( array( 'start_at' => null, 'end_at' => null, 'start_date' => '2027-02-01', 'due_date' => '2027-02-01', 'quantity' => 5, 'kind' => 'reserve' ) ), '2027-02-01 22:00:00', '2027-02-01 23:00:00', 2 ),
	'legacy boundary' => array( 7, array( array( 'start_at' => null, 'end_at' => null, 'start_date' => '2027-02-01', 'due_date' => '2027-02-01', 'quantity' => 5, 'kind' => 'reserve' ) ), '2027-02-01 23:00:00', '2027-02-02 00:00:00', 7 ),
);
foreach ( $cases as $label => list( $capacity, $bookings, $start, $end, $expected ) ) {
	if ( $expected !== Availability::remaining( $capacity, $bookings, $start, $end, $now ) ) {
		WP_CLI::error( $label );
	}
}
WP_CLI::success( 'Availability boundaries, overlap peaks, legacy dates and overdue loans.' );
