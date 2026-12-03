<?php
/**
 * Ukrainian-friendly WooCommerce checkout.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Phone validation (+380) and hiding fields Ukrainian buyers do not need.
 * Works with the classic checkout ([woocommerce_checkout] shortcode); phone validation also covers the block checkout.
 */
class Mova_Shield_Checkout {

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 50 );
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'address_fields' ), 50 );
		if ( Mova_Shield_Settings::get( 'phone_validate' ) ) {
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
			add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'normalize_posted' ) );
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_block' ), 10, 2 );
		}
	}

	/**
	 * Normalize a Ukrainian phone number to +380XXXXXXXXX.
	 *
	 * @param string $phone Raw phone.
	 * @return string|false Normalized phone or false if it is not a Ukrainian number.
	 */
	public static function normalize_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 12 === strlen( $digits ) && 0 === strpos( $digits, '380' ) ) {
			return '+' . $digits;
		}
		if ( 10 === strlen( $digits ) && '0' === $digits[0] ) {
			return '+38' . $digits;
		}
		if ( 9 === strlen( $digits ) ) {
			return '+380' . $digits;
		}
		if ( 11 === strlen( $digits ) && 0 === strpos( $digits, '80' ) ) {
			return '+3' . $digits;
		}
		return false;
	}

	/**
	 * Hide fields in the classic checkout.
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	public static function fields( $fields ) {
		$s   = Mova_Shield_Settings::all();
		$map = array(
			'hide_postcode'  => 'postcode',
			'hide_state'     => 'state',
			'hide_company'   => 'company',
			'hide_address_2' => 'address_2',
		);
		foreach ( $map as $setting => $field ) {
			if ( empty( $s[ $setting ] ) ) {
				continue;
			}
			foreach ( array( 'billing', 'shipping' ) as $group ) {
				unset( $fields[ $group ][ $group . '_' . $field ] );
			}
		}
		if ( ! empty( $s['phone_validate'] ) && isset( $fields['billing']['billing_phone'] ) ) {
			$fields['billing']['billing_phone']['placeholder'] = '+380 XX XXX XX XX';
			$fields['billing']['billing_phone']['required']    = true;
		}
		return $fields;
	}

	/**
	 * Make hidden address fields optional everywhere (account pages, block checkout).
	 *
	 * @param array $fields Address fields.
	 * @return array
	 */
	public static function address_fields( $fields ) {
		$s = Mova_Shield_Settings::all();
		foreach ( array(
			'hide_postcode' => 'postcode',
			'hide_state'    => 'state',
		) as $setting => $field ) {
			if ( ! empty( $s[ $setting ] ) && isset( $fields[ $field ] ) ) {
				$fields[ $field ]['required'] = false;
			}
		}
		return $fields;
	}

	/**
	 * Normalize the phone before the order is created.
	 *
	 * @param array $data Posted data.
	 * @return array
	 */
	public static function normalize_posted( $data ) {
		if ( ! empty( $data['billing_phone'] ) ) {
			$n = self::normalize_phone( $data['billing_phone'] );
			if ( $n ) {
				$data['billing_phone'] = $n;
			}
		}
		return $data;
	}

	/**
	 * Is the buyer in Ukraine (or country unknown).
	 *
	 * @param string $country Country code.
	 * @return bool
	 */
	private static function is_ua( $country ) {
		return '' === (string) $country || 'UA' === strtoupper( (string) $country );
	}

	/**
	 * Classic checkout validation.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function validate_classic( $data, $errors ) {
		$country = isset( $data['billing_country'] ) ? $data['billing_country'] : '';
		if ( ! empty( $data['billing_phone'] ) && self::is_ua( $country ) && false === self::normalize_phone( $data['billing_phone'] ) ) {
			$errors->add( 'validation', self::error_message() );
		}
	}

	/**
	 * Block checkout validation (Store API).
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws Exception When the phone is invalid (Store API turns it into an error notice).
	 */
	public static function validate_block( $order, $request ) {
		$phone = $order->get_billing_phone();
		if ( '' === $phone || ! self::is_ua( $order->get_billing_country() ) ) {
			return;
		}
		$n = self::normalize_phone( $phone );
		if ( false === $n ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'mova_shield_phone', self::error_message(), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			return;
		}
		$order->set_billing_phone( $n );
	}

	/**
	 * Error text.
	 *
	 * @return string
	 */
	private static function error_message() {
		return __( 'Please enter a Ukrainian phone number, for example +380 67 123 45 67.', 'kriatiz-mova-shield' );
	}
}
