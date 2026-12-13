<?php
/** Merchant credentials, Printify requests and publication receipts. */
namespace Egariums\BulkPublisher;

defined( 'ABSPATH' ) || exit;

const TOKEN_OPTION = 'egbp_merchant_token';

// Store the account credential outside autoloaded options. Never return it to the browser.
function store_token( $token ) {
	if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
		return false;
	}
	$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
	$key   = hash( 'sha256', wp_salt( 'auth' ), true );
	return update_option( TOKEN_OPTION, base64_encode( $nonce . sodium_crypto_secretbox( $token, $nonce, $key ) ), false );
}

function token() {
	$value = base64_decode( (string) get_option( TOKEN_OPTION, '' ), true );
	if ( ! function_exists( 'sodium_crypto_secretbox_open' ) || ! $value || strlen( $value ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
		return '';
	}
	$length = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
	return (string) sodium_crypto_secretbox_open( substr( $value, $length ), substr( $value, 0, $length ), hash( 'sha256', wp_salt( 'auth' ), true ) );
}

function request( $token, $path, $fields = null ) {
	$args = array(
		'method'      => null === $fields ? 'GET' : 'POST',
		'timeout'     => 18,
		'redirection' => 0,
		'user-agent'  => 'Egariums Bulk Publisher/2.2.0',
		'headers'     => array( 'Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json' ),
	);
	if ( null !== $fields ) {
		$args['body']                    = wp_json_encode( $fields );
		$args['headers']['Content-Type'] = 'application/json';
	}
	$response = wp_remote_request( 'https://api.printify.com/v1/' . $path, $args );
	if ( is_wp_error( $response ) ) {
		return new \WP_Error( 'transport', __( 'Printify could not be reached.', 'egariums-bulk-publisher-for-printify' ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		/* translators: %d is an HTTP status code. */
		return new \WP_Error( 'remote', sprintf( __( 'Printify returned HTTP %d.', 'egariums-bulk-publisher-for-printify' ), $code ), $code );
	}
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( null === $fields && ! is_array( $data ) ) {
		return new \WP_Error( 'invalid', __( 'Printify returned an unreadable response.', 'egariums-bulk-publisher-for-printify' ) );
	}
	return $data;
}

function shops( $token ) {
	$data = request( $token, 'shops.json' );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$shops = array();
	foreach ( $data as $shop ) {
		if ( isset( $shop['id'], $shop['title'] ) && 'woocommerce' === ( $shop['sales_channel'] ?? '' ) ) {
			$id      = absint( $shop['id'] );
			$shops[] = array( 'id' => $id, 'title' => (string) $shop['title'], 'proof' => wp_create_nonce( shop_action( $token, $id ) ) );
		}
	}
	return $shops;
}

function shop_action( $token, $shop ) {
	return 'egbp_shop_' . hash( 'sha256', $token ) . '_' . $shop;
}

function linked( $product ) {
	return ! empty( $product['external']['id'] );
}

function products( $token, $shop, $page ) {
	$data = request( $token, "shops/$shop/products.json?page=$page&limit=20" );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	if ( ! isset( $data['data'], $data['last_page'] ) || ! is_array( $data['data'] ) ) {
		return new \WP_Error( 'format', __( 'Could not read the product list.', 'egariums-bulk-publisher-for-printify' ) );
	}
	$rows = array();
	foreach ( $data['data'] as $item ) {
		if ( empty( $item['id'] ) || linked( $item ) ) {
			continue;
		}
		$rows[] = array( 'id' => (string) $item['id'], 'title' => (string) ( $item['title'] ?? $item['id'] ), 'locked' => ! empty( $item['is_locked'] ) );
	}
	return array( 'rows' => $rows, 'pages' => max( 1, (int) $data['last_page'] ) );
}

/**
 * The unique option-name index makes a single, persistent send reservation across
 * tabs and administrators. Use the same database API for all receipt operations.
 */
function receipt( $name ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current cross-request send reservation, not a cached value.
	return $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
}

function release_receipt( $name, $stamp ) {
	global $wpdb;
	// Delete only this attempt, even if a different tab has since acquired a new receipt.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete requires the database row and must bypass stale caches.
	return $wpdb->delete( $wpdb->options, array( 'option_name' => $name, 'option_value' => $stamp ) );
}

function process_product( $token, $shop, $id, $operation ) {
	global $wpdb;
	$path = "shops/$shop/products/$id";
	$item = request( $token, $path . '.json' );
	if ( is_wp_error( $item ) ) {
		return $item;
	}
	if ( ( $item['id'] ?? '' ) !== $id || (int) ( $item['shop_id'] ?? 0 ) !== $shop || ! array_key_exists( 'is_locked', $item ) ) {
		return new \WP_Error( 'product', __( 'Could not verify this product and its destination.', 'egariums-bulk-publisher-for-printify' ) );
	}
	if ( linked( $item ) ) {
		return array( 'state' => 'linked' );
	}
	if ( ! empty( $item['is_locked'] ) ) {
		return array( 'state' => 'pending' );
	}
	$name = 'egbp_sent_' . $shop . '_' . $id;
	$sent = receipt( $name );
	if ( 'release' === $operation ) {
		// A merchant explicitly verified a failed attempt at the source. Never send on release.
		if ( $sent && time() - (int) $sent >= 600 ) {
			release_receipt( $name, $sent );
		}
		$sent = receipt( $name );
	}
	if ( $sent ) {
		return array( 'state' => time() - (int) $sent >= 600 ? 'review' : 'pending' );
	}
	if ( 'publish' !== $operation ) {
		return array( 'state' => 'ready' );
	}
	$stamp   = (string) time();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exactly one sender must win an atomic insert-only reservation.
	$claimed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $name, $stamp ) );
	if ( false === $claimed ) {
		return new \WP_Error( 'receipt', __( 'Could not save the send receipt. Please retry.', 'egariums-bulk-publisher-for-printify' ) );
	}
	if ( 1 !== $claimed ) {
		return array( 'state' => 'pending' );
	}
	$fields = array_fill_keys( array( 'title', 'description', 'images', 'variants', 'tags', 'keyFeatures', 'shipping_template' ), true );
	$result = request( $token, $path . '/publish.json', $fields );
	if ( is_wp_error( $result ) ) {
		$code = (int) $result->get_error_data();
		if ( in_array( $code, array( 400, 401, 403, 404, 422, 429 ), true ) ) {
			release_receipt( $name, $stamp );
			return $result;
		}
		// A timeout, conflict, or server error can arrive after Printify accepted the work.
		return array( 'state' => 'pending' );
	}
	return array( 'state' => 'pending' );
}
