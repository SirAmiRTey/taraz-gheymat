<?php
/**
 * Main plugin bootstrapper and dependency wiring container.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Whether init() has already run.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Product repository.
	 *
	 * @var Product_Repository|null
	 */
	private $products = null;

	/**
	 * History repository.
	 *
	 * @var History_Repository|null
	 */
	private $history = null;

	/**
	 * Batch processor.
	 *
	 * @var Batch_Processor|null
	 */
	private $processor = null;

	/**
	 * REST controller.
	 *
	 * @var REST_Controller|null
	 */
	private $rest_controller = null;

	/**
	 * Admin page manager.
	 *
	 * @var Admin_Page|null
	 */
	private $admin_page = null;

	/**
	 * Retrieve the singleton Plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Initialize plugin services on `plugins_loaded`.
	 *
	 * Safely checks for WooCommerce presence and displays a clean admin notice
	 * instead of throwing fatal errors when WooCommerce is inactive.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		load_plugin_textdomain(
			'taraz-gheymat',
			false,
			dirname( TZ_GHEYMAT_PLUGIN_BASENAME ) . '/languages'
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'render_missing_woocommerce_notice' ) );
			return;
		}

		// Ensure table creation/upgrade also runs after manual ZIP replacement.
		add_action( 'admin_init', array( 'SirAmirTey\\TarazGheymat\\Activator', 'maybe_upgrade' ) );

		$this->products        = new Product_Repository();
		$this->history         = new History_Repository();
		$this->processor       = new Batch_Processor( $this->products, $this->history );
		$this->rest_controller = new REST_Controller( $this->products, $this->history, $this->processor );
		$this->admin_page      = new Admin_Page();

		$this->admin_page->register_hooks();
		add_action( 'rest_api_init', array( $this->rest_controller, 'register_routes' ) );
		add_filter( 'plugin_action_links_' . TZ_GHEYMAT_PLUGIN_BASENAME, array( $this, 'add_plugin_action_links' ) );
	}

	/**
	 * Display a clean admin notice if WooCommerce is not active.
	 *
	 * @return void
	 */
	public function render_missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s:</strong> %2$s</p></div>',
			esc_html__( 'ترازقیمت', 'taraz-gheymat' ),
			esc_html__( 'برای استفاده از این افزونه، نصب و فعال بودن ووکامرس (WooCommerce) الزامی است.', 'taraz-gheymat' )
		);
	}

	/**
	 * Add a direct shortcut link on the WordPress Plugins page.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( array $links ): array {
		if ( ! current_user_can( Admin_Page::CAPABILITY ) ) {
			return $links;
		}

		$url = admin_url( 'admin.php?page=' . Admin_Page::MENU_SLUG );

		$shortcut = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $url ),
			esc_html__( 'ویرایشگر قیمت', 'taraz-gheymat' )
		);

		array_unshift( $links, $shortcut );

		return $links;
	}
}
