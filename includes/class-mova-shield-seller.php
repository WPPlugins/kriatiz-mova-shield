<?php
/**
 * Seller details and badge on the front end.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcodes, blocks, footer output and Organization schema.
 */
class Mova_Shield_Seller {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_shortcode( 'mova_shield_seller', array( __CLASS__, 'render_seller' ) );
		add_shortcode( 'mova_shield_badge', array( __CLASS__, 'render_badge' ) );
		add_action( 'init', array( __CLASS__, 'register_blocks' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		if ( Mova_Shield_Settings::get( 'seller_footer' ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
		}
		if ( Mova_Shield_Settings::get( 'seller_schema' ) ) {
			add_action( 'wp_head', array( __CLASS__, 'schema' ), 30 );
		}
	}

	/**
	 * Front-end CSS (small, only when needed).
	 */
	public static function styles() {
		if ( Mova_Shield_Settings::get( 'seller_footer' ) ) {
			wp_enqueue_style( 'mova-shield' );
		}
	}

	/**
	 * Blocks: seller details and badge (server-rendered).
	 */
	public static function register_blocks() {
		wp_register_style( 'mova-shield', MOVA_SHIELD_URL . 'assets/front.css', array(), MOVA_SHIELD_VERSION );
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'mova-shield-blocks',
			MOVA_SHIELD_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n' ),
			MOVA_SHIELD_VERSION,
			true
		);
		wp_set_script_translations( 'mova-shield-blocks', 'kriatiz-mova-shield' );
		register_block_type(
			'mova-shield/seller',
			array(
				'api_version'     => 2,
				'editor_script'   => 'mova-shield-blocks',
				'style'           => 'mova-shield',
				'render_callback' => array( __CLASS__, 'render_seller' ),
			)
		);
		register_block_type(
			'mova-shield/badge',
			array(
				'api_version'     => 2,
				'editor_script'   => 'mova-shield-blocks',
				'style'           => 'mova-shield',
				'render_callback' => array( __CLASS__, 'render_badge' ),
			)
		);
	}

	/**
	 * Seller details HTML.
	 *
	 * @return string
	 */
	public static function render_seller() {
		$s = Mova_Shield_Settings::all();
		if ( '' === $s['seller_name'] ) {
			return current_user_can( 'manage_options' )
				? '<p class="mova-shield-seller">' . esc_html__( 'Mova Shield: fill in the seller details in the plugin settings.', 'kriatiz-mova-shield' ) . '</p>'
				: '';
		}
		wp_enqueue_style( 'mova-shield' );
		$code_label = 'tov' === $s['seller_type'] ? __( 'ЄДРПОУ code', 'kriatiz-mova-shield' ) : __( 'РНОКПП / ЄДРПОУ', 'kriatiz-mova-shield' );
		$rows       = array(
			__( 'Seller', 'kriatiz-mova-shield' )         => $s['seller_name'],
			$code_label                           => $s['seller_code'],
			__( 'Address', 'kriatiz-mova-shield' )        => $s['seller_address'],
			__( 'Phone', 'kriatiz-mova-shield' )          => $s['seller_phone'],
			__( 'Email', 'kriatiz-mova-shield' )          => $s['seller_email'],
		);
		$html = '<dl class="mova-shield-seller">';
		foreach ( $rows as $label => $value ) {
			if ( '' === $value ) {
				continue;
			}
			if ( __( 'Phone', 'kriatiz-mova-shield' ) === $label ) {
				$value_html = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $value ) ) . '">' . esc_html( $value ) . '</a>';
			} elseif ( __( 'Email', 'kriatiz-mova-shield' ) === $label ) {
				$value_html = '<a href="mailto:' . esc_attr( antispambot( $value ) ) . '">' . esc_html( antispambot( $value ) ) . '</a>';
			} else {
				$value_html = nl2br( esc_html( $value ) );
			}
			$html .= '<dt>' . esc_html( $label ) . '</dt><dd>' . $value_html . '</dd>';
		}
		if ( '' !== $s['seller_extra'] ) {
			$html .= '<dd class="mova-shield-seller__extra">' . nl2br( esc_html( $s['seller_extra'] ) ) . '</dd>';
		}
		return $html . '</dl>';
	}

	/**
	 * Footer output.
	 */
	public static function footer() {
		$html = self::render_seller();
		if ( '' !== $html && '' !== Mova_Shield_Settings::get( 'seller_name' ) ) {
			echo '<div class="mova-shield-footer">' . wp_kses_post( $html ) . '</div>';
		}
	}

	/**
	 * Organization JSON-LD.
	 */
	public static function schema() {
		$s = Mova_Shield_Settings::all();
		if ( '' === $s['seller_name'] || ! ( is_front_page() || is_page() ) ) {
			return;
		}
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Organization',
			'name'     => $s['seller_name'],
			'url'      => home_url( '/' ),
		);
		if ( '' !== $s['seller_code'] ) {
			$data['taxID'] = $s['seller_code'];
		}
		if ( '' !== $s['seller_phone'] ) {
			$data['telephone'] = $s['seller_phone'];
		}
		if ( '' !== $s['seller_email'] ) {
			$data['email'] = $s['seller_email'];
		}
		if ( '' !== $s['seller_address'] ) {
			$data['address'] = array(
				'@type'          => 'PostalAddress',
				'streetAddress'  => preg_replace( '/\s+/', ' ', $s['seller_address'] ),
				'addressCountry' => 'UA',
			);
		}
		wp_print_inline_script_tag(
			wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
			array( 'type' => 'application/ld+json' )
		);
	}

	/**
	 * Badge "Сайт українською" with the last audit score.
	 *
	 * @return string
	 */
	public static function render_badge() {
		wp_enqueue_style( 'mova-shield' );
		$scan  = Mova_Shield_Scanner::last();
		$score = $scan ? (int) $scan['score'] : null;
		if ( null !== $score && $score < 70 ) {
			return current_user_can( 'manage_options' )
				? '<p class="mova-shield-badge-note">' . esc_html__( 'Mova Shield: the badge is shown to visitors when the audit score is 70 or higher.', 'kriatiz-mova-shield' ) . '</p>'
				: '';
		}
		$label = __( 'Site in Ukrainian', 'kriatiz-mova-shield' );
		$sub   = __( 'checked by Mova Shield', 'kriatiz-mova-shield' );
		$inner = '<span class="mova-shield-badge__flag" aria-hidden="true"></span><span class="mova-shield-badge__text"><strong>' . esc_html( $label ) . '</strong><small>' . esc_html( $sub ) . '</small></span>';
		if ( Mova_Shield_Settings::get( 'badge_link' ) ) {
			return '<a class="mova-shield-badge" href="' . esc_url( MOVA_SHIELD_INFO_URL ) . '" target="_blank" rel="noopener">' . $inner . '</a>';
		}
		return '<span class="mova-shield-badge">' . $inner . '</span>';
	}
}
