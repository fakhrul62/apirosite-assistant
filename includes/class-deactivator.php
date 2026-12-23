<?php
/**
 * Deactivation tasks.
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class APIRAS_Deactivator {
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'apiras_cleanup_cache' );
	}
}
