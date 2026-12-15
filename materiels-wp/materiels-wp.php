<?php
/**
 * Plugin Name: Matériel
 * Description: Gérez et consultez le stock de matériel et ses zonages dans WordPress.
 * Version: 0.3.2
 * Requires at least: 6.7
 * Requires PHP: 8.3
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Update URI: false
 * Text Domain: materiels-wp
 * Domain Path: /languages
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

use MaterielsWP\Admin\MaterialsPage;
use MaterielsWP\Admin\SettingsPage;
use MaterielsWP\Frontend\Operations;
use MaterielsWP\Frontend\Shortcode;
use MaterielsWP\Repository\InventoryRepository;
use MaterielsWP\Repository\Schema;
use MaterielsWP\Rest\InventoryController;
use MaterielsWP\Security\Access;
use MaterielsWP\Service\Inventory;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/Admin/MaterialsPage.php';
require_once __DIR__ . '/src/Admin/SettingsPage.php';
require_once __DIR__ . '/src/Frontend/Operations.php';
require_once __DIR__ . '/src/Frontend/Shortcode.php';
require_once __DIR__ . '/src/Repository/InventoryRepository.php';
require_once __DIR__ . '/src/Repository/Schema.php';
require_once __DIR__ . '/src/Rest/InventoryController.php';
require_once __DIR__ . '/src/Security/Access.php';
require_once __DIR__ . '/src/Security/PrivateResponse.php';
require_once __DIR__ . '/src/Service/Inventory.php';
require_once __DIR__ . '/src/Service/Availability.php';
require_once __DIR__ . '/src/Service/Photo.php';

register_activation_hook(
	__FILE__,
	static function (): void {
		if ( ! Schema::migrate() ) {
			wp_die( esc_html__( 'Impossible d’installer le schéma de l’extension Matériel.', 'materiels-wp' ) );
		}
	}
);

( static function (): void {
	global $wpdb;

	$inventory  = new Inventory( new InventoryRepository( $wpdb ) );
	$operations = new Operations( $inventory );
	$shortcode  = new Shortcode( $inventory, $operations, __FILE__ );
	$controller = new InventoryController( $inventory );

	add_action(
		'init',
		static function () use ( $shortcode ): void {
			load_plugin_textdomain( 'materiels-wp', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
			Schema::migrate();
			$shortcode->register();
		}
	);

	add_filter( 'map_meta_cap', array( Access::class, 'map_capability' ), 10, 4 );
	add_action( 'rest_api_init', array( $controller, 'register' ) );
	add_filter( 'rest_post_dispatch', array( $controller, 'prevent_cache' ), 10, 3 );
	add_filter( 'rest_pre_serve_request', array( $controller, 'serve_photo' ), 10, 3 );
	$operations->register();

	if ( is_admin() ) {
		( new MaterialsPage( $inventory, __FILE__, $operations ) )->register();
		( new SettingsPage( $inventory, __FILE__ ) )->register();
	}
} )();
