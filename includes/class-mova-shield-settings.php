<?php
/**
 * Plugin settings storage.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin options.
 */
class Mova_Shield_Settings {

	const OPTION = 'mova_shield_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Seller details.
			'seller_type'       => 'fop',
			'seller_name'       => '',
			'seller_code'       => '',
			'seller_address'    => '',
			'seller_phone'      => '',
			'seller_email'      => '',
			'seller_extra'      => '',
			'seller_footer'     => 0,
			'seller_schema'     => 1,
			// Checkout.
			'phone_validate'    => 0,
			'hide_postcode'     => 0,
			'hide_state'        => 0,
			'hide_company'      => 0,
			'hide_address_2'    => 0,
			// Monitoring.
			'weekly_scan'       => 1,
			'email_alerts'      => 1,
			// Badge.
			'badge_link'        => 1,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Save a subset of settings, sanitized by type of the default value.
	 *
	 * @param array $values Raw values (unslashed).
	 * @param array $keys   Keys that belong to the submitted form (checkboxes missing = 0).
	 */
	public static function save( array $values, array $keys ) {
		$defaults = self::defaults();
		$current  = self::all();
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $defaults ) ) {
				continue;
			}
			if ( is_int( $defaults[ $key ] ) ) {
				$current[ $key ] = empty( $values[ $key ] ) ? 0 : 1;
			} elseif ( 'seller_email' === $key ) {
				$current[ $key ] = sanitize_email( isset( $values[ $key ] ) ? $values[ $key ] : '' );
			} elseif ( 'seller_type' === $key ) {
				$type            = isset( $values[ $key ] ) ? sanitize_key( $values[ $key ] ) : 'fop';
				$current[ $key ] = in_array( $type, array( 'fop', 'tov', 'other' ), true ) ? $type : 'fop';
			} elseif ( in_array( $key, array( 'seller_address', 'seller_extra' ), true ) ) {
				$current[ $key ] = sanitize_textarea_field( isset( $values[ $key ] ) ? $values[ $key ] : '' );
			} else {
				$current[ $key ] = sanitize_text_field( isset( $values[ $key ] ) ? $values[ $key ] : '' );
			}
		}
		update_option( self::OPTION, $current );
	}
}
