<?php

defined( 'ABSPATH' ) || exit;

$timezone = $first->getTimezone();
$week_start = $first->modify( 'monday this week' );
$month_hash = '#materiels-wp-calendar';
?>
<section class="materiels-wp mwp-calendar-workspace alignfull" id="materiels-wp-calendar" aria-labelledby="materiels-wp-calendar-title" tabindex="-1">
	<header class="mwp-calendar-header">
		<h3 id="materiels-wp-calendar-title"><?php echo esc_html( $month_label ); ?></h3>
		<nav aria-label="<?php esc_attr_e( 'Navigation du calendrier', 'materiels-wp' ); ?>">
			<?php if ( '0999-12' !== $previous ) : ?>
				<a href="<?php echo esc_url( add_query_arg( self::MONTH, $previous, $calendar_url ) . $month_hash ); ?>" aria-label="<?php esc_attr_e( 'Mois précédent', 'materiels-wp' ); ?>"><span aria-hidden="true">‹</span></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( add_query_arg( self::MONTH, $today->format( 'Y-m' ), $calendar_url ) . $month_hash ); ?>"><?php esc_html_e( 'Mois courant', 'materiels-wp' ); ?></a>
			<?php if ( '10000-01' !== $next ) : ?>
				<a href="<?php echo esc_url( add_query_arg( self::MONTH, $next, $calendar_url ) . $month_hash ); ?>" aria-label="<?php esc_attr_e( 'Mois suivant', 'materiels-wp' ); ?>"><span aria-hidden="true">›</span></a>
			<?php endif; ?>
		</nav>
	</header>
	<?php foreach ( array( $events, $entries ) as $result ) : ?>
		<?php if ( is_wp_error( $result ) ) : ?>
			<p role="alert"><?php echo esc_html( $result->get_error_message() ); ?></p>
		<?php endif; ?>
	<?php endforeach; ?>
	<div class="mwp-calendar-weekdays" aria-hidden="true">
		<?php for ( $column = 0; $column < 7; ++$column ) : ?>
			<span><?php echo esc_html( wp_date( 'D', $week_start->modify( '+' . $column . ' days' )->getTimestamp(), $timezone ) ); ?></span>
		<?php endfor; ?>
	</div>
	<ol class="mwp-calendar-days" role="list" style="--mwp-first-column: <?php echo esc_attr( (string) ( $offset + 1 ) ); ?>">
		<?php for ( $day = 1, $day_date = $first; $day <= $days; ++$day, $day_date = $tomorrow ) : ?>
			<?php
			$date = $day_date->format( 'Y-m-d' );
			$tomorrow = $day_date->modify( '+1 day' );
			$day_end = $tomorrow->format( 'Y-m-d' ) . 'T00:00';
			?>
			<li class="mwp-calendar-day<?php if ( $today_iso === $date ) : ?> mwp-today<?php endif; ?>">
				<div class="mwp-calendar-day-heading">
					<time datetime="<?php echo esc_attr( $date ); ?>"<?php if ( $today_iso === $date ) : ?> aria-current="date"<?php endif; ?>>
						<span class="mwp-calendar-day-number" aria-hidden="true"><?php echo esc_html( number_format_i18n( $day ) ); ?></span>
						<span class="mwp-calendar-day-label"><?php echo esc_html( wp_date( 'D j', $day_date->getTimestamp(), $timezone ) ); ?></span>
					</time>
					<?php if ( $day_counts[ $day ] ) : ?>
						<span class="mwp-day-count">
							<span aria-hidden="true"><?php echo esc_html( number_format_i18n( $day_counts[ $day ] ) ); ?></span>
							<span class="mwp-visually-hidden"><?php
								/* translators: %s: number of operations on this day. */
								echo esc_html( sprintf( _n( '%s opération', '%s opérations', $day_counts[ $day ], 'materiels-wp' ), number_format_i18n( $day_counts[ $day ] ) ) );
							?></span>
						</span>
					<?php endif; ?>
				</div>
				<?php foreach ( $month_events as $event ) : ?>
					<?php
					$event_start = $event['start_local'];
					$event_end = $event['end_local'];
					if ( $event_start >= $day_end || $event_end <= $date . 'T00:00' ) {
						continue;
					}

					$starts_today = substr( $event_start, 0, 10 ) === $date;
					$ends_today = $event_end <= $day_end;
					$start_time = substr( $event_start, 11, 5 );
					$end_time = substr( $event_end, 11, 5 );
					$hours = '';
					if ( $starts_today && $ends_today ) {
						$hours = $start_time . ' – ' . $end_time;
					} elseif ( $starts_today ) {
						/* translators: %s: event start time. */
						$hours = sprintf( __( 'Début %s', 'materiels-wp' ), $start_time );
					} elseif ( $ends_today ) {
						/* translators: %s: event end time. */
						$hours = sprintf( __( 'Fin %s', 'materiels-wp' ), $end_time );
					}
					?>
					<div class="mwp-day-event">
						<strong><?php echo esc_html( $event['name'] ); ?></strong>
						<?php if ( '' !== $hours ) : ?>
							<span><?php echo esc_html( $hours ); ?></span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</li>
		<?php endfor; ?>
	</ol>
</section>
