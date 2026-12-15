<?php

declare(strict_types=1);

namespace MaterielsWP\Admin;

use MaterielsWP\Frontend\Operations;
use MaterielsWP\Frontend\Shortcode;
use MaterielsWP\Security\Access;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class MaterialsPage {
	private const ACTION = 'materiels_wp_catalog';

	public function __construct( private Inventory $inventory, private string $plugin_file, private Operations $operations ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'submit' ) );
	}

	public function add_menu(): void {
		$hook = add_menu_page(
			__( 'Matériel', 'materiels-wp' ),
			__( 'Matériel', 'materiels-wp' ),
			Access::VIEW,
			'materiels-wp',
			array( $this, 'render' ),
			'dashicons-archive'
		);
		add_action( 'load-' . $hook, array( $this, 'load_assets' ) );
	}

	public function load_assets(): void {
		if ( current_user_can( Access::MANAGE_STOCK ) && isset( $_GET['edit_item'] ) ) {
			wp_enqueue_script( 'materiels-wp-photo', plugins_url( 'assets/photo.js', $this->plugin_file ), array(), '1', true );
		}
	}

	public function render(): void {
		if ( ! current_user_can( Access::VIEW ) ) {
			wp_die( esc_html__( 'Cet inventaire est réservé aux comptes autorisés.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}
		$can_manage = current_user_can( Access::MANAGE_STOCK );
		$zones_view = $can_manage && 'zones' === ( $_GET['view'] ?? '' );
		$edit_item = $can_manage && ! $zones_view && isset( $_GET['edit_item'] );
		$zones = ( $zones_view || $edit_item ) ? $this->inventory->list_zones() : array();
		$items = $zones_view ? array() : $this->inventory->list_items();
		$catalog_url = self::url();
		$zones_url = self::url( array( 'view' => 'zones' ) );
		?>
		<div class="wrap materiels-wp">
			<h1><?php esc_html_e( 'Matériel', 'materiels-wp' ); ?></h1>
			<?php if ( $can_manage ) : ?>
				<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Gestion du matériel', 'materiels-wp' ); ?>">
					<a class="nav-tab<?php echo $zones_view ? '' : ' nav-tab-active'; ?>" href="<?php echo esc_url( $catalog_url ); ?>"><?php esc_html_e( 'Fiches', 'materiels-wp' ); ?></a>
					<a class="nav-tab<?php echo $zones_view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $zones_url ); ?>"><?php esc_html_e( 'Zonages', 'materiels-wp' ); ?></a>
				</nav>
				<?php if ( '1' === ( $_GET['updated'] ?? '' ) ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Modification enregistrée.', 'materiels-wp' ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>
			<?php
			if ( $zones_view ) {
				$id = filter_var( $_GET['edit_zone'] ?? '0', FILTER_VALIDATE_INT );
				$zone = is_array( $zones ) ? ( array_column( $zones, null, 'id' )[ $id ] ?? null ) : null;
				require __DIR__ . '/../../templates/admin-zones.php';
			} elseif ( $edit_item ) {
				$id = filter_var( $_GET['edit_item'], FILTER_VALIDATE_INT );
				$item = is_array( $items ) ? ( array_column( $items, null, 'id' )[ $id ] ?? null ) : null;
				require __DIR__ . '/../../templates/admin-item.php';
			} else {
				if ( current_user_can( 'edit_pages' ) ) {
					?>
					<p>
						<?php /* translators: %s: shortcode for the equipment workspace. */ ?>
						<?php echo sprintf( esc_html__( 'Pour afficher la gestion du matériel sur votre site, collez %s dans un bloc Code court sur une page WordPress.', 'materiels-wp' ), '<code>[' . esc_html( Shortcode::TAG ) . ']</code>' ); ?>
						<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Créer une page', 'materiels-wp' ); ?></a>
					</p>
					<p>
						<?php /* translators: 1: catalogue shortcode, 2: calendar shortcode. */ ?>
						<?php echo sprintf( esc_html__( 'Pour deux pages distinctes, utilisez %1$s pour la recherche et la réservation et %2$s pour le calendrier.', 'materiels-wp' ), '<code>[' . esc_html( Shortcode::CATALOGUE_TAG ) . ']</code>', '<code>[' . esc_html( Shortcode::CALENDAR_TAG ) . ']</code>' ); ?>
					</p>
					<?php
				}
				if ( $can_manage ) {
					?>
					<p><a class="button button-primary" href="<?php echo esc_url( self::url( array( 'edit_item' => 0 ) ) ); ?>"><?php esc_html_e( 'Ajouter une fiche', 'materiels-wp' ); ?></a></p>
					<?php
				}
				require __DIR__ . '/../../templates/inventory.php';
			}
			?>
		</div>
		<?php
	}

	public function submit(): void {
		if ( ! current_user_can( Access::MANAGE_STOCK ) ) {
			wp_die( esc_html__( 'La gestion du stock est réservée aux administrateurs Matériel.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}
		$input = wp_unslash( $_POST );
		$operation = $input['operation'] ?? '';
		$id = filter_var( $input['id'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		if ( false === $id || ! in_array( $operation, array( 'save_item', 'save_zone', 'delete_zone' ), true ) || ( 'delete_zone' === $operation && ! $id ) ) {
			wp_die( esc_html__( 'Action de gestion invalide.', 'materiels-wp' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::ACTION . "_{$operation}_{$id}" );

		$result = match ( $operation ) {
			'save_item' => $this->inventory->save_item( $id, $input, $_FILES['photo'] ?? array() ),
			'save_zone' => $this->inventory->save_zone( $id, $input ),
			'delete_zone' => $this->inventory->delete_zone( $id ),
		};
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => $result->get_error_data()['status'], 'back_link' => true ) );
		}

		$args = array( 'updated' => '1' );
		if ( 'save_item' !== $operation ) {
			$args['view'] = 'zones';
		}
		wp_safe_redirect( self::url( $args ), 303 );
		exit;
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => 'materiels-wp' ) + $args, admin_url( 'admin.php' ) );
	}

	private static function form_fields( string $operation, int $id ): void {
		wp_nonce_field( self::ACTION . "_{$operation}_{$id}" );
		?>
		<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
		<input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
		<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
		<?php
	}
}
