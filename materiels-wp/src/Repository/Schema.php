<?php

declare(strict_types=1);

namespace MaterielsWP\Repository;

defined( 'ABSPATH' ) || exit;

final class Schema {
	private const VERSION = 5;
	private const OPTION  = 'materiels_wp_schema_version';

	public static function table( \wpdb $db, string $suffix ): string {
		return $db->prefix . 'materiels_wp_' . $suffix;
	}

	public static function is_current(): bool {
		return (int) get_option( self::OPTION, 0 ) === self::VERSION;
	}

	public static function migrate(): bool {
		global $wpdb;

		$installed = (int) get_option( self::OPTION, 0 );
		if ( self::VERSION === $installed ) {
			return true;
		}
		if ( $installed > self::VERSION ) {
			return false;
		}

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$tables  = array(
			'events' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(150) NOT NULL,
				start_at datetime NOT NULL,
				end_at datetime NOT NULL,
				borrower_id bigint(20) unsigned NOT NULL,
				borrower_name varchar(250) NOT NULL,
				PRIMARY KEY  (id),
				KEY period (start_at,end_at)',
			'zones' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(150) NOT NULL,
				color char(7) NOT NULL,
				PRIMARY KEY  (id),
				KEY name (name)',
			'items' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				zone_id bigint(20) unsigned NOT NULL,
				name varchar(150) NOT NULL,
				quantity int(10) unsigned NOT NULL,
				photo mediumblob DEFAULT NULL,
				PRIMARY KEY  (id),
				KEY zone_id (zone_id),
				KEY name (name)',
			'operations' => 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				item_id bigint(20) unsigned NOT NULL,
				event_id bigint(20) unsigned DEFAULT NULL,
				kind varchar(10) NOT NULL,
				loan_id bigint(20) unsigned DEFAULT NULL,
				reservation_id bigint(20) unsigned DEFAULT NULL,
				quantity bigint(20) NOT NULL,
				previous_quantity int(10) unsigned DEFAULT NULL,
				borrower_id bigint(20) unsigned DEFAULT NULL,
				borrower_name varchar(250) DEFAULT NULL,
				start_date date DEFAULT NULL,
				due_date date DEFAULT NULL,
				reason varchar(500) DEFAULT NULL,
				actor_id bigint(20) unsigned NOT NULL,
				actor_name varchar(250) NOT NULL,
				recorded_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY item_kind (item_id,kind,id),
				KEY loan_id (loan_id),
				KEY event_id (event_id),
				UNIQUE KEY reservation_id (reservation_id)',
		);

		foreach ( $tables as $suffix => $definition ) {
			$table = self::table( $wpdb, $suffix );
			dbDelta( "CREATE TABLE $table (
				$definition
			) ENGINE=InnoDB $charset;" );

			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
			$fields = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
			preg_match_all( '/^\s*([a-z_]+)\s+(?:bigint|varchar|char|int|mediumblob|date|datetime)\b/m', $definition, $matches );
			if ( ! $status || 'InnoDB' !== $status->Engine || array_diff( $matches[1], $fields ) ) {
				return false;
			}
		}

		$items = self::table( $wpdb, 'items' );
		$zones = self::table( $wpdb, 'zones' );
		$foreign_key = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
				WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = 'zone_id'
				AND REFERENCED_TABLE_NAME = %s AND REFERENCED_COLUMN_NAME = 'id'",
				$items,
				$zones
			)
		);
		if ( ! $foreign_key && false === $wpdb->query(
			$wpdb->prepare( 'ALTER TABLE %i ADD FOREIGN KEY (zone_id) REFERENCES %i (id) ON DELETE RESTRICT', $items, $zones )
		) ) {
			return false;
		}

		update_option( self::OPTION, self::VERSION );
		return self::is_current();
	}
}
