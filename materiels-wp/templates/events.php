<?php

use MaterielsWP\Frontend\Operations;
use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;
?>
<section class="mwp-panel" id="materiels-wp-event" tabindex="-1" aria-labelledby="materiels-wp-event-title">
	<h3 id="materiels-wp-event-title"><?php esc_html_e( 'Évènements', 'materiels-wp' ); ?></h3>
	<p><?php esc_html_e( 'Les dates et horaires sont exprimés à l’heure de Paris.', 'materiels-wp' ); ?></p>
	<?php if ( $event_error ) : ?>
		<p role="alert"><?php echo esc_html( $event_error->get_error_message() ); ?></p>
	<?php else : ?>
		<?php if ( $events ) : ?>
			<form method="get" class="mwp-fields" action="#materiels-wp-event">
				<?php foreach ( array( 'page_id', 'p', 'lang' ) as $key ) : ?>
					<?php if ( '' !== $this->query_value( $key ) ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $this->query_value( $key ) ); ?>">
					<?php endif; ?>
				<?php endforeach; ?>
				<label><?php esc_html_e( 'Évènement', 'materiels-wp' ); ?>
					<select name="<?php echo esc_attr( Operations::EVENT_PARAM ); ?>" required>
						<option value=""><?php esc_html_e( 'Choisir un évènement', 'materiels-wp' ); ?></option>
						<?php foreach ( $events as $event ) : ?>
							<option value="<?php echo esc_attr( (string) $event['id'] ); ?>" <?php selected( $event_id, $event['id'] ); ?>><?php echo esc_html( $event['name'] . ' · ' . str_replace( 'T', ' ', $event['start_local'] ) . ' → ' . str_replace( 'T', ' ', $event['end_local'] ) . ' · ' . $event['borrower_name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button type="submit"><?php esc_html_e( 'Afficher l’évènement', 'materiels-wp' ); ?></button>
			</form>
		<?php endif; ?>
		<?php if ( $can_manage_events ) : ?>
			<button type="button" data-mwp-event-open="info" hidden><?php esc_html_e( 'Créer un évènement', 'materiels-wp' ); ?></button>
			<details data-mwp-event-info<?php if ( ! $selected_event ) : ?> open<?php endif; ?>>
				<summary><?php esc_html_e( 'Créer un évènement', 'materiels-wp' ); ?></summary>
				<?php Operations::event_form(); ?>
					<?php
					$members = Access::borrowers();
					require __DIR__ . '/event-fields.php';
					?>
					<button type="submit"><?php esc_html_e( 'Suivant : choisir le matériel', 'materiels-wp' ); ?></button>
				</form>
			</details>
		<?php endif; ?>
		<?php if ( $selected_event ) : ?>
			<button type="button" data-mwp-event-open="materials" hidden><?php esc_html_e( 'Choisir le matériel', 'materiels-wp' ); ?></button>
			<h4><?php echo esc_html( $selected_event['name'] ); ?></h4>
			<p><?php echo esc_html( str_replace( 'T', ' ', $selected_event['start_local'] ) . ' → ' . str_replace( 'T', ' ', $selected_event['end_local'] ) . ' · ' . $selected_event['borrower_name'] ); ?></p>
			<h4><?php esc_html_e( 'Matériel associé', 'materiels-wp' ); ?></h4>
			<?php $associated = array_filter( $items, static fn ( array $item ): bool => ! empty( $item['event_operations'] ) ); ?>
			<?php if ( ! $associated ) : ?>
				<p><?php esc_html_e( 'Aucun matériel associé pour le moment.', 'materiels-wp' ); ?></p>
			<?php else : ?>
				<ul class="mwp-agenda">
					<?php foreach ( $associated as $item ) : ?>
						<li><a href="<?php echo esc_url( self::fiche_url( $item['id'] ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
							<?php foreach ( $item['event_operations'] as $op ) : ?>
								<p><?php echo esc_html( number_format_i18n( $op['quantity'] ) . ' · ' . ( 'loan' === $op['kind'] ? __( 'Remise enregistrée', 'materiels-wp' ) : ( 'cancelled' === $op['status'] ? __( 'Annulée', 'materiels-wp' ) : ( 'handed_over' === $op['status'] ? __( 'Remise enregistrée', 'materiels-wp' ) : __( 'Réservée', 'materiels-wp' ) ) ) ) ); ?></p>
							<?php endforeach; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</section>
<?php if ( $can_manage_events ) : ?>
	<?php require __DIR__ . '/admin-events.php'; ?>
<?php endif; ?>
<?php if ( $can_manage_events || $selected_event ) : ?>
	<?php
	$edit_event = false;
	require __DIR__ . '/event-dialog.php';
	?>
<?php endif; ?>
