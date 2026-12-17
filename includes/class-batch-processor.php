<?php
/**
 * Chunked bulk execution, dry-run preview, inline quick-edit, and rollback engine.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Batch_Processor
 */
class Batch_Processor {

	/**
	 * Products processed per AJAX/REST chunk.
	 *
	 * @var int
	 */
	const CHUNK_SIZE = 20;

	/**
	 * Job transient time-to-live in seconds (30 minutes).
	 *
	 * @var int
	 */
	const JOB_TTL = 1800;

	/**
	 * Default maximum number of rows returned in dry-run preview.
	 *
	 * @var int
	 */
	const DEFAULT_PREVIEW_LIMIT = 100;

	/**
	 * Product repository instance.
	 *
	 * @var Product_Repository
	 */
	private $products;

	/**
	 * History repository instance.
	 *
	 * @var History_Repository
	 */
	private $history;

	/**
	 * Constructor.
	 *
	 * @param Product_Repository $products Product repository.
	 * @param History_Repository $history  History repository.
	 */
	public function __construct( Product_Repository $products, History_Repository $history ) {
		$this->products = $products;
		$this->history  = $history;
	}

	/**
	 * Execute a dry-run preview without modifying any WooCommerce product.
	 *
	 * Summary counters cover 100% of resolved target items; the returned `items`
	 * array is capped at `$limit` for fast UI rendering.
	 *
	 * @param array $selection Selection payload.
	 * @param array $rule      Pricing rule payload.
	 * @param int   $limit     Max preview rows to return.
	 * @return array|\WP_Error
	 */
	public function preview( array $selection, array $rule, int $limit = self::DEFAULT_PREVIEW_LIMIT ) {
		$validated = Price_Calculator::validate_rule( $rule );
		if ( ! $validated['valid'] ) {
			return new \WP_Error(
				'tz_gheymat_invalid_rule',
				$validated['error'],
				array( 'status' => 400 )
			);
		}

		$clean_rule = $validated['rule'];
		$target_ids = $this->products->resolve_target_ids( $selection );

		if ( empty( $target_ids ) ) {
			return new \WP_Error(
				'tz_gheymat_no_targets',
				__( 'هیچ محصول یا متغیری برای پیش‌نمایش انتخاب نشده است.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		$limit          = max( 1, min( 500, $limit ) );
		$decimals       = $this->get_price_decimals();
		$currency_label = $this->get_currency_label();

		$preview_items  = array();
		$will_update    = 0;
		$skipped        = 0;
		$warnings_count = 0;

		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $target_ids, false, true );
		}

		foreach ( $target_ids as $product_id ) {
			$snapshot = $this->products->get_product_snapshot( $product_id );
			if ( null === $snapshot ) {
				continue;
			}

			$calc = Price_Calculator::calculate_item( $snapshot, $clean_rule, $decimals );

			if ( 'update' === $calc['status'] ) {
				++$will_update;
			} else {
				++$skipped;
			}

			if ( ! empty( $calc['warnings'] ) ) {
				$warnings_count += count( $calc['warnings'] );
			}

			if ( count( $preview_items ) < $limit ) {
				unset( $calc['clear_sale_dates'] );
				$preview_items[] = $calc;
			}
		}

		$total_selected = $will_update + $skipped;

		return array(
			'rule_summary'  => Price_Calculator::describe_rule( $clean_rule, $currency_label ),
			'summary'       => array(
				'total_selected' => $total_selected,
				'will_update'    => $will_update,
				'skipped'        => $skipped,
				'warnings_count' => $warnings_count,
			),
			'truncated'     => ( $total_selected > $limit ),
			'preview_limit' => $limit,
			'items'         => $preview_items,
		);
	}

	/**
	 * Initialize an idempotent chunked bulk update job.
	 *
	 * Resolves all flat target IDs once, creates an `in_progress` history batch,
	 * and stores job state in a transient.
	 *
	 * @param array $selection Selection payload.
	 * @param array $rule      Pricing rule payload.
	 * @param int   $user_id   Current WordPress user ID.
	 * @return array|\WP_Error
	 */
	public function start_job( array $selection, array $rule, int $user_id ) {
		$validated = Price_Calculator::validate_rule( $rule );
		if ( ! $validated['valid'] ) {
			return new \WP_Error(
				'tz_gheymat_invalid_rule',
				$validated['error'],
				array( 'status' => 400 )
			);
		}

		$clean_rule = $validated['rule'];
		$target_ids = $this->products->resolve_target_ids( $selection );

		if ( empty( $target_ids ) ) {
			return new \WP_Error(
				'tz_gheymat_no_targets',
				__( 'هیچ محصولی برای اعمال تغییرات یافت نشد.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		$currency_label = $this->get_currency_label();
		$rule_summary   = Price_Calculator::describe_rule( $clean_rule, $currency_label );
		$batch_uid      = wp_generate_uuid4();
		$job_id         = $this->generate_job_id();

		$stored_rule = $clean_rule;
		unset( $stored_rule['_validated'] );

		$history_id = $this->history->create_batch(
			array(
				'batch_uid'      => $batch_uid,
				'operation_type' => 'bulk',
				'user_id'        => $user_id,
				'rule_summary'   => $rule_summary,
				'rule_payload'   => $stored_rule,
				'affected_count' => 0,
				'skipped_count'  => 0,
				'items'          => array(),
				'status'         => 'in_progress',
			)
		);

		if ( $history_id <= 0 ) {
			return new \WP_Error(
				'tz_gheymat_history_create_failed',
				__( 'خطا در ایجاد رکورد تاریخچه عملیات در پایگاه داده.', 'taraz-gheymat' ),
				array( 'status' => 500 )
			);
		}

		$total_items  = count( $target_ids );
		$total_chunks = (int) ceil( $total_items / self::CHUNK_SIZE );

		$job_state = array(
			'job_id'           => $job_id,
			'history_id'       => $history_id,
			'batch_uid'        => $batch_uid,
			'user_id'          => $user_id,
			'target_ids'       => $target_ids,
			'rule'             => $clean_rule,
			'chunk_size'       => self::CHUNK_SIZE,
			'total_items'      => $total_items,
			'total_chunks'     => $total_chunks,
			'completed_chunks' => array(),
			'processed_total'  => 0,
			'updated_total'    => 0,
			'skipped_total'    => 0,
		);

		set_transient( $this->transient_key( $job_id ), $job_state, self::JOB_TTL );

		return array(
			'job_id'       => $job_id,
			'history_id'   => $history_id,
			'batch_uid'    => $batch_uid,
			'rule_summary' => $rule_summary,
			'total_items'  => $total_items,
			'chunk_size'   => self::CHUNK_SIZE,
			'total_chunks' => $total_chunks,
		);
	}

	/**
	 * Process a single chunk of a bulk job with strict idempotency.
	 *
	 * If `chunk_index` has already been processed and cached in
	 * `completed_chunks`, immediately returns cached stats with
	 * `idempotent_replay = true` without re-mutating any product or history row.
	 *
	 * @param string $job_id      Job identifier.
	 * @param int    $chunk_index Zero-based chunk index.
	 * @param int    $user_id     Current WordPress user ID.
	 * @return array|\WP_Error
	 */
	public function process_chunk( string $job_id, int $chunk_index, int $user_id ) {
		$job_id = sanitize_key( $job_id );
		if ( '' === $job_id ) {
			return new \WP_Error(
				'tz_gheymat_invalid_job',
				__( 'شناسه عملیات نامعتبر است.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		$transient_key = $this->transient_key( $job_id );
		$job           = get_transient( $transient_key );

		if ( ! is_array( $job ) || empty( $job['history_id'] ) ) {
			return new \WP_Error(
				'tz_gheymat_job_not_found',
				__( 'عملیات گروهی یافت نشد یا زمان آن منقضی شده است.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		if ( (int) $job['user_id'] !== $user_id ) {
			return new \WP_Error(
				'tz_gheymat_job_forbidden',
				__( 'شما مجاز به اجرای این عملیات نیستید.', 'taraz-gheymat' ),
				array( 'status' => 403 )
			);
		}

		$total_chunks = (int) $job['total_chunks'];
		if ( $chunk_index < 0 || $chunk_index >= $total_chunks ) {
			return new \WP_Error(
				'tz_gheymat_invalid_chunk_index',
				__( 'شماره بسته پردازشی نامعتبر است.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		// Idempotency guard: replay cached chunk result without mutating products again.
		if ( isset( $job['completed_chunks'][ $chunk_index ] ) && is_array( $job['completed_chunks'][ $chunk_index ] ) ) {
			$cached                      = $job['completed_chunks'][ $chunk_index ];
			$cached['idempotent_replay'] = true;
			return $cached;
		}

		$chunk_size  = (int) $job['chunk_size'];
		$total_items = (int) $job['total_items'];
		$slice       = array_slice( $job['target_ids'], $chunk_index * $chunk_size, $chunk_size );
		$decimals    = $this->get_price_decimals();

		$recorded_items   = array();
		$parent_ids       = array();
		$cache_purge_ids  = array();
		$warnings         = array();
		$updated_in_chunk = 0;
		$skipped_in_chunk = 0;

		if ( ! empty( $slice ) && function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $slice, false, true );
		}

		foreach ( $slice as $product_id ) {
			$snapshot = $this->products->get_product_snapshot( (int) $product_id );
			if ( null === $snapshot ) {
				++$skipped_in_chunk;
				continue;
			}

			$calc = Price_Calculator::calculate_item( $snapshot, $job['rule'], $decimals );

			if ( ! empty( $calc['warnings'] ) ) {
				foreach ( $calc['warnings'] as $warn_msg ) {
					$warnings[] = sprintf( '%s: %s', $snapshot['title'], $warn_msg );
				}
			}

			if ( 'update' !== $calc['status'] ) {
				++$skipped_in_chunk;
				continue;
			}

			$updated = $this->products->update_product_price(
				(int) $product_id,
				$calc['new_regular'],
				$calc['new_sale'],
				(bool) $calc['clear_sale_dates']
			);

			if ( is_wp_error( $updated ) ) {
				++$skipped_in_chunk;
				$warnings[] = sprintf( '%s: %s', $snapshot['title'], $updated->get_error_message() );
				continue;
			}

			++$updated_in_chunk;
			$recorded_items[]  = $updated;
			$cache_purge_ids[] = (int) $product_id;

			if ( ! empty( $updated['parent_id'] ) ) {
				$parent_ids[]      = (int) $updated['parent_id'];
				$cache_purge_ids[] = (int) $updated['parent_id'];
			}
		}

		if ( ! empty( $parent_ids ) ) {
			$this->products->sync_parent_variables( $parent_ids );
		}

		if ( ! empty( $cache_purge_ids ) ) {
			$this->products->purge_page_caches( $cache_purge_ids );
		}

		$this->history->append_items( (int) $job['history_id'], $recorded_items, $skipped_in_chunk );

		$processed_in_chunk      = count( $slice );
		$job['processed_total']  = (int) $job['processed_total'] + $processed_in_chunk;
		$job['updated_total']    = (int) $job['updated_total'] + $updated_in_chunk;
		$job['skipped_total']    = (int) $job['skipped_total'] + $skipped_in_chunk;

		$completed_count = count( $job['completed_chunks'] ) + 1;
		$done            = ( $completed_count >= $total_chunks );
		$status          = $done ? 'applied' : 'in_progress';
		$progress_pct    = ( $total_items > 0 )
			? (int) min( 100, round( ( $job['processed_total'] / $total_items ) * 100 ) )
			: 100;

		$chunk_result = array(
			'job_id'             => $job_id,
			'history_id'         => (int) $job['history_id'],
			'chunk_index'        => $chunk_index,
			'total_chunks'       => $total_chunks,
			'processed_in_chunk' => $processed_in_chunk,
			'updated_in_chunk'   => $updated_in_chunk,
			'skipped_in_chunk'   => $skipped_in_chunk,
			'processed_total'    => (int) $job['processed_total'],
			'updated_total'      => (int) $job['updated_total'],
			'skipped_total'      => (int) $job['skipped_total'],
			'total_items'        => $total_items,
			'progress_pct'       => $progress_pct,
			'done'               => $done,
			'status'             => $status,
			'idempotent_replay'  => false,
			'warnings'           => array_slice( $warnings, 0, 20 ),
		);

		$job['completed_chunks'][ $chunk_index ] = $chunk_result;

		if ( $done ) {
			$this->history->mark_applied( (int) $job['history_id'] );
			delete_transient( $transient_key );
		} else {
			set_transient( $transient_key, $job, self::JOB_TTL );
		}

		return $chunk_result;
	}

	/**
	 * Execute a chunked rollback for a completed (`applied`) or interrupted (`in_progress`) batch.
	 *
	 * Allows rollback on both `applied` and `in_progress` batches
	 * that have at least one recorded product change. Blocks only `reverted` or empty batches.
	 *
	 * @param int $history_id History batch ID.
	 * @param int $offset     Start offset in items array.
	 * @param int $limit      Chunk size (default 20).
	 * @param int $user_id    Current WordPress user ID.
	 * @return array|\WP_Error
	 */
	public function rollback_chunk( int $history_id, int $offset, int $limit, int $user_id ) {
		$record = $this->history->get_batch( $history_id );
		if ( null === $record ) {
			return new \WP_Error(
				'tz_gheymat_history_not_found',
				__( 'رکورد تاریخچه مورد نظر یافت نشد.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		$batch = $record['batch'];
		$items = $record['items'];

		if ( 'reverted' === $batch['status'] ) {
			return new \WP_Error(
				'tz_gheymat_already_reverted',
				__( 'این عملیات قبلاً بازگردانی شده است.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		if ( ! History_Repository::is_rollback_allowed( $batch['status'], count( $items ) ) ) {
			return new \WP_Error(
				'tz_gheymat_nothing_to_rollback',
				__( 'هیچ تغییری در این رکورد برای بازگردانی وجود ندارد.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		$offset      = max( 0, $offset );
		$limit       = max( 1, min( 50, $limit ) );
		$total_items = count( $items );
		$slice       = array_slice( $items, $offset, $limit );

		$restored_in_chunk = 0;
		$failed_in_chunk   = 0;
		$parent_ids        = array();
		$cache_purge_ids   = array();

		foreach ( $slice as $item ) {
			$pid = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			if ( $pid <= 0 ) {
				++$failed_in_chunk;
				continue;
			}

			$old_regular = isset( $item['old_regular'] ) ? (string) $item['old_regular'] : '';
			$old_sale    = isset( $item['old_sale'] ) ? (string) $item['old_sale'] : '';

			$restored = $this->products->update_product_price(
				$pid,
				$old_regular,
				$old_sale,
				( '' === $old_sale )
			);

			if ( is_wp_error( $restored ) ) {
				++$failed_in_chunk;
				continue;
			}

			++$restored_in_chunk;
			$cache_purge_ids[] = $pid;

			if ( ! empty( $restored['parent_id'] ) ) {
				$parent_ids[]      = (int) $restored['parent_id'];
				$cache_purge_ids[] = (int) $restored['parent_id'];
			}
		}

		if ( ! empty( $parent_ids ) ) {
			$this->products->sync_parent_variables( $parent_ids );
		}

		if ( ! empty( $cache_purge_ids ) ) {
			$this->products->purge_page_caches( $cache_purge_ids );
		}

		$processed_total = min( $total_items, $offset + count( $slice ) );
		$done            = ( ( $offset + $limit ) >= $total_items );
		$status          = $batch['status'];

		if ( $done ) {
			$this->history->mark_reverted( $history_id, $user_id );
			$status = 'reverted';
		}

		$progress_pct = ( $total_items > 0 )
			? (int) min( 100, round( ( $processed_total / $total_items ) * 100 ) )
			: 100;

		return array(
			'history_id'        => $history_id,
			'offset'            => $offset,
			'limit'             => $limit,
			'restored_in_chunk' => $restored_in_chunk,
			'failed_in_chunk'   => $failed_in_chunk,
			'processed_total'   => $processed_total,
			'total_items'       => $total_items,
			'progress_pct'      => $progress_pct,
			'done'              => $done,
			'status'            => $status,
			'next_offset'       => $done ? $total_items : ( $offset + $limit ),
		);
	}

	/**
	 * Perform an inline single-product or variation quick price edit with history logging.
	 *
	 * @param int   $product_id Simple product or variation ID.
	 * @param array $payload    Payload containing optional `regular_price` and/or `sale_price`.
	 * @param int   $user_id    Current WordPress user ID.
	 * @return array|\WP_Error
	 */
	public function quick_update( int $product_id, array $payload, int $user_id ) {
		$snapshot = $this->products->get_product_snapshot( $product_id );
		if ( null === $snapshot ) {
			return new \WP_Error(
				'tz_gheymat_product_not_found',
				__( 'محصول یا متغیر مورد نظر یافت نشد یا قابلیت ویرایش مستقیم ندارد.', 'taraz-gheymat' ),
				array( 'status' => 404 )
			);
		}

		$decimals = $this->get_price_decimals();

		$has_reg_key  = array_key_exists( 'regular_price', $payload );
		$has_sale_key = array_key_exists( 'sale_price', $payload );

		if ( ! $has_reg_key && ! $has_sale_key ) {
			return new \WP_Error(
				'tz_gheymat_missing_price_fields',
				__( 'حداقل یکی از فیلدهای قیمت عادی یا فروش ویژه باید ارسال شود.', 'taraz-gheymat' ),
				array( 'status' => 400 )
			);
		}

		// Parse regular price.
		$new_reg_str = $snapshot['old_regular'];
		$new_reg_num = Price_Calculator::normalize_number( $new_reg_str );

		if ( $has_reg_key ) {
			$raw_reg = trim( (string) $payload['regular_price'] );
			if ( '' === $raw_reg ) {
				$new_reg_num = null;
				$new_reg_str = '';
			} else {
				$parsed_reg = Price_Calculator::normalize_number( $raw_reg );
				if ( null === $parsed_reg || $parsed_reg < 0 ) {
					return new \WP_Error(
						'tz_gheymat_invalid_regular_price',
						__( 'قیمت عادی واردشده نامعتبر است (نباید منفی باشد).', 'taraz-gheymat' ),
						array( 'status' => 400 )
					);
				}
				$new_reg_num = $parsed_reg;
				$new_reg_str = Price_Calculator::format_price( $parsed_reg, $decimals );
			}
		}

		// Parse sale price.
		$new_sale_str = $snapshot['old_sale'];
		$new_sale_num = Price_Calculator::normalize_number( $new_sale_str );

		if ( $has_sale_key ) {
			$raw_sale = trim( (string) $payload['sale_price'] );
			if ( '' === $raw_sale ) {
				$new_sale_num = null;
				$new_sale_str = '';
			} else {
				$parsed_sale = Price_Calculator::normalize_number( $raw_sale );
				if ( null === $parsed_sale || $parsed_sale <= 0 ) {
					return new \WP_Error(
						'tz_gheymat_invalid_sale_price',
						__( 'قیمت فروش ویژه باید عددی بزرگ‌تر از صفر باشد.', 'taraz-gheymat' ),
						array( 'status' => 400 )
					);
				}
				$new_sale_num = $parsed_sale;
				$new_sale_str = Price_Calculator::format_price( $parsed_sale, $decimals );
			}
		}

		$warnings         = array();
		$clear_sale_dates = ( '' === $new_sale_str );

		// Guard sale >= regular conflict.
		if ( null !== $new_sale_num ) {
			if ( null === $new_reg_num || $new_sale_num >= $new_reg_num ) {
				if ( $has_sale_key ) {
					return new \WP_Error(
						'tz_gheymat_sale_exceeds_regular',
						__( 'قیمت فروش ویژه باید کمتر از قیمت عادی باشد.', 'taraz-gheymat' ),
						array( 'status' => 400 )
					);
				}

				// Regular price was cleared or lowered below existing sale price -> auto-clear sale.
				$new_sale_num     = null;
				$new_sale_str     = '';
				$clear_sale_dates = true;
				$warnings[]       = __( 'قیمت فروش ویژه به دلیل بزرگ‌تر یا مساوی شدن با قیمت عادی، به‌صورت خودکار حذف شد.', 'taraz-gheymat' );
			}
		}

		$updated = $this->products->update_product_price(
			$product_id,
			$new_reg_str,
			$new_sale_str,
			$clear_sale_dates
		);

		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		$purge_ids      = array( $product_id );
		$parent_summary = null;

		if ( ! empty( $updated['parent_id'] ) ) {
			$parent_id   = (int) $updated['parent_id'];
			$purge_ids[] = $parent_id;
			$this->products->sync_parent_variables( array( $parent_id ) );
			$parent_summary = $this->products->get_variable_parent_summary( $parent_id );
		}

		$this->products->purge_page_caches( $purge_ids );

		$history_id = 0;
		$batch_uid  = '';
		$changed    = ( $updated['old_regular'] !== $updated['new_regular'] || $updated['old_sale'] !== $updated['new_sale'] );

		if ( $changed ) {
			$batch_uid  = wp_generate_uuid4();
			$summary    = sprintf(
				/* translators: %s: product title */
				__( 'ویرایش سریع قیمت: %s', 'taraz-gheymat' ),
				$updated['title']
			);
			$history_id = $this->history->create_batch(
				array(
					'batch_uid'      => $batch_uid,
					'operation_type' => 'inline',
					'user_id'        => $user_id,
					'rule_summary'   => $summary,
					'rule_payload'   => array(
						'operation'     => 'inline_quick_edit',
						'regular_price' => $new_reg_str,
						'sale_price'    => $new_sale_str,
					),
					'affected_count' => 1,
					'skipped_count'  => 0,
					'items'          => array( $updated ),
					'status'         => 'applied',
				)
			);
		}

		$is_on_sale = (
			'' !== $updated['new_sale'] &&
			'' !== $updated['new_regular'] &&
			(float) $updated['new_sale'] < (float) $updated['new_regular']
		);

		return array(
			'success'        => true,
			'product'        => array(
				'id'              => $product_id,
				'parent_id'       => (int) $updated['parent_id'],
				'regular_price'   => $updated['new_regular'],
				'sale_price'      => $updated['new_sale'],
				'is_on_sale'      => $is_on_sale,
				'has_empty_price' => ( '' === $updated['new_regular'] ),
			),
			'parent_summary' => $parent_summary,
			'history_id'     => $history_id,
			'batch_uid'      => $batch_uid,
			'history_count'  => $this->history->count_batches(),
			'warnings'       => $warnings,
		);
	}

	/**
	 * Build transient storage key for a job ID.
	 *
	 * @param string $job_id Job ID.
	 * @return string
	 */
	private function transient_key( string $job_id ): string {
		return 'tz_gheymat_job_' . $job_id;
	}

	/**
	 * Generate a cryptographically random job identifier.
	 *
	 * @return string
	 */
	private function generate_job_id(): string {
		try {
			return 'mgbpe_' . bin2hex( random_bytes( 12 ) );
		} catch ( \Exception $e ) {
			return 'mgbpe_' . md5( wp_generate_uuid4() . microtime( true ) );
		}
	}

	/**
	 * Get WooCommerce configured price decimals.
	 *
	 * @return int
	 */
	private function get_price_decimals(): int {
		if ( function_exists( 'wc_get_price_decimals' ) ) {
			return max( 0, (int) wc_get_price_decimals() );
		}
		return 0;
	}

	/**
	 * Get decoded WooCommerce currency symbol/label.
	 *
	 * @return string
	 */
	private function get_currency_label(): string {
		if ( function_exists( 'get_woocommerce_currency_symbol' ) ) {
			$symbol = html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
			if ( '' !== trim( $symbol ) ) {
				return trim( $symbol );
			}
		}
		return 'تومان';
	}
}
