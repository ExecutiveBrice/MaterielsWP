<?php

defined( 'ABSPATH' ) || exit;
?>
		<form class="mwp-fields" method="get" action="#materiels-wp-catalogue">
			<?php foreach ( array( 'page_id', 'p', 'lang', self::MONTH, \MaterielsWP\Frontend\Operations::EVENT_PARAM ) as $key ) : ?>
				<?php if ( '' !== $this->query_value( $key ) ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $this->query_value( $key ) ); ?>">
				<?php endif; ?>
			<?php endforeach; ?>
			<label>
				<?php esc_html_e( 'Rechercher un matériel', 'materiels-wp' ); ?>
				<input type="search" name="<?php echo esc_attr( self::FILTERS['search'] ); ?>" value="<?php echo esc_attr( $filters['search'] ); ?>">
			</label>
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
