<?php
/**
 * String replacement.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Replaces translatable strings (gettext) and, optionally, any text in the page output.
 */
class Mova_Shield_Strings {

	const OPTION = 'mova_shield_strings';

	/**
	 * Gettext map: text => replacement.
	 *
	 * @var array
	 */
	private static $map = array();

	/**
	 * Output map for page HTML.
	 *
	 * @var array
	 */
	private static $html_map = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		foreach ( self::rules() as $rule ) {
			if ( '' === $rule['from'] ) {
				continue;
			}
			$key               = ( '' === $rule['domain'] ? '*' : $rule['domain'] ) . "\x04" . $rule['from'];
			self::$map[ $key ] = $rule['to'];
			if ( ! empty( $rule['html'] ) ) {
				self::$html_map[ $rule['from'] ] = $rule['to'];
			}
		}
		if ( self::$map ) {
			add_filter( 'gettext', array( __CLASS__, 'gettext' ), 20, 3 );
			add_filter( 'ngettext', array( __CLASS__, 'ngettext' ), 20, 5 );
			add_filter( 'gettext_with_context', array( __CLASS__, 'gettext_context' ), 20, 4 );
		}
		if ( self::$html_map ) {
			// WordPress 6.9+ manages the buffer; older versions use gettext replacement only.
			add_filter( 'wp_template_enhancement_output_buffer', array( __CLASS__, 'replace_output' ) );
		}
	}

	/**
	 * Saved rules.
	 *
	 * @return array[] Each: from, to, domain, html.
	 */
	public static function rules() {
		$rules = get_option( self::OPTION, array() );
		if ( ! is_array( $rules ) ) {
			return array();
		}
		$out = array();
		foreach ( $rules as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$out[] = array(
				'from'   => isset( $r['from'] ) ? (string) $r['from'] : '',
				'to'     => isset( $r['to'] ) ? (string) $r['to'] : '',
				'domain' => isset( $r['domain'] ) ? (string) $r['domain'] : '',
				'html'   => ! empty( $r['html'] ) ? 1 : 0,
			);
		}
		return $out;
	}

	/**
	 * Save rules from the admin form.
	 *
	 * @param array $from   Originals.
	 * @param array $to     Replacements.
	 * @param array $domain Text domains.
	 * @param array $html   Indexes with output replacement enabled.
	 */
	public static function save( array $from, array $to, array $domain, array $html ) {
		$rules = array();
		foreach ( $from as $i => $f ) {
			$f = sanitize_text_field( $f );
			if ( '' === $f ) {
				continue;
			}
			$rules[] = array(
				'from'   => $f,
				'to'     => sanitize_text_field( isset( $to[ $i ] ) ? $to[ $i ] : '' ),
				'domain' => sanitize_key( isset( $domain[ $i ] ) ? $domain[ $i ] : '' ),
				'html'   => in_array( (string) $i, array_map( 'strval', $html ), true ) ? 1 : 0,
			);
		}
		update_option( self::OPTION, $rules );
	}

	/**
	 * Add one rule unless it exists.
	 *
	 * @param string $from Original text.
	 * @param string $to   Replacement.
	 * @param bool   $html Also replace in page output.
	 */
	public static function add( $from, $to = '', $html = true ) {
		$rules = self::rules();
		foreach ( $rules as $r ) {
			if ( $r['from'] === $from ) {
				return;
			}
		}
		$rules[] = array(
			'from'   => sanitize_text_field( $from ),
			'to'     => sanitize_text_field( $to ),
			'domain' => '',
			'html'   => $html ? 1 : 0,
		);
		update_option( self::OPTION, $rules );
	}

	/**
	 * Find a replacement.
	 *
	 * @param string $translation Current translation.
	 * @param string $text        Original text.
	 * @param string $domain      Text domain.
	 * @return string|null
	 */
	private static function lookup( $translation, $text, $domain ) {
		foreach ( array( $domain, '*' ) as $d ) {
			foreach ( array( $translation, $text ) as $t ) {
				$key = $d . "\x04" . $t;
				if ( isset( self::$map[ $key ] ) && '' !== self::$map[ $key ] ) {
					return self::$map[ $key ];
				}
			}
		}
		return null;
	}

	/**
	 * Filter: gettext.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Text.
	 * @param string $domain      Domain.
	 * @return string
	 */
	public static function gettext( $translation, $text, $domain ) {
		$r = self::lookup( $translation, $text, $domain );
		return null === $r ? $translation : $r;
	}

	/**
	 * Filter: gettext_with_context.
	 *
	 * @param string $translation Translation.
	 * @param string $text        Text.
	 * @param string $context     Context.
	 * @param string $domain      Domain.
	 * @return string
	 */
	public static function gettext_context( $translation, $text, $context, $domain ) {
		$r = self::lookup( $translation, $text, $domain );
		return null === $r ? $translation : $r;
	}

	/**
	 * Filter: ngettext.
	 *
	 * @param string $translation Translation.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Number.
	 * @param string $domain      Domain.
	 * @return string
	 */
	public static function ngettext( $translation, $single, $plural, $number, $domain ) {
		$r = self::lookup( $translation, 1 === (int) $number ? $single : $plural, $domain );
		return null === $r ? $translation : $r;
	}

	/**
	 * Replace texts in the HTML outside of <script> and <style>.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function replace_output( $html ) {
		if ( '' === $html || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		$search  = array();
		$replace = array();
		foreach ( self::$html_map as $from => $to ) {
			if ( '' === $to ) {
				continue;
			}
			$search[]  = $from;
			$replace[] = $to;
			$enc       = esc_html( $from );
			if ( $enc !== $from ) {
				$search[]  = $enc;
				$replace[] = esc_html( $to );
			}
		}
		if ( ! $search ) {
			return $html;
		}
		$parts = preg_split( '#(<script\b.*?</script>|<style\b.*?</style>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $parts ) ) {
			return $html;
		}
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$parts[ $i ] = str_replace( $search, $replace, $part );
			}
		}
		return implode( '', $parts );
	}
}
