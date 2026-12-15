<?php

declare(strict_types=1);

namespace MaterielsWP\Admin;

use MaterielsWP\Security\Access;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {
	private const SLUG = 'materiels-wp-settings';
	private const ACTION = 'materiels_wp_save_role';
	private const PAGE_SIZE = 25;

	public function __construct( private Inventory $inventory, private string $plugin_file ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	public function add_menu(): void {
		$hook = add_submenu_page(
			'materiels-wp',
			__( 'Rôles Matériel', 'materiels-wp' ),
			__( 'Rôles Matériel', 'materiels-wp' ),
			Access::WORDPRESS_ADMIN,
			self::SLUG,
			array( $this, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load_assets' ) );
		}
	}

	public function load_assets(): void {
		$assets = dirname( $this->plugin_file ) . '/assets/';
		wp_enqueue_style( 'materiels-wp-event-editor', plugins_url( 'assets/workspace.css', $this->plugin_file ), array(), (string) filemtime( $assets . 'workspace.css' ) );
		wp_enqueue_script( 'materiels-wp-event-editor', plugins_url( 'assets/event-editor.js', $this->plugin_file ), array(), (string) filemtime( $assets . 'event-editor.js' ), true );
	}

	public function render(): void {
		$this->authorize();

		$page = self::page_number( $_GET['paged'] ?? null );
		$query = new \WP_User_Query(
			array(
				'number'  => self::PAGE_SIZE,
				'paged'   => $page,
				'orderby' => array( 'display_name' => 'ASC', 'ID' => 'ASC' ),
			)
		);
		$users = $query->get_results();
		$roles = self::roles();
		$wp_role_names = wp_roles()->get_names();
		$editable_events = $this->inventory->editable_events( $this->inventory->events() );
		$pagination = paginate_links(
			array(
				'base'    => self::url() . '&paged=%#%',
				'format'  => '',
				'current' => $page,
				'total'   => (int) ceil( $query->get_total() / self::PAGE_SIZE ),
			)
		);

		require __DIR__ . '/../../templates/admin-settings.php';
	}

	public function save(): void {
		$this->authorize();

		$user_id = filter_var( $_POST['user_id'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user || ! is_user_member_of_blog( $user_id )
			|| user_can( $user, Access::WORDPRESS_ADMIN ) || ! current_user_can( 'promote_user', $user_id ) ) {
			wp_die( esc_html__( 'Vous ne pouvez pas modifier le rôle Matériel de ce compte.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION . '_' . $user_id, '_mwp_role_nonce_' . $user_id );

		$role = $_POST['roles'][ $user_id ] ?? null;
		if ( ! is_string( $role ) || ! array_key_exists( $role, self::roles() ) ) {
			wp_die( esc_html__( 'Rôle Matériel invalide.', 'materiels-wp' ), '', array( 'response' => 400 ) );
		}
		if ( ! Access::assign_role( $user, $role ) ) {
			wp_die( esc_html__( 'Impossible d’enregistrer le rôle Matériel. Rechargez les réglages et réessayez.', 'materiels-wp' ), '', array( 'response' => 409, 'back_link' => true ) );
		}

		wp_safe_redirect( add_query_arg( array( 'paged' => self::page_number( $_POST['paged'] ?? null ), 'updated' => '1' ), self::url() ), 303 );
		exit;
	}

	private function authorize(): void {
		if ( ! current_user_can( Access::WORDPRESS_ADMIN ) ) {
			wp_die( esc_html__( 'Les réglages Matériel sont réservés aux administrateurs WordPress.', 'materiels-wp' ), '', array( 'response' => 403 ) );
		}
	}

	private static function roles(): array {
		return array(
			''                      => __( 'Aucun accès Matériel', 'materiels-wp' ),
			Access::MATERIALS_USER  => __( 'Utilisateur Matériel', 'materiels-wp' ),
			Access::MATERIALS_ADMIN => __( 'Administrateur Matériel', 'materiels-wp' ),
		);
	}

	private static function page_number( mixed $value ): int {
		return filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ?: 1;
	}

	private static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}
}
