<?php
/**
 * Removes the cached scan report when the plugin is deleted.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_transient( 'amplify_site_check_report' );
