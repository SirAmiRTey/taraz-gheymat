<?php
/**
 * Standalone PHP CLI test suite for TarazGheymat.
 *
 * Tests Price_Calculator, Product_Repository::flatten_and_deduplicate_ids(),
 * History_Repository::merge_items_dedup(), History_Repository::is_rollback_allowed(),
 * and an end-to-end idempotent chunk replay + partial/full rollback simulation
 * against the real Batch_Processor class.
 *
 * Run: php plugins/taraz-gheymat/tests/run_tests.php
 *
 * @package SirAmirTey\TarazGheymat\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

// Lightweight WordPress function shims strictly for Batch_Processor simulation tests.
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
}

$GLOBALS['tz_gheymat_test_transients'] = array();

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return ( $thing instanceof WP_Error );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $val ) {
		return abs( (int) $val );
	}
}
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		$bytes = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		return array_key_exists( $key, $GLOBALS['tz_gheymat_test_transients'] )
			? $GLOBALS['tz_gheymat_test_transients'][ $key ]
			: false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['tz_gheymat_test_transients'][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		unset( $GLOBALS['tz_gheymat_test_transients'][ $key ] );
		return true;
	}
}

$plugin_dir = dirname( __DIR__ );
require_once $plugin_dir . '/includes/class-price-calculator.php';
require_once $plugin_dir . '/includes/class-product-repository.php';
require_once $plugin_dir . '/includes/class-history-repository.php';
require_once $plugin_dir . '/includes/class-batch-processor.php';

use SirAmirTey\TarazGheymat\Price_Calculator;
use SirAmirTey\TarazGheymat\Product_Repository;
use SirAmirTey\TarazGheymat\History_Repository;
use SirAmirTey\TarazGheymat\Batch_Processor;

$passed = 0;
$failed = 0;
$failures = array();

function tz_assert( bool $condition, string $label, string $detail = '' ): void {
	global $passed, $failed, $failures;
	if ( $condition ) {
		++$passed;
	} else {
		++$failed;
		$msg = $detail !== '' ? "{$label} => {$detail}" : $label;
		$failures[] = $msg;
		fwrite( STDERR, "[FAIL] {$msg}\n" );
	}
}

function tz_assert_same( $expected, $actual, string $label ): void {
	$ok = ( $expected === $actual );
	$detail = $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true );
	tz_assert( $ok, $label, $detail );
}

function make_item( $id, $regular, $sale = '', $title = 'ژنراتور ترازقیمت' ): array {
	return array(
		'id'          => $id,
		'parent_id'   => 0,
		'title'       => $title,
		'sku'         => 'PRD-' . $id,
		'type'        => 'simple',
		'old_regular' => $regular,
		'old_sale'    => $sale,
	);
}

/* =========================================================================
   1. Numeral Normalization (Persian, Arabic, commas, spaces, negatives)
   ========================================================================= */
tz_assert_same( 15500000.0, Price_Calculator::normalize_number( '15,500,000' ), 'Normalize ASCII commas' );
tz_assert_same( 15500000.0, Price_Calculator::normalize_number( '۱۵٬۵۰۰٬۰۰۰' ), 'Normalize Persian digits + Arabic thousands sep' );
tz_assert_same( 15500000.0, Price_Calculator::normalize_number( '۱۵،۵۰۰،۰۰۰ تومان' ), 'Normalize Persian digits + Persian comma + currency' );
tz_assert_same( 1234567890.0, Price_Calculator::normalize_number( '١٢٣٤٥٦٧٨٩٠' ), 'Normalize Arabic-Indic digits 0-9' );
tz_assert_same( 1234567890.0, Price_Calculator::normalize_number( '۱۲۳۴۵۶۷۸۹۰' ), 'Normalize Persian digits 0-9' );
tz_assert_same( -500000.0, Price_Calculator::normalize_number( '−۵۰۰٬۰۰۰' ), 'Normalize Unicode minus + Persian digits' );
tz_assert_same( -12.5, Price_Calculator::normalize_number( '-۱۲/۵' ), 'Normalize negative Persian decimal slash' );
tz_assert_same( 12.5, Price_Calculator::normalize_number( '۱۲٫۵' ), 'Normalize Arabic decimal separator' );
tz_assert_same( 250000.0, Price_Calculator::normalize_number( '  250 000  ' ), 'Normalize whitespace-separated number' );
tz_assert_same( 0.0, Price_Calculator::normalize_number( '-0' ), 'Normalize -0 to +0.0' );
tz_assert_same( null, Price_Calculator::normalize_number( '' ), 'Empty string returns null' );
tz_assert_same( null, Price_Calculator::normalize_number( 'تماس بگیرید' ), 'Non-numeric text returns null' );
tz_assert_same( null, Price_Calculator::normalize_number( '12.3.4' ), 'Malformed multi-dot returns null' );

/* =========================================================================
   2. All 5 Operations & All Targets (regular, sale, both)
   ========================================================================= */
// 2a. percent (+ and -) on regular
$r = Price_Calculator::calculate_item( make_item( 1, '10000000', '8000000' ), array(
	'target' => 'regular', 'operation' => 'percent', 'value' => '15',
) );
tz_assert_same( 'update', $r['status'], 'Percent +15% regular status' );
tz_assert_same( '11500000', $r['new_regular'], 'Percent +15% regular value' );
tz_assert_same( '8000000', $r['new_sale'], 'Percent +15% regular leaves sale untouched' );
tz_assert_same( 15.0, $r['regular_delta_pct'], 'Percent +15% delta pct' );

$r = Price_Calculator::calculate_item( make_item( 2, '10000000', '' ), array(
	'target' => 'regular', 'operation' => 'percent', 'value' => '-10',
) );
tz_assert_same( 'update', $r['status'], 'Percent -10% regular status' );
tz_assert_same( '9000000', $r['new_regular'], 'Percent -10% regular value' );

// 2b. percent on sale only
$r = Price_Calculator::calculate_item( make_item( 3, '10000000', '8000000' ), array(
	'target' => 'sale', 'operation' => 'percent', 'value' => '-10',
) );
tz_assert_same( 'update', $r['status'], 'Percent -10% sale status' );
tz_assert_same( '10000000', $r['new_regular'], 'Percent -10% sale leaves regular untouched' );
tz_assert_same( '7200000', $r['new_sale'], 'Percent -10% sale value' );

// 2c. percent on both
$r = Price_Calculator::calculate_item( make_item( 4, '10000000', '8000000' ), array(
	'target' => 'both', 'operation' => 'percent', 'value' => '10',
) );
tz_assert_same( 'update', $r['status'], 'Percent +10% both status' );
tz_assert_same( '11000000', $r['new_regular'], 'Percent +10% both regular' );
tz_assert_same( '8800000', $r['new_sale'], 'Percent +10% both sale' );

// 2d. fixed_delta (+ and -)
$r = Price_Calculator::calculate_item( make_item( 5, '12000000', '10000000' ), array(
	'target' => 'both', 'operation' => 'fixed_delta', 'value' => '۵۰۰٬۰۰۰',
) );
tz_assert_same( '12500000', $r['new_regular'], 'Fixed delta +500k both regular' );
tz_assert_same( '10500000', $r['new_sale'], 'Fixed delta +500k both sale' );

$r = Price_Calculator::calculate_item( make_item( 6, '12000000', '' ), array(
	'target' => 'regular', 'operation' => 'fixed_delta', 'value' => '-1500000',
) );
tz_assert_same( '10500000', $r['new_regular'], 'Fixed delta -1.5M regular' );

// 2e. set_fixed on regular & sale
$r = Price_Calculator::calculate_item( make_item( 7, '12000000', '' ), array(
	'target' => 'regular', 'operation' => 'set_fixed', 'value' => '۱۴,۸۰۰,۰۰۰',
) );
tz_assert_same( '14800000', $r['new_regular'], 'Set fixed regular' );

$r = Price_Calculator::calculate_item( make_item( 8, '12000000', '' ), array(
	'target' => 'sale', 'operation' => 'set_fixed', 'value' => '10900000',
) );
tz_assert_same( 'update', $r['status'], 'Set fixed sale valid' );
tz_assert_same( '10900000', $r['new_sale'], 'Set fixed sale value' );

// 2f. sale_from_regular (% and fixed)
$r = Price_Calculator::calculate_item( make_item( 9, '20000000', '' ), array(
	'operation' => 'sale_from_regular', 'value' => '15', 'sale_value_type' => 'percent',
) );
tz_assert_same( 'update', $r['status'], 'sale_from_regular 15% status' );
tz_assert_same( '17000000', $r['new_sale'], 'sale_from_regular 15% value' );

$r = Price_Calculator::calculate_item( make_item( 10, '20000000', '' ), array(
	'operation' => 'sale_from_regular', 'value' => '1500000', 'sale_value_type' => 'fixed',
) );
tz_assert_same( 'update', $r['status'], 'sale_from_regular fixed 1.5M status' );
tz_assert_same( '18500000', $r['new_sale'], 'sale_from_regular fixed 1.5M value' );

// 2g. clear_sale clears scheduled sale dates
$r = Price_Calculator::calculate_item( make_item( 11, '20000000', '17500000' ), array(
	'operation' => 'clear_sale',
) );
tz_assert_same( 'update', $r['status'], 'clear_sale status when sale exists' );
tz_assert_same( '20000000', $r['new_regular'], 'clear_sale preserves regular' );
tz_assert_same( '', $r['new_sale'], 'clear_sale empties sale' );
tz_assert_same( true, $r['clear_sale_dates'], 'clear_sale sets clear_sale_dates === true' );

$r = Price_Calculator::calculate_item( make_item( 12, '20000000', '' ), array(
	'operation' => 'clear_sale',
) );
tz_assert_same( 'skipped', $r['status'], 'clear_sale skips when no sale' );
tz_assert_same( 'no_sale_to_clear', $r['skip_reason'], 'clear_sale skip_reason' );

/* =========================================================================
   3. Rounding across ALL 4 modes & ALL 7 steps
   ========================================================================= */
$steps = array( 1000, 5000, 10000, 50000, 100000, 500000, 1000000 );
foreach ( $steps as $step ) {
	$base_val = $step * 3 + (int) ( $step * 0.4 ); // e.g., 3.4 * step
	tz_assert_same( (float) $base_val, Price_Calculator::round_price( (float) $base_val, 'none', $step ), "Round none step={$step}" );
	tz_assert_same( (float) ( $step * 3 ), Price_Calculator::round_price( (float) $base_val, 'nearest', $step ), "Round nearest down step={$step}" );
	tz_assert_same( (float) ( $step * 4 ), Price_Calculator::round_price( (float) ( $step * 3 + (int) ( $step * 0.5 ) ), 'nearest', $step ), "Round nearest half-up step={$step}" );
	tz_assert_same( (float) ( $step * 4 ), Price_Calculator::round_price( (float) $base_val, 'ceil', $step ), "Round ceil step={$step}" );
	tz_assert_same( (float) ( $step * 3 ), Price_Calculator::round_price( (float) $base_val, 'floor', $step ), "Round floor step={$step}" );

	// Exact multiple must not jump on ceil due to IEEE-754 precision (e.g. 100000 * 1.1).
	$exact = (float) $step * 10.0 * 1.1;
	tz_assert_same( (float) ( $step * 11 ), Price_Calculator::round_price( $exact, 'ceil', $step ), "IEEE-754 exact ceil step={$step}" );
	tz_assert_same( (float) ( $step * 11 ), Price_Calculator::round_price( $exact, 'floor', $step ), "IEEE-754 exact floor step={$step}" );
}

/* =========================================================================
   4. Empty / Inquiry-Only Product Guard
   ========================================================================= */
$inquiry = make_item( 20, '', '', 'ژنراتور صنعتی 10 کیلووات (استعلامی)' );
foreach ( array( 'percent', 'fixed_delta', 'set_fixed', 'sale_from_regular' ) as $op ) {
	$r = Price_Calculator::calculate_item( $inquiry, array(
		'target' => 'regular', 'operation' => $op, 'value' => '10', 'skip_empty_price' => true,
	) );
	tz_assert_same( 'skipped', $r['status'], "Inquiry-only skip_empty_price=true skips {$op}" );
	tz_assert_same( 'empty_price', $r['skip_reason'], "Inquiry-only skip_reason for {$op}" );
}

// skip_empty_price = false: still skips relative ops, allows set_fixed on regular
foreach ( array( 'percent', 'fixed_delta', 'sale_from_regular' ) as $op ) {
	$r = Price_Calculator::calculate_item( $inquiry, array(
		'target' => 'regular', 'operation' => $op, 'value' => '10', 'skip_empty_price' => false,
	) );
	tz_assert_same( 'skipped', $r['status'], "Inquiry-only skip_empty_price=false STILL skips {$op}" );
}
$r = Price_Calculator::calculate_item( $inquiry, array(
	'target' => 'regular', 'operation' => 'set_fixed', 'value' => '45000000', 'skip_empty_price' => false,
) );
tz_assert_same( 'update', $r['status'], 'Inquiry-only skip_empty_price=false ALLOWS set_fixed on regular' );
tz_assert_same( '45000000', $r['new_regular'], 'Inquiry-only set_fixed new_regular' );

$r = Price_Calculator::calculate_item( $inquiry, array(
	'target' => 'sale', 'operation' => 'set_fixed', 'value' => '5000000', 'skip_empty_price' => false,
) );
tz_assert_same( 'skipped', $r['status'], 'Inquiry-only set_fixed on sale-only MUST skip (no regular price)' );

/* =========================================================================
   5. Negative Price & Accidental Zero Prevention
   ========================================================================= */
// Decreasing percent -100% -> 0 -> MUST skip
$r = Price_Calculator::calculate_item( make_item( 30, '1000000' ), array(
	'target' => 'regular', 'operation' => 'percent', 'value' => '-100',
) );
tz_assert_same( 'skipped', $r['status'], 'Percent -100% must skip (no accidental zero)' );
tz_assert_same( 'negative_or_zero_prevented', $r['skip_reason'], 'Percent -100% skip_reason' );

// Decreasing fixed_delta exceeding price -> negative -> MUST skip
$r = Price_Calculator::calculate_item( make_item( 31, '500000' ), array(
	'target' => 'regular', 'operation' => 'fixed_delta', 'value' => '-800000',
) );
tz_assert_same( 'skipped', $r['status'], 'Fixed delta resulting in negative must skip' );
tz_assert_same( 'negative_or_zero_prevented', $r['skip_reason'], 'Fixed delta negative skip_reason' );

// Floor rounding turning positive price (450,000) with step 1,000,000 into 0 -> MUST skip
$r = Price_Calculator::calculate_item( make_item( 32, '450000' ), array(
	'target' => 'regular', 'operation' => 'percent', 'value' => '5',
	'rounding_mode' => 'floor', 'rounding_step' => 1000000,
) );
tz_assert_same( 'skipped', $r['status'], 'Floor rounding positive price to 0 MUST skip' );
tz_assert_same( 'negative_or_zero_prevented', $r['skip_reason'], 'Floor rounding zero skip_reason' );

// sale_from_regular fixed discount >= regular -> 0 or negative -> MUST skip
$r = Price_Calculator::calculate_item( make_item( 33, '500000' ), array(
	'operation' => 'sale_from_regular', 'value' => '500000', 'sale_value_type' => 'fixed',
) );
tz_assert_same( 'skipped', $r['status'], 'sale_from_regular resulting in 0 MUST skip' );
tz_assert_same( 'negative_or_zero_prevented', $r['skip_reason'], 'sale_from_regular zero skip_reason' );

/* =========================================================================
   6. Sale >= Regular Conflict Guard
   ========================================================================= */
// Target regular lowered below existing sale -> clears sale + sets clear_sale_dates + warning
$r = Price_Calculator::calculate_item( make_item( 40, '10000000', '8500000' ), array(
	'target' => 'regular', 'operation' => 'percent', 'value' => '-20',
) );
tz_assert_same( 'update', $r['status'], 'Regular lowered below sale updates regular & clears sale' );
tz_assert_same( '8000000', $r['new_regular'], 'Regular lowered to 8M' );
tz_assert_same( '', $r['new_sale'], 'Conflicting sale cleared' );
tz_assert_same( true, $r['clear_sale_dates'], 'Conflicting sale clears sale dates' );
tz_assert( count( $r['warnings'] ) > 0, 'Conflicting sale emits warning' );

// Target both with set_fixed -> sale == regular -> clears sale + clear_sale_dates + warning
$r = Price_Calculator::calculate_item( make_item( 41, '10000000', '8000000' ), array(
	'target' => 'both', 'operation' => 'set_fixed', 'value' => '9000000',
) );
tz_assert_same( 'update', $r['status'], 'Both set_fixed resolves sale==regular by clearing sale' );
tz_assert_same( '9000000', $r['new_regular'], 'Both set_fixed new_regular' );
tz_assert_same( '', $r['new_sale'], 'Both set_fixed clears equal sale' );
tz_assert_same( true, $r['clear_sale_dates'], 'Both set_fixed clears sale dates' );
tz_assert( count( $r['warnings'] ) > 0, 'Both set_fixed emits warning' );

// Target sale raised >= regular -> MUST skip + warning
$r = Price_Calculator::calculate_item( make_item( 42, '10000000', '8500000' ), array(
	'target' => 'sale', 'operation' => 'percent', 'value' => '25',
) );
tz_assert_same( 'skipped', $r['status'], 'Sale raised >= regular MUST skip' );
tz_assert_same( 'sale_exceeds_regular', $r['skip_reason'], 'Sale raised skip_reason' );
tz_assert( count( $r['warnings'] ) > 0, 'Sale raised emits warning' );

// sale_from_regular ceil rounding pushes sale >= regular -> MUST skip + warning
$r = Price_Calculator::calculate_item( make_item( 43, '1000000', '' ), array(
	'operation' => 'sale_from_regular', 'value' => '2', 'sale_value_type' => 'percent',
	'rounding_mode' => 'ceil', 'rounding_step' => 100000,
) );
tz_assert_same( 'skipped', $r['status'], 'sale_from_regular rounded >= regular MUST skip' );
tz_assert_same( 'sale_exceeds_regular', $r['skip_reason'], 'sale_from_regular rounded skip_reason' );

/* =========================================================================
   7. Product_Repository::flatten_and_deduplicate_ids()
   ========================================================================= */
// Parent 100 has variations [101, 102, 103]; parent 200 has [201, 202] (excluded parent);
// Individual IDs include duplicate variation 102, simple 300, duplicate 300, and parent 100 itself!
// Excluded IDs include variation 103 and parent 200.
$flat = Product_Repository::flatten_and_deduplicate_ids(
	array(
		100 => array( 101, 102, 103 ),
		200 => array( 201, 202 ),
	),
	array( 102, 300, 300, 100, 400 ),
	array( 103, 200 )
);
tz_assert_same( array( 101, 102, 300, 400 ), $flat, 'flatten + merge + subtract excluded + dedup + zero parents' );
tz_assert( ! in_array( 100, $flat, true ) && ! in_array( 200, $flat, true ), 'guarantees zero variable parent IDs' );

// Edge case: parent 200 excluded, but user explicitly selected individual variation 202 (and not excluded 202)
$flat2 = Product_Repository::flatten_and_deduplicate_ids(
	array( 200 => array( 201, 202 ) ),
	array( 202 ),
	array( 200 )
);
tz_assert_same( array( 202 ), $flat2, 'excluded parent still allows explicitly selected child unless child excluded' );

/* =========================================================================
   8. History_Repository::merge_items_dedup() & is_rollback_allowed()
   ========================================================================= */
$existing_hist = array(
	array( 'id' => 10, 'parent_id' => 0, 'title' => 'Sample Product A', 'sku' => 'PRD-10', 'old_regular' => '10000000', 'new_regular' => '11000000', 'old_sale' => '9000000', 'new_sale' => '9000000' ),
	array( 'id' => 11, 'parent_id' => 0, 'title' => 'Sample Product B', 'sku' => 'PRD-11', 'old_regular' => '20000000', 'new_regular' => '22000000', 'old_sale' => '', 'new_sale' => '' ),
);
// Incoming tries to overwrite id=10 with drifted old_regular/old_sale AND adds id=12
$incoming_hist = array(
	array( 'id' => 10, 'parent_id' => 0, 'title' => 'Sample Product A', 'sku' => 'PRD-10', 'old_regular' => '11000000', 'new_regular' => '12100000', 'old_sale' => '9500000', 'new_sale' => '9900000' ),
	array( 'id' => 12, 'parent_id' => 100, 'title' => 'Turbine 1500W - 48V', 'sku' => 'WT-1500-48', 'old_regular' => '30000000', 'new_regular' => '33000000', 'old_sale' => '', 'new_sale' => '' ),
);
$merged_hist = History_Repository::merge_items_dedup( $existing_hist, $incoming_hist );
tz_assert_same( 3, count( $merged_hist ), 'merge_items_dedup keeps unique product IDs' );
tz_assert_same( '10000000', $merged_hist[0]['old_regular'], 'NEVER overwrites original old_regular' );
tz_assert_same( '9000000', $merged_hist[0]['old_sale'], 'NEVER overwrites original old_sale' );
tz_assert_same( '12100000', $merged_hist[0]['new_regular'], 'updates new_regular' );
tz_assert_same( 12, $merged_hist[2]['id'], 'appends new item ID 12' );

// is_rollback_allowed() truth table
tz_assert_same( true, History_Repository::is_rollback_allowed( 'applied', 5 ), 'Rollback allowed for applied with affected > 0' );
tz_assert_same( true, History_Repository::is_rollback_allowed( 'in_progress', 3 ), 'Rollback allowed for in_progress with affected > 0' );
tz_assert_same( false, History_Repository::is_rollback_allowed( 'in_progress', 0 ), 'Rollback blocked for in_progress with affected === 0' );
tz_assert_same( false, History_Repository::is_rollback_allowed( 'applied', 0 ), 'Rollback blocked for applied with affected === 0' );
tz_assert_same( false, History_Repository::is_rollback_allowed( 'reverted', 5 ), 'Rollback blocked for reverted' );

/* =========================================================================
   9. End-to-End Idempotent Chunk Replay + Rollback Simulation
   ========================================================================= */
class InMemory_Product_Repo extends Product_Repository {
	public $store = array();
	public $write_calls = array();

	public function __construct( array $initial ) {
		$this->store = $initial;
	}
	public function resolve_target_ids( array $selection ): array {
		return array_values( array_map( 'intval', $selection['ids'] ) );
	}
	public function get_product_snapshot( int $product_id ): ?array {
		return isset( $this->store[ $product_id ] ) ? $this->store[ $product_id ] : null;
	}
	public function update_product_price( int $product_id, string $new_regular, string $new_sale, bool $clear_sale_dates = false ) {
		if ( ! isset( $this->store[ $product_id ] ) ) {
			return new WP_Error( 'not_found', 'Not found' );
		}
		$this->write_calls[ $product_id ] = ( $this->write_calls[ $product_id ] ?? 0 ) + 1;
		$old_reg  = $this->store[ $product_id ]['old_regular'];
		$old_sale = $this->store[ $product_id ]['old_sale'];
		$this->store[ $product_id ]['old_regular']      = $new_regular;
		$this->store[ $product_id ]['old_sale']         = $new_sale;
		$this->store[ $product_id ]['last_clear_dates'] = $clear_sale_dates;
		return array(
			'id'          => $product_id,
			'parent_id'   => $this->store[ $product_id ]['parent_id'],
			'title'       => $this->store[ $product_id ]['title'],
			'sku'         => $this->store[ $product_id ]['sku'],
			'old_regular' => $old_reg,
			'new_regular' => $new_regular,
			'old_sale'    => $old_sale,
			'new_sale'    => $new_sale,
		);
	}
	public function sync_parent_variables( array $parent_ids ): void {}
	public function purge_page_caches( array $post_ids ): void {}
}

class InMemory_History_Repo extends History_Repository {
	public $batches = array();
	private $seq = 1;

	public function create_batch( array $data ): int {
		$id = $this->seq++;
		$items = isset( $data['items'] ) ? self::merge_items_dedup( array(), $data['items'] ) : array();
		$this->batches[ $id ] = array(
			'batch' => array(
				'id'             => $id,
				'batch_uid'      => $data['batch_uid'] ?? wp_generate_uuid4(),
				'operation_type' => $data['operation_type'] ?? 'bulk',
				'user_id'        => $data['user_id'] ?? 1,
				'user_display'   => 'Test Admin',
				'rule_summary'   => $data['rule_summary'] ?? '',
				'rule_payload'   => $data['rule_payload'] ?? array(),
				'affected_count' => count( $items ),
				'skipped_count'  => (int) ( $data['skipped_count'] ?? 0 ),
				'status'         => $data['status'] ?? 'in_progress',
				'can_rollback'   => self::is_rollback_allowed( $data['status'] ?? 'in_progress', count( $items ) ),
			),
			'items' => $items,
		);
		return $id;
	}
	public function append_items( int $history_id, array $new_items, int $skipped_delta = 0 ): bool {
		if ( ! isset( $this->batches[ $history_id ] ) ) {
			return false;
		}
		$merged = self::merge_items_dedup( $this->batches[ $history_id ]['items'], $new_items );
		$this->batches[ $history_id ]['items']                    = $merged;
		$this->batches[ $history_id ]['batch']['affected_count']  = count( $merged );
		$this->batches[ $history_id ]['batch']['skipped_count']  += $skipped_delta;
		$this->batches[ $history_id ]['batch']['can_rollback']    = self::is_rollback_allowed(
			$this->batches[ $history_id ]['batch']['status'],
			count( $merged )
		);
		return true;
	}
	public function mark_applied( int $history_id ): bool {
		$this->batches[ $history_id ]['batch']['status']       = 'applied';
		$this->batches[ $history_id ]['batch']['can_rollback'] = self::is_rollback_allowed( 'applied', count( $this->batches[ $history_id ]['items'] ) );
		return true;
	}
	public function mark_reverted( int $history_id, int $user_id ): bool {
		$this->batches[ $history_id ]['batch']['status']       = 'reverted';
		$this->batches[ $history_id ]['batch']['reverted_by']  = $user_id;
		$this->batches[ $history_id ]['batch']['can_rollback'] = false;
		return true;
	}
	public function get_batch( int $history_id ): ?array {
		return isset( $this->batches[ $history_id ] ) ? $this->batches[ $history_id ] : null;
	}
	public function count_batches( string $status = 'all' ): int {
		return count( $this->batches );
	}
}

// Create 25 products -> 2 chunks (chunk 0: 20 items, chunk 1: 5 items).
$seed_products = array();
$seed_ids      = array();
for ( $i = 1; $i <= 25; $i++ ) {
	$pid = 1000 + $i;
	$seed_ids[] = $pid;
	$seed_products[ $pid ] = make_item( $pid, (string) ( $i * 1000000 ), '', 'محصول ' . $i );
}

$prod_repo = new InMemory_Product_Repo( $seed_products );
$hist_repo = new InMemory_History_Repo();
$processor = new Batch_Processor( $prod_repo, $hist_repo );

$start = $processor->start_job(
	array( 'mode' => 'selected', 'ids' => $seed_ids ),
	array( 'target' => 'regular', 'operation' => 'percent', 'value' => '10' ),
	7
);
tz_assert( ! is_wp_error( $start ), 'Batch_Processor::start_job succeeds' );
tz_assert_same( 2, $start['total_chunks'], '25 items split into 2 chunks of 20+5' );

// Execute chunk 0 first time.
$c0_first = $processor->process_chunk( $start['job_id'], 0, 7 );
tz_assert( ! is_wp_error( $c0_first ), 'Chunk 0 first execution succeeds' );
tz_assert_same( false, $c0_first['idempotent_replay'], 'Chunk 0 first run is not replay' );
tz_assert_same( false, $c0_first['done'], 'Job still in_progress after chunk 0' );
tz_assert_same( '1100000', $prod_repo->store[1001]['old_regular'], 'Product 1001 increased +10% (1M -> 1.1M)' );
tz_assert_same( 1, $prod_repo->write_calls[1001], 'Product 1001 written exactly once' );

// Replay chunk 0 (simulating client retry after timeout) -> MUST be idempotent!
$c0_replay = $processor->process_chunk( $start['job_id'], 0, 7 );
tz_assert( ! is_wp_error( $c0_replay ), 'Chunk 0 replay succeeds' );
tz_assert_same( true, $c0_replay['idempotent_replay'], 'Chunk 0 replay flagged idempotent_replay === true' );
tz_assert_same( '1100000', $prod_repo->store[1001]['old_regular'], 'Replay MUST NOT compound +10% again (still 1.1M, not 1.21M!)' );
tz_assert_same( 1, $prod_repo->write_calls[1001], 'Replay MUST NOT re-write product 1001' );

// Simulate browser crash before chunk 1 -> batch is in_progress with 20 affected items -> MUST allow rollback!
$partial_batch = $hist_repo->get_batch( $start['history_id'] );
tz_assert_same( 'in_progress', $partial_batch['batch']['status'], 'Interrupted job status is in_progress' );
tz_assert_same( 20, $partial_batch['batch']['affected_count'], 'Interrupted job recorded 20 items' );
tz_assert_same( true, $partial_batch['batch']['can_rollback'], 'Interrupted in_progress job allows rollback' );

$rb = $processor->rollback_chunk( $start['history_id'], 0, 20, 7 );
tz_assert( ! is_wp_error( $rb ), 'Rollback of in_progress batch succeeds' );
tz_assert_same( true, $rb['done'], 'Rollback completes for all 20 recorded items' );
tz_assert_same( 'reverted', $rb['status'], 'Batch status becomes reverted' );
tz_assert_same( '1000000', $prod_repo->store[1001]['old_regular'], 'Product 1001 restored exactly to 1,000,000' );
tz_assert_same( '20000000', $prod_repo->store[1020]['old_regular'], 'Product 1020 restored exactly to 20,000,000' );
tz_assert_same( '21000000', $prod_repo->store[1021]['old_regular'], 'Untouched product 1021 still 21,000,000' );

// Second rollback attempt on reverted batch -> MUST be blocked!
$rb_again = $processor->rollback_chunk( $start['history_id'], 0, 20, 7 );
tz_assert( is_wp_error( $rb_again ), 'Double rollback on reverted batch is blocked' );
tz_assert_same( 'tz_gheymat_already_reverted', $rb_again->get_error_code(), 'Double rollback error code' );

/* =========================================================================
   Summary Output
   ========================================================================= */
echo sprintf( "TarazGheymat PHP Test Suite: %d passed, %d failed.\n", $passed, $failed );
if ( $failed > 0 ) {
	exit( 1 );
}
exit( 0 );
