<?php
/**
 * WooCommerce admin submenu registration, scoped asset loading, and page rendering.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Page
 */
class Admin_Page {

	/**
	 * Top-level admin menu slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'taraz-gheymat';

	/**
	 * Required capability for accessing the editor.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hook suffix returned by add_menu_page().
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Register WordPress admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register top-level admin menu item directly below WooCommerce Products.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="3" x2="12" y2="21"/><path d="M5 8l7-3 7 3"/><path d="M3 14l2-6 2 6a2.2 2.2 0 0 1-4 0z"/><path d="M17 14l2-6 2 6a2.2 2.2 0 0 1-4 0z"/><line x1="8" y1="21" x2="16" y2="21"/></svg>';
		$icon_uri = 'data:image/svg+xml;base64,' . base64_encode( $icon_svg );

		$hook = add_menu_page(
			__( 'ترازقیمت — ویرایشگر گروهی قیمت', 'taraz-gheymat' ),
			__( 'ترازقیمت', 'taraz-gheymat' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			$icon_uri,
			$this->resolve_menu_position_below_products()
		);

		if ( is_string( $hook ) ) {
			$this->page_hook = $hook;
		}
	}

	/**
	 * Find the menu position immediately after WooCommerce's Products top-level menu.
	 *
	 * @return float|int
	 */
	private function resolve_menu_position_below_products() {
		global $menu;

		$products_pos = null;
		if ( is_array( $menu ) ) {
			foreach ( $menu as $pos => $item ) {
				if ( isset( $item[2] ) && 'edit.php?post_type=product' === $item[2] ) {
					$products_pos = (float) $pos;
					break;
				}
			}
		}

		if ( null === $products_pos ) {
			return 57;
		}

		$candidate = $products_pos + 0.5;
		if ( is_array( $menu ) ) {
			while ( isset( $menu[ (string) $candidate ] ) ) {
				$candidate += 0.05;
			}
		}

		return $candidate;
	}

	/**
	 * Enqueue plugin CSS and JS strictly on our own admin page.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'tz-gheymat-admin',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			TZ_GHEYMAT_VERSION
		);

		wp_enqueue_script(
			'tz-gheymat-utils',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/utils.js',
			array(),
			TZ_GHEYMAT_VERSION,
			true
		);

		wp_enqueue_script(
			'tz-gheymat-api',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/api.js',
			array( 'tz-gheymat-utils' ),
			TZ_GHEYMAT_VERSION,
			true
		);

		wp_enqueue_script(
			'tz-gheymat-table',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/table.js',
			array( 'tz-gheymat-utils', 'tz-gheymat-api' ),
			TZ_GHEYMAT_VERSION,
			true
		);

		wp_enqueue_script(
			'tz-gheymat-bulk-bar',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/bulk-bar.js',
			array( 'tz-gheymat-utils', 'tz-gheymat-api' ),
			TZ_GHEYMAT_VERSION,
			true
		);

		wp_enqueue_script(
			'tz-gheymat-history',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/history.js',
			array( 'tz-gheymat-utils', 'tz-gheymat-api' ),
			TZ_GHEYMAT_VERSION,
			true
		);

		wp_enqueue_script(
			'tz-gheymat-app',
			TZ_GHEYMAT_PLUGIN_URL . 'assets/js/app.js',
			array( 'tz-gheymat-utils', 'tz-gheymat-api', 'tz-gheymat-table', 'tz-gheymat-bulk-bar', 'tz-gheymat-history' ),
			TZ_GHEYMAT_VERSION,
			true
		);

		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
			: 'تومان';
		$currency_code   = function_exists( 'get_woocommerce_currency' )
			? (string) get_woocommerce_currency()
			: 'IRT';
		$price_decimals  = function_exists( 'wc_get_price_decimals' )
			? (int) wc_get_price_decimals()
			: 0;

		wp_localize_script(
			'tz-gheymat-app',
			'tarazGheymatConfig',
			array(
				'restUrl'        => esc_url_raw( rest_url( 'taraz-gheymat/v1' ) ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'currencySymbol' => $currency_symbol,
				'currencyCode'   => $currency_code,
				'priceDecimals'  => $price_decimals,
				'chunkSize'      => Batch_Processor::CHUNK_SIZE,
				'isRtl'          => is_rtl(),
				'adminUrl'       => admin_url(),
				'pluginVersion'  => TZ_GHEYMAT_VERSION,
			)
		);
	}

	/**
	 * Render the admin workspace template.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die(
				esc_html__( 'شما مجوز دسترسی به این صفحه را ندارید.', 'taraz-gheymat' ),
				esc_html__( 'عدم دسترسی', 'taraz-gheymat' ),
				array( 'response' => 403 )
			);
		}

		$template = TZ_GHEYMAT_PLUGIN_DIR . 'templates/admin-page.php';
		if ( file_exists( $template ) ) {
			require $template;
		} else {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'فایل قالب ویرایشگر گروهی قیمت یافت نشد.', 'taraz-gheymat' )
			);
		}
	}
}
