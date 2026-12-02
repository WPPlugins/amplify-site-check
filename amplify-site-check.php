<?php
/**
 * Plugin Name:       Amplify Site Check
 * Description:       Scans the published pages of this site for broken links and images, missing titles, meta descriptions and alt text, invalid structured data, and pages that return errors. Shows each issue with how to fix it.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Amplify
 * Author URI:        https://amplify.is
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       amplify-site-check
 * Domain Path:       /languages
 *
 * @package AmplifySiteCheck
 */

/*
Amplify Site Check is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 2 of the License, or
(at your option) any later version.

Amplify Site Check is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AMPLIFY_SITE_CHECK_VERSION', '1.0.1' );
define( 'AMPLIFY_SITE_CHECK_FILE', __FILE__ );
define( 'AMPLIFY_SITE_CHECK_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMPLIFY_SITE_CHECK_URL', plugin_dir_url( __FILE__ ) );

require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-checks.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-urls.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-parser.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-scan-exception.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-budget-exception.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-scanner.php';
require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-analyzer.php';

if ( is_admin() ) {
	require_once AMPLIFY_SITE_CHECK_DIR . 'includes/class-amplify-site-check-admin.php';
	Amplify_Site_Check_Admin::init();
}
