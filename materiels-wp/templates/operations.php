<?php

use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;

?>
<section id="materiels-wp-operations"<?php if ( $workspace ) : ?> class="mwp-panel" tabindex="-1" aria-labelledby="materiels-wp-fiche-title" data-mwp-nonce="<?php echo esc_attr( $rest_nonce ); ?>" data-mwp-error="<?php esc_attr_e( 'Le serveur n’a pas confirmé le résultat. Rechargez la fiche pour vérifier le journal avant de réessayer.', 'materiels-wp' ); ?>"<?php endif; ?>>
	<h3 id="materiels-wp-fiche-title"><?php echo esc_html( $item['name'] ); ?></h3>
	<p><a href="<?php echo esc_url( remove_query_arg( array( self::ITEM_PARAM, 'materiels_wp_recorded' ) ) . ( $workspace ? '#materiels-wp-catalogue' : '' ) ); ?>"><?php esc_html_e( 'Revenir à l’inventaire', 'materiels-wp' ); ?></a></p>
	<?php if ( '1' === ( $_GET['materiels_wp_recorded'] ?? '' ) ) : ?>
		<p role="status"><?php esc_html_e( 'Opération enregistrée.', 'materiels-wp' ); ?></p>
	<?php elseif ( $workspace && '0' === ( $_GET['materiels_wp_recorded'] ?? '' ) ) : ?>
		<p role="status"><?php esc_html_e( 'Aucune modification enregistrée.', 'materiels-wp' ); ?></p>
	<?php endif; ?>

	<?php if ( $can_borrow && $item['quantity'] > $item['out_of_service'] ) : ?>
		<h4><?php esc_html_e( 'Associer à un évènement', 'materiels-wp' ); ?></h4>
		<?php if ( is_wp_error( $events ) ) : ?>
			<p role="alert"><?php echo esc_html( $events->get_error_message() ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'Créez d’abord un évènement dans la recherche de matériel. Les dates et horaires sont ceux de l’évènement.', 'materiels-wp' ); ?></p>
			<?php self::open_form( $workspace, 'loan', $item['id'] ); ?>
				<label><?php esc_html_e( 'Évènement', 'materiels-wp' ); ?>
					<select name="event_id" required>
						<option value=""><?php esc_html_e( 'Choisir un évènement', 'materiels-wp' ); ?></option>
						<?php foreach ( $events as $event ) : ?>
							<?php if ( current_user_can( Access::BORROW, $event['borrower_id'] ) && $event['end_at'] > gmdate( 'Y-m-d H:i:s' ) ) : ?>
								<option value="<?php echo esc_attr( (string) $event['id'] ); ?>" <?php selected( $event_id, $event['id'] ); ?>><?php echo esc_html( $event['name'] . ' · ' . str_replace( 'T', ' ', $event['start_local'] ) . ' → ' . str_replace( 'T', ' ', $event['end_local'] ) ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</label>
				<label><?php esc_html_e( 'Quantité', 'materiels-wp' ); ?>
					<input type="number" name="quantity" min="1" max="<?php echo esc_attr( (string) ( $item['quantity'] - $item['out_of_service'] ) ); ?>" value="1" required>
				</label>
				<button class="button" type="submit"><?php esc_html_e( 'Ajouter à l’évènement', 'materiels-wp' ); ?></button>
			</form>
		<?php endif; ?>
	<?php endif; ?>

	<?php foreach ( $reservations as $reservation ) : ?>
		<?php if ( current_user_can( Access::MANAGE_LOAN, $reservation['borrower_id'] ) ) : ?>
			<p>
				<?php
				/* translators: 1: reservation number, 2: borrower name, 3: quantity, 4: start date, 5: due date. */
				echo esc_html( sprintf( __( 'Réservation n°%1$s de %2$s (%3$s), du %4$s au %5$s', 'materiels-wp' ), $reservation['id'], $reservation['borrower_name'], number_format_i18n( $reservation['quantity'] ), $reservation['start_date'], $reservation['due_date'] ) );
				?>
			</p>
			<?php if ( $reservation['start_date'] <= $today->format( 'Y-m-d' ) ) : ?>
				<?php self::open_form( $workspace, 'handover', $item['id'], $reservation['id'] ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Enregistrer la remise', 'materiels-wp' ); ?></button>
				</form>
			<?php endif; ?>
			<details>
				<summary><?php esc_html_e( 'Annuler la réservation', 'materiels-wp' ); ?></summary>
				<?php self::open_form( $workspace, 'cancel', $item['id'], $reservation['id'] ); ?>
					<button class="button" type="submit"><?php esc_html_e( 'Confirmer l’annulation', 'materiels-wp' ); ?></button>
				</form>
			</details>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php foreach ( $loans as $loan ) : ?>
		<?php if ( $loan['remaining'] && current_user_can( Access::MANAGE_LOAN, $loan['borrower_id'] ) ) : ?>
			<?php self::open_form( $workspace, 'return', $item['id'], $loan['id'] ); ?>
				<p>
					<?php
					/* translators: 1: loan number, 2: borrower name, 3: remaining quantity. */
					echo esc_html( sprintf( __( 'Emprunt n°%1$s de %2$s (%3$s à rendre)', 'materiels-wp' ), $loan['id'], $loan['borrower_name'], number_format_i18n( $loan['remaining'] ) ) );
					?>
				</p>
				<label><?php esc_html_e( 'Quantité rapportée', 'materiels-wp' ); ?>
					<input type="number" name="quantity" min="1" max="<?php echo esc_attr( (string) $loan['remaining'] ); ?>" value="<?php echo esc_attr( (string) $loan['remaining'] ); ?>" required>
				</label>
				<button class="button" type="submit"><?php esc_html_e( 'Enregistrer le retour', 'materiels-wp' ); ?></button>
			</form>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( current_user_can( Access::CHANGE_OUT_OF_SERVICE ) ) : ?>
		<h4><?php esc_html_e( 'Ajuster le hors service', 'materiels-wp' ); ?></h4>
		<?php self::open_form( $workspace, 'hs', $item['id'] ); ?>
			<label><?php esc_html_e( 'Quantité hors service', 'materiels-wp' ); ?>
				<input type="number" name="quantity" min="0" max="<?php echo esc_attr( (string) ( $item['quantity'] - $item['borrowed'] ) ); ?>" value="<?php echo esc_attr( (string) $item['out_of_service'] ); ?>" required>
			</label>
			<label><?php esc_html_e( 'Motif de la modification', 'materiels-wp' ); ?>
				<input type="text" name="reason" maxlength="500">
			</label>
			<button class="button" type="submit"><?php esc_html_e( 'Enregistrer le hors service', 'materiels-wp' ); ?></button>
		</form>
	<?php endif; ?>

	<h4><?php esc_html_e( 'Journal des opérations', 'materiels-wp' ); ?></h4>
	<?php if ( ! $journal ) : ?>
		<p><?php esc_html_e( 'Aucune opération enregistrée.', 'materiels-wp' ); ?></p>
	<?php else : ?>
		<?php if ( $workspace ) : ?>
			<ul class="mwp-journal">
		<?php else : ?>
			<div class="<?php echo is_admin() ? 'materiels-wp-table' : 'wp-block-table'; ?>">
				<table class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Date (Paris)', 'materiels-wp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Opération', 'materiels-wp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Quantité', 'materiels-wp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Enregistré par', 'materiels-wp' ); ?></th>
					</tr></thead>
					<tbody>
		<?php endif; ?>
		<?php foreach ( $journal as $entry ) : ?>
			<?php
			$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $entry['recorded_at'] . ' UTC' ), $time_zone );
			$quantity = number_format_i18n( $entry['quantity'] );
			if ( 'loan' === $entry['kind'] ) {
				$remaining = $loans[ $entry['id'] ]['remaining'];
				$status = $remaining ? __( 'En cours', 'materiels-wp' ) : __( 'Rapporté', 'materiels-wp' );
				/* translators: 1: loan number, 2: borrower name, 3: start date, 4: due date, 5: status. */
				$description = sprintf( __( 'Emprunt n°%1$s de %2$s, du %3$s au %4$s (%5$s)', 'materiels-wp' ), $entry['id'], $entry['borrower_name'], $entry['start_date'], $entry['due_date'], $status );
				if ( $entry['reservation_id'] ) {
					/* translators: %s: reservation number. */
					$description .= ' ' . sprintf( __( 'Remise de la réservation n°%s.', 'materiels-wp' ), $entry['reservation_id'] );
				}
			} elseif ( 'reserve' === $entry['kind'] ) {
				$status = match ( $entry['status'] ) {
					'cancelled'   => __( 'Annulée', 'materiels-wp' ),
					'handed_over' => __( 'Remise enregistrée', 'materiels-wp' ),
					default       => __( 'Réservée', 'materiels-wp' ),
				};
				/* translators: 1: reservation number, 2: borrower name, 3: start date, 4: due date, 5: status. */
				$description = sprintf( __( 'Réservation n°%1$s de %2$s, du %3$s au %4$s (%5$s)', 'materiels-wp' ), $entry['id'], $entry['borrower_name'], $entry['start_date'], $entry['due_date'], $status );
			} elseif ( 'cancel' === $entry['kind'] ) {
				/* translators: 1: reservation number, 2: borrower name. */
				$description = sprintf( __( 'Annulation de la réservation n°%1$s de %2$s', 'materiels-wp' ), $entry['reservation_id'], $entry['borrower_name'] );
			} elseif ( 'return' === $entry['kind'] ) {
				/* translators: 1: loan number, 2: borrower name. */
				$description = sprintf( __( 'Retour de l’emprunt n°%1$s de %2$s', 'materiels-wp' ), $entry['loan_id'], $entry['borrower_name'] );
			} else {
				/* translators: 1: previous out-of-service quantity, 2: new quantity, 3: reason. */
				$description = sprintf( __( 'Hors service de %1$s à %2$s. %3$s', 'materiels-wp' ), number_format_i18n( $entry['previous_quantity'] ), number_format_i18n( $entry['previous_quantity'] + $entry['quantity'] ), $entry['reason'] );
				$quantity = $entry['quantity'] > 0 ? '+' . $quantity : $quantity;
			}
			if ( ! empty( $entry['event_name'] ) ) {
				$description = $entry['event_name'] . ' · ' . $description;
			}
			?>
			<?php if ( $workspace ) : ?>
				<li>
					<p><?php echo esc_html( $description ); ?></p>
					<div>
						<span><?php echo esc_html( $date ); ?></span>
						<?php /* translators: %s: operation quantity, which can be signed. */ ?>
						<span><?php echo esc_html( sprintf( __( 'Quantité %s', 'materiels-wp' ), $quantity ) ); ?></span>
						<?php /* translators: %s: name of the person who recorded an operation. */ ?>
						<span><?php echo esc_html( sprintf( __( 'Enregistré par %s', 'materiels-wp' ), $entry['actor_name'] ) ); ?></span>
					</div>
				</li>
			<?php else : ?>
				<tr>
					<td><?php echo esc_html( $date ); ?></td>
					<td><?php echo esc_html( $description ); ?></td>
					<td><?php echo esc_html( $quantity ); ?></td>
					<td><?php echo esc_html( $entry['actor_name'] ); ?></td>
				</tr>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( $workspace ) : ?>
			</ul>
		<?php else : ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</section>
