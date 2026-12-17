<?php
/**
 * Admin page template for TarazGheymat (WooCommerce Bulk Price Editor by SirAmirTey).
 *
 * @package SirAmirTey\TarazGheymat
 */

defined( 'ABSPATH' ) || exit;

$tz_dir = ( function_exists( 'is_rtl' ) && ! is_rtl() ) ? 'ltr' : 'rtl';
$tz_ver = defined( 'TZ_GHEYMAT_VERSION' ) ? TZ_GHEYMAT_VERSION : '1.0.0';
?>
<div id="tz-app" class="tz-app" dir="<?php echo esc_attr( $tz_dir ); ?>">

	<noscript>
		<div class="tz-noscript" role="alert">
			<?php echo esc_html__( 'برای استفاده از افزونه ترازقیمت، فعال بودن جاوااسکریپت در مرورگر الزامی است.', 'taraz-gheymat' ); ?>
		</div>
	</noscript>

	<!-- Top Brand Header & Tabs -->
	<header class="tz-header">
		<div class="tz-brand">
			<div class="tz-brand-mark" aria-hidden="true">
				<svg width="26" height="26" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
					<rect x="1.5" y="1.5" width="25" height="25" rx="7" fill="currentColor" opacity="0.1"/>
					<path d="M14 6.5V21.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
					<path d="M7.5 11.5L14 9L20.5 11.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
					<path d="M6.5 16.5L8.5 11.5L10.5 16.5C10.5 17.6 9.6 18.5 8.5 18.5C7.4 18.5 6.5 17.6 6.5 16.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
					<path d="M17.5 16.5L19.5 11.5L21.5 16.5C21.5 17.6 20.6 18.5 19.5 18.5C18.4 18.5 17.5 17.6 17.5 16.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
					<path d="M10.5 21.5H17.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
				</svg>
			</div>
			<div class="tz-brand-text">
				<div class="tz-brand-title-row">
					<h1 class="tz-title"><?php echo esc_html__( 'ترازقیمت', 'taraz-gheymat' ); ?></h1>
					<span class="tz-version-pill"><?php echo esc_html( 'v' . $tz_ver ); ?></span>
					<a
						href="<?php echo esc_url( 'https://siramirtey.ir' ); ?>"
						target="_blank"
						rel="noopener noreferrer"
						class="tz-author-pill"
					><?php echo esc_html__( 'توسعه‌یافته توسط siramirtey.ir', 'taraz-gheymat' ); ?></a>
				</div>
				<p class="tz-subtitle"><?php echo esc_html__( 'تغییر قیمت گروهی و سریع محصولات ووکامرس با پیش‌نمایش زنده، رندسازی هوشمند و بازگردانی تک‌کلیکی', 'taraz-gheymat' ); ?></p>
			</div>
		</div>

		<nav class="tz-tabs" role="tablist" aria-label="<?php echo esc_attr__( 'بخش‌های ترازقیمت', 'taraz-gheymat' ); ?>">
			<button
				type="button"
				id="tz-tab-products"
				class="tz-tab tz-tab-active"
				role="tab"
				aria-selected="true"
				aria-controls="tz-panel-products"
				data-tab="products"
			>
				<svg class="tz-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
					<polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
					<line x1="12" y1="22.08" x2="12" y2="12"/>
				</svg>
				<span><?php echo esc_html__( 'ویرایشگر محصولات', 'taraz-gheymat' ); ?></span>
			</button>

			<button
				type="button"
				id="tz-tab-history"
				class="tz-tab"
				role="tab"
				aria-selected="false"
				aria-controls="tz-panel-history"
				data-tab="history"
			>
				<svg class="tz-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/>
					<path d="M3 3v5h5"/>
					<path d="M12 7v5l4 2"/>
				</svg>
				<span><?php echo esc_html__( 'تاریخچه و بازگشت', 'taraz-gheymat' ); ?></span>
				<span id="tz-history-badge" class="tz-tab-badge tz-num" aria-label="<?php echo esc_attr__( 'تعداد عملیات ثبت‌شده', 'taraz-gheymat' ); ?>">0</span>
			</button>
		</nav>
	</header>

	<!-- Panel 1: Products Editor -->
	<section
		id="tz-panel-products"
		class="tz-panel"
		role="tabpanel"
		aria-labelledby="tz-tab-products"
	>
		<!-- Combined Filter Toolbar -->
		<div class="tz-toolbar" aria-label="<?php echo esc_attr__( 'فیلتر و جستجوی محصولات', 'taraz-gheymat' ); ?>">
			<div class="tz-toolbar-primary">
				<div class="tz-search-wrap">
					<span class="tz-search-icon" aria-hidden="true">
						<svg class="tz-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
							<circle cx="11" cy="11" r="8"/>
							<line x1="21" y1="21" x2="16.65" y2="16.65"/>
						</svg>
					</span>
					<input
						type="search"
						id="tz-filter-search"
						class="tz-input tz-search-input"
						placeholder="<?php echo esc_attr__( 'جستجو با نام محصول، شناسه (ID) یا کد کالا (SKU)...', 'taraz-gheymat' ); ?>"
						autocomplete="off"
					/>
					<button
						type="button"
						id="tz-search-clear"
						class="tz-input-clear"
						aria-label="<?php echo esc_attr__( 'پاک کردن جستجو', 'taraz-gheymat' ); ?>"
						hidden
					>
						<svg class="tz-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<line x1="18" y1="6" x2="6" y2="18"/>
							<line x1="6" y1="6" x2="18" y2="18"/>
						</svg>
					</button>
				</div>

				<div class="tz-toolbar-actions">
					<button
						type="button"
						id="tz-mobile-filter-toggle"
						class="tz-btn tz-btn-secondary tz-mobile-only"
						aria-expanded="false"
						aria-controls="tz-filter-grid"
					>
						<svg class="tz-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
						</svg>
						<span><?php echo esc_html__( 'فیلترها', 'taraz-gheymat' ); ?></span>
						<span id="tz-active-filter-count" class="tz-pill-count tz-num" hidden>0</span>
					</button>

					<button
						type="button"
						id="tz-reset-filters"
						class="tz-btn tz-btn-ghost"
						hidden
					>
						<svg class="tz-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<line x1="18" y1="6" x2="6" y2="18"/>
							<line x1="6" y1="6" x2="18" y2="18"/>
						</svg>
						<span><?php echo esc_html__( 'پاکسازی فیلترها', 'taraz-gheymat' ); ?></span>
					</button>
				</div>
			</div>

			<div id="tz-filter-grid" class="tz-filter-grid">
				<div class="tz-field">
					<label for="tz-filter-category" class="tz-label"><?php echo esc_html__( 'دسته‌بندی', 'taraz-gheymat' ); ?></label>
					<select id="tz-filter-category" class="tz-select">
						<option value=""><?php echo esc_html__( 'همه دسته‌بندی‌ها', 'taraz-gheymat' ); ?></option>
					</select>
				</div>

				<div class="tz-field">
					<label for="tz-filter-type" class="tz-label"><?php echo esc_html__( 'نوع محصول', 'taraz-gheymat' ); ?></label>
					<select id="tz-filter-type" class="tz-select">
						<option value="all"><?php echo esc_html__( 'همه انواع', 'taraz-gheymat' ); ?></option>
						<option value="simple"><?php echo esc_html__( 'ساده', 'taraz-gheymat' ); ?></option>
						<option value="variable"><?php echo esc_html__( 'متغیر', 'taraz-gheymat' ); ?></option>
					</select>
				</div>

				<div class="tz-field">
					<label for="tz-filter-stock" class="tz-label"><?php echo esc_html__( 'وضعیت موجودی', 'taraz-gheymat' ); ?></label>
					<select id="tz-filter-stock" class="tz-select">
						<option value="all"><?php echo esc_html__( 'همه وضعیت‌ها', 'taraz-gheymat' ); ?></option>
						<option value="instock"><?php echo esc_html__( 'موجود', 'taraz-gheymat' ); ?></option>
						<option value="outofstock"><?php echo esc_html__( 'ناموجود', 'taraz-gheymat' ); ?></option>
						<option value="onbackorder"><?php echo esc_html__( 'پیش‌خرید', 'taraz-gheymat' ); ?></option>
					</select>
				</div>

				<div class="tz-field">
					<label for="tz-filter-sale" class="tz-label"><?php echo esc_html__( 'فروش ویژه', 'taraz-gheymat' ); ?></label>
					<select id="tz-filter-sale" class="tz-select">
						<option value="all"><?php echo esc_html__( 'همه تخفیف‌ها', 'taraz-gheymat' ); ?></option>
						<option value="on_sale"><?php echo esc_html__( 'دارای فروش ویژه', 'taraz-gheymat' ); ?></option>
						<option value="not_on_sale"><?php echo esc_html__( 'بدون فروش ویژه', 'taraz-gheymat' ); ?></option>
					</select>
				</div>

				<div class="tz-field tz-field-range">
					<label for="tz-filter-min-price" class="tz-label"><?php echo esc_html__( 'بازه قیمت (تومان)', 'taraz-gheymat' ); ?></label>
					<div class="tz-range-inputs">
						<input
							type="text"
							inputmode="numeric"
							id="tz-filter-min-price"
							class="tz-input tz-input-num"
							placeholder="<?php echo esc_attr__( 'از قیمت', 'taraz-gheymat' ); ?>"
							autocomplete="off"
						/>
						<span class="tz-range-sep" aria-hidden="true">–</span>
						<input
							type="text"
							inputmode="numeric"
							id="tz-filter-max-price"
							class="tz-input tz-input-num"
							placeholder="<?php echo esc_attr__( 'تا قیمت', 'taraz-gheymat' ); ?>"
							autocomplete="off"
						/>
					</div>
				</div>
			</div>
		</div>

		<!-- Smart Contextual Selection Banner -->
		<div id="tz-selection-banner" class="tz-selection-banner" role="status" aria-live="polite" hidden></div>

		<!-- Error State Banner -->
		<div id="tz-products-error" class="tz-alert tz-alert-danger" role="alert" hidden></div>

		<!-- Main Product Table Surface -->
		<div class="tz-surface-card">
			<div class="tz-table-meta">
				<div id="tz-results-summary" class="tz-results-summary">
					<?php echo esc_html__( 'در حال بارگذاری محصولات...', 'taraz-gheymat' ); ?>
				</div>
				<div class="tz-table-meta-controls">
					<span class="tz-quick-tip"><?php echo esc_html__( 'راهنما: برای ویرایش تکی، روی قیمت کلیک کنید؛ برای تغییر گروهی، تیک محصولات را بزنید.', 'taraz-gheymat' ); ?></span>
					<label for="tz-per-page" class="tz-inline-label"><?php echo esc_html__( 'تعداد در صفحه:', 'taraz-gheymat' ); ?></label>
					<select id="tz-per-page" class="tz-select tz-select-sm">
						<option value="25" selected>25</option>
						<option value="50">50</option>
						<option value="100">100</option>
					</select>
				</div>
			</div>

			<div class="tz-table-scroll">
				<table class="tz-table" aria-describedby="tz-results-summary">
					<thead>
						<tr>
							<th scope="col" class="tz-col-check">
								<label class="tz-checkbox-wrap">
									<input
										type="checkbox"
										id="tz-select-all-page"
										class="tz-checkbox"
										aria-label="<?php echo esc_attr__( 'انتخاب همه محصولات این صفحه', 'taraz-gheymat' ); ?>"
									/>
								</label>
							</th>
							<th scope="col" class="tz-col-product"><?php echo esc_html__( 'محصول', 'taraz-gheymat' ); ?></th>
							<th scope="col" class="tz-col-type"><?php echo esc_html__( 'نوع', 'taraz-gheymat' ); ?></th>
							<th scope="col" class="tz-col-stock"><?php echo esc_html__( 'موجودی', 'taraz-gheymat' ); ?></th>
							<th scope="col" class="tz-col-price"><?php echo esc_html__( 'قیمت عادی', 'taraz-gheymat' ); ?></th>
							<th scope="col" class="tz-col-sale"><?php echo esc_html__( 'قیمت فروش ویژه', 'taraz-gheymat' ); ?></th>
						</tr>
					</thead>
					<tbody id="tz-products-tbody"></tbody>
				</table>
			</div>

			<div id="tz-pagination" class="tz-pagination" aria-label="<?php echo esc_attr__( 'صفحه‌بندی محصولات', 'taraz-gheymat' ); ?>"></div>
		</div>
	</section>

	<!-- Panel 2: History & Undo -->
	<section
		id="tz-panel-history"
		class="tz-panel"
		role="tabpanel"
		aria-labelledby="tz-tab-history"
		hidden
	>
		<div class="tz-history-toolbar">
			<div class="tz-status-pills" role="group" aria-label="<?php echo esc_attr__( 'فیلتر وضعیت تاریخچه', 'taraz-gheymat' ); ?>">
				<button type="button" class="tz-status-pill tz-status-pill-active" data-status="all"><?php echo esc_html__( 'همه', 'taraz-gheymat' ); ?></button>
				<button type="button" class="tz-status-pill" data-status="applied"><?php echo esc_html__( 'اعمال‌شده', 'taraz-gheymat' ); ?></button>
				<button type="button" class="tz-status-pill" data-status="in_progress"><?php echo esc_html__( 'ناتمام', 'taraz-gheymat' ); ?></button>
				<button type="button" class="tz-status-pill" data-status="reverted"><?php echo esc_html__( 'بازگردانی‌شده', 'taraz-gheymat' ); ?></button>
			</div>

			<button type="button" id="tz-history-refresh" class="tz-btn tz-btn-secondary tz-btn-sm">
				<svg class="tz-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<polyline points="23 4 23 10 17 10"/>
					<polyline points="1 20 1 14 7 14"/>
					<path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>
				</svg>
				<span><?php echo esc_html__( 'بروزرسانی', 'taraz-gheymat' ); ?></span>
			</button>
		</div>

		<div id="tz-history-error" class="tz-alert tz-alert-danger" role="alert" hidden></div>

		<div class="tz-surface-card">
			<div class="tz-table-scroll">
				<table class="tz-table tz-history-table">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'شناسه بچ', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'نوع', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'کاربر', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'تاریخ', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'شرح عملیات', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'تغییرات', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'وضعیت', 'taraz-gheymat' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'عملیات', 'taraz-gheymat' ); ?></th>
						</tr>
					</thead>
					<tbody id="tz-history-tbody"></tbody>
				</table>
			</div>

			<div id="tz-history-pagination" class="tz-pagination" aria-label="<?php echo esc_attr__( 'صفحه‌بندی تاریخچه', 'taraz-gheymat' ); ?>"></div>
		</div>
	</section>

	<!-- High-Contrast Elevated Light Sticky Bottom Bulk Action Panel -->
	<aside
		id="tz-bulk-bar"
		class="tz-bulk-bar"
		aria-label="<?php echo esc_attr__( 'پنل تغییر قیمت گروهی', 'taraz-gheymat' ); ?>"
		aria-hidden="true"
	>
		<div class="tz-bulk-bar-inner">
			<!-- Top Status + Live Plain-Persian Formula Preview + Advanced Toggle -->
			<div class="tz-bulk-bar-top">
				<div class="tz-bulk-selection-info">
					<span id="tz-bulk-count-badge" class="tz-bulk-count-badge">
						<span class="tz-num" id="tz-bulk-count-num">0</span>
						<span><?php echo esc_html__( 'محصول انتخاب شده', 'taraz-gheymat' ); ?></span>
					</span>
					<button
						type="button"
						id="tz-bulk-clear-selection"
						class="tz-btn tz-btn-ghost tz-btn-sm"
						aria-label="<?php echo esc_attr__( 'لغو انتخاب محصولات', 'taraz-gheymat' ); ?>"
					>
						<svg class="tz-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<line x1="18" y1="6" x2="6" y2="18"/>
							<line x1="6" y1="6" x2="18" y2="18"/>
						</svg>
						<span><?php echo esc_html__( 'لغو انتخاب', 'taraz-gheymat' ); ?></span>
					</button>
				</div>

				<div id="tz-bulk-live-preview" class="tz-bulk-live-preview" aria-live="polite">
					<svg class="tz-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="10"/>
						<line x1="12" y1="16" x2="12" y2="12"/>
						<line x1="12" y1="8" x2="12.01" y2="8"/>
					</svg>
					<span id="tz-bulk-live-preview-text"><?php echo esc_html__( 'نوع تغییر و مقدار را وارد کنید تا نتیجه نمونه همین‌جا نمایش داده شود.', 'taraz-gheymat' ); ?></span>
				</div>

				<button
					type="button"
					id="tz-bulk-advanced-toggle"
					class="tz-btn tz-btn-secondary tz-btn-sm tz-advanced-toggle"
					aria-expanded="false"
					aria-controls="tz-bulk-advanced"
				>
					<svg class="tz-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="4" y1="21" x2="4" y2="14"/>
						<line x1="4" y1="10" x2="4" y2="3"/>
						<line x1="12" y1="21" x2="12" y2="12"/>
						<line x1="12" y1="8" x2="12" y2="3"/>
						<line x1="20" y1="21" x2="20" y2="16"/>
						<line x1="20" y1="12" x2="20" y2="3"/>
						<line x1="1" y1="14" x2="7" y2="14"/>
						<line x1="9" y1="8" x2="15" y2="8"/>
						<line x1="17" y1="16" x2="23" y2="16"/>
					</svg>
					<span><?php echo esc_html__( 'هدف و رندسازی', 'taraz-gheymat' ); ?></span>
					<span id="tz-bulk-advanced-summary" class="tz-advanced-chip"><?php echo esc_html__( 'قیمت عادی · بدون رند', 'taraz-gheymat' ); ?></span>
				</button>
			</div>

			<!-- Main Simple 3-Step Workflow Row -->
			<div class="tz-bulk-bar-main">
				<!-- Step 1: Plain-Persian Action Choice Pills -->
				<div class="tz-bulk-step tz-bulk-step-action">
					<span class="tz-step-label"><?php echo esc_html__( '۱. چه‌کاری انجام شود؟', 'taraz-gheymat' ); ?></span>
					<div id="tz-bulk-action-pills" class="tz-action-pills" role="radiogroup" aria-label="<?php echo esc_attr__( 'انتخاب نوع عملیات قیمت', 'taraz-gheymat' ); ?>">
						<button type="button" class="tz-action-pill tz-action-pill-active" data-action="increase" role="radio" aria-checked="true">
							<svg class="tz-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<line x1="12" y1="19" x2="12" y2="5"/><polyline points="5 12 12 5 19 12"/>
							</svg>
							<span><?php echo esc_html__( 'افزایش قیمت', 'taraz-gheymat' ); ?></span>
						</button>
						<button type="button" class="tz-action-pill" data-action="decrease" role="radio" aria-checked="false">
							<svg class="tz-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<line x1="12" y1="5" x2="12" y2="19"/><polyline points="19 12 12 19 5 12"/>
							</svg>
							<span><?php echo esc_html__( 'کاهش قیمت', 'taraz-gheymat' ); ?></span>
						</button>
						<button type="button" class="tz-action-pill" data-action="set_fixed" role="radio" aria-checked="false">
							<span><?php echo esc_html__( 'قیمت ثابت', 'taraz-gheymat' ); ?></span>
						</button>
						<button type="button" class="tz-action-pill" data-action="sale_from_regular" role="radio" aria-checked="false">
							<span><?php echo esc_html__( 'ثبت تخفیف ویژه', 'taraz-gheymat' ); ?></span>
						</button>
						<button type="button" class="tz-action-pill tz-action-pill-danger" data-action="clear_sale" role="radio" aria-checked="false">
							<span><?php echo esc_html__( 'حذف تخفیف', 'taraz-gheymat' ); ?></span>
						</button>
					</div>
				</div>

				<!-- Step 2: Clean Positive Value + Unit Toggle -->
				<div class="tz-bulk-step tz-bulk-step-value" id="tz-bulk-value-group">
					<label for="tz-bulk-value" id="tz-bulk-value-label" class="tz-step-label"><?php echo esc_html__( '۲. چقدر افزایش یابد؟', 'taraz-gheymat' ); ?></label>
					<div class="tz-value-control">
						<input
							type="text"
							inputmode="decimal"
							id="tz-bulk-value"
							class="tz-input tz-input-num tz-bulk-value-input"
							placeholder="<?php echo esc_attr__( 'مثلاً 10', 'taraz-gheymat' ); ?>"
							autocomplete="off"
						/>
						<div id="tz-bulk-unit-toggle" class="tz-unit-toggle" role="group" aria-label="<?php echo esc_attr__( 'واحد تغییر قیمت', 'taraz-gheymat' ); ?>">
							<button type="button" class="tz-unit-btn tz-unit-btn-active" data-unit="percent"><?php echo esc_html__( 'درصد ٪', 'taraz-gheymat' ); ?></button>
							<button type="button" class="tz-unit-btn" data-unit="fixed"><?php echo esc_html__( 'تومان', 'taraz-gheymat' ); ?></button>
						</div>
						<span id="tz-bulk-unit-fixed-label" class="tz-unit-fixed-label" hidden><?php echo esc_html__( 'تومان', 'taraz-gheymat' ); ?></span>
					</div>
				</div>

				<!-- Step 3: Single Primary Action Button -->
				<div class="tz-bulk-step tz-bulk-step-cta">
					<span class="tz-step-label tz-step-label-spacer" aria-hidden="true">&nbsp;</span>
					<button type="button" id="tz-bulk-preview-btn" class="tz-btn tz-btn-primary tz-bulk-cta-btn">
						<svg class="tz-icon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
							<circle cx="12" cy="12" r="3"/>
						</svg>
						<span><?php echo esc_html__( 'پیش‌نمایش و اعمال', 'taraz-gheymat' ); ?></span>
					</button>
				</div>
			</div>

			<!-- Collapsible Advanced Options Drawer (Target, Rounding, Safety Guard) -->
			<div id="tz-bulk-advanced" class="tz-bulk-advanced" hidden>
				<div class="tz-advanced-group" id="tz-bulk-target-group">
					<span class="tz-label"><?php echo esc_html__( 'اعمال روی کدام قیمت؟', 'taraz-gheymat' ); ?></span>
					<div id="tz-bulk-target-pills" class="tz-segmented" role="radiogroup" aria-label="<?php echo esc_attr__( 'قیمت هدف', 'taraz-gheymat' ); ?>">
						<button type="button" class="tz-seg-btn tz-seg-btn-active" data-target="regular" role="radio" aria-checked="true"><?php echo esc_html__( 'فقط قیمت عادی', 'taraz-gheymat' ); ?></button>
						<button type="button" class="tz-seg-btn" data-target="sale" role="radio" aria-checked="false"><?php echo esc_html__( 'فقط فروش ویژه', 'taraz-gheymat' ); ?></button>
						<button type="button" class="tz-seg-btn" data-target="both" role="radio" aria-checked="false"><?php echo esc_html__( 'هر دو قیمت', 'taraz-gheymat' ); ?></button>
					</div>
				</div>

				<div class="tz-advanced-group" id="tz-bulk-rounding-group">
					<label for="tz-bulk-rounding-mode" class="tz-label"><?php echo esc_html__( 'رند کردن قیمت نهایی', 'taraz-gheymat' ); ?></label>
					<div class="tz-rounding-pair">
						<select id="tz-bulk-rounding-mode" class="tz-select">
							<option value="none"><?php echo esc_html__( 'بدون رندسازی', 'taraz-gheymat' ); ?></option>
							<option value="nearest"><?php echo esc_html__( 'گرد به نزدیک‌ترین', 'taraz-gheymat' ); ?></option>
							<option value="ceil"><?php echo esc_html__( 'گرد رو به بالا', 'taraz-gheymat' ); ?></option>
							<option value="floor"><?php echo esc_html__( 'گرد رو به پایین', 'taraz-gheymat' ); ?></option>
						</select>
						<select id="tz-bulk-rounding-step" class="tz-select" aria-label="<?php echo esc_attr__( 'گام رندسازی', 'taraz-gheymat' ); ?>" disabled>
							<option value="1000">1,000</option>
							<option value="5000">5,000</option>
							<option value="10000" selected>10,000</option>
							<option value="50000">50,000</option>
							<option value="100000">100,000</option>
							<option value="500000">500,000</option>
							<option value="1000000">1,000,000</option>
						</select>
					</div>
				</div>

				<label class="tz-skip-empty-toggle" id="tz-bulk-skip-wrap">
					<input
						type="checkbox"
						id="tz-bulk-skip-empty"
						class="tz-checkbox"
						checked
					/>
					<span><?php echo esc_html__( 'محصولات بدون قیمت (تماس بگیرید) تغییر نکنند', 'taraz-gheymat' ); ?></span>
				</label>
			</div>
		</div>
	</aside>

	<!-- Accessible Modal Dialog Container -->
	<div
		id="tz-modal"
		class="tz-modal-backdrop"
		role="dialog"
		aria-modal="true"
		aria-labelledby="tz-modal-title"
		hidden
	>
		<div class="tz-modal-dialog" role="document">
			<div class="tz-modal-header">
				<div class="tz-modal-heading">
					<h2 id="tz-modal-title" class="tz-modal-title"></h2>
					<p id="tz-modal-subtitle" class="tz-modal-subtitle" hidden></p>
				</div>
				<button
					type="button"
					id="tz-modal-close"
					class="tz-modal-close"
					aria-label="<?php echo esc_attr__( 'بستن پنجره', 'taraz-gheymat' ); ?>"
				>
					<svg class="tz-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<line x1="18" y1="6" x2="6" y2="18"/>
						<line x1="6" y1="6" x2="18" y2="18"/>
					</svg>
				</button>
			</div>
			<div id="tz-modal-body" class="tz-modal-body"></div>
			<div id="tz-modal-footer" class="tz-modal-footer"></div>
		</div>
	</div>

	<!-- Toast Notification Region -->
	<div id="tz-toast-container" class="tz-toast-container" aria-live="polite" aria-atomic="false"></div>

</div>
