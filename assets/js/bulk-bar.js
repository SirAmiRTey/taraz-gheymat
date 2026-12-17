/**
 * TarazGheymat — Intuitive 3-Step Sticky Bulk Action Panel, Live Example Preview,
 * Dry-Run Preview Modal & Idempotent Chunked Execution.
 * Safe DOM construction via createElement/textContent only.
 */
(function (window, document) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	function createBulkBarController(options) {
		const U = window.TarazGheymat.Utils;
		const Api = window.TarazGheymat.Api;
		const el = U.el;
		const icon = U.icon;
		const Modal = U.Modal;

		const callbacks = options.callbacks || {};

		let activeAction = 'increase'; // increase | decrease | set_fixed | sale_from_regular | clear_sale
		let activeUnit = 'percent';    // percent | fixed
		let activeTarget = 'regular';  // regular | sale | both
		let advancedOpen = false;
		let isExecuting = false;

		function getNodes() {
			return {
				app: document.getElementById('tz-app'),
				bar: document.getElementById('tz-bulk-bar'),
				countNum: document.getElementById('tz-bulk-count-num'),
				clearBtn: document.getElementById('tz-bulk-clear-selection'),
				livePreview: document.getElementById('tz-bulk-live-preview'),
				livePreviewText: document.getElementById('tz-bulk-live-preview-text'),
				advancedToggle: document.getElementById('tz-bulk-advanced-toggle'),
				advancedSummary: document.getElementById('tz-bulk-advanced-summary'),
				advancedDrawer: document.getElementById('tz-bulk-advanced'),
				actionPills: document.getElementById('tz-bulk-action-pills'),
				targetGroup: document.getElementById('tz-bulk-target-group'),
				targetPills: document.getElementById('tz-bulk-target-pills'),
				valueGroup: document.getElementById('tz-bulk-value-group'),
				valueLabel: document.getElementById('tz-bulk-value-label'),
				valueInput: document.getElementById('tz-bulk-value'),
				unitToggle: document.getElementById('tz-bulk-unit-toggle'),
				unitFixedLabel: document.getElementById('tz-bulk-unit-fixed-label'),
				roundingGroup: document.getElementById('tz-bulk-rounding-group'),
				roundingMode: document.getElementById('tz-bulk-rounding-mode'),
				roundingStep: document.getElementById('tz-bulk-rounding-step'),
				skipEmpty: document.getElementById('tz-bulk-skip-empty'),
				previewBtn: document.getElementById('tz-bulk-preview-btn')
			};
		}

		function applyRoundingClient(value, mode, step) {
			if (mode === 'none' || !step || step <= 0) {
				return Math.round(value);
			}
			const ratio = Number((value / step).toFixed(10));
			if (mode === 'ceil') {
				return Math.ceil(ratio) * step;
			}
			if (mode === 'floor') {
				return Math.floor(ratio) * step;
			}
			return Math.round(ratio) * step;
		}

		function syncVisibility(count, hasSelection) {
			const nodes = getNodes();
			if (!nodes.bar) {
				return;
			}
			const visible = Boolean(hasSelection && count > 0);
			nodes.bar.classList.toggle('tz-bulk-bar-visible', visible);
			nodes.bar.setAttribute('aria-hidden', visible ? 'false' : 'true');
			if (nodes.countNum) {
				nodes.countNum.textContent = U.formatNumber(count);
			}
			if (nodes.app) {
				nodes.app.classList.toggle('tz-has-selection', visible);
			}
			updateLivePreview();
		}

		function syncAdvancedSummary() {
			const nodes = getNodes();
			if (!nodes.advancedSummary) {
				return;
			}
			const isSaleOnlyAction = activeAction === 'sale_from_regular' || activeAction === 'clear_sale';
			const targetLabels = {
				regular: 'قیمت عادی',
				sale: 'فروش ویژه',
				both: 'هر دو قیمت'
			};
			const tLabel = isSaleOnlyAction ? 'فروش ویژه' : (targetLabels[activeTarget] || 'قیمت عادی');
			const rMode = nodes.roundingMode ? nodes.roundingMode.value : 'none';
			const rStep = nodes.roundingStep ? Number(nodes.roundingStep.value || 10000) : 10000;

			if (activeAction === 'clear_sale' || rMode === 'none') {
				nodes.advancedSummary.textContent = tLabel + ' · بدون رند';
			} else {
				const rLabels = { nearest: 'رند نزدیک', ceil: 'رند بالا', floor: 'رند پایین' };
				nodes.advancedSummary.textContent = tLabel + ' · ' + (rLabels[rMode] || 'رند') + ' ' + U.formatNumber(rStep);
			}
		}

		function syncFormControls() {
			const nodes = getNodes();
			const cfg = U.getConfig();
			const isClearSale = activeAction === 'clear_sale';
			const isSetFixed = activeAction === 'set_fixed';
			const isSaleOnlyAction = activeAction === 'sale_from_regular' || isClearSale;

			if (nodes.actionPills) {
				nodes.actionPills.querySelectorAll('button[data-action]').forEach(function (btn) {
					const active = btn.dataset.action === activeAction;
					btn.classList.toggle('tz-action-pill-active', active);
					btn.setAttribute('aria-checked', active ? 'true' : 'false');
				});
			}

			if (nodes.targetPills) {
				nodes.targetPills.querySelectorAll('button[data-target]').forEach(function (btn) {
					const active = btn.dataset.target === activeTarget;
					btn.classList.toggle('tz-seg-btn-active', active);
					btn.setAttribute('aria-checked', active ? 'true' : 'false');
				});
			}

			if (nodes.unitToggle) {
				nodes.unitToggle.hidden = isSetFixed;
				nodes.unitToggle.querySelectorAll('button[data-unit]').forEach(function (btn) {
					const active = btn.dataset.unit === activeUnit;
					btn.classList.toggle('tz-unit-btn-active', active);
				});
			}

			if (nodes.unitFixedLabel) {
				nodes.unitFixedLabel.hidden = !isSetFixed;
				nodes.unitFixedLabel.textContent = cfg.currencySymbol;
			}

			if (nodes.valueGroup) {
				nodes.valueGroup.hidden = isClearSale;
			}
			if (nodes.targetGroup) {
				nodes.targetGroup.hidden = isSaleOnlyAction;
			}
			if (nodes.roundingGroup) {
				nodes.roundingGroup.hidden = isClearSale;
			}

			if (nodes.valueLabel) {
				const labels = {
					increase: '۲. چقدر افزایش یابد؟',
					decrease: '۲. چقدر کاهش یابد؟',
					set_fixed: '۲. قیمت جدید چقدر باشد؟',
					sale_from_regular: '۲. میزان تخفیف از قیمت عادی؟'
				};
				nodes.valueLabel.textContent = labels[activeAction] || '۲. مقدار تغییر';
			}

			if (nodes.valueInput) {
				if (isSetFixed) {
					nodes.valueInput.placeholder = 'مثلاً 12,500,000';
				} else if (activeUnit === 'percent') {
					nodes.valueInput.placeholder = activeAction === 'sale_from_regular' ? 'مثلاً 15' : 'مثلاً 10';
				} else {
					nodes.valueInput.placeholder = 'مثلاً 500,000';
				}
			}

			if (nodes.roundingMode && nodes.roundingStep) {
				nodes.roundingStep.disabled = nodes.roundingMode.value === 'none';
			}

			syncAdvancedSummary();
			updateLivePreview();
		}

		function updateLivePreview() {
			const nodes = getNodes();
			if (!nodes.livePreviewText || !nodes.livePreview) {
				return;
			}
			const cfg = U.getConfig();
			const cur = cfg.currencySymbol;

			nodes.livePreview.classList.remove('tz-preview-warn', 'tz-preview-ready');

			if (activeAction === 'clear_sale') {
				nodes.livePreview.classList.add('tz-preview-ready');
				nodes.livePreviewText.textContent = 'نتیجه: قیمت فروش ویژه و تاریخ زمان‌بندی تخفیف محصولات انتخاب‌شده پاک می‌شود.';
				return;
			}

			const raw = nodes.valueInput ? nodes.valueInput.value.trim() : '';
			if (raw === '') {
				nodes.livePreviewText.textContent = 'یک عدد وارد کنید تا نمونه واقعی تغییر قیمت همین‌جا نمایش داده شود.';
				return;
			}

			const parsed = U.normalizeNumber(raw);
			if (parsed === null || parsed < 0 || (activeAction !== 'set_fixed' && parsed === 0)) {
				nodes.livePreview.classList.add('tz-preview-warn');
				nodes.livePreviewText.textContent = 'لطفاً یک عدد مثبت معتبر وارد کنید (نیازی به علامت منفی نیست).';
				return;
			}

			if (activeUnit === 'percent' && activeAction !== 'set_fixed') {
				if ((activeAction === 'decrease' || activeAction === 'sale_from_regular') && parsed >= 100) {
					nodes.livePreview.classList.add('tz-preview-warn');
					nodes.livePreviewText.textContent = 'درصد کاهش یا تخفیف باید کمتر از ۱۰۰٪ باشد.';
					return;
				}
			}

			const sample = typeof callbacks.getSampleSelectedProduct === 'function'
				? callbacks.getSampleSelectedProduct()
				: null;

			const basePrice = (sample && sample.regular_price > 0) ? sample.regular_price : 10000000;
			const sampleLabel = (sample && sample.title)
				? 'نمونه روی «' + (sample.title.length > 26 ? sample.title.slice(0, 26) + '…' : sample.title) + '»'
				: 'مثال فرضی';

			const rMode = nodes.roundingMode ? nodes.roundingMode.value : 'none';
			const rStep = nodes.roundingStep ? parseInt(nodes.roundingStep.value, 10) : 10000;

			let computed = basePrice;
			let opDesc = '';

			if (activeAction === 'increase') {
				if (activeUnit === 'percent') {
					computed = basePrice * (1 + parsed / 100);
					opDesc = 'با ' + parsed + '٪ افزایش';
				} else {
					computed = basePrice + parsed;
					opDesc = 'با +' + U.formatNumber(parsed) + ' ' + cur;
				}
			} else if (activeAction === 'decrease') {
				if (activeUnit === 'percent') {
					computed = basePrice * (1 - parsed / 100);
					opDesc = 'با ' + parsed + '٪ کاهش';
				} else {
					computed = basePrice - parsed;
					opDesc = 'با -' + U.formatNumber(parsed) + ' ' + cur;
				}
			} else if (activeAction === 'set_fixed') {
				computed = parsed;
				opDesc = 'تنظیم قیمت ثابت';
			} else if (activeAction === 'sale_from_regular') {
				if (activeUnit === 'percent') {
					computed = basePrice * (1 - parsed / 100);
					opDesc = 'تخفیف ' + parsed + '٪ روی قیمت عادی';
				} else {
					computed = basePrice - parsed;
					opDesc = 'کسر ' + U.formatNumber(parsed) + ' ' + cur + ' به‌عنوان تخفیف';
				}
			}

			const finalPrice = applyRoundingClient(computed, rMode, rStep);
			if (finalPrice <= 0 && activeAction !== 'set_fixed') {
				nodes.livePreview.classList.add('tz-preview-warn');
				nodes.livePreviewText.textContent = sampleLabel + ': نتیجه صفر یا منفی می‌شود و برای جلوگیری از خطا رد خواهد شد.';
				return;
			}

			nodes.livePreview.classList.add('tz-preview-ready');
			const roundSuffix = rMode !== 'none' ? ' (رندشده)' : '';
			if (activeAction === 'sale_from_regular') {
				nodes.livePreviewText.textContent = sampleLabel + ': قیمت عادی ' + U.formatNumber(basePrice) + ' ← فروش ویژه ' + U.formatNumber(finalPrice) + ' ' + cur + roundSuffix;
			} else if (activeAction === 'set_fixed') {
				nodes.livePreviewText.textContent = sampleLabel + ': قیمت جدید همه محصولات انتخاب‌شده می‌شود ' + U.formatNumber(finalPrice) + ' ' + cur + roundSuffix;
			} else {
				nodes.livePreviewText.textContent = sampleLabel + ': ' + U.formatNumber(basePrice) + ' ← ' + opDesc + ' ← ' + U.formatNumber(finalPrice) + ' ' + cur + roundSuffix;
			}
		}

		function collectRule() {
			const nodes = getNodes();
			const rawVal = nodes.valueInput ? nodes.valueInput.value : '';
			const absVal = activeAction === 'clear_sale' ? 0 : U.normalizeNumber(rawVal);

			let backendOp = 'percent';
			let backendVal = absVal;
			let saleValueType = 'percent';
			let target = activeTarget;

			if (activeAction === 'increase') {
				backendOp = activeUnit === 'percent' ? 'percent' : 'fixed_delta';
				backendVal = absVal === null ? null : Math.abs(absVal);
			} else if (activeAction === 'decrease') {
				backendOp = activeUnit === 'percent' ? 'percent' : 'fixed_delta';
				backendVal = absVal === null ? null : -Math.abs(absVal);
			} else if (activeAction === 'set_fixed') {
				backendOp = 'set_fixed';
				backendVal = absVal;
			} else if (activeAction === 'sale_from_regular') {
				backendOp = 'sale_from_regular';
				saleValueType = activeUnit === 'fixed' ? 'fixed' : 'percent';
				target = 'sale';
				backendVal = absVal;
			} else if (activeAction === 'clear_sale') {
				backendOp = 'clear_sale';
				target = 'sale';
				backendVal = 0;
			}

			return {
				target: target,
				operation: backendOp,
				value: backendVal,
				sale_value_type: saleValueType,
				rounding_mode: activeAction === 'clear_sale' ? 'none' : (nodes.roundingMode ? nodes.roundingMode.value : 'none'),
				rounding_step: nodes.roundingStep ? parseInt(nodes.roundingStep.value, 10) : 10000,
				skip_empty_price: nodes.skipEmpty ? Boolean(nodes.skipEmpty.checked) : true
			};
		}

		function validateRule(rule) {
			if (rule.operation === 'clear_sale') {
				return null;
			}
			if (rule.value === null || Number.isNaN(rule.value)) {
				return 'لطفاً مقدار عددی تغییر قیمت را وارد کنید.';
			}
			if (activeAction !== 'set_fixed' && rule.value === 0) {
				return 'مقدار تغییر قیمت باید بزرگ‌تر از صفر باشد.';
			}
			if (rule.operation === 'set_fixed' && rule.value < 0) {
				return 'قیمت ثابت نمی‌تواند عدد منفی باشد.';
			}
			if (activeAction === 'decrease' && activeUnit === 'percent' && Math.abs(rule.value) >= 100) {
				return 'درصد کاهش قیمت باید کمتر از ۱۰۰ درصد باشد.';
			}
			if (rule.operation === 'sale_from_regular') {
				if (rule.value <= 0) {
					return 'مقدار تخفیف فروش ویژه باید بزرگ‌تر از صفر باشد.';
				}
				if (rule.sale_value_type === 'percent' && rule.value >= 100) {
					return 'درصد تخفیف باید کمتر از ۱۰۰ درصد باشد.';
				}
			}
			return null;
		}

		/* =====================================================================
		   Dry-Run Preview Modal
		   ===================================================================== */

		async function openPreviewModal() {
			if (isExecuting) {
				return;
			}
			const rule = collectRule();
			const validationErr = validateRule(rule);
			if (validationErr) {
				U.toast({ tone: 'error', message: validationErr });
				const nodes = getNodes();
				if (nodes.valueInput) {
					nodes.valueInput.focus();
				}
				return;
			}

			const selection = typeof callbacks.getSelectionPayload === 'function'
				? callbacks.getSelectionPayload()
				: null;

			if (!selection) {
				U.toast({ tone: 'error', message: 'هیچ محصولی انتخاب نشده است.' });
				return;
			}

			Modal.open({
				title: 'پیش‌نمایش تغییرات گروهی قیمت',
				subtitle: 'بررسی دقیق قیمت‌های فعلی و جدید پیش از ذخیره در فروشگاه',
				body: el('div', { className: 'tz-modal-loading' }, [
					el('span', { className: 'tz-spinner', style: { width: '24px', height: '24px' } }),
					el('span', { text: 'در حال محاسبه پیش‌نمایش و بررسی قوانین ایمنی قیمت...' })
				]),
				footer: el('button', {
					type: 'button',
					className: 'tz-btn tz-btn-secondary',
					text: 'انصراف',
					onClick: function () {
						Modal.close(false);
					}
				})
			});

			try {
				const res = await Api.bulkPreview({ selection: selection, rule: rule });
				renderPreviewResults(res, selection, rule);
			} catch (err) {
				Modal.setContent({
					body: el('div', { className: 'tz-alert tz-alert-danger', role: 'alert' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertCircle', { size: 18 }),
							el('span', { text: err && err.message ? err.message : 'دریافت پیش‌نمایش با خطا مواجه شد.' })
						])
					]),
					footer: [
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-secondary',
							text: 'بستن',
							onClick: function () {
								Modal.close(false);
							}
						}),
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-primary',
							text: 'تلاش مجدد',
							onClick: openPreviewModal
						})
					]
				});
			}
		}

		function buildPriceDiffCell(oldVal, newVal, deltaPct, isSkipped) {
			const cfg = U.getConfig();
			const oldFmt = U.formatPriceValue(oldVal);
			const newFmt = U.formatPriceValue(newVal);

			if (isSkipped || oldFmt === newFmt) {
				return el('span', {
					className: oldFmt ? 'tz-num' : 'tz-price-empty',
					text: oldFmt ? oldFmt + ' ' + cfg.currencySymbol : '—'
				});
			}

			const lineChildren = [
				el('span', { className: 'tz-old-price tz-num', text: oldFmt || 'خالی' }),
				icon('arrowLeft', { size: 13 }),
				el('span', { className: 'tz-new-price tz-num', text: newFmt ? newFmt + ' ' + cfg.currencySymbol : 'حذف شد' })
			];

			if (deltaPct !== null && deltaPct !== undefined && deltaPct !== '' && Number(deltaPct) !== 0) {
				const pctNum = Number(deltaPct);
				const sign = pctNum > 0 ? '+' : '';
				lineChildren.push(
					el('span', {
						className: (pctNum > 0 ? 'tz-delta-pos' : 'tz-delta-neg') + ' tz-num',
						text: sign + pctNum + '%'
					})
				);
			}

			return el('div', { className: 'tz-diff-cell' }, el('div', { className: 'tz-diff-line' }, lineChildren));
		}

		function renderPreviewResults(res, selection, rule) {
			const summary = (res && res.summary) || { total_selected: 0, will_update: 0, skipped: 0, warnings_count: 0 };
			const items = Array.isArray(res && res.items) ? res.items : [];
			const willUpdate = Number(summary.will_update || 0);

			const bodyChildren = [];

			if (res && res.rule_summary) {
				bodyChildren.push(
					el('div', { className: 'tz-alert tz-alert-info' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('info', { size: 16 }),
							el('span', { text: 'قانون انتخابی: ' + res.rule_summary })
						])
					])
				);
			}

			bodyChildren.push(
				el('div', { className: 'tz-kpi-strip' }, [
					el('div', { className: 'tz-kpi-chip' }, [
						el('span', { className: 'tz-kpi-label', text: 'کل انتخاب‌شده' }),
						el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(summary.total_selected || 0) })
					]),
					el('div', { className: 'tz-kpi-chip tz-kpi-chip-success' }, [
						el('span', { className: 'tz-kpi-label', text: 'قابل به‌روزرسانی' }),
						el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(willUpdate) })
					]),
					el('div', { className: 'tz-kpi-chip tz-kpi-chip-warning' }, [
						el('span', { className: 'tz-kpi-label', text: 'رد شده / بدون تغییر' }),
						el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(summary.skipped || 0) })
					]),
					el('div', { className: 'tz-kpi-chip' + ((summary.warnings_count || 0) > 0 ? ' tz-kpi-chip-danger' : '') }, [
						el('span', { className: 'tz-kpi-label', text: 'هشدارها' }),
						el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(summary.warnings_count || 0) })
					])
				])
			);

			if (res && res.truncated) {
				bodyChildren.push(
					el('div', { className: 'tz-alert tz-alert-warning' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertTriangle', { size: 16 }),
							el('span', {
								text: 'برای سرعت بیشتر، ' + U.formatNumber(items.length) + ' مورد اول نمایش داده شده است. هنگام اجرا، تمام ' + U.formatNumber(summary.total_selected || 0) + ' محصول پردازش می‌شوند.'
							})
						])
					])
				);
			}

			const tbody = el('tbody');
			if (items.length === 0) {
				tbody.appendChild(
					el('tr', {}, el('td', { colspan: '4' }, el('div', { className: 'tz-empty-state' }, [
						el('p', { className: 'tz-empty-desc', text: 'محصولی برای پیش‌نمایش یافت نشد.' })
					])))
				);
			} else {
				items.forEach(function (item) {
					const isSkipped = item.status === 'skipped';
					const isUnchanged = item.status === 'unchanged';

					let statusBadge;
					if (isSkipped) {
						statusBadge = el('span', {
							className: 'tz-badge tz-badge-warning',
							text: U.skipReasonLabel(item.skip_reason, item.skip_reason_label)
						});
					} else if (isUnchanged) {
						statusBadge = el('span', { className: 'tz-badge tz-badge-neutral', text: 'بدون تغییر' });
					} else {
						statusBadge = el('span', { className: 'tz-badge tz-badge-success', text: 'به‌روزرسانی' });
					}

					const statusChildren = [statusBadge];
					if (Array.isArray(item.warnings) && item.warnings.length > 0) {
						const warnList = el('ul', { className: 'tz-warning-list' });
						item.warnings.forEach(function (w) {
							warnList.appendChild(el('li', { className: 'tz-warning-item', text: '• ' + String(w) }));
						});
						statusChildren.push(warnList);
					}

					const prodMeta = [el('span', { className: 'tz-num', text: '#' + item.id })];
					if (item.sku) {
						prodMeta.push(el('span', { className: 'tz-sku-chip', text: item.sku }));
					}

					tbody.appendChild(
						el('tr', {}, [
							el('td', {}, el('div', { className: 'tz-product-info' }, [
								el('span', { className: 'tz-product-title', text: item.title || ('محصول #' + item.id) }),
								el('div', { className: 'tz-product-meta' }, prodMeta)
							])),
							el('td', {}, buildPriceDiffCell(item.old_regular, item.new_regular, item.regular_delta_pct, isSkipped)),
							el('td', {}, buildPriceDiffCell(item.old_sale, item.new_sale, item.sale_delta_pct, isSkipped)),
							el('td', {}, statusChildren)
						])
					);
				});
			}

			bodyChildren.push(
				el('div', { className: 'tz-surface-card' }, el('div', { className: 'tz-table-scroll' }, el('table', { className: 'tz-table' }, [
					el('thead', {}, el('tr', {}, [
						el('th', { text: 'محصول' }),
						el('th', { text: 'قیمت عادی (فعلی ← جدید)' }),
						el('th', { text: 'فروش ویژه (فعلی ← جدید)' }),
						el('th', { text: 'وضعیت / هشدار' })
					])),
					tbody
				])))
			);

			Modal.setContent({
				subtitle: res && res.rule_summary ? res.rule_summary : 'بررسی تغییرات قبل از اعمال نهایی',
				body: bodyChildren,
				footer: [
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-secondary',
						text: 'انصراف',
						onClick: function () {
							Modal.close(false);
						}
					}),
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-primary',
						disabled: willUpdate === 0,
						text: willUpdate > 0
							? 'تأیید و اعمال روی ' + U.formatNumber(willUpdate) + ' محصول'
							: 'تغییری برای اعمال وجود ندارد',
						onClick: function () {
							startChunkedExecution(selection, rule);
						}
					})
				]
			});
		}

		/* =====================================================================
		   Live Chunked Execution Progress (Idempotent)
		   ===================================================================== */

		async function startChunkedExecution(selection, rule) {
			if (isExecuting) {
				return;
			}
			isExecuting = true;
			Modal.setLocked(true);

			const statusText = el('span', { text: 'در حال آماده‌سازی بچ پردازش...' });
			const pctText = el('span', { className: 'tz-num', text: '0%' });
			const fillBar = el('div', { className: 'tz-progress-fill' });
			const statsText = el('div', { className: 'tz-progress-stats', text: 'لطفاً تا پایان عملیات این پنجره را نبندید.' });

			Modal.setContent({
				title: 'در حال اعمال تغییرات گروهی قیمت',
				subtitle: 'پردازش دسته‌ای ایمن (هر بسته ۲۰ محصول) با ثبت کامل تاریخچه بازگشت',
				body: el('div', { className: 'tz-progress-box' }, [
					el('div', { className: 'tz-progress-head' }, [statusText, pctText]),
					el('div', {
						className: 'tz-progress-track',
						role: 'progressbar',
						'aria-valuemin': '0',
						'aria-valuemax': '100',
						'aria-valuenow': '0'
					}, fillBar),
					statsText
				]),
				footer: el('span', { className: 'tz-inline-label', text: 'در حال اجرا...' })
			});

			let job = null;
			try {
				job = await Api.bulkStart({ selection: selection, rule: rule });
			} catch (err) {
				isExecuting = false;
				Modal.setLocked(false);
				Modal.setContent({
					title: 'خطا در شروع عملیات گروهی',
					body: el('div', { className: 'tz-alert tz-alert-danger', role: 'alert' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertCircle', { size: 18 }),
							el('span', { text: err && err.message ? err.message : 'شروع بچ با خطا مواجه شد.' })
						])
					]),
					footer: el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-secondary',
						text: 'بستن',
						onClick: function () {
							Modal.close(true);
						}
					})
				});
				return;
			}

			await runChunksFromIndex(job, 0, {
				statusText: statusText,
				pctText: pctText,
				fillBar: fillBar,
				statsText: statsText
			});
		}

		async function runChunksFromIndex(job, startIndex, ui) {
			const totalChunks = Math.max(1, Number(job.total_chunks || 1));
			const totalItems = Number(job.total_items || 0);
			let lastRes = null;

			for (let idx = startIndex; idx < totalChunks; idx += 1) {
				try {
					lastRes = await Api.withRetry(function () {
						return Api.bulkChunk({ job_id: job.job_id, chunk_index: idx });
					}, { retries: 2, delayMs: 900 });

					const processed = Number(lastRes.processed_total || 0);
					const updated = Number(lastRes.updated_total || 0);
					const skipped = Number(lastRes.skipped_total || 0);
					const pct = Math.min(100, Math.max(0, Math.round(Number(lastRes.progress_pct || ((idx + 1) / totalChunks) * 100))));

					ui.statusText.textContent = U.formatNumber(processed) + ' از ' + U.formatNumber(totalItems) + ' محصول پردازش شد';
					ui.pctText.textContent = pct + '%';
					ui.fillBar.style.width = pct + '%';
					if (ui.fillBar.parentNode) {
						ui.fillBar.parentNode.setAttribute('aria-valuenow', String(pct));
					}
					U.clearNode(ui.statsText);
					ui.statsText.appendChild(el('span', {}, ['به‌روزرسانی شده: ', el('strong', { className: 'tz-num', text: U.formatNumber(updated) })]));
					ui.statsText.appendChild(el('span', {}, ['رد شده: ', el('strong', { className: 'tz-num', text: U.formatNumber(skipped) })]));

					if (lastRes.done) {
						break;
					}
				} catch (err) {
					isExecuting = false;
					Modal.setLocked(false);

					const partialMsg = err && err.message ? err.message : 'خطای ارتباطی در پردازش دسته رخ داد.';
					Modal.setContent({
						title: 'توقف موقت عملیات گروهی',
						body: [
							el('div', { className: 'tz-alert tz-alert-danger', role: 'alert' }, [
								el('div', { className: 'tz-alert-content' }, [
									icon('alertCircle', { size: 18 }),
									el('span', { text: partialMsg })
								])
							]),
							el('p', {
								text: 'تغییرات بخش‌های پردازش‌شده قبلی به‌صورت امن در «تاریخچه و بازگشت» ثبت شده‌اند و در صورت نیاز قابل بازگردانی هستند.'
							})
						],
						footer: [
							el('button', {
								type: 'button',
								className: 'tz-btn tz-btn-secondary',
								text: 'بستن',
								onClick: function () {
									Modal.close(true);
									if (typeof callbacks.onBatchComplete === 'function') {
										callbacks.onBatchComplete(job.history_id, false);
									}
								}
							}),
							el('button', {
								type: 'button',
								className: 'tz-btn tz-btn-primary',
								text: 'ادامه پردازش از دسته ' + U.formatNumber(idx + 1),
								onClick: function () {
									isExecuting = true;
									Modal.setLocked(true);
									Modal.setContent({
										title: 'در حال ادامه اعمال تغییرات گروهی قیمت',
										body: el('div', { className: 'tz-progress-box' }, [
											el('div', { className: 'tz-progress-head' }, [ui.statusText, ui.pctText]),
											el('div', { className: 'tz-progress-track' }, ui.fillBar),
											ui.statsText
										]),
										footer: el('span', { className: 'tz-inline-label', text: 'در حال اجرا...' })
									});
									runChunksFromIndex(job, idx, ui);
								}
							})
						]
					});
					return;
				}
			}

			isExecuting = false;
			Modal.setLocked(false);

			const updatedTotal = lastRes ? Number(lastRes.updated_total || 0) : 0;
			const skippedTotal = lastRes ? Number(lastRes.skipped_total || 0) : 0;
			const historyId = (lastRes && lastRes.history_id) || job.history_id;

			Modal.setContent({
				title: 'عملیات گروهی با موفقیت انجام شد',
				subtitle: job.rule_summary || '',
				body: [
					el('div', { className: 'tz-kpi-strip' }, [
						el('div', { className: 'tz-kpi-chip' }, [
							el('span', { className: 'tz-kpi-label', text: 'کل پردازش‌شده' }),
							el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(totalItems) })
						]),
						el('div', { className: 'tz-kpi-chip tz-kpi-chip-success' }, [
							el('span', { className: 'tz-kpi-label', text: 'تغییر یافته' }),
							el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(updatedTotal) })
						]),
						el('div', { className: 'tz-kpi-chip tz-kpi-chip-warning' }, [
							el('span', { className: 'tz-kpi-label', text: 'رد شده' }),
							el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(skippedTotal) })
						]),
						el('div', { className: 'tz-kpi-chip' }, [
							el('span', { className: 'tz-kpi-label', text: 'کد رهگیری تاریخچه' }),
							el('span', { className: 'tz-kpi-value tz-num', text: '#' + historyId })
						])
					])
				],
				footer: [
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-secondary',
						text: 'مشاهده در تاریخچه',
						onClick: function () {
							Modal.close(true);
							if (typeof callbacks.onOpenHistoryTab === 'function') {
								callbacks.onOpenHistoryTab();
							}
						}
					}),
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-primary',
						text: 'بستن',
						onClick: function () {
							Modal.close(true);
						}
					})
				]
			});

			if (typeof callbacks.onBatchComplete === 'function') {
				callbacks.onBatchComplete(historyId, true);
			}

			U.toast({
				tone: 'success',
				message: U.formatNumber(updatedTotal) + ' محصول با موفقیت به‌روزرسانی شد.',
				action: updatedTotal > 0 && historyId ? {
					label: 'بازگردانی (Undo)',
					onClick: function () {
						if (typeof callbacks.onQuickUndo === 'function') {
							callbacks.onQuickUndo(historyId);
						}
					}
				} : null
			});
		}

		function bindEvents() {
			const nodes = getNodes();

			if (nodes.clearBtn) {
				nodes.clearBtn.addEventListener('click', function () {
					if (typeof callbacks.onClearSelection === 'function') {
						callbacks.onClearSelection();
					}
				});
			}

			if (nodes.advancedToggle && nodes.advancedDrawer) {
				nodes.advancedToggle.addEventListener('click', function () {
					advancedOpen = !advancedOpen;
					nodes.advancedDrawer.hidden = !advancedOpen;
					nodes.advancedToggle.setAttribute('aria-expanded', advancedOpen ? 'true' : 'false');
					nodes.advancedToggle.classList.toggle('tz-advanced-toggle-open', advancedOpen);
				});
			}

			if (nodes.actionPills) {
				nodes.actionPills.addEventListener('click', function (ev) {
					const btn = ev.target.closest('button[data-action]');
					if (!btn) {
						return;
					}
					activeAction = btn.dataset.action;
					syncFormControls();
					if (activeAction !== 'clear_sale' && nodes.valueInput) {
						nodes.valueInput.focus();
					}
				});
			}

			if (nodes.unitToggle) {
				nodes.unitToggle.addEventListener('click', function (ev) {
					const btn = ev.target.closest('button[data-unit]');
					if (!btn) {
						return;
					}
					activeUnit = btn.dataset.unit === 'fixed' ? 'fixed' : 'percent';
					syncFormControls();
				});
			}

			if (nodes.targetPills) {
				nodes.targetPills.addEventListener('click', function (ev) {
					const btn = ev.target.closest('button[data-target]');
					if (!btn) {
						return;
					}
					activeTarget = btn.dataset.target || 'regular';
					syncFormControls();
				});
			}

			if (nodes.roundingMode) {
				nodes.roundingMode.addEventListener('change', syncFormControls);
			}
			if (nodes.roundingStep) {
				nodes.roundingStep.addEventListener('change', syncFormControls);
			}

			if (nodes.valueInput) {
				nodes.valueInput.addEventListener('input', updateLivePreview);
				nodes.valueInput.addEventListener('keydown', function (ev) {
					if (ev.key === 'Enter') {
						ev.preventDefault();
						openPreviewModal();
					}
				});
			}

			if (nodes.previewBtn) {
				nodes.previewBtn.addEventListener('click', openPreviewModal);
			}

			syncFormControls();
		}

		return {
			bindEvents: bindEvents,
			syncVisibility: syncVisibility
		};
	}

	window.TarazGheymat.BulkBar = {
		create: createBulkBarController
	};
})(window, document);
