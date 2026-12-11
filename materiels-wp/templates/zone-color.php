<?php defined( 'ABSPATH' ) || exit; ?>
<?php if ( $color = sanitize_hex_color( $entry['color'] ) ) : ?>
	<span aria-hidden="true" style="display:inline-block;width:0.85em;height:0.85em;border:1px solid currentColor;border-radius:50%;background-color:<?php echo esc_attr( $color ); ?>;"></span>
<?php endif; ?>
