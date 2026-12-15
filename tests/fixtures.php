<?php

use MaterielsWP\Security\Access;

global $wpdb;

function expect( bool $value, string $message ): void {
	if ( ! $value ) {
		WP_CLI::error( $message );
	}
}

$zones = $wpdb->prefix . 'materiels_wp_zones';
$items = $wpdb->prefix . 'materiels_wp_items';
$operations = $wpdb->prefix . 'materiels_wp_operations';
$events = $wpdb->prefix . 'materiels_wp_events';
expect( 'mwp_test_' === $wpdb->prefix, 'Le test doit utiliser le préfixe isolé.' );

if ( 'snapshot' === $args[0] ) {
	$state = array();
	foreach ( array( $zones, $items, $operations, $events ) as $table ) {
		$state[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
		expect( ! empty( $state[ $table ] ) && ! $wpdb->last_error, "Données de recette absentes : $table." );
	}
	expect( ! empty( array_filter( array_column( $state[ $items ], 'photo' ) ) ), 'La recette doit conserver une photo.' );

	foreach ( array( 'board', 'logistics', 'materials', 'both', 'subscriber', 'wp-admin' ) as $name ) {
		$user = get_user_by( 'login', "mwp-$name" );
		expect( false !== $user, "Compte de recette absent : $name." );
		$state['profiles'][ $user->ID ] = $user->caps;
	}
	$page = get_post( (int) $args[1] );
	expect( $page && '[materiels_wp]' === $page->post_content, 'Page du shortcode absente.' );
	$state['page'] = $page->to_array();
	echo hash( 'sha256', serialize( $state ) );
	return;
}

expect( 5 === (int) get_option( 'materiels_wp_schema_version' ), 'Version de schéma incorrecte.' );

foreach ( array( $zones, $items, $operations ) as $table ) {
	$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
	expect( $status && 'InnoDB' === $status->Engine, "Table InnoDB absente : $table." );
}

if ( 'retained' === $args[0] ) {
	$quantity = $wpdb->get_var( $wpdb->prepare( 'SELECT quantity FROM %i WHERE name = %s', $items, 'Corde <test>' ) );
	expect( 12 === (int) $quantity, 'La fiche doit survivre au changement de version et à la réinstallation.' );
	$board = get_user_by( 'login', 'mwp-board' );
	expect( $board && ! empty( $board->caps['materiels_wp_board_member'] ), 'Le profil doit survivre à la réinstallation.' );
	return;
}

if ( 'legacy' === $args[0] ) {
	$foreign_key = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
			WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'zone_id' AND REFERENCED_TABLE_NAME = %s",
			$items,
			$zones
		)
	);
	expect( is_string( $foreign_key ), 'Clé étrangère de zonage absente.' );
	expect(
		false !== $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP FOREIGN KEY %i, DROP COLUMN photo', $items, $foreign_key ) ),
		'Impossible de rétablir le schéma historique.'
	);
	expect( false !== $wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $operations ) ), 'Impossible de retirer le journal du schéma historique.' );
	update_option( 'materiels_wp_schema_version', 1 );
	return;
}

if ( 'race' === $args[0] ) {
	$zone_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i', $zones ) );
	expect(
		1 === $wpdb->insert( $items, array( 'zone_id' => $zone_id, 'name' => 'Z Test dernière unité', 'quantity' => 1 ), array( '%d', '%s', '%d' ) ),
		'Impossible de créer la fiche du test de concurrence.'
	);
	$id = (int) $wpdb->insert_id;
	// Hold the winning write long enough for the other HTTP request to reach the stock check.
	expect( false !== $wpdb->query( $wpdb->prepare(
		"CREATE TRIGGER mwp_race_pause BEFORE INSERT ON %i FOR EACH ROW
		BEGIN
			IF NEW.item_id = %d AND NEW.kind = 'loan' THEN DO SLEEP(2); END IF;
		END",
		$operations, $id
	) ), 'Impossible de préparer le test de concurrence.' );
	return;
}

if ( 'pickup' === $args[0] ) {
	$borrower = get_user_by( 'login', 'mwp-both' );
	$yesterday = \MaterielsWP\Service\Inventory::today()->modify( '-1 day' )->format( 'Y-m-d' );
	// A reservation made earlier, whose start and due date have both arrived.
	expect( 1 === $wpdb->insert( $operations, array(
		'item_id'       => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE name = %s', $items, 'Corde <test>' ) ),
		'kind'          => 'reserve',
		'quantity'      => 12,
		'borrower_id'   => $borrower->ID,
		'borrower_name' => $borrower->display_name,
		'start_date'    => $yesterday,
		'due_date'      => $yesterday,
		'actor_id'      => $borrower->ID,
		'actor_name'    => $borrower->display_name,
		'recorded_at'   => gmdate( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ),
	) ), 'Impossible de préparer la réservation à remettre.' );
	return;
}

if ( 'journal_retained' === $args[0] ) {
	$count = $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM %i WHERE kind = 'return' AND borrower_name = 'Board' AND actor_name IN ('Board', 'Materials')",
		$operations
	) );
	expect( 2 === (int) $count, 'Les deux retours et leurs auteurs doivent survivre à la réinstallation.' );
	$count = $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM %i AS cancelled INNER JOIN %i AS reservation ON reservation.id = cancelled.reservation_id
		WHERE cancelled.kind = 'cancel' AND reservation.kind = 'reserve'",
		$operations, $operations
	) );
	expect( 2 === (int) $count, 'Les annulations et leurs réservations doivent survivre à la réinstallation.' );
	return;
}

$password = $args[0];
$profiles = array(
	'board'      => array( 'materiels_wp_board_member' ),
	'logistics'  => array( 'materiels_wp_logistics' ),
	'materials'  => array( Access::MATERIALS_ADMIN ),
	'both'       => array( Access::MATERIALS_USER, 'materiels_wp_logistics', Access::MATERIALS_ADMIN ),
	'subscriber' => array(),
);
$users = array();

foreach ( $profiles as $name => $profile ) {
	$login = 'mwp-' . $name;
	$id    = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_pass'    => $password,
			'user_email'   => "$login@example.test",
			'display_name' => ucfirst( $name ),
			'role'         => 'subscriber',
		)
	);
	expect( is_int( $id ), "Impossible de créer $login." );
	$user = get_user_by( 'id', $id );
	foreach ( $profile as $capability ) {
		$user->add_cap( $capability );
	}
	$users[ $name ] = $id;
}
$users['wp-admin'] = get_user_by( 'login', 'mwp-wp-admin' )->ID;

$admins = array( 'logistics', 'materials', 'both', 'wp-admin' );
foreach ( $users as $name => $id ) {
	wp_set_current_user( $id );
	$admin = in_array( $name, $admins, true );
	$has_access = 'subscriber' !== $name;

	expect( $has_access === current_user_can( Access::VIEW ), "$name : consultation." );
	foreach ( array( Access::MANAGE_EVENTS, Access::MANAGE_STOCK, Access::CHANGE_OUT_OF_SERVICE, Access::LIST_BORROWERS ) as $action ) {
		expect( $admin === current_user_can( $action ), "$name : échec pour $action." );
	}
	expect( $has_access === current_user_can( Access::BORROW, $id ), "$name : création pour soi." );
	expect( ( $admin || 'board' === $name ) === current_user_can( Access::BORROW, $users['board'] ), "$name : création pour un utilisateur Matériel." );
	expect( ! current_user_can( Access::BORROW, $users['subscriber'] ), "$name : aucun emprunt pour un abonné." );
	expect( $has_access === current_user_can( Access::MANAGE_LOAN, $id ), "$name : suivi de ses opérations." );
	expect( ( $admin || 'board' === $name ) === current_user_can( Access::MANAGE_LOAN, $users['board'] ), "$name : suivi des opérations d’un utilisateur Matériel." );
	expect( ! current_user_can( Access::MANAGE_LOAN ), "$name : emprunteur manquant." );
}

$zone = $wpdb->insert( $zones, array( 'name' => 'Réserve', 'color' => '#224466' ), array( '%s', '%s' ) );
$zone_id = $wpdb->insert_id;
expect( 1 === $zone, 'Impossible de créer le zonage de test.' );
expect(
	1 === $wpdb->insert( $items, array( 'zone_id' => $zone_id, 'name' => 'Corde <test>', 'quantity' => 12 ), array( '%d', '%s', '%d' ) ),
	'Impossible de créer la fiche de test.'
);

$page = wp_insert_post(
	array(
		'post_title'   => 'Vérification',
		'post_content' => '[materiels_wp]',
		'post_status'  => 'publish',
		'post_type'    => 'page',
	)
);
expect( $page > 0, 'Impossible de créer la page du shortcode.' );

$pages = array();
foreach ( array( 'catalogue', 'calendrier' ) as $view ) {
	$pages[ $view ] = wp_insert_post( array(
		'post_title'   => $view,
		'post_content' => '[materiels_wp_' . $view . ']',
		'post_status'  => 'publish',
		'post_type'    => 'page',
	) );
	expect( $pages[ $view ] > 0, 'Impossible de créer la page ' . $view );
}
echo wp_json_encode( array( 'page' => $page, 'pages' => $pages, 'subscriber' => $users['subscriber'], 'both' => $users['both'], 'wp_admin' => $users['wp-admin'] ) );
