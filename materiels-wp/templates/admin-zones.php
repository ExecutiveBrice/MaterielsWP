<?php defined( 'ABSPATH' ) || exit; ?>

<?php if ( is_wp_error( $zones ) ) : ?>
	<p><?php echo esc_html( $zones->get_error_message() ); ?></p>
<?php elseif ( 0 !== $id && ! $zone ) : ?>
	<p><?php esc_html_e( 'Ce zonage est introuvable.', 'materiels-wp' ); ?></p>
<?php else : ?>
	<h2><?php echo $zone ? esc_html__( 'Modifier le zonage', 'materiels-wp' ) : esc_html__( 'Ajouter un zonage', 'materiels-wp' ); ?></h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php self::form_fields( 'save_zone', $id ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="mwp-zone-name"><?php esc_html_e( 'Nom', 'materiels-wp' ); ?></label></th>
				<td><input class="regular-text" id="mwp-zone-name" name="name" maxlength="150" value="<?php echo esc_attr( $zone['name'] ?? '' ); ?>" required></td>
			</tr>
			<tr>
				<th><label for="mwp-zone-color"><?php esc_html_e( 'Couleur', 'materiels-wp' ); ?></label></th>
				<td><input type="color" id="mwp-zone-color" name="color" value="<?php echo esc_attr( $zone['color'] ?? '#2271b1' ); ?>" required></td>
			</tr>
		</table>
		<?php submit_button( __( 'Enregistrer le zonage', 'materiels-wp' ) ); ?>
	</form>
	<?php if ( $zone ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php self::form_fields( 'delete_zone', $id ); ?>
			<?php submit_button( __( 'Supprimer le zonage', 'materiels-wp' ), 'delete', 'submit', false ); ?>
		</form>
		<p><a href="<?php echo esc_url( $zones_url ); ?>"><?php esc_html_e( 'Retour aux zonages', 'materiels-wp' ); ?></a></p>
	<?php endif; ?>

	<?php if ( $zones ) : ?>
		<h2><?php esc_html_e( 'Zonages', 'materiels-wp' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Nom', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Couleur', 'materiels-wp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $zones as $entry ) : ?>
					<tr>
						<th scope="row"><a href="<?php echo esc_url( add_query_arg( 'edit_zone', $entry['id'], $zones_url ) ); ?>"><?php echo esc_html( $entry['name'] ); ?></a></th>
						<td><?php require __DIR__ . '/zone-color.php'; ?> <?php echo esc_html( $entry['color'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
<?php endif; ?>
