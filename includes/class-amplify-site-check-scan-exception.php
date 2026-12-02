<?php
/**
 * Scan exception.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A scan could not continue for a reason the user should see.
 */
class Amplify_Site_Check_Scan_Exception extends Exception {}
