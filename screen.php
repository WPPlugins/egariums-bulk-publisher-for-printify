<?php
/** WooCommerce administration screen. */
namespace Egariums\BulkPublisher;

defined( 'ABSPATH' ) || exit;

function ajax() {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_products' ) ) {
		wp_send_json_error( __( 'Administrator and product publishing permissions are required.', 'egariums-bulk-publisher-for-printify' ), 403 );
	}
	check_ajax_referer( 'egbp_panel', 'nonce' );
	$op = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
	if ( 'disconnect' === $op ) {
		delete_option( TOKEN_OPTION );
		wp_send_json_success();
	}
	if ( 'connect' === $op ) {
		$key = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( ! $key || strlen( $key ) > 8192 || preg_match( '/\s/', $key ) ) {
			wp_send_json_error( __( 'Enter a valid Printify token.', 'egariums-bulk-publisher-for-printify' ), 400 );
		}
		$result = shops( $key );
		if ( ! is_wp_error( $result ) && ! store_token( $key ) ) {
			wp_send_json_error( __( 'Secure credential storage is unavailable. Check PHP sodium and the database.', 'egariums-bulk-publisher-for-printify' ), 500 );
		}
	} else {
		$key = token();
		if ( '' === $key ) {
			wp_send_json_error( __( 'Reconnect your Printify account.', 'egariums-bulk-publisher-for-printify' ), 403 );
		}
		if ( 'shops' === $op ) {
			$result = shops( $key );
		} else {
			$shop  = isset( $_POST['shop'] ) ? absint( wp_unslash( $_POST['shop'] ) ) : 0;
			$proof = isset( $_POST['proof'] ) ? sanitize_text_field( wp_unslash( $_POST['proof'] ) ) : '';
			if ( ! $shop || ! wp_verify_nonce( $proof, shop_action( $key, $shop ) ) ) {
				wp_send_json_error( __( 'Refresh the page and select your shop again.', 'egariums-bulk-publisher-for-printify' ), 403 );
			}
			if ( 'list' === $op ) {
				$page   = isset( $_POST['pageNum'] ) ? max( 1, absint( wp_unslash( $_POST['pageNum'] ) ) ) : 1;
				$result = products( $key, $shop, $page );
			} else {
				$id = isset( $_POST['product'] ) ? sanitize_text_field( wp_unslash( $_POST['product'] ) ) : '';
				if ( ! preg_match( '/^[a-f0-9]{24}$/D', $id ) || ! in_array( $op, array( 'publish', 'check', 'release' ), true ) ) {
					wp_send_json_error( __( 'Invalid product or action.', 'egariums-bulk-publisher-for-printify' ), 400 );
				}
				$result = process_product( $key, $shop, $id, $op );
			}
		}
	}
	if ( is_wp_error( $result ) ) {
		$code = (int) $result->get_error_data();
		wp_send_json_error( $result->get_error_message(), $code >= 400 && $code < 600 ? $code : 502 );
	}
	wp_send_json_success( $result );
}

function assets() {
	wp_enqueue_script( 'egbp-panel', plugins_url( 'panel.js', __FILE__ ), array( 'wp-i18n' ), '2.0.0', true );
	wp_set_script_translations( 'egbp-panel', 'egariums-bulk-publisher-for-printify' );
	wp_localize_script( 'egbp-panel', 'egbpPanel', array(
		'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'egbp_panel' ),
		'connected' => '' !== token(), 'scope' => get_current_blog_id() . '-' . get_current_user_id(),
	) );
}

function screen() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap" id="egbp">
	<h1>Egariums Bulk Publisher for Printify</h1>
	<p><?php esc_html_e( 'Select existing Printify products and publish them to the WooCommerce channel of the shop you choose.', 'egariums-bulk-publisher-for-printify' ); ?></p>
	<p id="egbp-message" role="status" aria-live="polite"></p>
	<section id="egbp-connect" hidden>
		<label for="egbp-token"><?php esc_html_e( 'Printify personal access token', 'egariums-bulk-publisher-for-printify' ); ?></label>
		<input id="egbp-token" type="password" class="regular-text" autocomplete="off">
		<p><?php esc_html_e( 'Connecting authorizes this site to send your token to Printify to list shops and products, submit your selections, and check their status. Required scopes: shops.read, products.read and products.write.', 'egariums-bulk-publisher-for-printify' ); ?></p>
		<button type="button" class="button button-primary" id="egbp-save"><?php esc_html_e( 'Connect to Printify', 'egariums-bulk-publisher-for-printify' ); ?></button>
	</section>
	<section id="egbp-account" hidden>
		<label for="egbp-shop"><?php esc_html_e( 'Destination WooCommerce shop', 'egariums-bulk-publisher-for-printify' ); ?></label>
		<select id="egbp-shop"></select>
		<button type="button" class="button" id="egbp-disconnect"><?php esc_html_e( 'Disconnect account', 'egariums-bulk-publisher-for-printify' ); ?></button>
	</section>
	<section id="egbp-products" hidden>
		<h2><?php esc_html_e( 'Unlinked Printify products', 'egariums-bulk-publisher-for-printify' ); ?></h2>
		<p><?php esc_html_e( 'Choose the products whose designs, prices and variants are ready. Keep this page open while requests are sent.', 'egariums-bulk-publisher-for-printify' ); ?></p>
		<button type="button" class="button" id="egbp-select"><?php esc_html_e( 'Select this page', 'egariums-bulk-publisher-for-printify' ); ?></button>
		<ul id="egbp-rows"></ul>
		<button type="button" class="button" id="egbp-prev"><?php esc_html_e( 'Previous', 'egariums-bulk-publisher-for-printify' ); ?></button>
		<span id="egbp-page"></span>
		<button type="button" class="button" id="egbp-next"><?php esc_html_e( 'Next', 'egariums-bulk-publisher-for-printify' ); ?></button>
		<p><button type="button" class="button button-primary" id="egbp-publish"></button></p>
		<h2><?php esc_html_e( 'Batch results', 'egariums-bulk-publisher-for-printify' ); ?></h2>
		<p id="egbp-progress" role="status"></p><ul id="egbp-results"></ul>
		<button type="button" class="button" id="egbp-check"><?php esc_html_e( 'Check pending results', 'egariums-bulk-publisher-for-printify' ); ?></button>
		<p id="egbp-pro" hidden><?php esc_html_e( 'Preparing these products one by one? Bulk Publisher Pro can apply a design to an entire product category.', 'egariums-bulk-publisher-for-printify' ); ?></p>
	</section>
	</div>
	<?php
}
