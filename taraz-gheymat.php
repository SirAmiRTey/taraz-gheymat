<?php
/**
 * Plugin Name:       ترازقیمت — ویرایشگر گروهی قیمت ووکامرس
 * Plugin URI:        https://siramirtey.ir/
 * Description:       ویرایشگر گروهی و سریع قیمت محصولات ووکامرس با پیش‌نمایش امن، پردازش دسته‌ای بدون خطا، پشتیبانی از محصولات متغیر و تاریخچه بازگردانی تک‌کلیکه (Undo).
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 * Author:            SirAmirTey
 * Author URI:        https://siramirtey.ir/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       taraz-gheymat
 * Domain Path:       /languages
 *
 * @package SirAmirTey\TarazGheymat
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TZ_GHEYMAT_VERSION' ) ) {
	define( 'TZ_GHEYMAT_VERSION', '1.0.0' );
}

if ( ! defined( 'TZ_GHEYMAT_DB_VERSION' ) ) {
	define( 'TZ_GHEYMAT_DB_VERSION', '1.0.0' );
}

if ( ! defined( 'TZ_GHEYMAT_PLUGIN_FILE' ) ) {
	define( 'TZ_GHEYMAT_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'TZ_GHEYMAT_PLUGIN_DIR' ) ) {
	define( 'TZ_GHEYMAT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'TZ_GHEYMAT_PLUGIN_URL' ) ) {
	define( 'TZ_GHEYMAT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'TZ_GHEYMAT_PLUGIN_BASENAME' ) ) {
	define( 'TZ_GHEYMAT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-activator.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-price-calculator.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-history-repository.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-product-repository.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-batch-processor.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once TZ_GHEYMAT_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook(
	TZ_GHEYMAT_PLUGIN_FILE,
	array( 'SirAmirTey\\TarazGheymat\\Activator', 'activate' )
);

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				TZ_GHEYMAT_PLUGIN_FILE,
				true
			);
		}
	}
);

/**
 * Bootstrap the plugin on plugins_loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		\SirAmirTey\TarazGheymat\Plugin::instance()->init();
	},
	20
);
