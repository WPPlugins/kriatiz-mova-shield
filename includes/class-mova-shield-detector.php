<?php
/**
 * Detects Russian vs Ukrainian text.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Heuristic language detector for Cyrillic text.
 *
 * Russian has letters Ukrainian does not use (ы, э, ъ, ё); Ukrainian has
 * і, ї, є, ґ. Common Russian-only words catch short strings without those letters.
 */
class Mova_Shield_Detector {

	/**
	 * Frequent Russian words that are not Ukrainian words.
	 *
	 * @var string[]
	 */
	private static $ru_words = array(
		'и', 'мы', 'что', 'это', 'как', 'или', 'всё', 'только', 'если', 'есть', 'нет', 'был', 'была',
		'корзина', 'корзину', 'корзине', 'заказ', 'заказа', 'заказы', 'оформить', 'купить', 'войти',
		'регистрация', 'поиск', 'главная', 'цена', 'цены', 'количество', 'итого', 'оплаты',
		'отправить', 'сообщение', 'имя', 'фамилия', 'город', 'адрес', 'страница', 'новости',
		'подробнее', 'читать', 'далее', 'вперед', 'вперёд', 'товары', 'категории', 'бесплатно',
		'скидка', 'акция', 'наличии', 'нашли', 'ничего', 'спасибо', 'пожалуйста',
		'нужно', 'можно', 'когда', 'где', 'какой', 'который', 'также', 'еще', 'ещё',
	);

	/**
	 * Language of a text: 'ru', 'uk', 'other' (no Cyrillic) or 'mixed/unknown' as 'cyr'.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function language( $text ) {
		$text = (string) $text;
		if ( '' === trim( $text ) || ! preg_match( '/\p{Cyrillic}/u', $text ) ) {
			return 'other';
		}
		$lower = self::lower( $text );

		$ru = preg_match_all( '/[ыэъё]/u', $lower );
		$uk = preg_match_all( '/[іїєґ]/u', $lower );

		preg_match_all( '/\p{Cyrillic}+/u', $lower, $m );
		$words = $m[0];
		$hits  = 0;
		if ( $words ) {
			$set = array_flip( self::$ru_words );
			foreach ( $words as $w ) {
				if ( isset( $set[ $w ] ) ) {
					++$hits;
				}
			}
		}
		$ru_score = $ru + $hits * 2;
		$uk_score = $uk;

		// Letters ы, э, ъ, ё never appear in Ukrainian words.
		if ( $ru >= 1 && 0 === $uk ) {
			return 'ru';
		}
		if ( $ru_score >= 2 && $ru_score > $uk_score * 1.5 ) {
			return 'ru';
		}
		if ( $uk_score >= 1 && $uk_score >= $ru_score ) {
			return 'uk';
		}
		return 'cyr';
	}

	/**
	 * Lowercase UTF-8 text, also without mbstring.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $text, 'UTF-8' );
		}
		$upper = preg_split( '//u', 'АБВГҐДЕЄЁЖЗИІЇЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY );
		$lower = preg_split( '//u', 'абвгґдеєёжзиіїйклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY );
		return strtolower( strtr( $text, array_combine( $upper, $lower ) ) );
	}

	/**
	 * Whether text looks Russian.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_russian( $text ) {
		return 'ru' === self::language( $text );
	}

	/**
	 * Split plain text into fragments and return the Russian ones.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Max fragments.
	 * @return string[]
	 */
	public static function russian_fragments( $text, $limit = 20 ) {
		$parts = preg_split( '/[\r\n]+|(?<=[.!?])\s+|\s{2,}|\t+/u', (string) $text );
		$found = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( preg_replace( '/\s+/u', ' ', $part ) );
			$len  = function_exists( 'mb_strlen' ) ? mb_strlen( $part, 'UTF-8' ) : strlen( $part );
			if ( $len < 3 || $len > 300 ) {
				continue;
			}
			if ( self::is_russian( $part ) && ! in_array( $part, $found, true ) ) {
				$found[] = $part;
				if ( count( $found ) >= $limit ) {
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * Visible text of an HTML document (scripts, styles and tags removed).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function visible_text( $html ) {
		$html = preg_replace( '#<(script|style|noscript|template|svg)\b[^>]*>.*?</\1>#is', ' ', (string) $html );
		$html = preg_replace( '#<!--.*?-->#s', ' ', $html );
		$html = preg_replace( '#<(br|p|div|li|h[1-6]|tr|td|th|a|button|label|option|span|dt|dd|section|article|header|footer|nav)\b[^>]*>#i', "\n", $html );
		$text = wp_strip_all_tags( $html, false );
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
