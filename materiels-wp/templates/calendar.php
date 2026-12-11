<?php

defined( 'ABSPATH' ) || exit;

$status_labels = array(
	'scheduled'   => __( 'Programmé', 'materiels-wp' ),
	'in_progress' => __( 'En cours', 'materiels-wp' ),
	'overdue'     => __( 'En dépassement', 'materiels-wp' ),
	'completed'   => __( 'Terminé', 'materiels-wp' ),
	'returned'    => __( 'Retour', 'materiels-wp' ),
);
?>
<details id="materiels-wp-calendar"<?php if ( isset( $_GET[ self::CALENDAR_START ] ) || isset( $_GET[ self::CALENDAR_END ] ) ) : ?> open<?php endif; ?>>
	<summary><?php esc_html_e( 'Calendrier du matériel', 'materiels-wp' ); ?></summary>
	<form method="get" action="#materiels-wp-calendar">
		<?php foreach ( array( 'page', 'page_id', 'p' ) as $key ) : ?>
			<?php if ( isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( wp_unslash( $_GET[ $key ] ) ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( $operations_item ) : ?>
			<input type="hidden" name="<?php echo esc_attr( self::ITEM_PARAM ); ?>" value="<?php echo esc_attr( (string) $operations_item['id'] ); ?>">
		<?php endif; ?>
		<label><?php esc_html_e( 'Du', 'materiels-wp' ); ?>
			<input type="date" name="<?php echo esc_attr( self::CALENDAR_START ); ?>" value="<?php echo esc_attr( is_string( $start ) ? $start : '' ); ?>" required>
		</label>
		<label><?php esc_html_e( 'Au', 'materiels-wp' ); ?>
			<input type="date" name="<?php echo esc_attr( self::CALENDAR_END ); ?>" value="<?php echo esc_attr( is_string( $end ) ? $end : '' ); ?>" required>
		</label>
		<button class="button" type="submit"><?php esc_html_e( 'Afficher la période', 'materiels-wp' ); ?></button>
	</form>
	<?php if ( is_wp_error( $entries ) ) : ?>
		<p role="alert"><?php echo esc_html( $entries->get_error_message() ); ?></p>
	<?php elseif ( ! $entries ) : ?>
		<p><?php esc_html_e( 'Aucune opération sur cette période.', 'materiels-wp' ); ?></p>
	<?php else : ?>
		<div class="<?php echo is_admin() ? 'materiels-wp-table' : 'wp-block-table'; ?>">
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Matériel', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Emprunteur', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Début', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Retour prévu', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Fin au calendrier', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Quantité', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'À rendre', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'État', 'materiels-wp' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<?php $operations_url = add_query_arg( self::ITEM_PARAM, $entry['item_id'], remove_query_arg( 'materiels_wp_recorded' ) ); ?>
						<tr>
							<th scope="row"><a href="<?php echo esc_url( $operations_url . '#materiels-wp-operations' ); ?>"><?php echo esc_html( $entry['item_name'] ); ?></a></th>
							<td><?php echo esc_html( $entry['borrower_name'] ); ?></td>
							<td><?php echo esc_html( $entry['start_date'] ); ?></td>
							<td><?php echo esc_html( $entry['due_date'] ?? '—' ); ?></td>
							<td><?php echo esc_html( $entry['end_date'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $entry['quantity'] ) ); ?></td>
							<td><?php echo esc_html( null === $entry['remaining'] ? '—' : number_format_i18n( $entry['remaining'] ) ); ?></td>
							<td><?php echo esc_html( $status_labels[ $entry['status'] ] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</details>
