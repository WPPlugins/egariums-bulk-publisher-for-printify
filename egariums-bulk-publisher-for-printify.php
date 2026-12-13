<?php
/**
 * Plugin Name: Egariums Bulk Publisher for Printify
 * Description: Select existing Printify products and publish them together to a connected WooCommerce channel.
 * Version: 2.2.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Egariums
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: egariums-bulk-publisher-for-printify
 *
 * @package EgariumsBulkPublisher
 */

namespace Egariums\BulkPublisher;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/service.php';
require_once __DIR__ . '/screen.php';

add_action( 'admin_menu', __NAMESPACE__ . '\\menu' );
add_action( 'wp_ajax_egbp_action', __NAMESPACE__ . '\\ajax' );

function menu() {
	$page = add_menu_page(
		__( 'Egariums Bulk Publisher for Printify', 'egariums-bulk-publisher-for-printify' ),
		__( 'Egariums Publisher', 'egariums-bulk-publisher-for-printify' ),
		'manage_options',
		'egariums-bulk-publisher-for-printify',
		__NAMESPACE__ . '\\screen',
		'dashicons-upload'
	);
	add_action( 'load-' . $page, __NAMESPACE__ . '\\assets' );
}
