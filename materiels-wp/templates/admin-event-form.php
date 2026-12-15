<?php

use MaterielsWP\Frontend\Operations;

defined( 'ABSPATH' ) || exit;
?>
<form class="mwp-fields" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="<?php echo esc_attr( Operations::SAVE_EVENT_ACTION ); ?>">
	<input type="hidden" name="event_id" value="">
	<input type="hidden" name="_wpnonce" value="">
	<?php wp_referer_field(); ?>
	<?php require __DIR__ . '/event-fields.php'; ?>
	<button type="submit" class="button button-primary"><?php esc_html_e( 'Enregistrer', 'materiels-wp' ); ?></button>
</form>
