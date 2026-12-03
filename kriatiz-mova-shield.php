<?php
/**
 * Plugin Name:       KRIATIZ Mova Shield
 * Plugin URI:        https://kriatiz.com/ua/blog/movnyi-zakon-internet-magazyny/
 * Description:       Checks that your site and WooCommerce store open in Ukrainian by default, finds Russian text, replaces untranslated strings, adds seller details and a Ukrainian-friendly checkout.
 * Version:           1.0.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Vladyslav Koshelyev (KRIATIZ)
 * Author URI:        https://kriatiz.com/ua/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kriatiz-mova-shield
 *
 * @package MovaShield
 */

defined( 'ABSPATH' ) || exit;

define( 'MOVA_SHIELD_VERSION', '1.0.2' );
define( 'MOVA_SHIELD_FILE', __FILE__ );
define( 'MOVA_SHIELD_DIR', plugin_dir_path( __FILE__ ) );
define( 'MOVA_SHIELD_URL', plugin_dir_url( __FILE__ ) );
define( 'MOVA_SHIELD_INFO_URL', 'https://kriatiz.com/ua/blog/movnyi-zakon-internet-magazyny/' );

require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-settings.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-detector.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-scanner.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-strings.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-seller.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-checkout.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-health.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-cron.php';
require_once MOVA_SHIELD_DIR . 'includes/class-mova-shield-admin.php';

add_action(
	'plugins_loaded',
	static function () {
		Mova_Shield_Strings::init();
		Mova_Shield_Seller::init();
		Mova_Shield_Checkout::init();
		Mova_Shield_Health::init();
		Mova_Shield_Cron::init();
		if ( is_admin() ) {
			Mova_Shield_Admin::init();
		}
	}
);


register_activation_hook( MOVA_SHIELD_FILE, array( 'Mova_Shield_Cron', 'activate' ) );
register_deactivation_hook( MOVA_SHIELD_FILE, array( 'Mova_Shield_Cron', 'deactivate' ) );
