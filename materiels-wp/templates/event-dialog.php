<?php

defined( 'ABSPATH' ) || exit;
$dialog_title = $edit_event ? 'mwp-event-editor-title' : 'mwp-event-dialog-title';
$dialog_label = $edit_event
	? __( 'Modifier l’évènement', 'materiels-wp' )
	: ( $can_manage_events ? __( 'Créer un évènement', 'materiels-wp' ) : __( 'Choisir le matériel', 'materiels-wp' ) );
?>
<dialog class="mwp-event-dialog" aria-labelledby="<?php echo esc_attr( $dialog_title ); ?>"<?php if ( $edit_event ) : ?> data-mwp-event-editor<?php else : ?> data-mwp-event-dialog<?php endif; ?>>
	<div class="mwp-event-dialog-body">
		<header class="mwp-header">
			<h3 id="<?php echo esc_attr( $dialog_title ); ?>"><?php echo esc_html( $dialog_label ); ?></h3>
			<button type="button"<?php if ( $edit_event ) : ?> class="button"<?php endif; ?> data-mwp-event-close><?php esc_html_e( 'Fermer', 'materiels-wp' ); ?></button>
		</header>
		<?php if ( ! $edit_event && $can_manage_events ) : ?>
			<ol class="mwp-event-steps" aria-label="<?php esc_attr_e( 'Étapes de création', 'materiels-wp' ); ?>">
				<li data-mwp-step="info"><?php esc_html_e( '1. Informations de l’évènement', 'materiels-wp' ); ?></li>
				<li data-mwp-step="materials"><?php esc_html_e( '2. Choix du matériel', 'materiels-wp' ); ?></li>
			</ol>
		<?php endif; ?>
		<p><?php esc_html_e( 'Les dates et horaires sont exprimés à l’heure de Paris.', 'materiels-wp' ); ?></p>
		<div data-mwp-event-content>
			<?php if ( $edit_event ) : ?>
				<?php require __DIR__ . '/admin-event-form.php'; ?>
			<?php endif; ?>
		</div>
		<?php if ( ! $edit_event ) : ?>
			<button type="button" data-mwp-event-close data-mwp-event-finish hidden><?php esc_html_e( 'Terminer', 'materiels-wp' ); ?></button>
		<?php endif; ?>
	</div>
</dialog>
