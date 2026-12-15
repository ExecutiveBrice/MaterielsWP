<?php

declare(strict_types=1);

namespace MaterielsWP\Service;

defined( 'ABSPATH' ) || exit;

final class Availability {
	/** Intervals are half open: material ending at 20:00 can be booked at 20:00. */
	public static function remaining( int $capacity, array $commitments, string $start, string $end, string $now ): int {
		$changes = array();
		$paris = new \DateTimeZone( 'Europe/Paris' );
		$utc = new \DateTimeZone( 'UTC' );
		foreach ( $commitments as $entry ) {
			$from = $entry['start_at'] ?? ( new \DateTimeImmutable( $entry['start_date'], $paris ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$until = $entry['end_at'] ?? ( new \DateTimeImmutable( $entry['due_date'] . ' +1 day', $paris ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			// A late physical loan occupies stock until it is actually returned.
			if ( 'loan' === $entry['kind'] && $until <= $now ) {
				$until = '9999-12-31 23:59:59';
			}
			$from = max( $from, $start );
			$until = min( $until, $end );
			if ( $from < $until ) {
				$changes[ $from ] = ( $changes[ $from ] ?? 0 ) + (int) $entry['quantity'];
				$changes[ $until ] = ( $changes[ $until ] ?? 0 ) - (int) $entry['quantity'];
			}
		}
		ksort( $changes );
		$used = $peak = 0;
		foreach ( $changes as $change ) {
			$used += $change;
			$peak = max( $peak, $used );
		}
		return max( 0, $capacity - $peak );
	}
}
