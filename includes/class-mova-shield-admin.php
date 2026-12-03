<?php
/**
 * Admin screens.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu, tabs and form handlers.
 */
class Mova_Shield_Admin {

	const SLUG = 'mova-shield';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_mova_shield_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_mova_shield_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_mova_shield_strings', array( __CLASS__, 'handle_strings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MOVA_SHIELD_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * "Audit" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Run audit', 'kriatiz-mova-shield' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra args.
	 * @return string
	 */
	public static function url( $tab = 'audit', $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$scan  = Mova_Shield_Scanner::last();
		$count = 0;
		if ( $scan ) {
			foreach ( $scan['findings'] as $f ) {
				if ( 'critical' === $f['severity'] ) {
					++$count;
				}
			}
		}
		$bubble = $count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '';
		add_menu_page(
			__( 'Mova Shield', 'kriatiz-mova-shield' ),
			__( 'Mova Shield', 'kriatiz-mova-shield' ) . $bubble,
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'page' ),
			'dashicons-translation',
			81
		);
	}

	/**
	 * Admin CSS/JS on our page only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'mova-shield-admin', MOVA_SHIELD_URL . 'assets/admin.css', array(), MOVA_SHIELD_VERSION );
		wp_enqueue_script( 'mova-shield-admin', MOVA_SHIELD_URL . 'assets/admin.js', array(), MOVA_SHIELD_VERSION, true );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		$tabs = array(
			'audit'   => __( 'Audit', 'kriatiz-mova-shield' ),
			'strings' => __( 'String replacement', 'kriatiz-mova-shield' ),
			'seller'  => __( 'Seller details', 'kriatiz-mova-shield' ),
		);
		if ( Mova_Shield_Scanner::has_wc() ) {
			$tabs['checkout'] = __( 'Checkout', 'kriatiz-mova-shield' );
		}
		$tabs['settings'] = __( 'Settings', 'kriatiz-mova-shield' );
		return $tabs;
	}

	/**
	 * Check capability and nonce.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'kriatiz-mova-shield' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back with a notice code.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice code.
	 */
	private static function back( $tab, $notice ) {
		wp_safe_redirect( self::url( $tab, array( 'notice' => $notice ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Handlers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Run the audit.
	 */
	public static function handle_scan() {
		self::guard( 'mova_shield_scan' );
		Mova_Shield_Scanner::run();
		self::back( 'audit', 'scanned' );
	}

	/**
	 * Save a settings tab.
	 */
	public static function handle_save() {
		self::guard( 'mova_shield_save' );
		$section = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$keys    = array(
			'seller'   => array( 'seller_type', 'seller_name', 'seller_code', 'seller_address', 'seller_phone', 'seller_email', 'seller_extra', 'seller_footer', 'seller_schema' ),
			'checkout' => array( 'phone_validate', 'hide_postcode', 'hide_state', 'hide_company', 'hide_address_2' ),
			'settings' => array( 'weekly_scan', 'email_alerts', 'badge_link' ),
		);
		if ( ! isset( $keys[ $section ] ) ) {
			self::back( 'audit', 'error' );
		}
		$values = array();
		foreach ( $keys[ $section ] as $k ) {
			$values[ $k ] = isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Mova_Shield_Settings::save().
		}
		Mova_Shield_Settings::save( $values, $keys[ $section ] );
		self::back( $section, 'saved' );
	}

	/**
	 * Save string replacements.
	 */
	public static function handle_strings() {
		self::guard( 'mova_shield_strings' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in Mova_Shield_Strings::save().
		$from   = isset( $_POST['from'] ) ? (array) wp_unslash( $_POST['from'] ) : array();
		$to     = isset( $_POST['to'] ) ? (array) wp_unslash( $_POST['to'] ) : array();
		$domain = isset( $_POST['domain'] ) ? (array) wp_unslash( $_POST['domain'] ) : array();
		$html   = isset( $_POST['html'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['html'] ) ) : array();
		// phpcs:enable
		Mova_Shield_Strings::save( $from, $to, $domain, $html );
		self::back( 'strings', 'saved' );
	}

	/* ------------------------------------------------------------------ */
	/* Page                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Render the page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'audit'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'audit';
		}
		echo '<div class="wrap mova-shield">';
		echo '<h1 class="mova-shield__title"><span class="mova-shield__logo" aria-hidden="true"></span>' . esc_html__( 'Mova Shield', 'kriatiz-mova-shield' ) . '</h1>';
		self::notice();
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="mova-shield__body">';
		call_user_func( array( __CLASS__, 'tab_' . $tab ) );
		echo '</div>';
		self::footer();
		echo '</div>';
	}

	/**
	 * Notices after redirects.
	 */
	private static function notice() {
		$code     = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'scanned'       => array( 'success', __( 'Audit complete.', 'kriatiz-mova-shield' ) ),
			'saved'         => array( 'success', __( 'Settings saved.', 'kriatiz-mova-shield' ) ),
			'error'         => array( 'error', __( 'Something went wrong. Please try again.', 'kriatiz-mova-shield' ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $messages[ $code ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $code ][1] ) . '</p></div>';
		}
	}

	/**
	 * Footer with links.
	 */
	private static function footer() {
		echo '<p class="mova-shield__credits">';
		printf(
			/* translators: 1: link to the study, 2: link to the developer. */
			esc_html__( 'Why this matters: %1$s. Plugin by %2$s.', 'kriatiz-mova-shield' ),
			'<a href="' . esc_url( MOVA_SHIELD_INFO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'a study of 4,745 Ukrainian websites', 'kriatiz-mova-shield' ) . '</a>',
			'<a href="https://kriatiz.com/ua/" target="_blank" rel="noopener">KRIATIZ</a>'
		);
		echo '</p>';
	}

	/**
	 * Audit tab.
	 */
	private static function tab_audit() {
		$scan = Mova_Shield_Scanner::last();

		echo '<div class="mova-shield-hero">';
		if ( $scan ) {
			$score = (int) $scan['score'];
			$class = $score >= 90 ? 'good' : ( $score >= 60 ? 'ok' : 'bad' );
			echo '<div class="mova-shield-gauge mova-shield-gauge--' . esc_attr( $class ) . '" style="--score:' . esc_attr( $score ) . '"><span>' . esc_html( $score ) . '</span><small>/100</small></div>';
			echo '<div class="mova-shield-hero__text">';
			if ( $score >= 90 ) {
				echo '<h2>' . esc_html__( 'The site meets the language law checks', 'kriatiz-mova-shield' ) . '</h2>';
			} elseif ( $score >= 60 ) {
				echo '<h2>' . esc_html__( 'Almost there: a few things to fix', 'kriatiz-mova-shield' ) . '</h2>';
			} else {
				echo '<h2>' . esc_html__( 'The site needs attention', 'kriatiz-mova-shield' ) . '</h2>';
			}
			if ( isset( $scan['previous_score'] ) && (int) $scan['previous_score'] !== $score ) {
				$diff = $score - (int) $scan['previous_score'];
				echo '<p class="mova-shield-diff mova-shield-diff--' . ( $diff > 0 ? 'up' : 'down' ) . '">' . esc_html( ( $diff > 0 ? '+' : '' ) . $diff ) . ' ' . esc_html__( 'since the previous audit', 'kriatiz-mova-shield' ) . '</p>';
			}
			/* translators: %s: date. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Checked: %s', 'kriatiz-mova-shield' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan['time'] ) ) ) . '</p>';
		} else {
			echo '<div class="mova-shield-hero__text"><h2>' . esc_html__( 'Does your site meet the Ukrainian language law?', 'kriatiz-mova-shield' ) . '</h2>';
			echo '<p>' . esc_html__( 'Mova Shield checks the default language, Russian text in the theme, plugins, pages, products and emails, hreflang, translations, required pages and seller details. It takes about a minute and changes nothing on the site.', 'kriatiz-mova-shield' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="mova-shield-inline">';
		wp_nonce_field( 'mova_shield_scan' );
		echo '<input type="hidden" name="action" value="mova_shield_scan">';
		submit_button( $scan ? __( 'Run again', 'kriatiz-mova-shield' ) : __( 'Run the audit', 'kriatiz-mova-shield' ), 'primary large', 'submit', false );
		echo '</form>';
		if ( $scan ) {
			echo ' <button type="button" class="button button-large" data-mova-print>' . esc_html__( 'Print / save as PDF', 'kriatiz-mova-shield' ) . '</button>';
		}
		echo '</div></div>';

		if ( ! $scan ) {
			return;
		}

		if ( $scan['findings'] ) {
			$labels = array(
				'critical' => __( 'Critical', 'kriatiz-mova-shield' ),
				'warning'  => __( 'Warning', 'kriatiz-mova-shield' ),
				'info'     => __( 'Info', 'kriatiz-mova-shield' ),
			);
			foreach ( $scan['findings'] as $f ) {
				echo '<details class="mova-shield-finding mova-shield-finding--' . esc_attr( $f['severity'] ) . '"' . ( 'critical' === $f['severity'] ? ' open' : '' ) . '>';
				echo '<summary><span class="mova-shield-tag">' . esc_html( $labels[ $f['severity'] ] ) . '</span> ' . esc_html( $f['title'] );
				if ( $f['total'] ) {
					echo ' <span class="mova-shield-count">' . esc_html( $f['total'] ) . '</span>';
				}
				echo '</summary><div class="mova-shield-finding__body">';
				echo '<p>' . esc_html( $f['details'] ) . '</p>';
				echo '<p><strong>' . esc_html__( 'How to fix:', 'kriatiz-mova-shield' ) . '</strong> ' . esc_html( $f['fix'] ) . '</p>';
				self::render_items( $f );
				self::render_action( $f['action'] );
				echo '</div></details>';
			}
		}

		if ( $scan['passed'] ) {
			echo '<h3 class="mova-shield-passed-title">' . esc_html__( 'Passed checks', 'kriatiz-mova-shield' ) . '</h3><ul class="mova-shield-passed">';
			foreach ( $scan['passed'] as $p ) {
				echo '<li>' . esc_html( $p ) . '</li>';
			}
			echo '</ul>';
		}

		echo '<div class="mova-shield-promo">';
		echo '<h3>' . esc_html__( 'Show visitors that your site speaks Ukrainian', 'kriatiz-mova-shield' ) . '</h3>';
		echo '<p>' . esc_html__( 'Add the badge with the [mova_shield_badge] shortcode or the "Mova Shield badge" block. It is shown when the audit score is 70 or higher.', 'kriatiz-mova-shield' ) . '</p>';
		echo wp_kses_post( Mova_Shield_Seller::render_badge() );
		echo '</div>';
	}

	/**
	 * Items of a finding.
	 *
	 * @param array $f Finding.
	 */
	private static function render_items( $f ) {
		if ( empty( $f['items'] ) ) {
			return;
		}
		echo '<ul class="mova-shield-items">';
		foreach ( $f['items'] as $item ) {
			echo '<li>';
			if ( ! empty( $item['where'] ) ) {
				echo '<span class="mova-shield-where">' . esc_html( $item['where'] ) . '</span> ';
			}
			if ( ! empty( $item['url'] ) && empty( $item['replace'] ) ) {
				echo '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['text'] ) . '</a>';
			} else {
				echo '<span>' . esc_html( $item['text'] ) . '</span>';
			}
			if ( ! empty( $item['replace'] ) ) {
				echo ' <a class="button button-small" href="' . esc_url( self::url( 'strings', array( 'prefill' => rawurlencode( $item['text'] ) ) ) ) . '">' . esc_html__( 'Replace', 'kriatiz-mova-shield' ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ul>';
		if ( $f['total'] > count( $f['items'] ) ) {
			/* translators: %d: number of items. */
			echo '<p class="description">' . esc_html( sprintf( __( 'And %d more.', 'kriatiz-mova-shield' ), $f['total'] - count( $f['items'] ) ) ) . '</p>';
		}
	}

	/**
	 * One-click action button.
	 *
	 * @param string $action Action id.
	 */
	private static function render_action( $action ) {
		if ( 'open_seller' === $action ) {
			echo '<p><a class="button button-primary" href="' . esc_url( self::url( 'seller' ) ) . '">' . esc_html__( 'Fill in seller details', 'kriatiz-mova-shield' ) . '</a></p>';
			return;
		}
		$links = array(
			'set_locale_uk'        => array(
				admin_url( 'options-general.php#WPLANG' ),
				__( 'Open Settings → General', 'kriatiz-mova-shield' ),
				__( 'Choose "Українська" in Site Language and click Save Changes. WordPress downloads the Ukrainian language pack itself.', 'kriatiz-mova-shield' ),
			),
			'install_translations' => array(
				admin_url( 'update-core.php' ),
				__( 'Open Dashboard → Updates', 'kriatiz-mova-shield' ),
				__( 'Click "Update Translations" at the bottom of the page, then run the audit again.', 'kriatiz-mova-shield' ),
			),
		);
		if ( ! isset( $links[ $action ] ) || ! current_user_can( 'install_languages' ) ) {
			return;
		}
		echo '<p><a class="button button-primary" href="' . esc_url( $links[ $action ][0] ) . '">' . esc_html( $links[ $action ][1] ) . '</a></p>';
		echo '<p class="description">' . esc_html( $links[ $action ][2] ) . '</p>';
	}

	/**
	 * String replacement tab.
	 */
	private static function tab_strings() {
		$rules   = Mova_Shield_Strings::rules();
		$prefill = isset( $_GET['prefill'] ) ? sanitize_text_field( wp_unslash( $_GET['prefill'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $prefill ) {
			$exists = false;
			foreach ( $rules as $r ) {
				if ( $r['from'] === $prefill ) {
					$exists = true;
				}
			}
			if ( ! $exists ) {
				$rules[] = array(
					'from'   => $prefill,
					'to'     => '',
					'domain' => '',
					'html'   => 1,
					'new'    => true,
				);
			}
		}
		$rules[] = array(
			'from'   => '',
			'to'     => '',
			'domain' => '',
			'html'   => 1,
		);

		echo '<p>' . esc_html__( 'Replace any text of the theme or plugins with your own Ukrainian text. Works for translatable strings (buttons, cart, checkout, emails). Tick "Anywhere on the page" for text that the theme does not let you translate.', 'kriatiz-mova-shield' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mova_shield_strings' );
		echo '<input type="hidden" name="action" value="mova_shield_strings">';
		echo '<table class="widefat striped mova-shield-strings"><thead><tr>';
		echo '<th>' . esc_html__( 'Text on the site', 'kriatiz-mova-shield' ) . '</th><th>' . esc_html__( 'Replace with', 'kriatiz-mova-shield' ) . '</th><th>' . esc_html__( 'Text domain (optional)', 'kriatiz-mova-shield' ) . '</th><th>' . esc_html__( 'Anywhere on the page', 'kriatiz-mova-shield' ) . '</th><th></th>';
		echo '</tr></thead><tbody data-mova-rows>';
		foreach ( $rules as $i => $r ) {
			$focus = ! empty( $r['new'] );
			echo '<tr' . ( ! empty( $r['new'] ) ? ' class="mova-shield-new"' : '' ) . '>';
			echo '<td><input type="text" class="widefat" name="from[' . (int) $i . ']" value="' . esc_attr( $r['from'] ) . '"></td>';
			echo '<td><input type="text" class="widefat" name="to[' . (int) $i . ']" value="' . esc_attr( $r['to'] ) . '"' . ( $focus ? ' autofocus' : '' ) . '></td>';
			echo '<td><input type="text" class="regular-text" name="domain[' . (int) $i . ']" value="' . esc_attr( $r['domain'] ) . '" placeholder="woocommerce"></td>';
			echo '<td><input type="checkbox" name="html[]" value="' . (int) $i . '"' . checked( ! empty( $r['html'] ), true, false ) . '></td>';
			echo '<td><button type="button" class="button-link mova-shield-remove" data-mova-remove aria-label="' . esc_attr__( 'Remove', 'kriatiz-mova-shield' ) . '">×</button></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '<p><button type="button" class="button" data-mova-add>' . esc_html__( 'Add a row', 'kriatiz-mova-shield' ) . '</button></p>';
		submit_button( __( 'Save replacements', 'kriatiz-mova-shield' ) );
		echo '</form>';
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private static function checkbox( $key, $label, $help = '' ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( (bool) Mova_Shield_Settings::get( $key ), true, false ) . '> ' . esc_html__( 'Enabled', 'kriatiz-mova-shield' ) . '</label>';
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Text row.
	 *
	 * @param string $key      Setting key.
	 * @param string $label    Label.
	 * @param string $type     text|email|textarea.
	 * @param string $help     Help.
	 */
	private static function text( $key, $label, $type = 'text', $help = '' ) {
		$val = (string) Mova_Shield_Settings::get( $key );
		echo '<tr><th scope="row"><label for="ms-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'textarea' === $type ) {
			echo '<textarea id="ms-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" rows="3" class="large-text">' . esc_textarea( $val ) . '</textarea>';
		} else {
			echo '<input id="ms-' . esc_attr( $key ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $val ) . '" class="regular-text">';
		}
		if ( $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Form start.
	 *
	 * @param string $section Section.
	 */
	private static function form_open( $section ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'mova_shield_save' );
		echo '<input type="hidden" name="action" value="mova_shield_save"><input type="hidden" name="section" value="' . esc_attr( $section ) . '"><table class="form-table" role="presentation">';
	}

	/**
	 * Form end.
	 */
	private static function form_close() {
		echo '</table>';
		submit_button();
		echo '</form>';
	}

	/**
	 * Seller tab.
	 */
	private static function tab_seller() {
		echo '<p>' . esc_html__( 'The Law of Ukraine "On e-commerce" requires an online seller to show its name, identification code, address and contacts. Fill them in once and show them anywhere.', 'kriatiz-mova-shield' ) . '</p>';
		self::form_open( 'seller' );
		$type = Mova_Shield_Settings::get( 'seller_type' );
		echo '<tr><th scope="row">' . esc_html__( 'Seller type', 'kriatiz-mova-shield' ) . '</th><td><select name="seller_type">';
		foreach ( array(
			'fop'   => __( 'Individual entrepreneur (ФОП)', 'kriatiz-mova-shield' ),
			'tov'   => __( 'Company (ТОВ)', 'kriatiz-mova-shield' ),
			'other' => __( 'Other', 'kriatiz-mova-shield' ),
		) as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $type, $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		self::text( 'seller_name', __( 'Name', 'kriatiz-mova-shield' ), 'text', __( 'For example: ФОП Шевченко Тарас Григорович or ТОВ «Приклад».', 'kriatiz-mova-shield' ) );
		self::text( 'seller_code', __( 'ЄДРПОУ / РНОКПП', 'kriatiz-mova-shield' ) );
		self::text( 'seller_address', __( 'Address', 'kriatiz-mova-shield' ), 'textarea' );
		self::text( 'seller_phone', __( 'Phone', 'kriatiz-mova-shield' ), 'text' );
		self::text( 'seller_email', __( 'Email', 'kriatiz-mova-shield' ), 'email' );
		self::text( 'seller_extra', __( 'Additional information', 'kriatiz-mova-shield' ), 'textarea', __( 'Licences, VAT payer status, working hours — anything else you want to show.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'seller_footer', __( 'Show in the site footer', 'kriatiz-mova-shield' ), __( 'Or place the [mova_shield_seller] shortcode or the "Seller details" block on any page.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'seller_schema', __( 'Organization schema for Google', 'kriatiz-mova-shield' ), __( 'Adds structured data (JSON-LD) with the seller name, code and contacts to the home page and pages.', 'kriatiz-mova-shield' ) );
		self::form_close();
		echo '<h3>' . esc_html__( 'Preview', 'kriatiz-mova-shield' ) . '</h3><div class="mova-shield-preview">' . wp_kses_post( Mova_Shield_Seller::render_seller() ) . '</div>';
	}

	/**
	 * Checkout tab.
	 */
	private static function tab_checkout() {
		echo '<p>' . esc_html__( 'Make the checkout shorter for Ukrainian buyers: fewer fields, correct phone numbers.', 'kriatiz-mova-shield' ) . '</p>';
		self::form_open( 'checkout' );
		self::checkbox( 'phone_validate', __( 'Ukrainian phone number', 'kriatiz-mova-shield' ), __( 'Accepts 067…, 67…, +38 067… and saves the number as +380XXXXXXXXX. Wrong numbers are rejected with a clear message. Works in the classic and block checkout.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'hide_postcode', __( 'Hide postcode', 'kriatiz-mova-shield' ), __( 'Not needed for Nova Poshta branch delivery.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'hide_state', __( 'Hide region (state)', 'kriatiz-mova-shield' ) );
		self::checkbox( 'hide_company', __( 'Hide company name', 'kriatiz-mova-shield' ) );
		self::checkbox( 'hide_address_2', __( 'Hide the second address line', 'kriatiz-mova-shield' ) );
		self::form_close();
		echo '<p class="description">' . esc_html__( 'Hiding fields applies to the classic checkout ([woocommerce_checkout] shortcode). In the block checkout, hide fields in the editor: open the Checkout page and select the field.', 'kriatiz-mova-shield' ) . '</p>';
	}

	/**
	 * Settings tab.
	 */
	private static function tab_settings() {
		self::form_open( 'settings' );
		self::checkbox( 'weekly_scan', __( 'Weekly audit', 'kriatiz-mova-shield' ), __( 'Runs the audit once a week in the background.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'email_alerts', __( 'Email about new problems', 'kriatiz-mova-shield' ), __( 'Sends an email to the site administrator only when the weekly audit finds new problems, for example after a theme or plugin update.', 'kriatiz-mova-shield' ) );
		self::checkbox( 'badge_link', __( 'Badge links to the study', 'kriatiz-mova-shield' ), __( 'The badge you place yourself links to the study of the language law on kriatiz.com. Turn off to show the badge without a link.', 'kriatiz-mova-shield' ) );
		self::form_close();
	}
}
