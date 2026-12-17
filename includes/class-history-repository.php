<?php
/**
 * History and undo batch persistence repository.
 *
 * Manages CRUD operations on `{prefix}tz_gheymat_history` using 100% prepared SQL.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class History_Repository
 */
class History_Repository {

	/**
	 * Allowed batch status values.
	 *
	 * @var string[]
	 */
	const ALLOWED_STATUSES = array( 'in_progress', 'applied', 'reverted' );

	/**
	 * Pure static helper: merge and deduplicate history items by product ID.
	 *
	 * Preserves the FIRST snapshot's `old_regular` and `old_sale` when an item
	 * for the same product ID already exists, ensuring rollback always restores
	 * the true pre-batch price even across retries.
	 *
	 * Zero WordPress runtime dependency so CLI unit tests can call directly.
	 *
	 * @param array $existing Existing snapshot items.
	 * @param array $incoming New snapshot items to merge.
	 * @return array Deduplicated list of snapshot items.
	 */
	public static function merge_items_dedup( array $existing, array $incoming ): array {
		$indexed = array();

		foreach ( $existing as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$pid = isset( $item['id'] ) ? abs( (int) $item['id'] ) : 0;
			if ( $pid <= 0 ) {
				continue;
			}
			if ( ! isset( $indexed[ $pid ] ) ) {
				$indexed[ $pid ] = self::normalize_item_entry( $item, $pid );
			}
		}

		foreach ( $incoming as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$pid = isset( $item['id'] ) ? abs( (int) $item['id'] ) : 0;
			if ( $pid <= 0 ) {
				continue;
			}

			$normalized = self::normalize_item_entry( $item, $pid );

			if ( isset( $indexed[ $pid ] ) ) {
				// NEVER overwrite old_regular or old_sale; preserve the first original snapshot.
				$indexed[ $pid ]['new_regular'] = $normalized['new_regular'];
				$indexed[ $pid ]['new_sale']    = $normalized['new_sale'];
				if ( '' !== $normalized['title'] ) {
					$indexed[ $pid ]['title'] = $normalized['title'];
				}
				if ( '' !== $normalized['sku'] ) {
					$indexed[ $pid ]['sku'] = $normalized['sku'];
				}
				if ( $normalized['parent_id'] > 0 ) {
					$indexed[ $pid ]['parent_id'] = $normalized['parent_id'];
				}
			} else {
				$indexed[ $pid ] = $normalized;
			}
		}

		return array_values( $indexed );
	}

	/**
	 * Determine whether a history batch is eligible for rollback.
	 *
	 * Allowed for both `applied` and `in_progress` batches that have at least one
	 * affected item. Blocked only when `reverted` or empty.
	 *
	 * @param string $status         Batch status.
	 * @param int    $affected_count Number of recorded product changes.
	 * @return bool
	 */
	public static function is_rollback_allowed( string $status, int $affected_count ): bool {
		if ( 'reverted' === $status ) {
			return false;
		}
		if ( $affected_count <= 0 ) {
			return false;
		}
		return in_array( $status, array( 'applied', 'in_progress' ), true );
	}

	/**
	 * Create a new history batch record.
	 *
	 * @param array $data Batch columns.
	 * @return int Inserted history ID (0 on failure).
	 */
	public function create_batch( array $data ): int {
		global $wpdb;

		Activator::maybe_upgrade();

		$table_name = Activator::get_table_name();

		$items     = isset( $data['items'] ) && is_array( $data['items'] )
			? self::merge_items_dedup( array(), $data['items'] )
			: array();
		$rule_data = isset( $data['rule_payload'] ) ? $data['rule_payload'] : array();

		$operation_type = isset( $data['operation_type'] ) && 'inline' === $data['operation_type']
			? 'inline'
			: 'bulk';

		$status = isset( $data['status'] ) && in_array( $data['status'], self::ALLOWED_STATUSES, true )
			? $data['status']
			: 'in_progress';

		$batch_uid = ! empty( $data['batch_uid'] )
			? sanitize_text_field( (string) $data['batch_uid'] )
			: wp_generate_uuid4();

		$user_id      = isset( $data['user_id'] ) ? absint( $data['user_id'] ) : get_current_user_id();
		$user_display = isset( $data['user_display'] ) ? sanitize_text_field( (string) $data['user_display'] ) : '';
		if ( '' === $user_display && $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user ) {
				$user_display = sanitize_text_field( (string) $user->display_name );
			}
		}

		$rule_summary   = isset( $data['rule_summary'] ) ? mb_substr( sanitize_text_field( (string) $data['rule_summary'] ), 0, 255 ) : '';
		$affected_count = isset( $data['affected_count'] ) ? absint( $data['affected_count'] ) : count( $items );
		$skipped_count  = isset( $data['skipped_count'] ) ? absint( $data['skipped_count'] ) : 0;

		$rule_json  = is_string( $rule_data ) ? $rule_data : wp_json_encode( $rule_data );
		$items_json = wp_json_encode( $items );

		$insert_data = array(
			'batch_uid'      => $batch_uid,
			'operation_type' => $operation_type,
			'user_id'        => $user_id,
			'user_display'   => mb_substr( $user_display, 0, 120 ),
			'rule_summary'   => $rule_summary,
			'rule_payload'   => is_string( $rule_json ) ? $rule_json : '{}',
			'affected_count' => $affected_count,
			'skipped_count'  => $skipped_count,
			'items_json'     => is_string( $items_json ) ? $items_json : '[]',
			'status'         => $status,
			'created_at'     => current_time( 'mysql' ),
		);

		$formats = array(
			'%s',
			'%s',
			'%d',
			'%s',
			'%s',
			'%s',
			'%d',
			'%d',
			'%s',
			'%s',
			'%s',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert( $table_name, $insert_data, $formats );
		if ( false === $inserted ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Append updated product snapshots to an existing batch with deduplication.
	 *
	 * @param int   $history_id    History record ID.
	 * @param array $new_items     New snapshot items.
	 * @param int   $skipped_delta Skipped count increment for this chunk.
	 * @return bool
	 */
	public function append_items( int $history_id, array $new_items, int $skipped_delta = 0 ): bool {
		global $wpdb;

		$table_name = Activator::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, items_json, skipped_count FROM {$table_name} WHERE id = %d",
				$history_id
			)
		);

		if ( ! $row ) {
			return false;
		}

		$existing = json_decode( (string) $row->items_json, true );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$merged         = self::merge_items_dedup( $existing, $new_items );
		$affected_count = count( $merged );
		$skipped_count  = absint( $row->skipped_count ) + max( 0, $skipped_delta );
		$encoded_items  = wp_json_encode( $merged );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table_name,
			array(
				'items_json'     => is_string( $encoded_items ) ? $encoded_items : '[]',
				'affected_count' => $affected_count,
				'skipped_count'  => $skipped_count,
			),
			array( 'id' => $history_id ),
			array( '%s', '%d', '%d' ),
			array( '%d' )
		);

		return ( false !== $updated );
	}

	/**
	 * Transition a batch status to `applied`.
	 *
	 * @param int $history_id History record ID.
	 * @return bool
	 */
	public function mark_applied( int $history_id ): bool {
		global $wpdb;

		$table_name = Activator::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table_name,
			array( 'status' => 'applied' ),
			array( 'id' => $history_id ),
			array( '%s' ),
			array( '%d' )
		);

		return ( false !== $updated );
	}

	/**
	 * Transition a batch status to `reverted` and stamp audit metadata.
	 *
	 * @param int $history_id History record ID.
	 * @param int $user_id    User ID who executed rollback.
	 * @return bool
	 */
	public function mark_reverted( int $history_id, int $user_id ): bool {
		global $wpdb;

		$table_name = Activator::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table_name,
			array(
				'status'      => 'reverted',
				'reverted_at' => current_time( 'mysql' ),
				'reverted_by' => absint( $user_id ),
			),
			array( 'id' => $history_id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);

		return ( false !== $updated );
	}

	/**
	 * Fetch a single history batch with its decoded items.
	 *
	 * @param int $history_id History record ID.
	 * @return array|null
	 */
	public function get_batch( int $history_id ): ?array {
		global $wpdb;

		if ( ! Activator::table_exists() ) {
			return null;
		}

		$table_name = Activator::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, batch_uid, operation_type, user_id, user_display, rule_summary, rule_payload, affected_count, skipped_count, items_json, status, created_at, reverted_at, reverted_by
				FROM {$table_name}
				WHERE id = %d",
				$history_id
			)
		);

		if ( ! $row ) {
			return null;
		}

		$items = json_decode( (string) $row->items_json, true );
		if ( ! is_array( $items ) ) {
			$items = array();
		}

		$rule_payload = json_decode( (string) $row->rule_payload, true );
		if ( ! is_array( $rule_payload ) ) {
			$rule_payload = array();
		}

		$affected_count = max( absint( $row->affected_count ), count( $items ) );

		return array(
			'batch' => array(
				'id'             => (int) $row->id,
				'batch_uid'      => (string) $row->batch_uid,
				'operation_type' => (string) $row->operation_type,
				'user_id'        => (int) $row->user_id,
				'user_display'   => (string) $row->user_display,
				'rule_summary'   => (string) $row->rule_summary,
				'rule_payload'   => $rule_payload,
				'affected_count' => $affected_count,
				'skipped_count'  => (int) $row->skipped_count,
				'status'         => (string) $row->status,
				'can_rollback'   => self::is_rollback_allowed( (string) $row->status, count( $items ) ),
				'created_at'     => (string) $row->created_at,
				'reverted_at'    => ! empty( $row->reverted_at ) ? (string) $row->reverted_at : null,
				'reverted_by'    => ! empty( $row->reverted_by ) ? (int) $row->reverted_by : null,
			),
			'items' => $items,
		);
	}

	/**
	 * List paginated history batches (without loading full items_json payloads).
	 *
	 * @param array $args Filter and pagination arguments: status, page, per_page.
	 * @return array{items:array,total:int,total_pages:int,page:int,per_page:int}
	 */
	public function list_batches( array $args = array() ): array {
		global $wpdb;

		$status   = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'all';
		$page     = isset( $args['page'] ) ? max( 1, absint( $args['page'] ) ) : 1;
		$per_page = isset( $args['per_page'] ) ? min( 100, max( 1, absint( $args['per_page'] ) ) ) : 20;
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! Activator::table_exists() ) {
			return array(
				'items'       => array(),
				'total'       => 0,
				'total_pages' => 0,
				'page'        => $page,
				'per_page'    => $per_page,
			);
		}

		$table_name = Activator::get_table_name();
		$has_status = in_array( $status, self::ALLOWED_STATUSES, true );

		if ( $has_status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table_name} WHERE status = %s",
					$status
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, batch_uid, operation_type, user_id, user_display, rule_summary, affected_count, skipped_count, status, created_at, reverted_at, reverted_by
					FROM {$table_name}
					WHERE status = %s
					ORDER BY id DESC
					LIMIT %d OFFSET %d",
					$status,
					$per_page,
					$offset
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table_name} WHERE id > %d",
					0
				)
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, batch_uid, operation_type, user_id, user_display, rule_summary, affected_count, skipped_count, status, created_at, reverted_at, reverted_by
					FROM {$table_name}
					WHERE id > %d
					ORDER BY id DESC
					LIMIT %d OFFSET %d",
					0,
					$per_page,
					$offset
				)
			);
		}

		$items = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$affected_count = (int) $row->affected_count;
				$row_status     = (string) $row->status;
				$items[]        = array(
					'id'             => (int) $row->id,
					'batch_uid'      => (string) $row->batch_uid,
					'operation_type' => (string) $row->operation_type,
					'user_id'        => (int) $row->user_id,
					'user_display'   => (string) $row->user_display,
					'rule_summary'   => (string) $row->rule_summary,
					'affected_count' => $affected_count,
					'skipped_count'  => (int) $row->skipped_count,
					'status'         => $row_status,
					'can_rollback'   => self::is_rollback_allowed( $row_status, $affected_count ),
					'created_at'     => (string) $row->created_at,
					'reverted_at'    => ! empty( $row->reverted_at ) ? (string) $row->reverted_at : null,
					'reverted_by'    => ! empty( $row->reverted_by ) ? (int) $row->reverted_by : null,
				);
			}
		}

		$total_pages = ( $total > 0 ) ? (int) ceil( $total / $per_page ) : 0;

		return array(
			'items'       => $items,
			'total'       => $total,
			'total_pages' => $total_pages,
			'page'        => $page,
			'per_page'    => $per_page,
		);
	}

	/**
	 * Count history batches (optionally filtered by status).
	 *
	 * @param string $status Status filter or 'all'.
	 * @return int
	 */
	public function count_batches( string $status = 'all' ): int {
		global $wpdb;

		if ( ! Activator::table_exists() ) {
			return 0;
		}

		$table_name = Activator::get_table_name();

		if ( in_array( $status, self::ALLOWED_STATUSES, true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table_name} WHERE status = %s",
					$status
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(id) FROM {$table_name} WHERE id > %d",
				0
			)
		);
	}

	/**
	 * Normalize a single history item entry.
	 *
	 * @param array $item Raw item array.
	 * @param int   $pid  Validated positive product ID.
	 * @return array
	 */
	private static function normalize_item_entry( array $item, int $pid ): array {
		return array(
			'id'          => $pid,
			'parent_id'   => isset( $item['parent_id'] ) ? abs( (int) $item['parent_id'] ) : 0,
			'title'       => isset( $item['title'] ) ? (string) $item['title'] : '',
			'sku'         => isset( $item['sku'] ) ? (string) $item['sku'] : '',
			'old_regular' => isset( $item['old_regular'] ) ? (string) $item['old_regular'] : '',
			'new_regular' => isset( $item['new_regular'] ) ? (string) $item['new_regular'] : '',
			'old_sale'    => isset( $item['old_sale'] ) ? (string) $item['old_sale'] : '',
			'new_sale'    => isset( $item['new_sale'] ) ? (string) $item['new_sale'] : '',
		);
	}
}
