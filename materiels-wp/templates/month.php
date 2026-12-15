<?php

use MaterielsWP\Frontend\Operations;

defined( 'ABSPATH' ) || exit;

$discarded_params = array( 'materiels_wp_calendar_start', 'materiels_wp_calendar_end', 'materiels_wp_recorded' );
if ( $calendar_only ) {
	$discarded_params = array_merge( $discarded_params, array_values( self::FILTERS ), array( Operations::EVENT_PARAM, Operations::ITEM_PARAM ) );
}
$calendar_url = remove_query_arg( $discarded_params );
$previous = $first->modify( '-1 month' )->format( 'Y-m' );
$next = $first->modify( '+1 month' )->format( 'Y-m' );
$today_iso = $today->format( 'Y-m-d' );
$month_label = wp_date( 'F Y', $first->getTimestamp(), $first->getTimezone() );
$offset = (int) $first->format( 'N' ) - 1;
$days = (int) $last->format( 'j' );
$day_counts = array_fill( 1, $days, 0 );
$labels = array(
	'scheduled'   => __( 'Programmé', 'materiels-wp' ),
	'in_progress' => __( 'En cours', 'materiels-wp' ),
	'overdue'     => __( 'En dépassement', 'materiels-wp' ),
	'completed'   => __( 'Terminé', 'materiels-wp' ),
	'returned'    => __( 'Retour', 'materiels-wp' ),
);

if ( ! is_wp_error( $entries ) ) {
	foreach ( $entries as $entry ) {
		$start_day = (int) substr( max( $entry['start_date'], $first->format( 'Y-m-d' ) ), -2 );
		$end_day = (int) substr( min( $entry['end_date'], $last->format( 'Y-m-d' ) ), -2 );
		for ( $day = $start_day; $day <= $end_day; ++$day ) {
			++$day_counts[ $day ];
		}
	}
}
$month_start = $first->format( 'Y-m-d' ) . 'T00:00';
$month_end = $last->modify( '+1 day' )->format( 'Y-m-d' ) . 'T00:00';
$month_events = is_wp_error( $events ) ? array() : array_filter(
	$events,
	static fn ( array $event ): bool => $event['start_local'] < $month_end && $event['end_local'] > $month_start
);
if ( $calendar_only ) {
	require __DIR__ . '/month-grid.php';
	return;
}
$match_material = $filters['search'] || $filters['item'] || $filters['zone'] || $status;
$event_ids = is_wp_error( $entries ) ? array() : array_column( $entries, 'event_id' );
$month_events = array_filter(
	$month_events,
	static fn ( array $event ): bool => ( ! $borrower || $event['borrower_id'] === $borrower )
		&& ( ! $match_material || in_array( $event['id'], $event_ids, true ) )
);
?>
<section class="mwp-panel" id="materiels-wp-calendar" aria-labelledby="materiels-wp-calendar-title" tabindex="-1">
	<h3 id="materiels-wp-calendar-title"><?php esc_html_e( 'Calendrier mensuel', 'materiels-wp' ); ?></h3>
	<?php if ( is_wp_error( $events ) ) : ?>
		<p role="alert"><?php echo esc_html( $events->get_error_message() ); ?></p>
	<?php else : ?>
		<h4><?php esc_html_e( 'Évènements du mois', 'materiels-wp' ); ?></h4>
		<ul class="mwp-agenda">
			<?php foreach ( $month_events as $event ) : ?>
				<li>
					<a href="<?php echo esc_url( add_query_arg( \MaterielsWP\Frontend\Operations::EVENT_PARAM, $event['id'], remove_query_arg( array( \MaterielsWP\Frontend\Operations::ITEM_PARAM, 'materiels_wp_recorded' ) ) ) . '#materiels-wp-event' ); ?>"><?php echo esc_html( $event['name'] ); ?></a>
					<p><?php echo esc_html( str_replace( 'T', ' ', $event['start_local'] ) . ' → ' . str_replace( 'T', ' ', $event['end_local'] ) . ' · ' . $event['borrower_name'] ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<nav class="mwp-actions" aria-label="<?php esc_attr_e( 'Navigation du calendrier', 'materiels-wp' ); ?>">
		<?php if ( '0999-12' !== $previous ) : ?>
			<a href="<?php echo esc_url( add_query_arg( self::MONTH, $previous, $calendar_url ) . '#materiels-wp-calendar' ); ?>"><?php esc_html_e( 'Mois précédent', 'materiels-wp' ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( add_query_arg( self::MONTH, $today->format( 'Y-m' ), $calendar_url ) . '#materiels-wp-calendar' ); ?>"><?php esc_html_e( 'Mois courant', 'materiels-wp' ); ?></a>
		<?php if ( '10000-01' !== $next ) : ?>
			<a href="<?php echo esc_url( add_query_arg( self::MONTH, $next, $calendar_url ) . '#materiels-wp-calendar' ); ?>"><?php esc_html_e( 'Mois suivant', 'materiels-wp' ); ?></a>
		<?php endif; ?>
	</nav>
	<?php if ( is_wp_error( $entries ) ) : ?>
		<p role="alert"><?php echo esc_html( $entries->get_error_message() ); ?></p>
	<?php endif; ?>
	<?php if ( ! is_wp_error( $entries ) ) : ?>
		<?php if ( $entries ) : ?>
			<p class="mwp-calendar-legend"><?php esc_html_e( 'Les pastilles indiquent le nombre d’opérations par jour.', 'materiels-wp' ); ?></p>
		<?php endif; ?>
		<table class="mwp-month">
			<caption><?php echo esc_html( $month_label ); ?></caption>
			<thead>
				<tr>
					<?php for ( $column = 0; $column < 7; ++$column ) : ?>
						<?php $weekday = $first->modify( 'monday this week' )->modify( '+' . $column . ' days' ); ?>
						<th scope="col" aria-label="<?php echo esc_attr( wp_date( 'l', $weekday->getTimestamp(), $weekday->getTimezone() ) ); ?>"><?php echo esc_html( wp_date( 'D', $weekday->getTimestamp(), $weekday->getTimezone() ) ); ?></th>
					<?php endfor; ?>
				</tr>
			</thead>
			<tbody>
				<?php for ( $week = 0; $week < $offset + $days; $week += 7 ) : ?>
					<tr>
						<?php for ( $column = 0; $column < 7; ++$column ) : ?>
							<?php $day = $week + $column - $offset + 1; ?>
							<?php if ( $day < 1 || $day > $days ) : ?>
								<td class="mwp-empty"></td>
							<?php else : ?>
								<?php $date = $first->format( 'Y-m-' ) . sprintf( '%02d', $day ); ?>
								<td<?php if ( $today_iso === $date ) : ?> class="mwp-today"<?php endif; ?>>
									<time datetime="<?php echo esc_attr( $date ); ?>"<?php if ( $today_iso === $date ) : ?> aria-current="date"<?php endif; ?>><?php echo esc_html( (string) $day ); ?></time>
									<?php if ( $day_counts[ $day ] ) : ?>
										<span class="mwp-day-count">
											<span aria-hidden="true"><?php echo esc_html( number_format_i18n( $day_counts[ $day ] ) ); ?></span>
											<span class="mwp-visually-hidden"><?php
												/* translators: %s: number of operations on this day. */
												echo esc_html( sprintf( _n( '%s opération', '%s opérations', $day_counts[ $day ], 'materiels-wp' ), number_format_i18n( $day_counts[ $day ] ) ) );
											?></span>
										</span>
									<?php endif; ?>
									<?php foreach ( $month_events as $event ) : ?>
										<?php if ( substr( $event['start_local'], 0, 10 ) <= $date && $event['end_local'] > $date . 'T00:00' ) : ?>
											<a class="mwp-day-event" href="<?php echo esc_url( add_query_arg( Operations::EVENT_PARAM, $event['id'], remove_query_arg( array( Operations::ITEM_PARAM, 'materiels_wp_recorded' ) ) ) . '#materiels-wp-event' ); ?>"><?php echo esc_html( $event['name'] ); ?></a>
										<?php endif; ?>
									<?php endforeach; ?>
								</td>
							<?php endif; ?>
						<?php endfor; ?>
					</tr>
				<?php endfor; ?>
			</tbody>
		</table>
		<?php if ( ! $entries ) : ?>
			<p><?php esc_html_e( 'Aucune opération sur cette période.', 'materiels-wp' ); ?></p>
		<?php else : ?>
			<h4><?php esc_html_e( 'Opérations du mois', 'materiels-wp' ); ?></h4>
			<ul class="mwp-agenda">
				<?php foreach ( $entries as $entry ) : ?>
					<li>
						<div>
							<?php if ( ! empty( $entry['event_name'] ) ) : ?>
								<strong><?php echo esc_html( $entry['event_name'] ); ?></strong>
								<span><?php echo esc_html( str_replace( 'T', ' ', ( new \DateTimeImmutable( $entry['event_start_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $today->getTimezone() )->format( 'Y-m-d\TH:i' ) ) . ' → ' . ( new \DateTimeImmutable( $entry['event_end_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $today->getTimezone() )->format( 'Y-m-d H:i' ) ); ?></span>
							<?php endif; ?>
							<a href="<?php echo esc_url( self::fiche_url( $entry['item_id'] ) ); ?>"><?php echo esc_html( $entry['item_name'] ); ?></a>
							<span><?php echo esc_html( $entry['borrower_name'] ); ?></span>
						</div>
						<p>
							<?php
							$start = $entry['start_date'];
							$end = $entry['end_date'];
							/* translators: 1: start date, 2: end date. */
							echo esc_html( $start === $end ? $start : sprintf( __( 'Du %1$s au %2$s', 'materiels-wp' ), $start, $end ) );
							?>
							<span class="mwp-event-status"><?php echo esc_html( $labels[ $entry['status'] ] ); ?></span>
							<?php
							/* translators: %s: number of units. */
							echo esc_html( sprintf( _n( '%s unité', '%s unités', $entry['quantity'], 'materiels-wp' ), number_format_i18n( $entry['quantity'] ) ) );
							?>
						</p>
						<?php if ( $entry['remaining'] ) : ?>
							<p><?php
								/* translators: 1: remaining quantity, 2: due date. */
								echo esc_html( sprintf( __( '%1$s à rendre · retour prévu le %2$s', 'materiels-wp' ), number_format_i18n( $entry['remaining'] ), $entry['due_date'] ) );
							?></p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php endif; ?>
</section>
