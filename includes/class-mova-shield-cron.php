<?php
/**
 * Weekly audit.
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs the audit weekly and emails the admin when new problems appear.
 */
class Mova_Shield_Cron {

	const HOOK = 'mova_shield_weekly_scan';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Activation: schedule the weekly scan.
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::HOOK );
		}
	}

	/**
	 * Deactivation: unschedule.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Cron callback.
	 */
	public static function run() {
		if ( ! Mova_Shield_Settings::get( 'weekly_scan' ) ) {
			return;
		}
		$before = Mova_Shield_Scanner::last();
		$after  = Mova_Shield_Scanner::run();
		if ( ! Mova_Shield_Settings::get( 'email_alerts' ) ) {
			return;
		}
		$old_ids = array();
		if ( $before ) {
			foreach ( $before['findings'] as $f ) {
				$old_ids[] = $f['id'];
			}
		}
		$new = array();
		foreach ( $after['findings'] as $f ) {
			if ( 'info' !== $f['severity'] && ! in_array( $f['id'], $old_ids, true ) ) {
				$new[] = $f;
			}
		}
		if ( ! $new ) {
			return;
		}
		/* translators: 1: site name, 2: score. */
		$subject = sprintf( __( '[%1$s] Mova Shield: new language problems (score %2$d/100)', 'kriatiz-mova-shield' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $after['score'] );
		$body    = __( 'The weekly Mova Shield audit found new problems on your site:', 'kriatiz-mova-shield' ) . "\n\n";
		foreach ( $new as $f ) {
			$body .= '— ' . $f['title'] . "\n   " . $f['fix'] . "\n\n";
		}
		$body .= __( 'Full report:', 'kriatiz-mova-shield' ) . ' ' . admin_url( 'admin.php?page=mova-shield' ) . "\n\n";
		$body .= __( 'You can turn these emails off on the Settings tab of Mova Shield.', 'kriatiz-mova-shield' );
		wp_mail( get_option( 'admin_email' ), $subject, $body );
	}
}
