<?php
/**
 * Site audit.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs all checks and stores the result.
 */
class Mova_Shield_Scanner {

	const OPTION      = 'mova_shield_scan';
	const MAX_ITEMS   = 30;
	const MAX_POSTS   = 400;
	const PENALTY     = array(
		'critical' => 25,
		'warning'  => 8,
		'info'     => 0,
	);

	/**
	 * Findings collected during a run.
	 *
	 * @var array
	 */
	private $findings = array();

	/**
	 * Checks that passed.
	 *
	 * @var array
	 */
	private $passed = array();

	/**
	 * Scan start time.
	 *
	 * @var float
	 */
	private $started = 0.0;

	/**
	 * Seconds the visitor-side checks may use in total.
	 */
	const FETCH_BUDGET = 40;

	/**
	 * Run the audit and save the result.
	 *
	 * @return array Result.
	 */
	public static function run() {
		$scanner = new self();
		$result  = $scanner->scan();
		$prev    = get_option( self::OPTION );
		if ( is_array( $prev ) ) {
			$result['previous_score'] = $prev['score'];
		}
		update_option( self::OPTION, $result, false );
		return $result;
	}

	/**
	 * Last saved result or null.
	 *
	 * @return array|null
	 */
	public static function last() {
		$r = get_option( self::OPTION );
		return is_array( $r ) ? $r : null;
	}

	/**
	 * Perform all checks.
	 *
	 * @return array
	 */
	public function scan() {
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 180 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		$this->started = microtime( true );
		$this->check_default_language();
		$this->check_translations();
		$this->check_front_pages();
		$this->check_site_texts();
		$this->check_content();
		if ( self::has_wc() ) {
			$this->check_wc_emails();
		}
		$this->check_required_pages();
		$this->check_seller();

		$score = 100;
		foreach ( $this->findings as $f ) {
			$score -= self::PENALTY[ $f['severity'] ];
		}
		$score = max( 0, $score );

		$order = array(
			'critical' => 0,
			'warning'  => 1,
			'info'     => 2,
		);
		usort(
			$this->findings,
			static function ( $a, $b ) use ( $order ) {
				return $order[ $a['severity'] ] - $order[ $b['severity'] ];
			}
		);

		return array(
			'time'     => time(),
			'score'    => $score,
			'findings' => $this->findings,
			'passed'   => $this->passed,
			'ml'       => self::multilingual_plugin(),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Add a finding.
	 *
	 * @param string $id       Machine id.
	 * @param string $severity critical|warning|info.
	 * @param string $title    Title.
	 * @param string $details  Why it matters.
	 * @param string $fix      How to fix.
	 * @param array  $items    List of [ 'text' => .., 'url' => .., 'replace' => bool ].
	 * @param string $action   Optional one-click action id.
	 */
	private function add( $id, $severity, $title, $details, $fix, $items = array(), $action = '' ) {
		$this->findings[] = array(
			'id'       => $id,
			'severity' => $severity,
			'title'    => $title,
			'details'  => $details,
			'fix'      => $fix,
			'items'    => array_slice( $items, 0, self::MAX_ITEMS ),
			'total'    => count( $items ),
			'action'   => $action,
		);
	}

	/**
	 * Mark a check as passed.
	 *
	 * @param string $title Title.
	 */
	private function pass( $title ) {
		$this->passed[] = $title;
	}

	/**
	 * WooCommerce active.
	 *
	 * @return bool
	 */
	public static function has_wc() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Active multilingual plugin: polylang|wpml|translatepress|''.
	 *
	 * @return string
	 */
	public static function multilingual_plugin() {
		// Polylang counts only after at least one language is added.
		if ( function_exists( 'pll_default_language' ) && pll_default_language() ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'translatepress';
		}
		return '';
	}

	/**
	 * Default language code (two letters) and the list of site languages.
	 *
	 * @return array [ default, languages[] ]
	 */
	public static function site_languages() {
		$ml = self::multilingual_plugin();
		if ( 'polylang' === $ml ) {
			$default = (string) pll_default_language( 'slug' );
			$langs   = function_exists( 'pll_languages_list' ) ? (array) pll_languages_list( array( 'fields' => 'slug' ) ) : array( $default );
			return array( self::short( $default ), array_map( array( __CLASS__, 'short' ), $langs ) );
		}
		if ( 'wpml' === $ml ) {
			$default = (string) apply_filters( 'wpml_default_language', null );
			$active  = (array) apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			return array( self::short( $default ), array_map( array( __CLASS__, 'short' ), array_keys( $active ) ) );
		}
		if ( 'translatepress' === $ml ) {
			$trp     = get_option( 'trp_settings', array() );
			$default = isset( $trp['default-language'] ) ? (string) $trp['default-language'] : get_locale();
			$langs   = isset( $trp['publish-languages'] ) ? (array) $trp['publish-languages'] : array( $default );
			return array( self::short( $default ), array_map( array( __CLASS__, 'short' ), $langs ) );
		}
		$locale = get_locale();
		return array( self::short( $locale ), array( self::short( $locale ) ) );
	}

	/**
	 * uk_UA → uk, ua → uk.
	 *
	 * @param string $code Locale or slug.
	 * @return string
	 */
	public static function short( $code ) {
		$code = strtolower( substr( (string) $code, 0, 2 ) );
		return 'ua' === $code ? 'uk' : $code;
	}

	/**
	 * Fetch a front-end URL as an anonymous visitor.
	 *
	 * @param string $url             URL.
	 * @param string $accept_language Accept-Language header.
	 * @return array|null [ code, html, final_url ]
	 */
	public static function fetch( $url, $accept_language = '' ) {
		$headers = array( 'Cache-Control' => 'no-cache' );
		if ( $accept_language ) {
			$headers['Accept-Language'] = $accept_language;
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 5,
				'headers'     => $headers,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ),
				'user-agent'  => 'Mozilla/5.0 (compatible; MovaShield/' . MOVA_SHIELD_VERSION . '; +' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'html' => (string) wp_remote_retrieve_body( $response ),
		);
	}

	/**
	 * <html lang> value.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function html_lang( $html ) {
		if ( preg_match( '/<html\b[^>]*\blang=["\']?([a-zA-Z_-]+)/i', $html, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Hreflang values found in the page.
	 *
	 * @param string $html HTML.
	 * @return string[]
	 */
	public static function hreflangs( $html ) {
		preg_match_all( '/<link\b[^>]*hreflang=["\']([^"\']+)["\'][^>]*>/i', $html, $m );
		return array_map( 'strtolower', $m[1] );
	}

	/**
	 * Turn fragments into items with a "replace" button.
	 *
	 * @param string[] $fragments Fragments.
	 * @param string   $url       Page URL.
	 * @return array
	 */
	private static function fragment_items( $fragments, $url = '' ) {
		$items = array();
		foreach ( $fragments as $f ) {
			$items[] = array(
				'text'    => $f,
				'url'     => $url,
				'replace' => true,
			);
		}
		return $items;
	}

	/* ------------------------------------------------------------------ */
	/* Checks                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * Default language of the site.
	 */
	private function check_default_language() {
		list( $default, $langs ) = self::site_languages();
		$ml                      = self::multilingual_plugin();

		if ( 'uk' !== $default ) {
			$where = $ml
				/* translators: %s: multilingual plugin name. */
				? sprintf( __( 'Set Ukrainian as the default language in %s settings.', 'kriatiz-mova-shield' ), ucfirst( $ml ) )
				: __( 'Go to Settings → General and choose "Українська" as the Site Language.', 'kriatiz-mova-shield' );
			$this->add(
				'default_language',
				'critical',
				/* translators: %s: language code. */
				sprintf( __( 'The site opens in "%s", not in Ukrainian', 'kriatiz-mova-shield' ), $default ),
				__( 'Article 27 of the Law of Ukraine "On ensuring the functioning of the Ukrainian language as the state language" requires websites and online stores serving Ukrainian customers to load the Ukrainian version by default.', 'kriatiz-mova-shield' ),
				$where,
				array(),
				$ml ? '' : 'set_locale_uk'
			);
		} else {
			$this->pass( __( 'Ukrainian is the default language', 'kriatiz-mova-shield' ) );
		}

		if ( count( $langs ) > 1 && ! in_array( 'uk', $langs, true ) ) {
			$this->add(
				'no_uk_language',
				'critical',
				__( 'There is no Ukrainian version of the site', 'kriatiz-mova-shield' ),
				__( 'The site has several languages, but Ukrainian is not one of them.', 'kriatiz-mova-shield' ),
				__( 'Add Ukrainian in your multilingual plugin and make it the default language.', 'kriatiz-mova-shield' )
			);
		}
	}

	/**
	 * Ukrainian translation files for core, WooCommerce and the theme.
	 */
	private function check_translations() {
		list( $default ) = self::site_languages();
		if ( 'uk' !== $default && 'uk' !== self::short( get_locale() ) ) {
			return;
		}
		$missing = array();
		if ( ! file_exists( WP_LANG_DIR . '/uk.mo' ) && ! file_exists( WP_LANG_DIR . '/uk.l10n.php' ) ) {
			$missing[] = array( 'text' => 'WordPress' );
		}
		if ( self::has_wc() && ! self::plugin_translated( 'woocommerce' ) ) {
			$missing[] = array( 'text' => 'WooCommerce' );
		}
		$theme  = wp_get_theme();
		$domain = $theme->get( 'TextDomain' );
		if ( $domain ) {
			$theme_dir = $theme->get_stylesheet_directory() . '/' . trim( (string) $theme->get( 'DomainPath' ), '/' );
			$found     = file_exists( WP_LANG_DIR . '/themes/' . $domain . '-uk.mo' )
				|| file_exists( WP_LANG_DIR . '/themes/' . $domain . '-uk.l10n.php' )
				|| file_exists( $theme_dir . '/uk.mo' )
				|| file_exists( $theme_dir . '/uk_UA.mo' )
				|| file_exists( $theme_dir . '/' . $domain . '-uk.mo' );
			if ( ! $found ) {
				/* translators: %s: theme name. */
				$missing[] = array( 'text' => sprintf( __( 'Theme: %s', 'kriatiz-mova-shield' ), $theme->get( 'Name' ) ) );
			}
		}
		if ( $missing ) {
			$this->add(
				'translations_missing',
				'warning',
				__( 'Ukrainian translations are not installed', 'kriatiz-mova-shield' ),
				__( 'Without translation files, buttons, the cart, checkout and emails stay in English or another language even when the site language is Ukrainian.', 'kriatiz-mova-shield' ),
				__( 'Open Dashboard → Updates and click "Update Translations". For a theme without a translation, ask its author or replace the strings on the "String replacement" tab.', 'kriatiz-mova-shield' ),
				$missing,
				'install_translations'
			);
		} else {
			$this->pass( __( 'Ukrainian translations are installed', 'kriatiz-mova-shield' ) );
		}
	}

	/**
	 * Is there a Ukrainian translation for a plugin text domain.
	 *
	 * @param string $domain Text domain.
	 * @return bool
	 */
	private static function plugin_translated( $domain ) {
		foreach ( array( 'uk', 'uk_UA' ) as $loc ) {
			if ( file_exists( WP_LANG_DIR . '/plugins/' . $domain . '-' . $loc . '.mo' ) || file_exists( WP_LANG_DIR . '/plugins/' . $domain . '-' . $loc . '.l10n.php' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Fetch the home page (and store pages) the way visitors see them.
	 */
	private function check_front_pages() {
		$home = home_url( '/' );
		$page = self::fetch( $home );
		if ( ! $page || $page['code'] >= 400 ) {
			$this->add(
				'loopback_failed',
				'info',
				__( 'Could not open the home page from the server', 'kriatiz-mova-shield' ),
				__( 'The server could not load its own home page, so the visitor-side checks were skipped. This often happens on local sites or behind basic authentication.', 'kriatiz-mova-shield' ),
				__( 'Check Tools → Site Health → "Loopback request". Other checks still ran.', 'kriatiz-mova-shield' )
			);
			return;
		}

		$lang = self::short( self::html_lang( $page['html'] ) );
		if ( $lang && 'uk' !== $lang ) {
			$this->add(
				'html_lang',
				'critical',
				/* translators: %s: language code. */
				sprintf( __( 'The home page is marked as "%s" in the lang attribute', 'kriatiz-mova-shield' ), self::html_lang( $page['html'] ) ),
				__( 'Visitors and search engines see that the default version of the site is not Ukrainian.', 'kriatiz-mova-shield' ),
				__( 'Make Ukrainian the default language. If it already is, check the theme: the <html> tag must use language_attributes().', 'kriatiz-mova-shield' )
			);
		} elseif ( 'uk' === $lang ) {
			$this->pass( __( 'The home page is marked as Ukrainian (lang="uk")', 'kriatiz-mova-shield' ) );
		}

		// A visitor whose browser asks for Russian must still get Ukrainian first.
		$ru_visit = ( 'uk' === $lang ) ? self::fetch( $home, 'ru-RU,ru;q=0.9' ) : null;
		if ( $ru_visit && $ru_visit['code'] < 400 ) {
			$ru_lang = self::short( self::html_lang( $ru_visit['html'] ) );
			if ( 'ru' === $ru_lang ) {
				$this->add(
					'browser_redirect',
					'critical',
					__( 'Visitors with a Russian browser are redirected to the Russian version', 'kriatiz-mova-shield' ),
					__( 'The Ukrainian version must open first for every visitor in Ukraine. Switching to another language should be the visitor\'s choice, not automatic.', 'kriatiz-mova-shield' ),
					__( 'Disable "Detect browser language" (Polylang: Languages → Settings → URL modifications; WPML: Languages → Browser language redirect; TranslatePress: Automatic User Language Detection).', 'kriatiz-mova-shield' )
				);
			} else {
				$this->pass( __( 'A Russian browser still gets the Ukrainian version', 'kriatiz-mova-shield' ) );
			}
		}

		// Hreflang for multilingual sites.
		list( , $langs ) = self::site_languages();
		if ( count( $langs ) > 1 ) {
			$tags   = self::hreflangs( $page['html'] );
			$has_uk = false;
			foreach ( $tags as $t ) {
				if ( 0 === strpos( $t, 'uk' ) ) {
					$has_uk = true;
				}
			}
			if ( ! $tags ) {
				$this->add(
					'hreflang_missing',
					'warning',
					__( 'No hreflang tags on a multilingual site', 'kriatiz-mova-shield' ),
					__( 'Without hreflang, Google may show the Russian or English page to Ukrainian users.', 'kriatiz-mova-shield' ),
					__( 'Enable hreflang output in your multilingual or SEO plugin.', 'kriatiz-mova-shield' )
				);
			} else {
				if ( ! $has_uk ) {
					$this->add(
						'hreflang_uk',
						'warning',
						__( 'Hreflang has no Ukrainian version', 'kriatiz-mova-shield' ),
						__( 'Search engines do not know which page is Ukrainian.', 'kriatiz-mova-shield' ),
						__( 'Use the code "uk" (not "ua") for the Ukrainian language.', 'kriatiz-mova-shield' ),
						array_map(
							static function ( $t ) {
								return array( 'text' => 'hreflang="' . $t . '"' );
							},
							$tags
						)
					);
				}
				if ( ! in_array( 'x-default', $tags, true ) ) {
					$this->add(
						'hreflang_x_default',
						'warning',
						__( 'Hreflang x-default is missing', 'kriatiz-mova-shield' ),
						__( 'x-default tells search engines which version to show when no language matches. For Ukraine it should point to the Ukrainian page.', 'kriatiz-mova-shield' ),
						__( 'Polylang and WPML add x-default automatically when the default language is set; check your SEO plugin does not remove it.', 'kriatiz-mova-shield' )
					);
				}
				if ( $has_uk && in_array( 'x-default', $tags, true ) ) {
					$this->pass( __( 'Hreflang with Ukrainian and x-default', 'kriatiz-mova-shield' ) );
				}
			}
		}

		// Russian text on the pages visitors see.
		$pages = array( __( 'Home page', 'kriatiz-mova-shield' ) => $home );
		if ( self::has_wc() ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $wc_page ) {
				$id = wc_get_page_id( $wc_page );
				if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
					$pages[ get_the_title( $id ) ] = get_permalink( $id );
				}
			}
		}
		// Texts reported by check_site_texts() with better edit links.
		$known = array_filter( array( (string) get_option( 'blogname' ), (string) get_option( 'blogdescription' ) ) );
		foreach ( wp_get_nav_menus() as $menu ) {
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $menu_item ) {
				$known[] = (string) $menu_item->title;
			}
		}
		$items = array();
		$seen  = array();
		foreach ( $pages as $name => $url ) {
			if ( $url !== $home && microtime( true ) - $this->started > self::FETCH_BUDGET ) {
				break;
			}
			if ( $url === $home ) {
				$html = $page['html'];
			} else {
				$res  = self::fetch( $url );
				$html = ( $res && $res['code'] < 400 ) ? $res['html'] : '';
			}
			if ( ! $html ) {
				continue;
			}
			foreach ( Mova_Shield_Detector::russian_fragments( Mova_Shield_Detector::visible_text( $html ), 25 ) as $frag ) {
				if ( isset( $seen[ $frag ] ) ) {
					continue;
				}
				$seen[ $frag ] = true;
				$is_known      = false;
				foreach ( $known as $k ) {
					if ( '' !== $k && false !== strpos( $frag, $k ) ) {
						$is_known = true;
						break;
					}
				}
				if ( $is_known ) {
					continue;
				}
				$items[] = array(
					'text'    => $frag,
					'url'     => $url,
					'where'   => $name,
					'replace' => true,
				);
			}
		}
		if ( $items ) {
			$this->add(
				'front_russian',
				'warning',
				__( 'Russian text on pages visitors see', 'kriatiz-mova-shield' ),
				__( 'These phrases are shown in the Ukrainian version of the site. Usually they come from the theme, a plugin, a widget or the page content.', 'kriatiz-mova-shield' ),
				__( 'Click "Replace" to translate a phrase that comes from the theme or a plugin. Text you wrote yourself is edited in the page or widget.', 'kriatiz-mova-shield' ),
				$items
			);
		} else {
			$this->pass( __( 'No Russian text on the main pages', 'kriatiz-mova-shield' ) );
		}
	}

	/**
	 * Site title, tagline, menus, widgets.
	 */
	private function check_site_texts() {
		$items = array();
		foreach ( array(
			'blogname'        => __( 'Site title', 'kriatiz-mova-shield' ),
			'blogdescription' => __( 'Tagline', 'kriatiz-mova-shield' ),
		) as $opt => $label ) {
			$val = get_option( $opt );
			if ( Mova_Shield_Detector::is_russian( $val ) ) {
				$items[] = array(
					'text'  => $label . ': ' . $val,
					'url'   => admin_url( 'options-general.php' ),
					'where' => $label,
				);
			}
		}

		$ml = self::multilingual_plugin();
		foreach ( wp_get_nav_menus() as $menu ) {
			if ( 'polylang' === $ml && self::polylang_menu_is_foreign( $menu->term_id ) ) {
				continue;
			}
			foreach ( (array) wp_get_nav_menu_items( $menu->term_id ) as $item ) {
				if ( Mova_Shield_Detector::is_russian( $item->title ) ) {
					$items[] = array(
						/* translators: 1: menu name, 2: menu item. */
						'text' => sprintf( __( 'Menu "%1$s": %2$s', 'kriatiz-mova-shield' ), $menu->name, $item->title ),
						'url'  => admin_url( 'nav-menus.php?menu=' . $menu->term_id ),
					);
				}
			}
		}

		foreach ( array( 'widget_text', 'widget_block', 'widget_custom_html' ) as $opt ) {
			foreach ( (array) get_option( $opt, array() ) as $widget ) {
				if ( ! is_array( $widget ) ) {
					continue;
				}
				$text = '';
				foreach ( array( 'title', 'text', 'content' ) as $k ) {
					if ( isset( $widget[ $k ] ) ) {
						$text .= ' ' . wp_strip_all_tags( (string) $widget[ $k ] );
					}
				}
				foreach ( Mova_Shield_Detector::russian_fragments( $text, 3 ) as $frag ) {
					$items[] = array(
						/* translators: %s: text fragment. */
						'text' => sprintf( __( 'Widget: %s', 'kriatiz-mova-shield' ), $frag ),
						'url'  => admin_url( 'widgets.php' ),
					);
				}
			}
		}

		if ( $items ) {
			$this->add(
				'site_texts',
				'warning',
				__( 'Russian text in the site title, menus or widgets', 'kriatiz-mova-shield' ),
				__( 'These elements appear on every page of the site.', 'kriatiz-mova-shield' ),
				__( 'Translate them into Ukrainian. On a multilingual site, create a separate menu for each language.', 'kriatiz-mova-shield' ),
				$items
			);
		} else {
			$this->pass( __( 'Site title, menus and widgets are in Ukrainian', 'kriatiz-mova-shield' ) );
		}
	}

	/**
	 * Is a Polylang menu assigned only to a non-Ukrainian language.
	 *
	 * @param int $menu_id Menu term id.
	 * @return bool
	 */
	private static function polylang_menu_is_foreign( $menu_id ) {
		$opts = get_option( 'polylang', array() );
		if ( empty( $opts['nav_menus'] ) || ! is_array( $opts['nav_menus'] ) ) {
			return false;
		}
		foreach ( $opts['nav_menus'] as $locations ) {
			foreach ( (array) $locations as $by_lang ) {
				foreach ( (array) $by_lang as $lang => $id ) {
					if ( (int) $id === (int) $menu_id ) {
						return 'uk' !== self::short( $lang );
					}
				}
			}
		}
		return false;
	}

	/**
	 * Language of a post via the multilingual plugin ('' when unknown).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function post_language( $post_id ) {
		$ml = self::multilingual_plugin();
		if ( 'polylang' === $ml && function_exists( 'pll_get_post_language' ) ) {
			return self::short( (string) pll_get_post_language( $post_id, 'slug' ) );
		}
		if ( 'wpml' === $ml ) {
			$d = apply_filters( 'wpml_post_language_details', null, $post_id );
			return is_array( $d ) && ! empty( $d['language_code'] ) ? self::short( $d['language_code'] ) : '';
		}
		return '';
	}

	/**
	 * Ukrainian translation of a post exists.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $type    Post type.
	 * @return bool|null Null when it cannot be determined.
	 */
	private static function has_uk_translation( $post_id, $type ) {
		$ml = self::multilingual_plugin();
		if ( 'polylang' === $ml && function_exists( 'pll_get_post_translations' ) ) {
			$tr = (array) pll_get_post_translations( $post_id );
			foreach ( array_keys( $tr ) as $slug ) {
				if ( 'uk' === self::short( $slug ) ) {
					return true;
				}
			}
			return false;
		}
		if ( 'wpml' === $ml ) {
			$uk = apply_filters( 'wpml_object_id', $post_id, $type, false, 'uk' );
			return ! empty( $uk );
		}
		return null;
	}

	/**
	 * Pages, posts and products with Russian text in the Ukrainian version.
	 */
	private function check_content() {
		$types = array( 'page', 'post' );
		if ( self::has_wc() ) {
			$types[] = 'product';
		}
		$ids = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'numberposts'      => self::MAX_POSTS,
				'fields'           => 'ids',
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => true,
				'lang'             => '',
			)
		);
		$ml          = self::multilingual_plugin();
		$russian     = array();
		$untranslate = array();
		$checked     = 0;

		foreach ( $ids as $id ) {
			$lang = $ml ? self::post_language( $id ) : '';
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			if ( $ml && 'uk' !== $lang ) {
				if ( 'ru' === $lang && false === self::has_uk_translation( $id, $post->post_type ) ) {
					$untranslate[] = array(
						'text' => get_the_title( $id ),
						'url'  => get_edit_post_link( $id, 'raw' ),
					);
				}
				continue;
			}
			++$checked;
			$text = $post->post_title . "\n" . wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) . "\n" . $post->post_excerpt;
			$frag = Mova_Shield_Detector::russian_fragments( $text, 1 );
			if ( $frag ) {
				$type_obj  = get_post_type_object( $post->post_type );
				$russian[] = array(
					'text'  => get_the_title( $id ) . ' — «' . wp_html_excerpt( $frag[0], 90, '…' ) . '»',
					'url'   => get_edit_post_link( $id, 'raw' ),
					'where' => $type_obj ? $type_obj->labels->singular_name : $post->post_type,
				);
			}
		}

		if ( $russian ) {
			$this->add(
				'content_russian',
				'warning',
				/* translators: %d: number of items. */
				sprintf( _n( '%d page or product contains Russian text', '%d pages or products contain Russian text', count( $russian ), 'kriatiz-mova-shield' ), count( $russian ) ),
				__( 'These items are published in the Ukrainian version of the site but contain Russian text.', 'kriatiz-mova-shield' ),
				__( 'Open each item and translate the text. On a multilingual site, move Russian text to the Russian translation.', 'kriatiz-mova-shield' ),
				$russian
			);
		} elseif ( $checked ) {
			/* translators: %d: number of items. */
			$this->pass( sprintf( __( 'No Russian text in %d pages, posts and products', 'kriatiz-mova-shield' ), $checked ) );
		}

		if ( $untranslate ) {
			$this->add(
				'no_uk_translation',
				'warning',
				/* translators: %d: number of items. */
				sprintf( _n( '%d Russian page has no Ukrainian version', '%d Russian pages have no Ukrainian version', count( $untranslate ), 'kriatiz-mova-shield' ), count( $untranslate ) ),
				__( 'The law allows other language versions only if the Ukrainian version has at least the same content.', 'kriatiz-mova-shield' ),
				__( 'Create Ukrainian translations of these pages and products.', 'kriatiz-mova-shield' ),
				$untranslate
			);
		}
	}

	/**
	 * WooCommerce email subjects and headings.
	 */
	private function check_wc_emails() {
		$items = array();
		$keys  = array(
			'woocommerce_new_order_settings',
			'woocommerce_customer_processing_order_settings',
			'woocommerce_customer_completed_order_settings',
			'woocommerce_customer_on_hold_order_settings',
			'woocommerce_customer_invoice_settings',
			'woocommerce_customer_note_settings',
			'woocommerce_customer_reset_password_settings',
			'woocommerce_customer_new_account_settings',
			'woocommerce_cancelled_order_settings',
			'woocommerce_customer_refunded_order_settings',
		);
		foreach ( $keys as $key ) {
			$opt = get_option( $key );
			if ( ! is_array( $opt ) ) {
				continue;
			}
			foreach ( array( 'subject', 'heading', 'additional_content' ) as $field ) {
				if ( ! empty( $opt[ $field ] ) && Mova_Shield_Detector::is_russian( $opt[ $field ] ) ) {
					$section = str_replace( array( 'woocommerce_', '_settings' ), '', $key );
					$items[] = array(
						'text' => wp_html_excerpt( $opt[ $field ], 100, '…' ),
						'url'  => admin_url( 'admin.php?page=wc-settings&tab=email&section=wc_email_' . $section ),
					);
				}
			}
		}
		foreach ( array( 'woocommerce_email_footer_text', 'woocommerce_email_from_name' ) as $opt ) {
			$val = get_option( $opt );
			if ( $val && Mova_Shield_Detector::is_russian( $val ) ) {
				$items[] = array(
					'text' => wp_html_excerpt( $val, 100, '…' ),
					'url'  => admin_url( 'admin.php?page=wc-settings&tab=email' ),
				);
			}
		}
		if ( $items ) {
			$this->add(
				'wc_emails',
				'warning',
				__( 'WooCommerce emails contain Russian text', 'kriatiz-mova-shield' ),
				__( 'Customers receive order emails in Russian. Emails are part of the service and must be in Ukrainian too.', 'kriatiz-mova-shield' ),
				__( 'Open WooCommerce → Settings → Emails and translate the subject, heading and additional content.', 'kriatiz-mova-shield' ),
				$items
			);
		} else {
			$this->pass( __( 'WooCommerce emails are not in Russian', 'kriatiz-mova-shield' ) );
		}
	}

	/**
	 * Find a published page by title keywords.
	 *
	 * @param string[] $words Keywords (lowercase).
	 * @return int Page ID or 0.
	 */
	private static function find_page( $words ) {
		$pages = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'numberposts'      => 300,
				'suppress_filters' => true,
				'lang'             => '',
			)
		);
		foreach ( $pages as $p ) {
			$title = Mova_Shield_Detector::lower( $p->post_title );
			foreach ( $words as $w ) {
				if ( false !== strpos( $title, $w ) ) {
					return (int) $p->ID;
				}
			}
		}
		return 0;
	}

	/**
	 * Offer, privacy, returns and contacts pages.
	 */
	private function check_required_pages() {
		$missing = array();

		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( ! $privacy || 'publish' !== get_post_status( $privacy ) ) {
			$privacy = self::find_page( array( 'конфіденційн', 'privacy', 'персональн' ) );
		}
		if ( ! $privacy ) {
			$missing[] = array(
				'text' => __( 'Privacy policy (how you process personal data)', 'kriatiz-mova-shield' ),
				'url'  => admin_url( 'options-privacy.php' ),
			);
		}

		if ( self::has_wc() ) {
			$terms = (int) get_option( 'woocommerce_terms_page_id' );
			if ( ! $terms || 'publish' !== get_post_status( $terms ) ) {
				$terms = self::find_page( array( 'оферт', 'умови', 'terms' ) );
				$missing[] = array(
					'text' => $terms
						? __( 'Public offer page exists but is not selected in WooCommerce, so the checkout has no "I agree" checkbox', 'kriatiz-mova-shield' )
						: __( 'Public offer agreement (терміни і умови)', 'kriatiz-mova-shield' ),
					'url'  => admin_url( 'admin.php?page=wc-settings&tab=advanced' ),
				);
			}
			if ( ! self::find_page( array( 'поверн', 'обмін', 'return', 'refund' ) ) ) {
				$missing[] = array(
					'text' => __( 'Exchange and returns (обмін та повернення)', 'kriatiz-mova-shield' ),
					'url'  => admin_url( 'post-new.php?post_type=page' ),
				);
			}
			if ( ! self::find_page( array( 'доставк', 'оплат', 'delivery', 'shipping' ) ) ) {
				$missing[] = array(
					'text' => __( 'Delivery and payment (доставка і оплата)', 'kriatiz-mova-shield' ),
					'url'  => admin_url( 'post-new.php?post_type=page' ),
				);
			}
		}
		if ( ! self::find_page( array( 'контакт', 'contact', 'про нас', 'about' ) ) ) {
			$missing[] = array(
				'text' => __( 'Contacts', 'kriatiz-mova-shield' ),
				'url'  => admin_url( 'post-new.php?post_type=page' ),
			);
		}

		if ( $missing ) {
			$this->add(
				'required_pages',
				self::has_wc() ? 'warning' : 'info',
				__( 'Some pages customers expect are missing', 'kriatiz-mova-shield' ),
				__( 'Ukrainian consumer and e-commerce laws require the seller to publish the terms of sale, return rules and how personal data is processed. Customers and payment providers also check these pages.', 'kriatiz-mova-shield' ),
				__( 'Create the missing pages. Mova Shield does not generate legal texts: ask a lawyer or use your payment provider\'s templates.', 'kriatiz-mova-shield' ),
				$missing
			);
		} else {
			$this->pass( __( 'Offer, privacy, returns and contacts pages exist', 'kriatiz-mova-shield' ) );
		}
	}

	/**
	 * Seller details filled in.
	 */
	private function check_seller() {
		$s = Mova_Shield_Settings::all();
		if ( ! self::has_wc() && '' === $s['seller_name'] ) {
			return;
		}
		$missing = array();
		if ( '' === $s['seller_name'] ) {
			$missing[] = array( 'text' => __( 'Seller name (ФОП or company)', 'kriatiz-mova-shield' ) );
		}
		if ( '' === $s['seller_code'] ) {
			$missing[] = array( 'text' => __( 'ЄДРПОУ or РНОКПП code', 'kriatiz-mova-shield' ) );
		}
		if ( '' === $s['seller_address'] ) {
			$missing[] = array( 'text' => __( 'Address', 'kriatiz-mova-shield' ) );
		}
		if ( '' === $s['seller_phone'] && '' === $s['seller_email'] ) {
			$missing[] = array( 'text' => __( 'Phone or email', 'kriatiz-mova-shield' ) );
		}
		if ( $missing ) {
			$this->add(
				'seller_details',
				'warning',
				__( 'Seller details are not filled in', 'kriatiz-mova-shield' ),
				__( 'The Law of Ukraine "On e-commerce" requires an online seller to show its name, code, address and contacts. Customers trust stores with visible details more.', 'kriatiz-mova-shield' ),
				__( 'Fill in the "Seller details" tab and show them in the footer or on the Contacts page with the [mova_shield_seller] shortcode or block.', 'kriatiz-mova-shield' ),
				$missing,
				'open_seller'
			);
		} else {
			$this->pass( __( 'Seller details are filled in', 'kriatiz-mova-shield' ) );
		}
	}
}
