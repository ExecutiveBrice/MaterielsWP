<?php

use MaterielsWP\Frontend\Operations;
use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;
?>
<section class="mwp-panel" id="materiels-wp-settings-events" aria-labelledby="materiels-wp-settings-events-title" tabindex="-1">
	<h3 id="materiels-wp-settings-events-title"><?php esc_html_e( 'Mes évènements à venir', 'materiels-wp' ); ?></h3>
	<?php if ( '1' === ( $_GET['event_updated'] ?? '' ) ) : ?>
		<div class="notice notice-success is-dismissible"><p role="status"><?php esc_html_e( 'Évènement enregistré.', 'materiels-wp' ); ?></p></div>
	<?php endif; ?>
	<?php if ( is_wp_error( $editable_events ) ) : ?>
		<p role="alert"><?php echo esc_html( $editable_events->get_error_message() ); ?></p>
	<?php elseif ( ! $editable_events ) : ?>
		<p><?php esc_html_e( 'Vous n’avez aucun évènement à venir.', 'materiels-wp' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Les dates et horaires sont exprimés à l’heure de Paris.', 'materiels-wp' ); ?></p>
		<table class="widefat striped" aria-labelledby="materiels-wp-settings-events-title">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Évènement', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Début', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Fin', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Emprunteur', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'materiels-wp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $editable_events as $event ) : ?>
					<?php
					$editor = array_intersect_key( $event, array_flip( array( 'id', 'name', 'start_local', 'end_local', 'borrower_id', 'borrower_name' ) ) );
					$editor['nonce'] = wp_create_nonce( Operations::event_edit_nonce( $event['id'] ) );
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $event['name'] ); ?></th>
						<td><time datetime="<?php echo esc_attr( $event['start_local'] ); ?>"><?php echo esc_html( str_replace( 'T', ' ', $event['start_local'] ) ); ?></time></td>
						<td><time datetime="<?php echo esc_attr( $event['end_local'] ); ?>"><?php echo esc_html( str_replace( 'T', ' ', $event['end_local'] ) ); ?></time></td>
						<td><?php echo esc_html( $event['borrower_name'] ); ?></td>
						<td>
							<button type="button" class="button" data-mwp-edit-event="<?php echo esc_attr( wp_json_encode( $editor ) ); ?>" hidden
								aria-label="<?php /* translators: %s: event name. */ echo esc_attr( sprintf( __( 'Modifier l’évènement %s', 'materiels-wp' ), $event['name'] ) ); ?>">
								<?php esc_html_e( 'Modifier', 'materiels-wp' ); ?>
							</button>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$edit_event = true;
		$members = Access::borrowers();
		require __DIR__ . '/event-dialog.php';
		?>
	<?php endif; ?>
</section>
