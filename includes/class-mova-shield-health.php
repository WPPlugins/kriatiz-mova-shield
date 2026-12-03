<?php
/**
 * Site Health test and dashboard widget.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shows the audit result in Tools → Site Health and on the Dashboard.
 */
class Mova_Shield_Health {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_test' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'dashboard_styles' ) );
	}

	/**
	 * Add the Site Health test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function register_test( $tests ) {
		$tests['direct']['mova_shield'] = array(
			'label' => __( 'Ukrainian language law', 'kriatiz-mova-shield' ),
			'test'  => array( __CLASS__, 'test' ),
		);
		return $tests;
	}

	/**
	 * Site Health result from the last audit.
	 *
	 * @return array
	 */
	public static function test() {
		$scan   = Mova_Shield_Scanner::last();
		$link   = admin_url( 'admin.php?page=mova-shield' );
		$result = array(
			'label'       => __( 'The site meets the Ukrainian language law checks', 'kriatiz-mova-shield' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Ukrainian language', 'kriatiz-mova-shield' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Mova Shield found no critical language problems.', 'kriatiz-mova-shield' ) . '</p>',
			'actions'     => '<a href="' . esc_url( $link ) . '">' . esc_html__( 'Open the audit', 'kriatiz-mova-shield' ) . '</a>',
			'test'        => 'mova_shield',
		);
		if ( ! $scan ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Run the Ukrainian language audit', 'kriatiz-mova-shield' );
			$result['description'] = '<p>' . esc_html__( 'Mova Shield has not checked the site yet.', 'kriatiz-mova-shield' ) . '</p>';
			return $result;
		}
		$critical = array_filter(
			$scan['findings'],
			static function ( $f ) {
				return 'critical' === $f['severity'];
			}
		);
		if ( $critical ) {
			$result['status']      = 'critical';
			$result['label']       = __( 'The site does not open in Ukrainian by default', 'kriatiz-mova-shield' );
			$result['badge']['color'] = 'red';
			$list = '';
			foreach ( $critical as $f ) {
				$list .= '<li>' . esc_html( $f['title'] ) . '</li>';
			}
			$result['description'] = '<ul>' . $list . '</ul>';
		} elseif ( $scan['score'] < 90 ) {
			$result['status'] = 'recommended';
			/* translators: %d: score. */
			$result['label'] = sprintf( __( 'Ukrainian language audit: %d/100', 'kriatiz-mova-shield' ), $scan['score'] );
			$result['description'] = '<p>' . esc_html__( 'There are warnings: Russian text, missing translations or pages.', 'kriatiz-mova-shield' ) . '</p>';
		}
		return $result;
	}

	/**
	 * Dashboard widget.
	 */
	public static function dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget( 'mova_shield_widget', __( 'Mova Shield: Ukrainian language', 'kriatiz-mova-shield' ), array( __CLASS__, 'widget' ) );
	}

	/**
	 * Widget styles on the Dashboard screen.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function dashboard_styles( $hook ) {
		if ( 'index.php' === $hook ) {
			wp_enqueue_style( 'mova-shield-dashboard', MOVA_SHIELD_URL . 'assets/dashboard.css', array(), MOVA_SHIELD_VERSION );
		}
	}

	/**
	 * Widget content.
	 */
	public static function widget() {
		$scan = Mova_Shield_Scanner::last();
		$link = admin_url( 'admin.php?page=mova-shield' );
		if ( ! $scan ) {
			echo '<p>' . esc_html__( 'Check in one minute whether the site meets the language law.', 'kriatiz-mova-shield' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( $link ) . '">' . esc_html__( 'Run the audit', 'kriatiz-mova-shield' ) . '</a></p>';
			return;
		}
		$score = (int) $scan['score'];
		$class = $score >= 90 ? 'good' : ( $score >= 60 ? 'ok' : 'bad' );
		echo '<div class="mova-shield-widget"><span class="mova-shield-score mova-shield-score--' . esc_attr( $class ) . '">' . esc_html( $score ) . '</span><div>';
		$top = array_slice( $scan['findings'], 0, 3 );
		if ( $top ) {
			echo '<ul>';
			foreach ( $top as $f ) {
				echo '<li>' . esc_html( $f['title'] ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'No problems found.', 'kriatiz-mova-shield' ) . '</p>';
		}
		/* translators: %s: date. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Checked: %s', 'kriatiz-mova-shield' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $scan['time'] ) ) ) . '</p>';
		echo '</div></div><p><a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Open the audit', 'kriatiz-mova-shield' ) . '</a></p>';
	}
}
