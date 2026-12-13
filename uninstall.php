<?php
/** Remove the connection and local receipts for this site. */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
delete_option( 'egbp_merchant_token' );
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only uncached receipt rows owned by this plugin.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'egbp_sent_' ) . '%' ) );
