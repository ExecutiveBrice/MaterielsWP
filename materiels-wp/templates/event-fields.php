<?php

defined( 'ABSPATH' ) || exit;
?>
<label><?php esc_html_e( 'Nom de l’évènement', 'materiels-wp' ); ?><input type="text" name="name" maxlength="150" required placeholder="<?php esc_attr_e( 'Réunion mardi soir, NoelFest…', 'materiels-wp' ); ?>"></label>
<?php foreach ( array(
	'start' => array( __( 'Date de début', 'materiels-wp' ), __( 'Heure de début', 'materiels-wp' ) ),
	'end'   => array( __( 'Date de fin', 'materiels-wp' ), __( 'Heure de fin', 'materiels-wp' ) ),
) as $boundary => list( $date_label, $time_label ) ) : ?>
	<label><?php echo esc_html( $date_label ); ?><input type="date" name="<?php echo esc_attr( $boundary . '_day' ); ?>" required></label>
	<label><?php echo esc_html( $time_label ); ?>
		<select name="<?php echo esc_attr( $boundary . '_time' ); ?>" required>
			<option value=""><?php esc_html_e( 'Choisir une heure', 'materiels-wp' ); ?></option>
			<?php for ( $minute = 0; $minute < 24 * 60; $minute += 30 ) : ?>
				<?php $time = sprintf( '%02d:%02d', intdiv( $minute, 60 ), $minute % 60 ); ?>
				<option value="<?php echo esc_attr( $time ); ?>"><?php echo esc_html( $time ); ?></option>
			<?php endfor; ?>
		</select>
	</label>
<?php endforeach; ?>
<?php if ( $members ) : ?>
	<label><?php esc_html_e( 'Emprunteur', 'materiels-wp' ); ?><select name="borrower_id" required>
		<?php foreach ( $members as $member ) : ?>
			<option value="<?php echo esc_attr( (string) $member['id'] ); ?>" <?php selected( get_current_user_id(), $member['id'] ); ?>><?php echo esc_html( $member['name'] ); ?></option>
		<?php endforeach; ?>
	</select></label>
<?php endif; ?>
