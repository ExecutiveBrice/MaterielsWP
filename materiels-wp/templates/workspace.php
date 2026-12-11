<?php

use MaterielsWP\Rest\InventoryController;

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
		<h2 id="materiels-wp-title"><?php esc_html_e( 'Gestion du matériel', 'materiels-wp' ); ?></h2>
		<a href="#materiels-wp-calendar"><?php esc_html_e( 'Aller au calendrier', 'materiels-wp' ); ?></a>
	</header>
	<section class="mwp-panel" id="materiels-wp-catalogue" aria-labelledby="materiels-wp-catalogue-title" tabindex="-1">
		<h3 id="materiels-wp-catalogue-title"><?php esc_html_e( 'Catalogue', 'materiels-wp' ); ?></h3>
		<form class="mwp-fields" method="get" action="#materiels-wp-catalogue">
			<?php foreach ( array( 'page_id', 'p', 'lang', self::MONTH ) as $key ) : ?>
				<?php if ( '' !== $this->query_value( $key ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $this->query_value( $key ) ); ?>">
				<?php endif; ?>
			<?php endforeach; ?>
			<?php foreach ( $filter_options as $key => list( $label, $all, $options ) ) : ?>
				<label>
					<?php echo esc_html( $label ); ?>
					<select name="<?php echo esc_attr( self::FILTERS[ $key ] ); ?>">
						<option value=""><?php echo esc_html( $all ); ?></option>
						<?php foreach ( $options as $value => $name ) : ?>
							<option value="<?php echo esc_attr( (string) $value ); ?>" <?php selected( $filters[ $key ], $value ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endforeach; ?>
			<div class="mwp-actions">
				<button type="submit"><?php esc_html_e( 'Filtrer', 'materiels-wp' ); ?></button>
				<?php if ( array_filter( $filters ) ) : ?>
					<a href="<?php echo esc_url( $clear . '#materiels-wp-catalogue' ); ?>"><?php esc_html_e( 'Effacer les filtres', 'materiels-wp' ); ?></a>
				<?php endif; ?>
			</div>
		</form>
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
	<?php if ( ! isset( $_GET[ self::MONTH ] ) && ( isset( $_GET['materiels_wp_calendar_start'] ) || isset( $_GET['materiels_wp_calendar_end'] ) ) ) : ?>
		<?php $this->operations->render_calendar( $operations_item ); ?>
	<?php else : ?>
		<?php require __DIR__ . '/month.php'; ?>
	<?php endif; ?>
</section>
