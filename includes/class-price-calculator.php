<?php
/**
 * Pure PHP price calculation engine with financial safety guards.
 *
 * Designed with zero WordPress runtime dependencies so CLI unit tests
 * can instantiate and invoke all methods directly.
 *
 * @package SirAmirTey\TarazGheymat
 */

namespace SirAmirTey\TarazGheymat;

defined( 'ABSPATH' ) || exit;

/**
 * Class Price_Calculator
 */
class Price_Calculator {

	/**
	 * Allowed target price fields.
	 *
	 * @var string[]
	 */
	const ALLOWED_TARGETS = array( 'regular', 'sale', 'both' );

	/**
	 * Allowed calculation operations.
	 *
	 * @var string[]
	 */
	const ALLOWED_OPERATIONS = array(
		'percent',
		'fixed_delta',
		'set_fixed',
		'sale_from_regular',
		'clear_sale',
	);

	/**
	 * Allowed rounding modes.
	 *
	 * @var string[]
	 */
	const ALLOWED_ROUNDING_MODES = array( 'none', 'nearest', 'ceil', 'floor' );

	/**
	 * Allowed rounding steps (Toman-friendly increments).
	 *
	 * @var int[]
	 */
	const ALLOWED_ROUNDING_STEPS = array(
		1000,
		5000,
		10000,
		50000,
		100000,
		500000,
		1000000,
	);

	/**
	 * Normalize a raw numeric value (supporting Persian/Arabic digits and separators).
	 *
	 * @param mixed $raw Raw user or database input.
	 * @return float|null Normalized float, or null if empty or invalid.
	 */
	public static function normalize_number( $raw ) {
		if ( null === $raw || is_bool( $raw ) || is_array( $raw ) || is_object( $raw ) ) {
			return null;
		}

		if ( is_int( $raw ) || is_float( $raw ) ) {
			$float_val = (float) $raw;
			if ( is_nan( $float_val ) || is_infinite( $float_val ) ) {
				return null;
			}
			return $float_val;
		}

		$str = trim( (string) $raw );
		if ( '' === $str ) {
			return null;
		}

		// Convert Persian and Arabic-Indic digits to ASCII digits.
		$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$arabic  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$ascii   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

		$str = str_replace( $persian, $ascii, $str );
		$str = str_replace( $arabic, $ascii, $str );

		// Normalize Unicode minus dashes to ASCII hyphen-minus.
		$str = str_replace( array( '−', '–', '—' ), '-', $str );

		// Normalize Arabic decimal separator to dot.
		$str = str_replace( '٫', '.', $str );

		// Strip common currency labels, percent symbols, and whitespace/ZWNJ.
		$strip_tokens = array(
			'تومان',
			'تومن',
			'ریال',
			'IRR',
			'IRT',
			'irr',
			'irt',
			'%',
			'٪',
			',',
			'،',
			'٬',
			'_',
			' ',
			"\t",
			"\n",
			"\r",
			"\xC2\xA0",
			"\xE2\x80\x8C",
			"\xE2\x80\x8F",
			"\xE2\x80\x8E",
		);
		$str          = str_replace( $strip_tokens, '', $str );

		// Convert a single Persian decimal slash (e.g., 12/5) to dot when no dot is present.
		if ( false === strpos( $str, '.' ) && 1 === substr_count( $str, '/' ) ) {
			$str = str_replace( '/', '.', $str );
		}

		// Strip optional leading plus sign.
		if ( 0 === strpos( $str, '+' ) ) {
			$str = substr( $str, 1 );
		}

		if ( '' === $str || ! preg_match( '/^-?(?:\d+\.?\d*|\.\d+)$/', $str ) ) {
			return null;
		}

		$result = (float) $str;
		if ( is_nan( $result ) || is_infinite( $result ) ) {
			return null;
		}

		// Normalize negative zero to positive zero.
		if ( 0.0 === $result ) {
			return 0.0;
		}

		return $result;
	}

	/**
	 * Round a computed price according to mode and step.
	 *
	 * Normalizes tiny IEEE-754 floating-point drift before ceil/floor so
	 * exact multiples (e.g. 100000 * 1.1) never jump an extra step.
	 *
	 * @param float  $value    Computed raw price.
	 * @param string $mode     Rounding mode: none|nearest|ceil|floor.
	 * @param int    $step     Rounding step.
	 * @param int    $decimals Decimal precision (default 0 for Toman).
	 * @return float
	 */
	public static function round_price( float $value, string $mode = 'none', int $step = 0, int $decimals = 0 ): float {
		if ( 'none' === $mode || $step <= 0 || ! in_array( $step, self::ALLOWED_ROUNDING_STEPS, true ) ) {
			$rounded = round( $value, $decimals );
			return ( 0.0 === $rounded ) ? 0.0 : $rounded;
		}

		$ratio = round( $value / (float) $step, 9 );

		switch ( $mode ) {
			case 'nearest':
				$rounded = round( $ratio, 0, PHP_ROUND_HALF_UP ) * (float) $step;
				break;
			case 'ceil':
				$rounded = ceil( $ratio ) * (float) $step;
				break;
			case 'floor':
				$rounded = floor( $ratio ) * (float) $step;
				break;
			default:
				$rounded = $value;
				break;
		}

		$final = round( $rounded, $decimals );
		return ( 0.0 === $final ) ? 0.0 : $final;
	}

	/**
	 * Format a numeric price into a clean WooCommerce price string.
	 *
	 * @param float|null $value    Price value or null.
	 * @param int        $decimals Number of decimal places (0 for Toman).
	 * @return string
	 */
	public static function format_price( ?float $value, int $decimals = 0 ): string {
		if ( null === $value ) {
			return '';
		}

		$decimals = max( 0, $decimals );
		$rounded  = round( $value, $decimals );
		if ( 0.0 === $rounded ) {
			$rounded = 0.0;
		}

		return number_format( $rounded, $decimals, '.', '' );
	}

	/**
	 * Validate and normalize a bulk pricing rule payload.
	 *
	 * @param array $rule Raw rule array from request or caller.
	 * @return array{valid:bool,error:string,rule:array}
	 */
	public static function validate_rule( array $rule ): array {
		$operation = isset( $rule['operation'] ) ? trim( (string) $rule['operation'] ) : '';
		if ( ! in_array( $operation, self::ALLOWED_OPERATIONS, true ) ) {
			return array(
				'valid' => false,
				'error' => 'نوع عملیات قیمتی نامعتبر است.',
				'rule'  => array(),
			);
		}

		$target = isset( $rule['target'] ) ? trim( (string) $rule['target'] ) : 'regular';
		if ( 'sale_from_regular' === $operation || 'clear_sale' === $operation ) {
			$target = 'sale';
		} elseif ( ! in_array( $target, self::ALLOWED_TARGETS, true ) ) {
			return array(
				'valid' => false,
				'error' => 'فیلد هدف قیمت نامعتبر است.',
				'rule'  => array(),
			);
		}

		$sale_value_type = isset( $rule['sale_value_type'] ) ? trim( (string) $rule['sale_value_type'] ) : 'percent';
		if ( ! in_array( $sale_value_type, array( 'percent', 'fixed' ), true ) ) {
			$sale_value_type = 'percent';
		}

		$rounding_mode = isset( $rule['rounding_mode'] ) ? trim( (string) $rule['rounding_mode'] ) : 'none';
		if ( ! in_array( $rounding_mode, self::ALLOWED_ROUNDING_MODES, true ) ) {
			return array(
				'valid' => false,
				'error' => 'حالت رندسازی نامعتبر است.',
				'rule'  => array(),
			);
		}

		$rounding_step = isset( $rule['rounding_step'] ) ? (int) $rule['rounding_step'] : 0;
		if ( 'none' !== $rounding_mode && ! in_array( $rounding_step, self::ALLOWED_ROUNDING_STEPS, true ) ) {
			return array(
				'valid' => false,
				'error' => 'پله رندسازی انتخاب‌شده معتبر نیست.',
				'rule'  => array(),
			);
		}

		if ( 'clear_sale' === $operation ) {
			$rounding_mode = 'none';
			$rounding_step = 0;
		}

		$skip_empty_price = true;
		if ( array_key_exists( 'skip_empty_price', $rule ) ) {
			$skip_empty_price = self::to_bool( $rule['skip_empty_price'], true );
		}

		$value = null;
		if ( 'clear_sale' !== $operation ) {
			$raw_val = array_key_exists( 'value', $rule ) ? $rule['value'] : null;
			$value   = self::normalize_number( $raw_val );

			if ( null === $value ) {
				return array(
					'valid' => false,
					'error' => 'لطفاً یک مقدار عددی معتبر وارد کنید.',
					'rule'  => array(),
				);
			}

			if ( 'set_fixed' === $operation && $value < 0 ) {
				return array(
					'valid' => false,
					'error' => 'قیمت ثابت نمی‌تواند منفی باشد.',
					'rule'  => array(),
				);
			}

			if ( 'sale_from_regular' === $operation ) {
				if ( $value <= 0 ) {
					return array(
						'valid' => false,
						'error' => 'مقدار تخفیف فروش ویژه باید بزرگ‌تر از صفر باشد.',
						'rule'  => array(),
					);
				}

				if ( 'percent' === $sale_value_type && $value >= 100 ) {
					return array(
						'valid' => false,
						'error' => 'درصد تخفیف فروش ویژه باید کمتر از ۱۰۰ درصد باشد.',
						'rule'  => array(),
					);
				}
			}
		}

		return array(
			'valid' => true,
			'error' => '',
			'rule'  => array(
				'target'           => $target,
				'operation'        => $operation,
				'value'            => $value,
				'sale_value_type'  => $sale_value_type,
				'rounding_mode'    => $rounding_mode,
				'rounding_step'    => $rounding_step,
				'skip_empty_price' => $skip_empty_price,
				'_validated'       => true,
			),
		);
	}

	/**
	 * Calculate the updated prices for a single product or variation item.
	 *
	 * Applies all financial safety guards:
	 * - Inquiry-only / empty price protection
	 * - No negative or accidental zero price
	 * - Sale price >= regular price conflict resolution/rejection
	 *
	 * @param array $item     Item data: id, parent_id, title, sku, type, old_regular, old_sale.
	 * @param array $rule     Bulk pricing rule (raw or pre-validated).
	 * @param int   $decimals Currency decimals (default 0 for Toman).
	 * @return array
	 */
	public static function calculate_item( array $item, array $rule, int $decimals = 0 ): array {
		if ( empty( $rule['_validated'] ) ) {
			$check = self::validate_rule( $rule );
			if ( ! $check['valid'] ) {
				return self::build_skipped_result(
					$item,
					'',
					'',
					'invalid_rule',
					$check['error'],
					array( $check['error'] ),
					$decimals
				);
			}
			$rule = $check['rule'];
		}

		$raw_old_reg  = isset( $item['old_regular'] ) ? $item['old_regular'] : '';
		$raw_old_sale = isset( $item['old_sale'] ) ? $item['old_sale'] : '';

		$old_reg_num  = self::normalize_number( $raw_old_reg );
		$old_sale_num = self::normalize_number( $raw_old_sale );

		$has_reg  = ( null !== $old_reg_num );
		$has_sale = ( null !== $old_sale_num );

		$old_reg_str  = $has_reg ? self::format_price( $old_reg_num, $decimals ) : '';
		$old_sale_str = $has_sale ? self::format_price( $old_sale_num, $decimals ) : '';

		$operation        = $rule['operation'];
		$target           = $rule['target'];
		$value            = $rule['value'];
		$sale_value_type  = $rule['sale_value_type'];
		$rounding_mode    = $rule['rounding_mode'];
		$rounding_step    = (int) $rule['rounding_step'];
		$skip_empty_price = (bool) $rule['skip_empty_price'];

		$warnings         = array();
		$clear_sale_dates = false;

		// 1. Operation: clear_sale.
		if ( 'clear_sale' === $operation ) {
			if ( ! $has_sale ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'no_sale_to_clear',
					'قیمت فروش ویژه ندارد',
					array(),
					$decimals
				);
			}

			return self::build_result(
				$item,
				$old_reg_str,
				$old_reg_str,
				$old_sale_str,
				'',
				$old_reg_num,
				$old_reg_num,
				$old_sale_num,
				null,
				true,
				'update',
				'',
				'',
				array()
			);
		}

		// 2. Operation: sale_from_regular.
		if ( 'sale_from_regular' === $operation ) {
			if ( ! $has_reg || $old_reg_num <= 0 ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'empty_price',
					'بدون قیمت عادی (تماس بگیرید)',
					array(),
					$decimals
				);
			}

			if ( 'percent' === $sale_value_type ) {
				$raw_sale = $old_reg_num * ( 1.0 - ( $value / 100.0 ) );
			} else {
				$raw_sale = $old_reg_num - $value;
			}

			$computed_sale = self::round_price( $raw_sale, $rounding_mode, $rounding_step, $decimals );

			if ( $computed_sale <= 0 ) {
				$warning = 'محاسبه قیمت فروش ویژه منجر به عدد صفر یا منفی شد و محصول رد گردید.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'negative_or_zero_prevented',
					'جلوگیری از قیمت صفر یا منفی',
					array( $warning ),
					$decimals
				);
			}

			if ( $computed_sale >= $old_reg_num ) {
				$warning = 'قیمت فروش ویژه جدید بزرگ‌تر یا مساوی قیمت عادی شد و محصول رد گردید.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'sale_exceeds_regular',
					'فروش ویژه بزرگ‌تر یا مساوی قیمت عادی',
					array( $warning ),
					$decimals
				);
			}

			$new_sale_str = self::format_price( $computed_sale, $decimals );
			if ( $new_sale_str === $old_sale_str ) {
				return self::build_result(
					$item,
					$old_reg_str,
					$old_reg_str,
					$old_sale_str,
					$new_sale_str,
					$old_reg_num,
					$old_reg_num,
					$old_sale_num,
					$computed_sale,
					false,
					'unchanged',
					'unchanged',
					'بدون تغییر',
					array()
				);
			}

			return self::build_result(
				$item,
				$old_reg_str,
				$old_reg_str,
				$old_sale_str,
				$new_sale_str,
				$old_reg_num,
				$old_reg_num,
				$old_sale_num,
				$computed_sale,
				false,
				'update',
				'',
				'',
				array()
			);
		}

		// 3. Operations: percent | fixed_delta | set_fixed.
		// Empty regular price guard (inquiry-only "تماس بگیرید").
		if ( ! $has_reg ) {
			if ( 'set_fixed' !== $operation ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'empty_price',
					'بدون قیمت عادی (تماس بگیرید)',
					array(),
					$decimals
				);
			}

			if ( $skip_empty_price ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'empty_price',
					'رد شد: محصول بدون قیمت (تماس بگیرید)',
					array(),
					$decimals
				);
			}

			if ( 'sale' === $target ) {
				$warning = 'محصول قیمت عادی ندارد؛ ثبت قیمت فروش ویژه بدون قیمت عادی مجاز نیست.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'sale_exceeds_regular',
					'بدون قیمت عادی برای ثبت فروش ویژه',
					array( $warning ),
					$decimals
				);
			}
		}

		// If targeting sale-only with relative op (percent/fixed_delta), empty sale price cannot be computed.
		if ( 'sale' === $target && ! $has_sale && 'set_fixed' !== $operation ) {
			return self::build_skipped_result(
				$item,
				$old_reg_str,
				$old_sale_str,
				'empty_price',
				'قیمت فروش ویژه خالی است',
				array(),
				$decimals
			);
		}

		$new_reg_num  = $old_reg_num;
		$new_sale_num = $old_sale_num;

		// Compute regular price if targeted.
		if ( 'regular' === $target || 'both' === $target ) {
			$reg_calc = self::apply_numeric_operation(
				$old_reg_num,
				$operation,
				$value,
				$rounding_mode,
				$rounding_step,
				$decimals
			);

			if ( ! $reg_calc['ok'] ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					$reg_calc['reason'],
					$reg_calc['label'],
					array( $reg_calc['warning'] ),
					$decimals
				);
			}

			$new_reg_num = $reg_calc['value'];
		}

		// Compute sale price if targeted.
		if ( 'sale' === $target || ( 'both' === $target && ( $has_sale || 'set_fixed' === $operation ) ) ) {
			$sale_calc = self::apply_numeric_operation(
				$old_sale_num,
				$operation,
				$value,
				$rounding_mode,
				$rounding_step,
				$decimals
			);

			if ( ! $sale_calc['ok'] ) {
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					$sale_calc['reason'],
					$sale_calc['label'],
					array( $sale_calc['warning'] ),
					$decimals
				);
			}

			$new_sale_num = $sale_calc['value'];
		}

		// Conflict guard: sale >= regular.
		if ( 'sale' === $target ) {
			if ( null === $old_reg_num ) {
				$warning = 'محصول قیمت عادی ندارد؛ ثبت قیمت فروش ویژه مجاز نیست.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'sale_exceeds_regular',
					'فروش ویژه بدون قیمت عادی',
					array( $warning ),
					$decimals
				);
			}

			if ( null !== $new_sale_num && $new_sale_num <= 0 ) {
				$warning = 'قیمت فروش ویژه جدید صفر یا منفی شد و محصول رد گردید.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'negative_or_zero_prevented',
					'جلوگیری از قیمت صفر یا منفی',
					array( $warning ),
					$decimals
				);
			}

			if ( null !== $new_sale_num && $new_sale_num >= $old_reg_num ) {
				$warning = 'قیمت فروش ویژه جدید بزرگ‌تر یا مساوی قیمت عادی است و محصول رد گردید.';
				return self::build_skipped_result(
					$item,
					$old_reg_str,
					$old_sale_str,
					'sale_exceeds_regular',
					'فروش ویژه بزرگ‌تر یا مساوی قیمت عادی',
					array( $warning ),
					$decimals
				);
			}
		} elseif ( null !== $new_sale_num && null !== $new_reg_num && $new_sale_num >= $new_reg_num ) {
			// Target is regular or both: auto-clear conflicting sale price and clear sale dates.
			$new_sale_num     = null;
			$clear_sale_dates = true;
			$warnings[]       = 'قیمت فروش ویژه مساوی یا بیشتر از قیمت عادی جدید شد و به‌صورت خودکار حذف گردید.';
		}

		$new_reg_str  = self::format_price( $new_reg_num, $decimals );
		$new_sale_str = self::format_price( $new_sale_num, $decimals );

		if ( '' === $new_sale_str && '' !== $old_sale_str ) {
			$clear_sale_dates = true;
		}

		if ( $new_reg_str === $old_reg_str && $new_sale_str === $old_sale_str ) {
			return self::build_result(
				$item,
				$old_reg_str,
				$new_reg_str,
				$old_sale_str,
				$new_sale_str,
				$old_reg_num,
				$new_reg_num,
				$old_sale_num,
				$new_sale_num,
				false,
				'unchanged',
				'unchanged',
				'بدون تغییر',
				$warnings
			);
		}

		return self::build_result(
			$item,
			$old_reg_str,
			$new_reg_str,
			$old_sale_str,
			$new_sale_str,
			$old_reg_num,
			$new_reg_num,
			$old_sale_num,
			$new_sale_num,
			$clear_sale_dates,
			'update',
			'',
			'',
			$warnings
		);
	}

	/**
	 * Build a concise, human-readable Persian summary for a pricing rule.
	 *
	 * @param array  $rule           Rule array (raw or validated).
	 * @param string $currency_label Currency label (default تومان).
	 * @return string
	 */
	public static function describe_rule( array $rule, string $currency_label = 'تومان' ): string {
		$check = ! empty( $rule['_validated'] ) ? array(
			'valid' => true,
			'rule'  => $rule,
		) : self::validate_rule( $rule );

		if ( ! $check['valid'] ) {
			return 'عملیات ویرایش گروهی قیمت';
		}

		$r = $check['rule'];

		$target_labels = array(
			'regular' => 'قیمت عادی',
			'sale'    => 'قیمت فروش ویژه',
			'both'    => 'هر دو قیمت',
		);
		$target_text   = isset( $target_labels[ $r['target'] ] ) ? $target_labels[ $r['target'] ] : 'قیمت عادی';

		$summary = '';

		switch ( $r['operation'] ) {
			case 'percent':
				$val = (float) $r['value'];
				$dir = ( $val >= 0 ) ? 'افزایش' : 'کاهش';
				$abs = self::format_human_number( abs( $val ) );
				$summary = sprintf( '%s %s٪ %s', $dir, $abs, $target_text );
				break;

			case 'fixed_delta':
				$val = (float) $r['value'];
				$dir = ( $val >= 0 ) ? 'افزایش' : 'کاهش';
				$abs = self::format_human_number( abs( $val ) );
				$summary = sprintf( '%s %s %s به %s', $dir, $abs, $currency_label, $target_text );
				if ( $val < 0 ) {
					$summary = sprintf( '%s %s %s از %s', $dir, $abs, $currency_label, $target_text );
				}
				break;

			case 'set_fixed':
				$abs     = self::format_human_number( (float) $r['value'] );
				$summary = sprintf( 'تنظیم %s به %s %s', $target_text, $abs, $currency_label );
				break;

			case 'sale_from_regular':
				$abs = self::format_human_number( (float) $r['value'] );
				if ( 'percent' === $r['sale_value_type'] ) {
					$summary = sprintf( 'تنظیم فروش ویژه با %s٪ تخفیف از قیمت عادی', $abs );
				} else {
					$summary = sprintf( 'تنظیم فروش ویژه با %s %s تخفیف از قیمت عادی', $abs, $currency_label );
				}
				break;

			case 'clear_sale':
				$summary = 'حذف قیمت فروش ویژه';
				break;
		}

		if ( 'none' !== $r['rounding_mode'] && (int) $r['rounding_step'] > 0 ) {
			$mode_labels = array(
				'nearest' => 'نزدیک‌ترین',
				'ceil'    => 'بالا تا مضرب',
				'floor'   => 'پایین تا مضرب',
			);
			$mode_text   = isset( $mode_labels[ $r['rounding_mode'] ] ) ? $mode_labels[ $r['rounding_mode'] ] : '';
			$step_text   = self::format_human_number( (float) $r['rounding_step'] );
			if ( '' !== $mode_text ) {
				$summary .= sprintf( ' (گرد به %s %s %s)', $mode_text, $step_text, $currency_label );
			}
		}

		return $summary;
	}

	/**
	 * Convert ASCII digits to Persian digits for human-readable summaries.
	 *
	 * @param string $value Input string.
	 * @return string
	 */
	public static function to_persian_digits( string $value ): string {
		$ascii   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		return str_replace( $ascii, $persian, $value );
	}

	/**
	 * Apply a single numeric operation (percent, fixed_delta, set_fixed) with negative/zero guards.
	 *
	 * @param float|null $base          Existing base price (or null).
	 * @param string     $operation     Operation name.
	 * @param float      $value         Normalized operand value.
	 * @param string     $rounding_mode Rounding mode.
	 * @param int        $rounding_step Rounding step.
	 * @param int        $decimals      Decimal places.
	 * @return array{ok:bool,value:?float,reason:string,label:string,warning:string}
	 */
	private static function apply_numeric_operation(
		?float $base,
		string $operation,
		float $value,
		string $rounding_mode,
		int $rounding_step,
		int $decimals
	): array {
		switch ( $operation ) {
			case 'percent':
				$raw = (float) $base * ( 1.0 + ( $value / 100.0 ) );
				break;
			case 'fixed_delta':
				$raw = (float) $base + $value;
				break;
			case 'set_fixed':
				$raw = $value;
				break;
			default:
				return array(
					'ok'      => false,
					'value'   => null,
					'reason'  => 'invalid_rule',
					'label'   => 'عملیات نامعتبر',
					'warning' => 'عملیات قیمتی پشتیبانی نمی‌شود.',
				);
		}

		$computed = self::round_price( $raw, $rounding_mode, $rounding_step, $decimals );

		$is_decreasing_op = (
			( 'percent' === $operation && $value < 0 ) ||
			( 'fixed_delta' === $operation && $value < 0 ) ||
			'floor' === $rounding_mode
		);

		// Guard 1: Never allow negative prices.
		if ( $computed < 0 ) {
			return array(
				'ok'      => false,
				'value'   => null,
				'reason'  => 'negative_or_zero_prevented',
				'label'   => 'جلوگیری از قیمت منفی',
				'warning' => 'قیمت محاسبه‌شده منفی شد و برای جلوگیری از خطای مالی رد گردید.',
			);
		}

		// Guard 2: Never allow a decreasing op or floor rounding to turn a positive price into 0 (free).
		if ( null !== $base && $base > 0 && $computed <= 0 && ( $is_decreasing_op || ( 'set_fixed' !== $operation ) ) ) {
			return array(
				'ok'      => false,
				'value'   => null,
				'reason'  => 'negative_or_zero_prevented',
				'label'   => 'جلوگیری از صفر شدن قیمت',
				'warning' => 'کاهش قیمت یا رندسازی رو به پایین باعث صفر (رایگان) شدن محصول می‌شد و رد گردید.',
			);
		}

		// Guard 3: Even for set_fixed with floor rounding on positive target, prevent accidental zero.
		if ( 'set_fixed' === $operation && $value > 0 && 'floor' === $rounding_mode && $computed <= 0 ) {
			return array(
				'ok'      => false,
				'value'   => null,
				'reason'  => 'negative_or_zero_prevented',
				'label'   => 'جلوگیری از صفر شدن قیمت',
				'warning' => 'رندسازی رو به پایین باعث صفر شدن قیمت ثابت می‌شد و رد گردید.',
			);
		}

		return array(
			'ok'      => true,
			'value'   => $computed,
			'reason'  => '',
			'label'   => '',
			'warning' => '',
		);
	}

	/**
	 * Build a skipped item response structure.
	 *
	 * @param array  $item         Input item.
	 * @param string $old_reg_str  Formatted old regular price.
	 * @param string $old_sale_str Formatted old sale price.
	 * @param string $reason       Machine skip reason code.
	 * @param string $label        Persian skip reason label.
	 * @param array  $warnings     Warning messages.
	 * @param int    $decimals     Decimal precision.
	 * @return array
	 */
	private static function build_skipped_result(
		array $item,
		string $old_reg_str,
		string $old_sale_str,
		string $reason,
		string $label,
		array $warnings,
		int $decimals
	): array {
		unset( $decimals );
		return array(
			'id'                => isset( $item['id'] ) ? abs( (int) $item['id'] ) : 0,
			'parent_id'         => isset( $item['parent_id'] ) ? abs( (int) $item['parent_id'] ) : 0,
			'title'             => isset( $item['title'] ) ? (string) $item['title'] : '',
			'sku'               => isset( $item['sku'] ) ? (string) $item['sku'] : '',
			'type'              => isset( $item['type'] ) ? (string) $item['type'] : 'simple',
			'old_regular'       => $old_reg_str,
			'new_regular'       => $old_reg_str,
			'old_sale'          => $old_sale_str,
			'new_sale'          => $old_sale_str,
			'regular_delta_pct' => null,
			'sale_delta_pct'    => null,
			'clear_sale_dates'  => false,
			'status'            => 'skipped',
			'skip_reason'       => $reason,
			'skip_reason_label' => $label,
			'warnings'          => $warnings,
		);
	}

	/**
	 * Build a standard calculation result array.
	 *
	 * @param array      $item             Input item.
	 * @param string     $old_reg_str      Old regular price string.
	 * @param string     $new_reg_str      New regular price string.
	 * @param string     $old_sale_str     Old sale price string.
	 * @param string     $new_sale_str     New sale price string.
	 * @param float|null $old_reg_num      Old regular float.
	 * @param float|null $new_reg_num      New regular float.
	 * @param float|null $old_sale_num     Old sale float.
	 * @param float|null $new_sale_num     New sale float.
	 * @param bool       $clear_sale_dates Whether scheduled sale dates must be cleared.
	 * @param string     $status           update|skipped|unchanged.
	 * @param string     $skip_reason      Machine skip reason.
	 * @param string     $skip_label       Human skip label.
	 * @param array      $warnings         Warning strings.
	 * @return array
	 */
	private static function build_result(
		array $item,
		string $old_reg_str,
		string $new_reg_str,
		string $old_sale_str,
		string $new_sale_str,
		?float $old_reg_num,
		?float $new_reg_num,
		?float $old_sale_num,
		?float $new_sale_num,
		bool $clear_sale_dates,
		string $status,
		string $skip_reason,
		string $skip_label,
		array $warnings
	): array {
		$reg_delta_pct = null;
		if ( null !== $old_reg_num && $old_reg_num > 0 && null !== $new_reg_num ) {
			$reg_delta_pct = round( ( ( $new_reg_num - $old_reg_num ) / $old_reg_num ) * 100.0, 2 );
		}

		$sale_delta_pct = null;
		if ( null !== $old_sale_num && $old_sale_num > 0 && null !== $new_sale_num ) {
			$sale_delta_pct = round( ( ( $new_sale_num - $old_sale_num ) / $old_sale_num ) * 100.0, 2 );
		}

		return array(
			'id'                => isset( $item['id'] ) ? abs( (int) $item['id'] ) : 0,
			'parent_id'         => isset( $item['parent_id'] ) ? abs( (int) $item['parent_id'] ) : 0,
			'title'             => isset( $item['title'] ) ? (string) $item['title'] : '',
			'sku'               => isset( $item['sku'] ) ? (string) $item['sku'] : '',
			'type'              => isset( $item['type'] ) ? (string) $item['type'] : 'simple',
			'old_regular'       => $old_reg_str,
			'new_regular'       => $new_reg_str,
			'old_sale'          => $old_sale_str,
			'new_sale'          => $new_sale_str,
			'regular_delta_pct' => $reg_delta_pct,
			'sale_delta_pct'    => $sale_delta_pct,
			'clear_sale_dates'  => $clear_sale_dates,
			'status'            => $status,
			'skip_reason'       => $skip_reason,
			'skip_reason_label' => $skip_label,
			'warnings'          => $warnings,
		);
	}

	/**
	 * Format a number with Persian digits and thousands separators for summaries.
	 *
	 * @param float $number Numeric value.
	 * @return string
	 */
	private static function format_human_number( float $number ): string {
		if ( floor( $number ) === $number ) {
			$formatted = number_format( $number, 0, '.', '٬' );
		} else {
			$formatted = rtrim( rtrim( number_format( $number, 2, '.', '٬' ), '0' ), '.' );
		}
		return self::to_persian_digits( $formatted );
	}

	/**
	 * Safely convert mixed boolean input.
	 *
	 * @param mixed $val     Raw value.
	 * @param bool  $default Fallback boolean.
	 * @return bool
	 */
	private static function to_bool( $val, bool $default = true ): bool {
		if ( is_bool( $val ) ) {
			return $val;
		}
		if ( is_int( $val ) || is_float( $val ) ) {
			return (bool) $val;
		}
		if ( is_string( $val ) ) {
			$lower = strtolower( trim( $val ) );
			if ( in_array( $lower, array( '1', 'true', 'yes', 'on' ), true ) ) {
				return true;
			}
			if ( in_array( $lower, array( '0', 'false', 'no', 'off', '' ), true ) ) {
				return false;
			}
		}
		return $default;
	}
}
