<?php
/**
 * Budget exception.
 *
 * @package AmplifySiteCheck
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scan used its request or time budget.
 */
class Amplify_Site_Check_Budget_Exception extends Amplify_Site_Check_Scan_Exception {}
