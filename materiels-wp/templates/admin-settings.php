<?php

use MaterielsWP\Security\Access;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Rôles Matériel', 'materiels-wp' ); ?></h1>
	<p><?php esc_html_e( 'Choisissez le rôle Matériel de chaque compte. Le rôle WordPress de ce compte est conservé.', 'materiels-wp' ); ?></p>
	<p><?php esc_html_e( 'Les administrateurs WordPress ont automatiquement accès à toutes les fonctions de Matériel.', 'materiels-wp' ); ?></p>
	<?php if ( '1' === ( $_GET['updated'] ?? '' ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Rôle Matériel enregistré.', 'materiels-wp' ); ?></p></div>
	<?php endif; ?>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $page ); ?>">
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Compte WordPress', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Rôles WordPress', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Rôle Matériel', 'materiels-wp' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'materiels-wp' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $users as $user ) : ?>
					<?php
					$is_admin = user_can( $user, Access::WORDPRESS_ADMIN );
					$role = Access::assigned_role( $user );
					$wp_roles = array_map( 'translate_user_role', array_intersect_key( $wp_role_names, array_flip( $user->roles ) ) );
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $user->display_name ); ?> <small>(<?php echo esc_html( $user->user_login ); ?>)</small></th>
						<td><?php echo esc_html( $wp_roles ? implode( ', ', $wp_roles ) : '—' ); ?></td>
						<?php if ( $is_admin ) : ?>
							<td><?php esc_html_e( 'Administrateur Matériel (accès automatique)', 'materiels-wp' ); ?></td>
							<td></td>
						<?php elseif ( current_user_can( 'promote_user', $user->ID ) ) : ?>
							<td>
								<label class="screen-reader-text" for="mwp-role-<?php echo esc_attr( (string) $user->ID ); ?>">
									<?php /* translators: %s: WordPress username. */ echo esc_html( sprintf( __( 'Rôle Matériel de %s', 'materiels-wp' ), $user->user_login ) ); ?>
								</label>
								<select id="mwp-role-<?php echo esc_attr( (string) $user->ID ); ?>" name="roles[<?php echo esc_attr( (string) $user->ID ); ?>]">
									<?php foreach ( $roles as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $role, $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
							<td>
								<?php wp_nonce_field( self::ACTION . '_' . $user->ID, '_mwp_role_nonce_' . $user->ID, false ); ?>
								<button class="button" type="submit" name="user_id" value="<?php echo esc_attr( (string) $user->ID ); ?>"
									aria-label="<?php /* translators: %s: WordPress username. */ echo esc_attr( sprintf( __( 'Enregistrer le rôle Matériel de %s', 'materiels-wp' ), $user->user_login ) ); ?>">
									<?php esc_html_e( 'Enregistrer', 'materiels-wp' ); ?>
								</button>
							</td>
						<?php else : ?>
							<td><?php echo esc_html( $roles[ $role ] ); ?></td>
							<td></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $users ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'Aucun compte sur cette page.', 'materiels-wp' ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
	</form>
	<?php if ( $pagination ) : ?>
		<div class="tablenav"><div class="tablenav-pages"><?php echo wp_kses_post( $pagination ); ?></div></div>
	<?php endif; ?>
	<?php require __DIR__ . '/admin-events.php'; ?>
</div>
