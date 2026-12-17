<?php
/**
 * WooCommerce product query, target ID resolution, and CRUD update repository.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Product_Repository
 */
class Product_Repository {

	/**
	 * Allowed post statuses for editable WooCommerce products.
	 *
	 * @var string[]
	 */
	const EDITABLE_STATUSES = array( 'publish', 'private', 'draft', 'pending' );

	/**
	 * Pure static helper: flatten variable parent selections into child variation IDs,
	 * merge with individual selections, subtract exclusions, and deduplicate.
	 *
	 * Guarantees ZERO duplicate IDs and ZERO parent variable IDs in the final list.
	 * Zero WordPress runtime dependency so CLI unit tests can call directly.
	 *
	 * @param array $selected_items_with_children Map of [ parent_variable_id => int[] child_variation_ids ].
	 * @param array $individual_ids               Individually selected simple product and/or variation IDs.
	 * @param array $excluded_ids                 Excluded product/variation/parent IDs.
	 * @return int[] Deduplicated flat array of target simple/variation IDs.
	 */
	public static function flatten_and_deduplicate_ids(
		array $selected_items_with_children,
		array $individual_ids,
		array $excluded_ids
	): array {
		$excluded_lookup = array();
		foreach ( $excluded_ids as $ex_id ) {
			$clean_ex = abs( (int) $ex_id );
			if ( $clean_ex > 0 ) {
				$excluded_lookup[ $clean_ex ] = true;
			}
		}

		$parent_lookup = array();
		$merged        = array();

		// 1. Expand all selected parent variable IDs into their child variation IDs.
		foreach ( $selected_items_with_children as $parent_id => $children ) {
			$clean_parent = abs( (int) $parent_id );
			if ( $clean_parent <= 0 ) {
				continue;
			}
			$parent_lookup[ $clean_parent ] = true;

			// If parent itself is excluded, skip its expanded children (individual inclusions still handled below).
			if ( isset( $excluded_lookup[ $clean_parent ] ) ) {
				continue;
			}

			if ( is_array( $children ) ) {
				foreach ( $children as $child_id ) {
					$clean_child = abs( (int) $child_id );
					if ( $clean_child > 0 ) {
						$merged[] = $clean_child;
					}
				}
			}
		}

		// 2. Merge with individually selected simple product and variation IDs.
		foreach ( $individual_ids as $ind_id ) {
			$clean_ind = abs( (int) $ind_id );
			if ( $clean_ind <= 0 ) {
				continue;
			}
			// Never keep a parent variable ID in the final list.
			if ( isset( $parent_lookup[ $clean_ind ] ) ) {
				continue;
			}
			$merged[] = $clean_ind;
		}

		// 3. Subtract excluded IDs and strip any parent variable IDs.
		$filtered = array();
		foreach ( $merged as $id ) {
			if ( $id <= 0 ) {
				continue;
			}
			if ( isset( $excluded_lookup[ $id ] ) || isset( $parent_lookup[ $id ] ) ) {
				continue;
			}
			$filtered[] = $id;
		}

		// 4. Deduplicate and re-index cleanly.
		return array_values( array_unique( $filtered ) );
	}

	/**
	 * Resolve a selection payload into a deduplicated flat list of editable
	 * simple product and variation IDs (zero parent variable IDs).
	 *
	 * @param array $selection Selection payload: mode, ids, excluded_ids, filters.
	 * @return int[]
	 */
	public function resolve_target_ids( array $selection ): array {
		$mode = isset( $selection['mode'] ) ? sanitize_key( (string) $selection['mode'] ) : 'selected';

		$excluded_ids = array();
		if ( ! empty( $selection['excluded_ids'] ) && is_array( $selection['excluded_ids'] ) ) {
			$excluded_ids = array_values( array_filter( array_map( 'absint', $selection['excluded_ids'] ) ) );
		}

		if ( 'all_filtered' === $mode ) {
			$filters     = isset( $selection['filters'] ) && is_array( $selection['filters'] )
				? $selection['filters']
				: array();
			$raw_ids     = $this->query_all_matching_ids( $filters );
		} else {
			$raw_ids = ! empty( $selection['ids'] ) && is_array( $selection['ids'] )
				? array_values( array_filter( array_map( 'absint', $selection['ids'] ) ) )
				: array();
		}

		if ( empty( $raw_ids ) ) {
			return array();
		}

		// Inspect both raw selected IDs and excluded IDs to discover any variable parents.
		$all_to_inspect  = array_values( array_unique( array_merge( $raw_ids, $excluded_ids ) ) );
		$variable_ids    = $this->filter_variable_product_ids( $all_to_inspect );
		$variable_lookup = array_fill_keys( $variable_ids, true );

		$children_map = array();
		if ( ! empty( $variable_ids ) ) {
			$children_map = $this->get_variation_ids_for_parents( $variable_ids );
		}

		// Ensure every detected variable parent exists as a key in $selected_items_with_children.
		$selected_with_children = array();
		foreach ( $variable_ids as $var_id ) {
			$selected_with_children[ $var_id ] = isset( $children_map[ $var_id ] )
				? $children_map[ $var_id ]
				: array();
		}

		// Only include children for variable parents that were actually selected (not merely excluded).
		$raw_lookup = array_fill_keys( $raw_ids, true );
		foreach ( $selected_with_children as $var_id => $children ) {
			if ( ! isset( $raw_lookup[ $var_id ] ) ) {
				// Not selected; keep key with empty array so parent ID is guaranteed excluded.
				$selected_with_children[ $var_id ] = array();
			}
		}

		$individual_ids = array();
		foreach ( $raw_ids as $id ) {
			if ( ! isset( $variable_lookup[ $id ] ) ) {
				$individual_ids[] = $id;
			}
		}

		$flat_ids = self::flatten_and_deduplicate_ids(
			$selected_with_children,
			$individual_ids,
			$excluded_ids
		);

		if ( empty( $flat_ids ) ) {
			return array();
		}

		// Final safeguard: confirm every remaining ID is an existing editable simple product or variation.
		return $this->filter_editable_leaf_ids( $flat_ids );
	}

	/**
	 * Query paginated WooCommerce products with rich filtering and sorting.
	 *
	 * Uses 100% $wpdb->prepare() for all SQL statements.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	public function query_products( array $args = array() ): array {
		global $wpdb;

		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$per_page = isset( $args['per_page'] ) ? absint( $args['per_page'] ) : 25;
		if ( ! in_array( $per_page, array( 25, 50, 100 ), true ) ) {
			$per_page = min( 100, max( 10, $per_page ) );
		}
		$offset = ( $page - 1 ) * $per_page;

		$built = $this->build_filter_sql_parts( $args );
		$joins = $built['joins'];
		$where = $built['where'];
		$vals  = $built['values'];

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'date';
		$order   = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$order_join = '';
		switch ( $orderby ) {
			case 'title':
				$order_sql = "p.post_title {$order}, p.ID {$order}";
				break;
			case 'sku':
				$order_join = " LEFT JOIN {$wpdb->postmeta} AS pm_sort_sku ON (p.ID = pm_sort_sku.post_id AND pm_sort_sku.meta_key = '_sku')";
				$order_sql  = "COALESCE(pm_sort_sku.meta_value, '') {$order}, p.ID {$order}";
				break;
			case 'price':
				$order_join = " LEFT JOIN {$wpdb->postmeta} AS pm_sort_price ON (p.ID = pm_sort_price.post_id AND pm_sort_price.meta_key = '_price')";
				$order_sql  = "CASE WHEN pm_sort_price.meta_value IS NULL OR pm_sort_price.meta_value = '' THEN 1 ELSE 0 END ASC, CAST(pm_sort_price.meta_value AS DECIMAL(20,4)) {$order}, p.ID {$order}";
				break;
			case 'modified':
				$order_sql = "p.post_modified {$order}, p.ID {$order}";
				break;
			case 'date':
			default:
				$order_sql = "p.post_date {$order}, p.ID {$order}";
				break;
		}

		$where_clause = implode( ' AND ', $where );

		// Count total matching products.
		$count_sql = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} AS p {$joins} WHERE {$where_clause}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $vals ) );

		// Fetch current page product IDs.
		$id_sql    = "SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p {$joins} {$order_join} WHERE {$where_clause} ORDER BY {$order_sql} LIMIT %d OFFSET %d";
		$id_values = array_merge( $vals, array( $per_page, $offset ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$post_ids = $wpdb->get_col( $wpdb->prepare( $id_sql, $id_values ) );
		$post_ids = array_map( 'absint', is_array( $post_ids ) ? $post_ids : array() );

		$items = array();
		if ( ! empty( $post_ids ) ) {
			_prime_post_caches( $post_ids, true, true );
			foreach ( $post_ids as $pid ) {
				$formatted = $this->format_product_row( $pid );
				if ( null !== $formatted ) {
					$items[] = $formatted;
				}
			}
		}

		$total_pages = ( $total > 0 ) ? (int) ceil( $total / $per_page ) : 0;

		return array(
			'items'           => $items,
			'total'           => $total,
			'total_pages'     => $total_pages,
			'page'            => $page,
			'per_page'        => $per_page,
			'categories_tree' => $this->get_categories_tree(),
		);
	}

	/**
	 * Get all variations of a variable parent product formatted for the UI sub-rows.
	 *
	 * @param int $parent_id Parent variable product ID.
	 * @return array|null Null if parent is not a valid variable product.
	 */
	public function get_variations( int $parent_id ): ?array {
		$parent = wc_get_product( $parent_id );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return null;
		}

		$variation_ids_map = $this->get_variation_ids_for_parents( array( $parent_id ) );
		$variation_ids     = isset( $variation_ids_map[ $parent_id ] ) ? $variation_ids_map[ $parent_id ] : array();

		if ( ! empty( $variation_ids ) ) {
			_prime_post_caches( $variation_ids, false, true );
		}

		$variations = array();
		foreach ( $variation_ids as $vid ) {
			$variation = wc_get_product( $vid );
			if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
				continue;
			}

			$attrs       = $this->extract_variation_attributes( $variation );
			$attr_labels = array();
			foreach ( $attrs as $attr ) {
				$attr_labels[] = $attr['value'];
			}

			$regular_price = (string) $variation->get_regular_price();
			$sale_price    = (string) $variation->get_sale_price();

			$variations[] = array(
				'id'               => (int) $variation->get_id(),
				'parent_id'        => $parent_id,
				'title'            => (string) $variation->get_name(),
				'sku'              => (string) $variation->get_sku(),
				'type'             => 'variation',
				'attributes'       => $attrs,
				'attributes_label' => implode( ' / ', $attr_labels ),
				'stock_status'     => (string) $variation->get_stock_status(),
				'stock_quantity'   => $variation->get_stock_quantity(),
				'regular_price'    => $regular_price,
				'sale_price'       => $sale_price,
				'is_on_sale'       => ( '' !== $sale_price && '' !== $regular_price && (float) $sale_price < (float) $regular_price ),
				'has_empty_price'  => ( '' === $regular_price ),
			);
		}

		return array(
			'parent_id'    => $parent_id,
			'parent_title' => (string) $parent->get_name(),
			'variations'   => $variations,
			'total'        => count( $variations ),
		);
	}

	/**
	 * Build hierarchical product categories tree with depth for dropdowns.
	 *
	 * @return array
	 */
	public function get_categories_tree(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$flat = array();
		$this->walk_category_tree( $by_parent, 0, 0, $flat );

		return $flat;
	}

	/**
	 * Read a lightweight price snapshot for a simple product or variation.
	 *
	 * @param int $product_id Simple product or variation ID.
	 * @return array|null
	 */
	public function get_product_snapshot( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		$type = (string) $product->get_type();
		if ( 'variable' === $type ) {
			return null;
		}

		return array(
			'id'          => (int) $product->get_id(),
			'parent_id'   => (int) $product->get_parent_id(),
			'title'       => (string) $product->get_name(),
			'sku'         => (string) $product->get_sku(),
			'type'        => $type,
			'old_regular' => (string) $product->get_regular_price(),
			'old_sale'    => (string) $product->get_sale_price(),
		);
	}

	/**
	 * Build min/max price summary for a variable parent after variation updates.
	 *
	 * @param int $parent_id Variable product ID.
	 * @return array|null
	 */
	public function get_variable_parent_summary( int $parent_id ): ?array {
		if ( $parent_id <= 0 ) {
			return null;
		}

		$parent = wc_get_product( $parent_id );
		if ( ! $parent || ! $parent->is_type( 'variable' ) ) {
			return null;
		}

		$prices = $this->get_variable_price_bounds( $parent );

		return array(
			'id'          => $parent_id,
			'price_min'   => $prices['price_min'],
			'price_max'   => $prices['price_max'],
			'regular_min' => $prices['regular_min'],
			'regular_max' => $prices['regular_max'],
			'sale_min'    => $prices['sale_min'],
			'sale_max'    => $prices['sale_max'],
			'is_on_sale'  => $prices['is_on_sale'],
		);
	}

	/**
	 * Update a single simple product or variation using official WooCommerce CRUD.
	 *
	 * Whenever `clear_sale_dates` is true or `new_sale === ''`,
	 * clears both scheduled sale dates (`date_on_sale_from`, `date_on_sale_to`)
	 * before `$product->save()`.
	 *
	 * @param int    $product_id       Simple product or variation ID.
	 * @param string $new_regular      New regular price string ('' for empty).
	 * @param string $new_sale         New sale price string ('' for empty).
	 * @param bool   $clear_sale_dates Whether to clear scheduled sale dates.
	 * @return array|\WP_Error Snapshot of the change or WP_Error on failure.
	 */
	public function update_product_price(
		int $product_id,
		string $new_regular,
		string $new_sale,
		bool $clear_sale_dates = false
	) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new \WP_Error(
				'tz_gheymat_product_not_found',
				__( 'محصول مورد نظر یافت نشد.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		if ( $product->is_type( 'variable' ) ) {
			return new \WP_Error(
				'tz_gheymat_invalid_product_type',
				__( 'تغییر قیمت مستقیم برای محصول متغیر والد مجاز نیست؛ لطفاً متغیرها را ویرایش کنید.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		$old_regular = (string) $product->get_regular_price();
		$old_sale    = (string) $product->get_sale_price();

		$product->set_regular_price( $new_regular );
		$product->set_sale_price( $new_sale );

		if ( $clear_sale_dates || '' === $new_sale ) {
			$product->set_date_on_sale_from( '' );
			$product->set_date_on_sale_to( '' );
		}

		$product->save();

		wc_delete_product_transients( $product_id );
		clean_post_cache( $product_id );

		/**
		 * Fires after a product or variation price is updated by TarazGheymat.
		 *
		 * @param int         $product_id  Updated product/variation ID.
		 * @param string      $old_regular Previous regular price.
		 * @param string      $new_regular New regular price.
		 * @param string      $old_sale    Previous sale price.
		 * @param string      $new_sale    New sale price.
		 * @param \WC_Product $product     Updated WooCommerce product object.
		 */
		do_action(
			'tz_gheymat_after_product_price_updated',
			$product_id,
			$old_regular,
			$new_regular,
			$old_sale,
			$new_sale,
			$product
		);

		return array(
			'id'          => $product_id,
			'parent_id'   => (int) $product->get_parent_id(),
			'title'       => (string) $product->get_name(),
			'sku'         => (string) $product->get_sku(),
			'old_regular' => $old_regular,
			'new_regular' => (string) $product->get_regular_price(),
			'old_sale'    => $old_sale,
			'new_sale'    => (string) $product->get_sale_price(),
		);
	}

	/**
	 * Sync variable parent min/max prices and clear their transients.
	 *
	 * @param int[] $parent_ids List of parent variable product IDs.
	 * @return void
	 */
	public function sync_parent_variables( array $parent_ids ): void {
		$unique_parents = array_values( array_unique( array_filter( array_map( 'absint', $parent_ids ) ) ) );

		foreach ( $unique_parents as $parent_id ) {
			if ( class_exists( '\\WC_Product_Variable' ) ) {
				\WC_Product_Variable::sync( $parent_id );
			}
			wc_delete_product_transients( $parent_id );
			clean_post_cache( $parent_id );
		}
	}

	/**
	 * Trigger third-party page cache purge hooks (LiteSpeed, WP Rocket) for updated products.
	 *
	 * @param int[] $post_ids Updated product/parent IDs.
	 * @return void
	 */
	public function purge_page_caches( array $post_ids ): void {
		$unique_ids = array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );

		foreach ( $unique_ids as $post_id ) {
			if ( defined( 'LSCWP_V' ) ) {
				do_action( 'litespeed_purge_post', $post_id );
			}
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $post_id );
			}
		}
	}

	/**
	 * Query all matching product IDs for `mode = all_filtered`.
	 *
	 * @param array $filters Filter array.
	 * @return int[]
	 */
	private function query_all_matching_ids( array $filters ): array {
		global $wpdb;

		$built        = $this->build_filter_sql_parts( $filters );
		$joins        = $built['joins'];
		$where_clause = implode( ' AND ', $built['where'] );
		$vals         = $built['values'];

		$sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} AS p {$joins} WHERE {$where_clause} ORDER BY p.ID ASC";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $vals ) );

		return array_values( array_filter( array_map( 'absint', is_array( $ids ) ? $ids : array() ) ) );
	}

	/**
	 * Build safe parameterized JOIN / WHERE SQL fragments for product filtering.
	 *
	 * Every single user value is bound strictly through `$wpdb->prepare()` placeholders.
	 *
	 * @param array $args Filter arguments.
	 * @return array{joins:string,where:string[],values:array}
	 */
	private function build_filter_sql_parts( array $args ): array {
		global $wpdb;

		$joins  = array();
		$where  = array();
		$values = array();

		$status_placeholders = implode( ', ', array_fill( 0, count( self::EDITABLE_STATUSES ), '%s' ) );
		$where[]             = "p.post_type = %s AND p.post_status IN ({$status_placeholders})";
		$values[]            = 'product';
		foreach ( self::EDITABLE_STATUSES as $st ) {
			$values[] = $st;
		}

		// Product type filter (default: simple + variable).
		$type          = isset( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : 'all';
		$allowed_types = ( 'simple' === $type )
			? array( 'simple' )
			: ( ( 'variable' === $type ) ? array( 'variable' ) : array( 'simple', 'variable' ) );

		$type_placeholders = implode( ', ', array_fill( 0, count( $allowed_types ), '%s' ) );
		$joins[]           = "INNER JOIN {$wpdb->term_relationships} AS tr_type ON (p.ID = tr_type.object_id)";
		$joins[]           = "INNER JOIN {$wpdb->term_taxonomy} AS tt_type ON (tr_type.term_taxonomy_id = tt_type.term_taxonomy_id AND tt_type.taxonomy = 'product_type')";
		$joins[]           = "INNER JOIN {$wpdb->terms} AS t_type ON (tt_type.term_id = t_type.term_id)";
		$where[]           = "t_type.slug IN ({$type_placeholders})";
		foreach ( $allowed_types as $slug ) {
			$values[] = $slug;
		}

		// Search filter: title OR product ID OR product SKU OR child variation SKU.
		$search = isset( $args['search'] ) ? trim( sanitize_text_field( (string) $args['search'] ) ) : '';
		if ( '' !== $search ) {
			$like       = '%' . $wpdb->esc_like( $search ) . '%';
			$id_clean   = ltrim( $search, "# \t" );
			$id_numeric = Price_Calculator::normalize_number( $id_clean );
			$search_id  = ( null !== $id_numeric && $id_numeric > 0 && floor( $id_numeric ) === $id_numeric && preg_match( '/^[0-9۰-۹٠-٩]+$/u', $id_clean ) )
				? (int) $id_numeric
				: 0;

			$id_clause = '';
			if ( $search_id > 0 ) {
				$id_clause = 'p.ID = %d OR ';
				$values[]  = $search_id;
			}

			$where[]  = "(
				{$id_clause}p.post_title LIKE %s
				OR EXISTS (
					SELECT 1 FROM {$wpdb->postmeta} AS pm_s
					WHERE pm_s.post_id = p.ID AND pm_s.meta_key = '_sku' AND pm_s.meta_value LIKE %s
				)
				OR EXISTS (
					SELECT 1 FROM {$wpdb->posts} AS pv_s
					INNER JOIN {$wpdb->postmeta} AS pm_vs ON (pv_s.ID = pm_vs.post_id AND pm_vs.meta_key = '_sku')
					WHERE pv_s.post_parent = p.ID
					AND pv_s.post_type = 'product_variation'
					AND pv_s.post_status IN ('publish', 'private')
					AND pm_vs.meta_value LIKE %s
				)
			)";
			$values[] = $like;
			$values[] = $like;
			$values[] = $like;
		}

		// Category filter (includes subcategories).
		$category_id = isset( $args['category'] ) ? absint( $args['category'] ) : 0;
		if ( $category_id > 0 ) {
			$term_ids = array( $category_id );
			$children = get_term_children( $category_id, 'product_cat' );
			if ( ! is_wp_error( $children ) && is_array( $children ) ) {
				foreach ( $children as $child_term_id ) {
					$term_ids[] = absint( $child_term_id );
				}
			}
			$term_ids          = array_values( array_unique( array_filter( $term_ids ) ) );
			$cat_placeholders  = implode( ', ', array_fill( 0, count( $term_ids ), '%d' ) );
			$joins[]           = "INNER JOIN {$wpdb->term_relationships} AS tr_cat ON (p.ID = tr_cat.object_id)";
			$joins[]           = "INNER JOIN {$wpdb->term_taxonomy} AS tt_cat ON (tr_cat.term_taxonomy_id = tt_cat.term_taxonomy_id AND tt_cat.taxonomy = 'product_cat')";
			$where[]           = "tt_cat.term_id IN ({$cat_placeholders})";
			foreach ( $term_ids as $tid ) {
				$values[] = $tid;
			}
		}

		// Stock status filter.
		$stock_status = isset( $args['stock_status'] ) ? sanitize_key( (string) $args['stock_status'] ) : 'all';
		if ( in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$joins[]  = "INNER JOIN {$wpdb->postmeta} AS pm_stock ON (p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock_status')";
			$where[]  = 'pm_stock.meta_value = %s';
			$values[] = $stock_status;
		}

		// Price status filter (has_price | empty_price | on_sale).
		$price_status = isset( $args['price_status'] ) ? sanitize_key( (string) $args['price_status'] ) : 'all';
		if ( 'has_price' === $price_status ) {
			$where[]  = "EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS pm_hp
				WHERE pm_hp.post_id = p.ID AND pm_hp.meta_key = '_price' AND pm_hp.meta_value <> %s
			)";
			$values[] = '';
		} elseif ( 'empty_price' === $price_status ) {
			$where[]  = "NOT EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS pm_ep
				WHERE pm_ep.post_id = p.ID AND pm_ep.meta_key = '_price' AND pm_ep.meta_value <> %s
			)";
			$values[] = '';
		} elseif ( 'on_sale' === $price_status ) {
			$where[]  = $this->build_on_sale_exists_sql();
			$values[] = '';
			$values[] = '';
		}

		// Sale status filter (all | on_sale | not_on_sale).
		$sale_status = isset( $args['sale_status'] ) ? sanitize_key( (string) $args['sale_status'] ) : 'all';
		if ( 'on_sale' === $sale_status ) {
			$where[]  = $this->build_on_sale_exists_sql();
			$values[] = '';
			$values[] = '';
		} elseif ( 'not_on_sale' === $sale_status ) {
			$where[]  = 'NOT (' . $this->build_on_sale_exists_sql() . ')';
			$values[] = '';
			$values[] = '';
		}

		// Optional numeric min_price / max_price filters (supports Persian/Arabic digits).
		$min_price = isset( $args['min_price'] ) ? Price_Calculator::normalize_number( $args['min_price'] ) : null;
		if ( null !== $min_price && $min_price >= 0 ) {
			$where[]  = "EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS pm_minp
				WHERE pm_minp.post_id = p.ID
				AND pm_minp.meta_key = '_price'
				AND pm_minp.meta_value <> ''
				AND CAST(pm_minp.meta_value AS DECIMAL(20,4)) >= %f
			)";
			$values[] = $min_price;
		}

		$max_price = isset( $args['max_price'] ) ? Price_Calculator::normalize_number( $args['max_price'] ) : null;
		if ( null !== $max_price && $max_price >= 0 ) {
			$where[]  = "EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS pm_maxp
				WHERE pm_maxp.post_id = p.ID
				AND pm_maxp.meta_key = '_price'
				AND pm_maxp.meta_value <> ''
				AND CAST(pm_maxp.meta_value AS DECIMAL(20,4)) <= %f
			)";
			$values[] = $max_price;
		}

		return array(
			'joins'  => implode( ' ', $joins ),
			'where'  => $where,
			'values' => $values,
		);
	}

	/**
	 * SQL predicate matching products that have an active sale price
	 * (either on the product itself or on at least one child variation).
	 *
	 * Requires two `%s` empty-string bindings.
	 *
	 * @return string
	 */
	private function build_on_sale_exists_sql(): string {
		global $wpdb;

		return "(
			EXISTS (
				SELECT 1 FROM {$wpdb->postmeta} AS pm_sale
				WHERE pm_sale.post_id = p.ID
				AND pm_sale.meta_key = '_sale_price'
				AND pm_sale.meta_value <> %s
				AND CAST(pm_sale.meta_value AS DECIMAL(20,4)) > 0
			)
			OR EXISTS (
				SELECT 1 FROM {$wpdb->posts} AS pv_sale
				INNER JOIN {$wpdb->postmeta} AS pm_vsale ON (pv_sale.ID = pm_vsale.post_id AND pm_vsale.meta_key = '_sale_price')
				WHERE pv_sale.post_parent = p.ID
				AND pv_sale.post_type = 'product_variation'
				AND pv_sale.post_status IN ('publish', 'private')
				AND pm_vsale.meta_value <> %s
				AND CAST(pm_vsale.meta_value AS DECIMAL(20,4)) > 0
			)
		)";
	}

	/**
	 * Format a single top-level product row for the REST API response.
	 *
	 * @param int $product_id Product ID.
	 * @return array|null
	 */
	private function format_product_row( int $product_id ): ?array {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return null;
		}

		$type       = (string) $product->get_type();
		$image_id   = $product->get_image_id();
		$thumbnail  = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';
		$categories = array();

		$terms = get_the_terms( $product_id, 'product_cat' );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[] = array(
					'id'   => (int) $term->term_id,
					'name' => (string) $term->name,
				);
			}
		}

		$regular_price   = '';
		$sale_price      = '';
		$price_min       = '';
		$price_max       = '';
		$regular_min     = '';
		$regular_max     = '';
		$sale_min        = '';
		$sale_max        = '';
		$is_on_sale      = false;
		$has_empty_price = false;
		$variation_count = 0;

		if ( 'variable' === $type ) {
			$bounds          = $this->get_variable_price_bounds( $product );
			$price_min       = $bounds['price_min'];
			$price_max       = $bounds['price_max'];
			$regular_min     = $bounds['regular_min'];
			$regular_max     = $bounds['regular_max'];
			$sale_min        = $bounds['sale_min'];
			$sale_max        = $bounds['sale_max'];
			$is_on_sale      = $bounds['is_on_sale'];
			$has_empty_price = ( '' === $regular_min && '' === $price_min );
			$variation_count = $bounds['variation_count'];
		} else {
			$regular_price   = (string) $product->get_regular_price();
			$sale_price      = (string) $product->get_sale_price();
			$effective       = '' !== $sale_price ? $sale_price : $regular_price;
			$price_min       = $effective;
			$price_max       = $effective;
			$regular_min     = $regular_price;
			$regular_max     = $regular_price;
			$sale_min        = $sale_price;
			$sale_max        = $sale_price;
			$is_on_sale      = ( '' !== $sale_price && '' !== $regular_price && (float) $sale_price < (float) $regular_price );
			$has_empty_price = ( '' === $regular_price );
		}

		return array(
			'id'              => $product_id,
			'parent_id'       => 0,
			'title'           => (string) $product->get_name(),
			'sku'             => (string) $product->get_sku(),
			'type'            => $type,
			'thumbnail'       => $thumbnail,
			'edit_url'        => (string) get_edit_post_link( $product_id, 'raw' ),
			'permalink'       => (string) get_permalink( $product_id ),
			'categories'      => $categories,
			'stock_status'    => (string) $product->get_stock_status(),
			'stock_quantity'  => $product->get_stock_quantity(),
			'regular_price'   => $regular_price,
			'sale_price'      => $sale_price,
			'price_min'       => $price_min,
			'price_max'       => $price_max,
			'regular_min'     => $regular_min,
			'regular_max'     => $regular_max,
			'sale_min'        => $sale_min,
			'sale_max'        => $sale_max,
			'is_on_sale'      => $is_on_sale,
			'has_empty_price' => $has_empty_price,
			'variation_count' => $variation_count,
		);
	}

	/**
	 * Compute min/max prices and variation count for a variable product.
	 *
	 * @param \WC_Product $parent Variable product instance.
	 * @return array
	 */
	private function get_variable_price_bounds( \WC_Product $parent ): array {
		$prices = method_exists( $parent, 'get_variation_prices' )
			? $parent->get_variation_prices( false )
			: array();

		$effective_prices = isset( $prices['price'] ) && is_array( $prices['price'] )
			? array_filter( $prices['price'], array( $this, 'is_non_empty_price_value' ) )
			: array();
		$regular_prices   = isset( $prices['regular_price'] ) && is_array( $prices['regular_price'] )
			? array_filter( $prices['regular_price'], array( $this, 'is_non_empty_price_value' ) )
			: array();
		$sale_prices      = array();

		if ( isset( $prices['sale_price'], $prices['regular_price'] ) && is_array( $prices['sale_price'] ) ) {
			foreach ( $prices['sale_price'] as $vid => $s_val ) {
				$r_val = isset( $prices['regular_price'][ $vid ] ) ? $prices['regular_price'][ $vid ] : '';
				if ( '' !== (string) $s_val && '' !== (string) $r_val && (float) $s_val < (float) $r_val ) {
					$sale_prices[ $vid ] = $s_val;
				}
			}
		}

		$children = method_exists( $parent, 'get_children' ) ? $parent->get_children() : array();

		return array(
			'price_min'       => ! empty( $effective_prices ) ? (string) reset( $effective_prices ) : '',
			'price_max'       => ! empty( $effective_prices ) ? (string) end( $effective_prices ) : '',
			'regular_min'     => ! empty( $regular_prices ) ? (string) reset( $regular_prices ) : '',
			'regular_max'     => ! empty( $regular_prices ) ? (string) end( $regular_prices ) : '',
			'sale_min'        => ! empty( $sale_prices ) ? (string) reset( $sale_prices ) : '',
			'sale_max'        => ! empty( $sale_prices ) ? (string) end( $sale_prices ) : '',
			'is_on_sale'      => ! empty( $sale_prices ),
			'variation_count' => is_array( $children ) ? count( $children ) : 0,
		);
	}

	/**
	 * Callback to check whether a price string is non-empty.
	 *
	 * @param mixed $val Price value.
	 * @return bool
	 */
	private function is_non_empty_price_value( $val ): bool {
		return ( '' !== (string) $val && null !== $val );
	}

	/**
	 * Identify which IDs in a list are variable parent products.
	 *
	 * @param int[] $ids Candidate IDs.
	 * @return int[]
	 */
	private function filter_variable_product_ids( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "SELECT DISTINCT tr.object_id
			FROM {$wpdb->term_relationships} AS tr
			INNER JOIN {$wpdb->term_taxonomy} AS tt ON (tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = 'product_type')
			INNER JOIN {$wpdb->terms} AS t ON (tt.term_id = t.term_id)
			WHERE t.slug = %s AND tr.object_id IN ({$placeholders})";

		$params = array_merge( array( 'variable' ), $ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );

		return array_values( array_filter( array_map( 'absint', is_array( $found ) ? $found : array() ) ) );
	}

	/**
	 * Fetch all editable child variation IDs grouped by parent variable product ID.
	 *
	 * @param int[] $parent_ids Variable parent product IDs.
	 * @return array<int,int[]>
	 */
	private function get_variation_ids_for_parents( array $parent_ids ): array {
		global $wpdb;

		$parent_ids = array_values( array_unique( array_filter( array_map( 'absint', $parent_ids ) ) ) );
		if ( empty( $parent_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $parent_ids ), '%d' ) );
		$sql          = "SELECT ID, post_parent
			FROM {$wpdb->posts}
			WHERE post_type = %s
			AND post_status IN (%s, %s)
			AND post_parent IN ({$placeholders})
			ORDER BY menu_order ASC, ID ASC";

		$params = array_merge( array( 'product_variation', 'publish', 'private' ), $parent_ids );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

		$map = array();
		foreach ( $parent_ids as $pid ) {
			$map[ $pid ] = array();
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$pid         = (int) $row->post_parent;
				$vid         = (int) $row->ID;
				$map[ $pid ][] = $vid;
			}
		}

		return $map;
	}

	/**
	 * Filter candidate leaf IDs to only valid, editable simple products and variations.
	 *
	 * @param int[] $ids Flat candidate IDs.
	 * @return int[]
	 */
	private function filter_editable_leaf_ids( array $ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$id_placeholders     = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$status_placeholders = implode( ', ', array_fill( 0, count( self::EDITABLE_STATUSES ), '%s' ) );

		$sql = "SELECT p.ID
			FROM {$wpdb->posts} AS p
			WHERE p.ID IN ({$id_placeholders})
			AND p.post_type IN (%s, %s)
			AND p.post_status IN ({$status_placeholders})
			AND NOT EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} AS tr
				INNER JOIN {$wpdb->term_taxonomy} AS tt ON (tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = 'product_type')
				INNER JOIN {$wpdb->terms} AS t ON (tt.term_id = t.term_id)
				WHERE tr.object_id = p.ID AND t.slug = %s
			)";

		$params = array_merge(
			$ids,
			array( 'product', 'product_variation' ),
			self::EDITABLE_STATUSES,
			array( 'variable' )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$valid = $wpdb->get_col( $wpdb->prepare( $sql, $params ) );
		$valid_lookup = array_fill_keys( array_map( 'absint', is_array( $valid ) ? $valid : array() ), true );

		// Preserve deterministic input ordering.
		$ordered = array();
		foreach ( $ids as $id ) {
			if ( isset( $valid_lookup[ $id ] ) ) {
				$ordered[] = $id;
			}
		}

		return $ordered;
	}

	/**
	 * Extract readable attribute name/value pairs for a variation.
	 *
	 * @param \WC_Product_Variation $variation Variation object.
	 * @return array
	 */
	private function extract_variation_attributes( $variation ): array {
		$result     = array();
		$attributes = method_exists( $variation, 'get_attributes' ) ? $variation->get_attributes() : array();

		if ( ! is_array( $attributes ) ) {
			return $result;
		}

		foreach ( $attributes as $attr_key => $attr_val ) {
			$label = wc_attribute_label( (string) $attr_key, $variation );
			$value = (string) $attr_val;

			if ( '' === $value ) {
				$value = __( 'همه مقادیر', 'taraz-gheymat' );
			} elseif ( 0 === strpos( (string) $attr_key, 'pa_' ) ) {
				$term = get_term_by( 'slug', $value, (string) $attr_key );
				if ( $term && ! is_wp_error( $term ) ) {
					$value = (string) $term->name;
				}
			}

			$result[] = array(
				'name'  => (string) $label,
				'value' => $value,
			);
		}

		return $result;
	}

	/**
	 * Recursively flatten category terms with depth metadata.
	 *
	 * @param array $by_parent Map of parent_id => WP_Term[].
	 * @param int   $parent_id Current parent ID.
	 * @param int   $depth     Current depth.
	 * @param array $flat      Accumulator passed by reference.
	 * @return void
	 */
	private function walk_category_tree( array $by_parent, int $parent_id, int $depth, array &$flat ): void {
		if ( empty( $by_parent[ $parent_id ] ) ) {
			return;
		}

		foreach ( $by_parent[ $parent_id ] as $term ) {
			$flat[] = array(
				'id'     => (int) $term->term_id,
				'name'   => (string) $term->name,
				'slug'   => (string) $term->slug,
				'parent' => (int) $term->parent,
				'depth'  => $depth,
				'count'  => (int) $term->count,
			);

			$this->walk_category_tree( $by_parent, (int) $term->term_id, $depth + 1, $flat );
		}
	}
}
