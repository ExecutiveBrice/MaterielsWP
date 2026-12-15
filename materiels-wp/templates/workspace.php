<?php

use MaterielsWP\Rest\InventoryController;
use MaterielsWP\Frontend\Operations;
use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;

$filter_options = array(
	'item'     => array( __( 'Matériel', 'materiels-wp' ), __( 'Tous les matériels', 'materiels-wp' ), array_column( $items, 'name', 'id' ) ),
	'zone'     => array( __( 'Zonage', 'materiels-wp' ), __( 'Tous les zonages', 'materiels-wp' ), $zones ),
	'status'   => array( __( 'Statut', 'materiels-wp' ), __( 'Tous les statuts', 'materiels-wp' ), $statuses ),
	'borrower' => array( __( 'Emprunteur', 'materiels-wp' ), __( 'Tous les emprunteurs', 'materiels-wp' ), $borrowers ),
);
$clear = remove_query_arg( array_values( self::FILTERS ) );
$photo_nonce = wp_create_nonce( 'wp_rest' );
?>
<section class="materiels-wp" aria-labelledby="materiels-wp-title">
	<header class="mwp-header">
		<h2 id="materiels-wp-title"><?php
			echo esc_html( $show_calendar
				? __( 'Gestion du matériel', 'materiels-wp' )
				: __( 'Recherche et réservation de matériel', 'materiels-wp' ) );
		?></h2>
		<?php if ( $show_calendar ) : ?>
		<a href="#materiels-wp-calendar"><?php esc_html_e( 'Aller au calendrier', 'materiels-wp' ); ?></a>
		<?php endif; ?>
	</header>
	<?php require __DIR__ . '/events.php'; ?>
	<section class="mwp-panel" id="materiels-wp-catalogue" aria-labelledby="materiels-wp-catalogue-title" tabindex="-1">
		<h3 id="materiels-wp-catalogue-title"><?php esc_html_e( 'Catalogue', 'materiels-wp' ); ?></h3>
		<p><?php esc_html_e( '2. Rechercher et associer du matériel à l’évènement', 'materiels-wp' ); ?></p>
		<?php if ( $selected_event ) : ?>
			<p><?php echo esc_html( $selected_event['name'] . ' · ' . str_replace( 'T', ' ', $selected_event['start_local'] ) . ' → ' . str_replace( 'T', ' ', $selected_event['end_local'] ) . ' · ' . $selected_event['borrower_name'] ); ?></p>
			<?php if ( '1' === $this->query_value( 'materiels_wp_recorded' ) && ! $operations_item ) : ?>
				<p role="status" tabindex="-1"><?php esc_html_e( 'Matériel ajouté à l’évènement. Vous pouvez ajouter un autre matériel ou terminer.', 'materiels-wp' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<?php require __DIR__ . '/filters.php'; ?>
		<?php if ( is_wp_error( $activity ) ) : ?>
			<p role="alert"><?php esc_html_e( 'Le filtre par emprunteur est temporairement indisponible.', 'materiels-wp' ); ?></p>
		<?php endif; ?>

		<?php if ( ! $visible ) : ?>
			<p><?php echo esc_html( $items ? __( 'Aucun matériel ne correspond aux filtres.', 'materiels-wp' ) : __( 'Aucun matériel dans l’inventaire.', 'materiels-wp' ) ); ?></p>
		<?php else : ?>
			<ul class="mwp-cards">
				<?php foreach ( $visible as $item ) : ?>
					<li class="mwp-card">
						<?php if ( $item['has_photo'] ) : ?>
							<img width="288" height="216" loading="lazy" src="<?php echo esc_url( add_query_arg( '_wpnonce', $photo_nonce, InventoryController::photo_url( $item['id'] ) ) ); ?>" alt="">
						<?php endif; ?>
						<div class="mwp-card-body">
							<h4><?php echo esc_html( $item['name'] ); ?></h4>
							<p class="mwp-zone">
								<?php $entry = $item['zone']; require __DIR__ . '/zone-color.php'; ?>
								<?php echo esc_html( $entry['name'] ); ?>
							</p>
							<dl class="mwp-stock">
								<?php foreach ( $statuses as $key => $label ) : ?>
									<div class="mwp-stock-<?php echo esc_attr( $key ); ?>">
										<dt><?php echo esc_html( $label ); ?></dt>
										<dd><?php echo esc_html( number_format_i18n( $item[ $key ] ) ); ?></dd>
									</div>
								<?php endforeach; ?>
							</dl>
							<?php /* translators: %s: total stock quantity. */ ?>
							<p class="mwp-total"><?php echo esc_html( sprintf( __( '%s en stock au total', 'materiels-wp' ), number_format_i18n( $item['quantity'] ) ) ); ?></p>
							<?php if ( $selected_event && ! $event_error && isset( $item['available_for_event'] ) ) : ?>
								<p><?php /* translators: %s: available quantity for the event. */ echo esc_html( sprintf( __( '%s disponible(s) sur le créneau', 'materiels-wp' ), number_format_i18n( $item['available_for_event'] ) ) ); ?></p>
								<?php if ( $item['available_for_event'] > 0 && current_user_can( Access::BORROW, $selected_event['borrower_id'] ) ) : ?>
									<?php Operations::open_form( false, 'loan', $item['id'] ); ?>
										<input type="hidden" name="event_materials" value="1">
										<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $selected_event['id'] ); ?>">
										<label><?php esc_html_e( 'Quantité', 'materiels-wp' ); ?><input type="number" name="quantity" value="1" min="1" max="<?php echo esc_attr( (string) $item['available_for_event'] ); ?>" required></label>
										<button type="submit"><?php esc_html_e( 'Ajouter à l’évènement', 'materiels-wp' ); ?></button>
									</form>
								<?php endif; ?>
							<?php endif; ?>
							<?php /* translators: %s: material name. */ ?>
							<a href="<?php echo esc_url( self::fiche_url( $item['id'] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Ouvrir la fiche de %s', 'materiels-wp' ), $item['name'] ) ); ?>"<?php if ( $operations_item && $operations_item['id'] === $item['id'] ) : ?> aria-current="true"<?php endif; ?>><?php esc_html_e( 'Ouvrir la fiche', 'materiels-wp' ); ?></a>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</section>
	<?php if ( $operations_item ) : ?>
		<?php $this->operations->render( $operations_item, true ); ?>
	<?php endif; ?>
	<?php if ( $show_calendar ) : ?>
		<?php if ( ! isset( $_GET[ self::MONTH ] ) && ( isset( $_GET['materiels_wp_calendar_start'] ) || isset( $_GET['materiels_wp_calendar_end'] ) ) ) : ?>
			<?php $this->operations->render_calendar( $operations_item ); ?>
		<?php else : ?>
			<?php require __DIR__ . '/month.php'; ?>
		<?php endif; ?>
	<?php endif; ?>
</section>
