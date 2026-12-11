<?php

use MaterielsWP\Rest\InventoryController;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( is_wp_error( $items ) || is_wp_error( $zones ) ) : ?>
	<p><?php echo esc_html( is_wp_error( $items ) ? $items->get_error_message() : $zones->get_error_message() ); ?></p>
<?php elseif ( 0 !== $id && ! $item ) : ?>
	<p><?php esc_html_e( 'Cette fiche est introuvable.', 'materiels-wp' ); ?></p>
<?php elseif ( ! $zones ) : ?>
	<p><a href="<?php echo esc_url( $zones_url ); ?>"><?php esc_html_e( 'Créez un zonage pour pouvoir ajouter une fiche.', 'materiels-wp' ); ?></a></p>
<?php else : ?>
	<h2><?php echo $item ? esc_html__( 'Modifier la fiche', 'materiels-wp' ) : esc_html__( 'Ajouter une fiche', 'materiels-wp' ); ?></h2>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-materiels-photo>
		<?php self::form_fields( 'save_item', $id ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="mwp-item-name"><?php esc_html_e( 'Nom', 'materiels-wp' ); ?></label></th>
				<td><input class="regular-text" id="mwp-item-name" name="name" maxlength="150" value="<?php echo esc_attr( $item['name'] ?? '' ); ?>" required></td>
			</tr>
			<tr>
				<th><label for="mwp-quantity"><?php esc_html_e( 'Quantité totale', 'materiels-wp' ); ?></label></th>
				<td><input id="mwp-quantity" name="quantity" type="number" min="1" max="4294967295" step="1" value="<?php echo esc_attr( (string) ( $item['quantity'] ?? 1 ) ); ?>" required></td>
			</tr>
			<tr>
				<th><label for="mwp-zone"><?php esc_html_e( 'Zonage', 'materiels-wp' ); ?></label></th>
				<td>
					<select id="mwp-zone" name="zone_id" required>
						<option value=""><?php esc_html_e( 'Choisir un zonage', 'materiels-wp' ); ?></option>
						<?php foreach ( $zones as $zone ) : ?>
							<option value="<?php echo esc_attr( (string) $zone['id'] ); ?>" <?php selected( $item['zone']['id'] ?? 0, $zone['id'] ); ?>><?php echo esc_html( $zone['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="mwp-photo"><?php esc_html_e( 'Photo facultative', 'materiels-wp' ); ?></label></th>
				<td>
					<?php if ( ! empty( $item['has_photo'] ) ) : ?>
						<p><img width="160" height="120" src="<?php echo esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), InventoryController::photo_url( $id ) ) ); ?>" alt="<?php echo esc_attr( $item['name'] ); ?>"></p>
						<p><label><input type="checkbox" name="remove_photo" value="1"><?php esc_html_e( 'Retirer la photo actuelle', 'materiels-wp' ); ?></label></p>
						<label for="mwp-photo"><?php esc_html_e( 'Remplacer la photo', 'materiels-wp' ); ?></label>
					<?php endif; ?>
					<input type="file" id="mwp-photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="mwp-photo-help">
					<p class="description" id="mwp-photo-help"><?php esc_html_e( 'JPEG, PNG ou WebP. La photo est enregistrée au format 4:3.', 'materiels-wp' ); ?></p>
					<fieldset data-photo-crop hidden>
						<legend><?php esc_html_e( 'Recadrage 4:3', 'materiels-wp' ); ?></legend>
						<div style="position:relative;overflow:hidden;width:320px;max-width:100%;aspect-ratio:4/3;background:#dcdcde;">
							<img style="position:absolute;max-width:none;max-height:none;" alt="<?php esc_attr_e( 'Aperçu du recadrage', 'materiels-wp' ); ?>">
						</div>
						<p><label><?php esc_html_e( 'Zoom', 'materiels-wp' ); ?> <input type="range" name="photo_zoom" min="100" max="300" value="100"></label></p>
						<p><label><?php esc_html_e( 'Position horizontale', 'materiels-wp' ); ?> <input type="range" name="photo_x" min="0" max="100" value="50"></label></p>
						<p><label><?php esc_html_e( 'Position verticale', 'materiels-wp' ); ?> <input type="range" name="photo_y" min="0" max="100" value="50"></label></p>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Enregistrer la fiche', 'materiels-wp' ) ); ?>
	</form>
<?php endif; ?>
