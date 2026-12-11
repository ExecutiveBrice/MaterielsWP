<?php

use MaterielsWP\Frontend\Operations;
use MaterielsWP\Rest\InventoryController;

defined( 'ABSPATH' ) || exit;

$show_photos = in_array( true, array_column( is_array( $items ) ? $items : array(), 'has_photo' ), true );
?>

<?php if ( is_wp_error( $items ) ) : ?>
	<p><?php echo esc_html( $items->get_error_message() ); ?></p>
<?php elseif ( ! $items ) : ?>
	<p><?php esc_html_e( 'Aucun matériel dans l’inventaire.', 'materiels-wp' ); ?></p>
<?php else : ?>
	<?php
	$operations_item_id = filter_var( $_GET[ Operations::ITEM_PARAM ] ?? null, FILTER_VALIDATE_INT );
	$operations_item = $operations_item_id ? ( array_column( $items, null, 'id' )[ $operations_item_id ] ?? null ) : null;
	?>
	<div class="<?php echo is_admin() ? 'materiels-wp-table' : 'wp-block-table'; ?>">
		<table class="widefat striped">
			<thead>
				<tr>
					<?php if ( $show_photos ) : ?>
						<th scope="col"><?php esc_html_e( 'Photo', 'materiels-wp' ); ?></th>
					<?php endif; ?>
					<th scope="col"><?php esc_html_e( 'Nom', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Zonage', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Quantité totale', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Disponible', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Emprunté', 'materiels-wp' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Réservé', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Hors service', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Opérations', 'materiels-wp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $items as $item ) : ?>
					<tr>
						<?php if ( $show_photos ) : ?>
							<td>
								<?php if ( $item['has_photo'] ) : ?>
									<img width="96" height="72" loading="lazy" src="<?php echo esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), InventoryController::photo_url( $item['id'] ) ) ); ?>" alt="">
								<?php endif; ?>
							</td>
						<?php endif; ?>
						<th scope="row">
							<?php if ( ! empty( $can_manage ) ) : ?>
								<a href="<?php echo esc_url( self::url( array( 'edit_item' => $item['id'] ) ) ); ?>"><?php echo esc_html( $item['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $item['name'] ); ?>
							<?php endif; ?>
						</th>
						<td>
							<?php $entry = $item['zone']; ?>
							<?php require __DIR__ . '/zone-color.php'; ?>
							<?php echo esc_html( $entry['name'] ); ?>
						</td>
						<td><?php echo esc_html( number_format_i18n( $item['quantity'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $item['available'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $item['borrowed'] ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( $item['reserved'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $item['out_of_service'] ) ); ?></td>
						<td>
							<?php
							$operations_url = add_query_arg( Operations::ITEM_PARAM, $item['id'], remove_query_arg( 'materiels_wp_recorded' ) );
							/* translators: %s: material name. */
							$operations_label = sprintf( __( 'Opérations pour %s', 'materiels-wp' ), $item['name'] );
							?>
							<a href="<?php echo esc_url( $operations_url . '#materiels-wp-operations' ); ?>" aria-label="<?php echo esc_attr( $operations_label ); ?>"><?php esc_html_e( 'Voir les opérations', 'materiels-wp' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php $this->operations->render_calendar( $operations_item ); ?>
	<?php if ( $operations_item ) : ?>
		<?php $this->operations->render( $operations_item ); ?>
	<?php endif; ?>
<?php endif; ?>
