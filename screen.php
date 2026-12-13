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
	wp_enqueue_style( 'egbp-admin', plugins_url( 'admin.css', __FILE__ ), array(), '2.2.0' );
	wp_enqueue_script( 'egbp-panel', plugins_url( 'panel.js', __FILE__ ), array( 'wp-i18n' ), '2.2.0', true );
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
	<div class="egbp-layout">
	<div class="egbp-flow">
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
	</section>
	</div>
	<section class="egbp-pro-card" aria-labelledby="egbp-pro-heading">
		<img class="egbp-pro-mark" src="<?php echo esc_url( plugins_url( 'pro-mark.png', __FILE__ ) ); ?>" width="56" height="56" alt="">
		<p class="egbp-pro-name"><?php esc_html_e( 'Bulk Publisher Pro', 'egariums-bulk-publisher-for-printify' ); ?></p>
		<h2 id="egbp-pro-heading"><?php esc_html_e( 'Turn one design into a collection', 'egariums-bulk-publisher-for-printify' ); ?></h2>
		<p class="egbp-pro-intro"><?php esc_html_e( 'The free edition sends products you’ve already prepared. Pro is a separate paid plugin that also creates products from your design.', 'egariums-bulk-publisher-for-printify' ); ?></p>
		<ul class="egbp-pro-benefits">
			<li><?php esc_html_e( 'Choose a whole category from the Printify catalog', 'egariums-bulk-publisher-for-printify' ); ?></li>
			<li><?php esc_html_e( 'Fit artwork and set prices for the batch', 'egariums-bulk-publisher-for-printify' ); ?></li>
			<li><?php esc_html_e( 'Publish in the background and track results', 'egariums-bulk-publisher-for-printify' ); ?></li>
		</ul>
		<div class="egbp-pro-links">
			<a class="egbp-demo" href="<?php echo esc_url( 'https://bulkpublisher.com/#demo' ); ?>"><?php esc_html_e( 'Watch the 1-minute Pro demo', 'egariums-bulk-publisher-for-printify' ); ?></a>
			<a href="<?php echo esc_url( 'https://bulkpublisher.com/pricing/' ); ?>"><?php esc_html_e( 'View Pro plans', 'egariums-bulk-publisher-for-printify' ); ?></a>
		</div>
		<details>
			<summary><?php esc_html_e( 'How the Pro workflow works', 'egariums-bulk-publisher-for-printify' ); ?></summary>
			<ol>
				<li><?php esc_html_e( 'Choose your WooCommerce-connected Printify shop. Browse the catalog and select individual models or an entire category.', 'egariums-bulk-publisher-for-printify' ); ?></li>
				<li><?php esc_html_e( 'Add your designs. Review how each design fits compatible print areas and choose a single image or a repeating pattern where supported.', 'egariums-bulk-publisher-for-printify' ); ?></li>
				<li><?php esc_html_e( 'Review providers, variants and retail prices. Use a price reference or a store margin, and add brand text on supported layouts.', 'egariums-bulk-publisher-for-printify' ); ?></li>
				<li><?php esc_html_e( 'Start the batch. WordPress scheduled tasks can keep processing while the dashboard is closed. You can pause, resume or prioritize waiting work.', 'egariums-bulk-publisher-for-printify' ); ?></li>
				<li><?php esc_html_e( 'Use the publication report to see which products are queued, which need attention and which WooCommerce has confirmed.', 'egariums-bulk-publisher-for-printify' ); ?></li>
			</ol>
		</details>
	</section>
	</div>
	</div>
	<?php
}
