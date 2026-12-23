<?php
/**
 * Uninstall cleanup.
 *
 * @package APIRAS
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$knowledge_table  = $wpdb->prefix . 'apiras_knowledge';
$cache_table      = $wpdb->prefix . 'apiras_cache';
$embeddings_table = $wpdb->prefix . 'apiras_embeddings';

$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $knowledge_table ) );
$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $cache_table ) );
$wpdb->query( 'DROP TABLE IF EXISTS ' . esc_sql( $embeddings_table ) );
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name = %s', 'apiras_settings' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name = %s', 'apiras_db_version' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . $wpdb->options . ' WHERE option_name = %s', 'apiras_cache_version' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
