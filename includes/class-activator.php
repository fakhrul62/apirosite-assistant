<?php
/**
 * Activation tasks.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Activator {
	public static function activate(): void {
		if ( version_compare( get_bloginfo( 'version' ), APIRAS_MIN_WP, '<' ) || version_compare( PHP_VERSION, APIRAS_MIN_PHP, '<' ) ) {
			deactivate_plugins( plugin_basename( APIRAS_FILE ) );
			wp_die(
				esc_html(
					sprintf(
						/* translators: 1: WordPress version, 2: PHP version. */
						__( 'Apiro Assistant requires WordPress %1$s or higher and PHP %2$s or higher.', 'apirosite-assistant' ),
						APIRAS_MIN_WP,
						APIRAS_MIN_PHP
					)
				),
				esc_html__( 'Plugin activation failed', 'apirosite-assistant' ),
				array( 'back_link' => true )
			);
		}

		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		self::install_tables();
		APIRAS_Settings::ensure_defaults();
		if ( ! wp_next_scheduled( 'apiras_cleanup_cache' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'apiras_cleanup_cache' );
		}
		update_option( 'apiras_db_version', APIRAS_VERSION, false );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'apiras_db_version', '' ) === APIRAS_VERSION ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::install_tables();
		update_option( 'apiras_db_version', APIRAS_VERSION, false );
	}

	private static function install_tables(): void {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		$knowledge_table = $wpdb->prefix . 'apiras_knowledge';
		$cache_table     = $wpdb->prefix . 'apiras_cache';
		$embeddings_table = $wpdb->prefix . 'apiras_embeddings';

		$sql_knowledge = "CREATE TABLE {$knowledge_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			type VARCHAR(50) NOT NULL,
			object_id BIGINT UNSIGNED NOT NULL,
			title TEXT NOT NULL,
			content LONGTEXT NOT NULL,
			is_stale TINYINT(1) DEFAULT 0,
			last_synced DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY object_id (object_id),
			KEY type (type),
			KEY is_stale (is_stale)
		) {$charset_collate};";

		$sql_cache = "CREATE TABLE {$cache_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			question_hash CHAR(64) NOT NULL,
			response LONGTEXT NOT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY question_hash (question_hash),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql_embeddings = "CREATE TABLE {$embeddings_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			knowledge_id BIGINT UNSIGNED NOT NULL,
			chunk_text LONGTEXT NOT NULL,
			vector LONGTEXT NOT NULL,
			dims SMALLINT UNSIGNED NOT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY knowledge_id (knowledge_id),
			KEY dims (dims)
		) {$charset_collate};";

		dbDelta( $sql_knowledge );
		dbDelta( $sql_cache );
		dbDelta( $sql_embeddings );
	}
}
