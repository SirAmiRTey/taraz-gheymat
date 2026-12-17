<?php
/**
 * REST API controller for TarazGheymat (`taraz-gheymat/v1`).
 *
 * Enforces authentication, `manage_woocommerce` capability, and explicit
 * `X-WP-Nonce` verification on every single endpoint.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class REST_Controller
 */
class REST_Controller extends \WP_REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'taraz-gheymat/v1';

	/**
	 * Product repository.
	 *
	 * @var Product_Repository
	 */
	private $products;

	/**
	 * History repository.
	 *
	 * @var History_Repository
	 */
	private $history;

	/**
	 * Batch processor.
	 *
	 * @var Batch_Processor
	 */
	private $processor;

	/**
	 * Constructor.
	 *
	 * @param Product_Repository $products  Product repository.
	 * @param History_Repository $history   History repository.
	 * @param Batch_Processor    $processor Batch processor.
	 */
	public function __construct(
		Product_Repository $products,
		History_Repository $history,
		Batch_Processor $processor
	) {
		$this->products  = $products;
		$this->history   = $history;
		$this->processor = $processor;
	}

	/**
	 * Register all 9 REST routes under `taraz-gheymat/v1`.
	 *
	 * @return void
	 */
	public function register_routes() {
		// 1. GET /products.
		register_rest_route(
			$this->namespace,
			'/products',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_products' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'search'       => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'category'     => array(
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'type'         => array(
							'type'              => 'string',
							'default'           => 'all',
							'enum'              => array( 'all', 'simple', 'variable' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'stock_status' => array(
							'type'              => 'string',
							'default'           => 'all',
							'enum'              => array( 'all', 'instock', 'outofstock', 'onbackorder' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'price_status' => array(
							'type'              => 'string',
							'default'           => 'all',
							'enum'              => array( 'all', 'has_price', 'empty_price', 'on_sale' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'sale_status'  => array(
							'type'              => 'string',
							'default'           => 'all',
							'enum'              => array( 'all', 'on_sale', 'not_on_sale' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'min_price'    => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'max_price'    => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'orderby'      => array(
							'type'              => 'string',
							'default'           => 'date',
							'enum'              => array( 'date', 'title', 'price', 'sku', 'modified' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'order'        => array(
							'type'              => 'string',
							'default'           => 'DESC',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'         => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page'     => array(
							'type'              => 'integer',
							'default'           => 25,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 2. GET /products/{id}/variations.
		register_rest_route(
			$this->namespace,
			'/products/(?P<id>\d+)/variations',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_product_variations' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 3. POST /products/{id}/quick-price.
		register_rest_route(
			$this->namespace,
			'/products/(?P<id>\d+)/quick-price',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'quick_update_price' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 4. POST /bulk/preview.
		register_rest_route(
			$this->namespace,
			'/bulk/preview',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_preview' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// 5. POST /bulk/start.
		register_rest_route(
			$this->namespace,
			'/bulk/start',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_start' ),
					'permission_callback' => array( $this, 'check_permissions' ),
				),
			)
		);

		// 6. POST /bulk/chunk.
		register_rest_route(
			$this->namespace,
			'/bulk/chunk',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk_chunk' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'job_id'      => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'chunk_index' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 7. GET /history.
		register_rest_route(
			$this->namespace,
			'/history',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_history' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'status'   => array(
							'type'              => 'string',
							'default'           => 'all',
							'enum'              => array( 'all', 'in_progress', 'applied', 'reverted' ),
							'sanitize_callback' => 'sanitize_key',
						),
						'page'     => array(
							'type'              => 'integer',
							'default'           => 1,
							'sanitize_callback' => 'absint',
						),
						'per_page' => array(
							'type'              => 'integer',
							'default'           => 20,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 8. GET /history/{id}.
		register_rest_route(
			$this->namespace,
			'/history/(?P<id>\d+)',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_history_detail' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		// 9. POST /history/{id}/rollback.
		register_rest_route(
			$this->namespace,
			'/history/(?P<id>\d+)/rollback',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rollback_history' ),
					'permission_callback' => array( $this, 'check_permissions' ),
					'args'                => array(
						'id'     => array(
							'required'          => true,
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'offset' => array(
							'type'              => 'integer',
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'limit'  => array(
							'type'              => 'integer',
							'default'           => Batch_Processor::CHUNK_SIZE,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Permission callback enforced on all endpoints.
	 *
	 * Requires logged-in user with `manage_woocommerce` capability AND a valid
	 * `X-WP-Nonce` header verified against `wp_rest` to guarantee CSRF protection.
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return bool|\WP_Error
	 */
	public function check_permissions( \WP_REST_Request $request ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_woocommerce' ) ) {
			return new \WP_Error(
				'tz_gheymat_forbidden',
				__( 'شما مجوز دسترسی به ویرایشگر گروهی قیمت را ندارید.', 'taraz-gheymat' ),
				array( 'status' => is_user_logged_in() ? 403 : 401 )
			);
		}

		$nonce = $request->get_header( 'x_wp_nonce' );
		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( empty( $nonce ) || ! wp_verify_nonce( sanitize_text_field( (string) $nonce ), 'wp_rest' ) ) {
			return new \WP_Error(
				'tz_gheymat_invalid_nonce',
				__( 'توکن امنیتی نامعتبر یا منقضی است. لطفاً صفحه را بازنشانی (Refresh) کنید.', 'taraz-gheymat' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Handle `GET /products`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public function get_products( \WP_REST_Request $request ) {
		$args = array(
			'search'       => (string) $request->get_param( 'search' ),
			'category'     => (int) $request->get_param( 'category' ),
			'type'         => (string) $request->get_param( 'type' ),
			'stock_status' => (string) $request->get_param( 'stock_status' ),
			'price_status' => (string) $request->get_param( 'price_status' ),
			'sale_status'  => (string) $request->get_param( 'sale_status' ),
			'min_price'    => (string) $request->get_param( 'min_price' ),
			'max_price'    => (string) $request->get_param( 'max_price' ),
			'orderby'      => (string) $request->get_param( 'orderby' ),
			'order'        => (string) $request->get_param( 'order' ),
			'page'         => (int) $request->get_param( 'page' ),
			'per_page'     => (int) $request->get_param( 'per_page' ),
		);

		$result                  = $this->products->query_products( $args );
		$result['history_count'] = $this->history->count_batches();

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `GET /products/{id}/variations`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_product_variations( \WP_REST_Request $request ) {
		$parent_id = absint( $request->get_param( 'id' ) );
		$result    = $this->products->get_variations( $parent_id );

		if ( null === $result ) {
			return new \WP_Error(
				'tz_gheymat_variable_not_found',
				__( 'محصول متغیر مورد نظر یافت نشد.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `POST /products/{id}/quick-price`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function quick_update_price( \WP_REST_Request $request ) {
		$product_id = absint( $request->get_param( 'id' ) );
		$body       = $this->get_json_body( $request );

		$result = $this->processor->quick_update( $product_id, $body, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `POST /bulk/preview`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_preview( \WP_REST_Request $request ) {
		$body      = $this->get_json_body( $request );
		$selection = isset( $body['selection'] ) && is_array( $body['selection'] ) ? $body['selection'] : array();
		$rule      = isset( $body['rule'] ) && is_array( $body['rule'] ) ? $body['rule'] : array();
		$limit     = isset( $body['limit'] ) ? absint( $body['limit'] ) : Batch_Processor::DEFAULT_PREVIEW_LIMIT;

		$result = $this->processor->preview( $selection, $rule, $limit );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `POST /bulk/start`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_start( \WP_REST_Request $request ) {
		$body      = $this->get_json_body( $request );
		$selection = isset( $body['selection'] ) && is_array( $body['selection'] ) ? $body['selection'] : array();
		$rule      = isset( $body['rule'] ) && is_array( $body['rule'] ) ? $body['rule'] : array();

		$result = $this->processor->start_job( $selection, $rule, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `POST /bulk/chunk`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function bulk_chunk( \WP_REST_Request $request ) {
		$job_id      = sanitize_key( (string) $request->get_param( 'job_id' ) );
		$chunk_index = absint( $request->get_param( 'chunk_index' ) );

		$result = $this->processor->process_chunk( $job_id, $chunk_index, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Handle `GET /history`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public function get_history( \WP_REST_Request $request ) {
		$args = array(
			'status'   => (string) $request->get_param( 'status' ),
			'page'     => (int) $request->get_param( 'page' ),
			'per_page' => (int) $request->get_param( 'per_page' ),
		);

		return rest_ensure_response( $this->history->list_batches( $args ) );
	}

	/**
	 * Handle `GET /history/{id}`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_history_detail( \WP_REST_Request $request ) {
		$history_id = absint( $request->get_param( 'id' ) );
		$record     = $this->history->get_batch( $history_id );

		if ( null === $record ) {
			return new \WP_Error(
				'tz_gheymat_history_not_found',
				__( 'رکورد تاریخچه مورد نظر یافت نشد.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		return rest_ensure_response( $record );
	}

	/**
	 * Handle `POST /history/{id}/rollback`.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rollback_history( \WP_REST_Request $request ) {
		$history_id = absint( $request->get_param( 'id' ) );
		$offset     = absint( $request->get_param( 'offset' ) );
		$limit      = absint( $request->get_param( 'limit' ) );
		if ( $limit <= 0 ) {
			$limit = Batch_Processor::CHUNK_SIZE;
		}

		$result = $this->processor->rollback_chunk( $history_id, $offset, $limit, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Safely retrieve decoded JSON body (falling back to request params).
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return array
	 */
	private function get_json_body( \WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		if ( is_array( $json ) && ! empty( $json ) ) {
			return $json;
		}

		$params = $request->get_params();
		return is_array( $params ) ? $params : array();
	}
}
