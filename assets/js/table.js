/**
 * TarazGheymat — Product Table, Expandable Variations, Smart Selection & Inline Quick Edit.
 * Safe DOM construction via createElement/textContent only.
 */
(function (window, document) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	function createTableController(options) {
		const U = window.TarazGheymat.Utils;
		const Api = window.TarazGheymat.Api;
		const el = U.el;
		const icon = U.icon;

		const state = options.state;
		const callbacks = options.callbacks || {};

		let activeEdit = null; // { id, parentId, field: 'regular'|'sale', saving: boolean }
		let lastFlashedCellKey = null;

		function getNodes() {
			return {
				tbody: document.getElementById('tz-products-tbody'),
				selectAll: document.getElementById('tz-select-all-page'),
				banner: document.getElementById('tz-selection-banner'),
				summary: document.getElementById('tz-results-summary'),
				pagination: document.getElementById('tz-pagination'),
				errorBox: document.getElementById('tz-products-error')
			};
		}

		/* =====================================================================
		   Selection Helpers (100% aligned with Backend deduplication rules)
		   ===================================================================== */

		function isVariationSelected(variationId, parentId) {
			const sel = state.selection;
			if (sel.excludedIds.has(variationId)) {
				return false;
			}
			if (sel.mode === 'all_filtered') {
				return !sel.excludedIds.has(parentId);
			}
			return sel.selectedIds.has(variationId) || sel.selectedIds.has(parentId);
		}

		function getParentSelectionState(item) {
			const sel = state.selection;
			const loadedVars = item.type === 'variable' ? state.variationsCache[item.id] : null;

			if (item.type === 'variable' && Array.isArray(loadedVars) && loadedVars.length > 0) {
				let selectedCount = 0;
				loadedVars.forEach(function (v) {
					if (isVariationSelected(v.id, item.id)) {
						selectedCount += 1;
					}
				});
				if (selectedCount === 0) {
					return { checked: false, indeterminate: false };
				}
				if (selectedCount === loadedVars.length) {
					return { checked: true, indeterminate: false };
				}
				return { checked: false, indeterminate: true };
			}

			if (sel.mode === 'all_filtered') {
				return { checked: !sel.excludedIds.has(item.id), indeterminate: false };
			}
			return { checked: sel.selectedIds.has(item.id), indeterminate: false };
		}

		function getSelectionCount() {
			const sel = state.selection;
			if (sel.mode === 'all_filtered') {
				return Math.max(0, state.total - sel.excludedIds.size);
			}
			// In 'selected' mode, count unique selected entities minus any excluded loaded children if parent is selected.
			if (sel.selectedIds.size === 0) {
				return 0;
			}
			return sel.selectedIds.size;
		}

		function hasAnySelection() {
			const sel = state.selection;
			if (sel.mode === 'all_filtered') {
				return state.total > 0 && sel.excludedIds.size < state.total;
			}
			return sel.selectedIds.size > 0;
		}

		function clearSelection() {
			state.selection.mode = 'selected';
			state.selection.selectedIds.clear();
			state.selection.excludedIds.clear();
			syncSelectionUI();
		}

		function toggleParentSelection(item, checked) {
			const sel = state.selection;
			const loadedVars = item.type === 'variable' ? state.variationsCache[item.id] : null;

			if (sel.mode === 'all_filtered') {
				if (checked) {
					sel.excludedIds.delete(item.id);
					if (Array.isArray(loadedVars)) {
						loadedVars.forEach(function (v) {
							sel.excludedIds.delete(v.id);
						});
					}
				} else {
					sel.excludedIds.add(item.id);
					if (Array.isArray(loadedVars)) {
						loadedVars.forEach(function (v) {
							sel.excludedIds.delete(v.id);
						});
					}
				}
			} else {
				if (checked) {
					sel.selectedIds.add(item.id);
					sel.excludedIds.delete(item.id);
					if (Array.isArray(loadedVars)) {
						loadedVars.forEach(function (v) {
							sel.selectedIds.delete(v.id);
							sel.excludedIds.delete(v.id);
						});
					}
				} else {
					sel.selectedIds.delete(item.id);
					if (Array.isArray(loadedVars)) {
						loadedVars.forEach(function (v) {
							sel.selectedIds.delete(v.id);
							sel.excludedIds.delete(v.id);
						});
					}
				}
			}

			syncSelectionUI();
		}

		function toggleVariationSelection(variation, parentId, checked) {
			const sel = state.selection;
			const siblings = state.variationsCache[parentId] || [];

			if (sel.mode === 'all_filtered') {
				if (checked) {
					if (sel.excludedIds.has(parentId)) {
						sel.excludedIds.delete(parentId);
						siblings.forEach(function (s) {
							if (s.id !== variation.id) {
								sel.excludedIds.add(s.id);
							}
						});
					}
					sel.excludedIds.delete(variation.id);
				} else {
					sel.excludedIds.add(variation.id);
					const anyRemaining = siblings.some(function (s) {
						return !sel.excludedIds.has(s.id);
					});
					if (!anyRemaining && siblings.length > 0) {
						sel.excludedIds.add(parentId);
						siblings.forEach(function (s) {
							sel.excludedIds.delete(s.id);
						});
					}
				}
			} else {
				if (sel.selectedIds.has(parentId)) {
					if (checked) {
						sel.excludedIds.delete(variation.id);
					} else {
						sel.excludedIds.add(variation.id);
						const anyRemaining = siblings.some(function (s) {
							return !sel.excludedIds.has(s.id);
						});
						if (!anyRemaining && siblings.length > 0) {
							sel.selectedIds.delete(parentId);
							siblings.forEach(function (s) {
								sel.excludedIds.delete(s.id);
							});
						}
					}
				} else {
					if (checked) {
						sel.selectedIds.add(variation.id);
						sel.excludedIds.delete(variation.id);
						const allSiblingsSelected = siblings.length > 0 && siblings.every(function (s) {
							return sel.selectedIds.has(s.id);
						});
						if (allSiblingsSelected) {
							sel.selectedIds.add(parentId);
							siblings.forEach(function (s) {
								sel.selectedIds.delete(s.id);
								sel.excludedIds.delete(s.id);
							});
						}
					} else {
						sel.selectedIds.delete(variation.id);
					}
				}
			}

			syncSelectionUI();
		}

		function toggleSelectAllPage(checked) {
			const sel = state.selection;
			if (!checked && sel.mode === 'all_filtered') {
				clearSelection();
				return;
			}

			state.items.forEach(function (item) {
				toggleParentSelectionSilent(item, checked);
			});

			syncSelectionUI();
		}

		function toggleParentSelectionSilent(item, checked) {
			const sel = state.selection;
			const loadedVars = item.type === 'variable' ? state.variationsCache[item.id] : null;
			if (sel.mode === 'all_filtered') {
				if (checked) {
					sel.excludedIds.delete(item.id);
				} else {
					sel.excludedIds.add(item.id);
				}
				if (Array.isArray(loadedVars)) {
					loadedVars.forEach(function (v) {
						sel.excludedIds.delete(v.id);
					});
				}
			} else {
				if (checked) {
					sel.selectedIds.add(item.id);
					sel.excludedIds.delete(item.id);
				} else {
					sel.selectedIds.delete(item.id);
				}
				if (Array.isArray(loadedVars)) {
					loadedVars.forEach(function (v) {
						sel.selectedIds.delete(v.id);
						sel.excludedIds.delete(v.id);
					});
				}
			}
		}

		function selectAllFiltered() {
			state.selection.mode = 'all_filtered';
			state.selection.selectedIds.clear();
			state.selection.excludedIds.clear();
			syncSelectionUI();
		}

		function syncSelectionUI() {
			render();
			renderSelectAllCheckbox();
			renderSelectionBanner();
			if (typeof callbacks.onSelectionChange === 'function') {
				callbacks.onSelectionChange();
			}
		}

		function renderSelectAllCheckbox() {
			const nodes = getNodes();
			if (!nodes.selectAll) {
				return;
			}
			if (state.items.length === 0) {
				nodes.selectAll.checked = false;
				nodes.selectAll.indeterminate = false;
				nodes.selectAll.disabled = true;
				return;
			}

			nodes.selectAll.disabled = false;
			let fullyChecked = 0;
			let partiallyChecked = 0;

			state.items.forEach(function (item) {
				const st = getParentSelectionState(item);
				if (st.checked) {
					fullyChecked += 1;
				} else if (st.indeterminate) {
					partiallyChecked += 1;
				}
			});

			if (fullyChecked === state.items.length) {
				nodes.selectAll.checked = true;
				nodes.selectAll.indeterminate = false;
			} else if (fullyChecked > 0 || partiallyChecked > 0) {
				nodes.selectAll.checked = false;
				nodes.selectAll.indeterminate = true;
			} else {
				nodes.selectAll.checked = false;
				nodes.selectAll.indeterminate = false;
			}
		}

		function renderSelectionBanner() {
			const nodes = getNodes();
			if (!nodes.banner) {
				return;
			}
			U.clearNode(nodes.banner);

			const sel = state.selection;
			if (state.items.length === 0) {
				nodes.banner.hidden = true;
				return;
			}

			if (sel.mode === 'all_filtered') {
				const effectiveCount = Math.max(0, state.total - sel.excludedIds.size);
				nodes.banner.hidden = false;
				nodes.banner.appendChild(
					el('span', {}, [
						'تمام ',
						el('strong', { className: 'tz-num', text: U.formatNumber(effectiveCount) }),
						' محصول مطابق این فیلتر انتخاب شده‌اند.'
					])
				);
				nodes.banner.appendChild(
					el('button', {
						type: 'button',
						className: 'tz-btn-link',
						text: 'لغو انتخاب همه',
						onClick: clearSelection
					})
				);
				return;
			}

			const allOnPageSelected = state.items.every(function (item) {
				return getParentSelectionState(item).checked;
			});

			if (allOnPageSelected && state.total > state.items.length) {
				nodes.banner.hidden = false;
				nodes.banner.appendChild(
					el('span', {}, [
						'همه ',
						el('strong', { className: 'tz-num', text: U.formatNumber(state.items.length) }),
						' محصول این صفحه انتخاب شدند.'
					])
				);
				nodes.banner.appendChild(
					el('button', {
						type: 'button',
						className: 'tz-btn-link',
						text: 'انتخاب تمام ' + U.formatNumber(state.total) + ' محصول مطابق این فیلتر',
						onClick: selectAllFiltered
					})
				);
				return;
			}

			nodes.banner.hidden = true;
		}

		/* =====================================================================
		   Expandable Variations
		   ===================================================================== */

		async function toggleExpandVariable(productId) {
			if (state.expandedIds.has(productId)) {
				state.expandedIds.delete(productId);
				render();
				return;
			}

			state.expandedIds.add(productId);
			if (state.variationsCache[productId]) {
				render();
				return;
			}

			state.loadingVariations.add(productId);
			delete state.variationErrors[productId];
			render();

			try {
				const res = await Api.getVariations(productId);
				state.variationsCache[productId] = Array.isArray(res && res.variations) ? res.variations : [];
			} catch (err) {
				state.variationErrors[productId] = err && err.message ? err.message : 'خطا در دریافت متغیرها.';
			} finally {
				state.loadingVariations.delete(productId);
				render();
				renderSelectAllCheckbox();
			}
		}

		/* =====================================================================
		   Inline Quick Edit
		   ===================================================================== */

		function startInlineEdit(item, field) {
			if (activeEdit && activeEdit.saving) {
				return;
			}
			activeEdit = {
				id: item.id,
				parentId: item.parent_id || 0,
				field: field,
				title: item.title || '',
				currentRegular: item.regular_price === undefined || item.regular_price === null ? '' : String(item.regular_price),
				currentSale: item.sale_price === undefined || item.sale_price === null ? '' : String(item.sale_price),
				saving: false,
				error: ''
			};
			render();

			const input = document.getElementById('tz-inline-price-input');
			if (input) {
				input.focus();
				input.select();
			}
		}

		function cancelInlineEdit() {
			if (!activeEdit || activeEdit.saving) {
				return false;
			}
			activeEdit = null;
			render();
			return true;
		}

		async function saveInlineEdit(rawValue) {
			if (!activeEdit || activeEdit.saving) {
				return;
			}

			const trimmed = U.toEnglishDigits(String(rawValue || '')).trim();
			let normalizedStr = '';
			if (trimmed !== '') {
				const parsed = U.normalizeNumber(trimmed);
				if (parsed === null || parsed < 0) {
					activeEdit.error = 'مقدار قیمت باید عددی غیرمنفی باشد.';
					render();
					const inp = document.getElementById('tz-inline-price-input');
					if (inp) {
						inp.focus();
					}
					return;
				}
				const cfg = U.getConfig();
				normalizedStr = cfg.priceDecimals > 0 ? parsed.toFixed(cfg.priceDecimals) : String(Math.round(parsed));
			}

			// Client-side guard for sale >= regular.
			if (activeEdit.field === 'sale' && normalizedStr !== '') {
				const regNum = U.normalizeNumber(activeEdit.currentRegular);
				const saleNum = Number(normalizedStr);
				if (regNum === null || regNum <= 0) {
					activeEdit.error = 'ابتدا باید قیمت عادی ثبت شده باشد.';
					render();
					return;
				}
				if (saleNum >= regNum) {
					activeEdit.error = 'قیمت فروش ویژه باید کمتر از قیمت عادی باشد.';
					render();
					return;
				}
			}

			// Skip network request if unchanged.
			const oldVal = activeEdit.field === 'regular' ? activeEdit.currentRegular : activeEdit.currentSale;
			if (normalizedStr === oldVal) {
				activeEdit = null;
				render();
				return;
			}

			activeEdit.saving = true;
			activeEdit.error = '';
			render();

			const payload = {};
			if (activeEdit.field === 'regular') {
				payload.regular_price = normalizedStr;
			} else {
				payload.sale_price = normalizedStr;
			}

			const targetId = activeEdit.id;
			const targetParentId = activeEdit.parentId;
			const targetField = activeEdit.field;
			const targetTitle = activeEdit.title;

			try {
				const res = await Api.quickPrice(targetId, payload);
				applyQuickPriceResult(targetId, targetParentId, res);
				activeEdit = null;
				lastFlashedCellKey = targetId + ':' + targetField;
				render();

				if (res && typeof res.history_count === 'number' && typeof callbacks.onHistoryCountChange === 'function') {
					callbacks.onHistoryCountChange(res.history_count);
				}

				const warningNote = res && Array.isArray(res.warnings) && res.warnings.length > 0
					? ' (' + res.warnings[0] + ')'
					: '';

				U.toast({
					tone: 'success',
					message: 'قیمت «' + targetTitle + '» ذخیره شد.' + warningNote,
					action: res && res.history_id ? {
						label: 'بازگردانی (Undo)',
						onClick: function () {
							if (typeof callbacks.onQuickUndo === 'function') {
								callbacks.onQuickUndo(res.history_id);
							}
						}
					} : null
				});

				window.setTimeout(function () {
					lastFlashedCellKey = null;
				}, 1200);
			} catch (err) {
				if (activeEdit) {
					activeEdit.saving = false;
					activeEdit.error = err && err.message ? err.message : 'ذخیره قیمت با خطا مواجه شد.';
					render();
					const inp = document.getElementById('tz-inline-price-input');
					if (inp) {
						inp.focus();
					}
				}
			}
		}

		function applyQuickPriceResult(productId, parentId, res) {
			if (!res || !res.product) {
				return;
			}
			const updated = res.product;

			if (parentId && Array.isArray(state.variationsCache[parentId])) {
				state.variationsCache[parentId].forEach(function (v) {
					if (v.id === productId) {
						v.regular_price = updated.regular_price;
						v.sale_price = updated.sale_price;
						v.is_on_sale = updated.is_on_sale;
						v.has_empty_price = updated.has_empty_price;
					}
				});

				if (res.parent_summary) {
					state.items.forEach(function (parent) {
						if (parent.id === parentId) {
							Object.assign(parent, res.parent_summary);
						}
					});
				}
			} else {
				state.items.forEach(function (item) {
					if (item.id === productId) {
						item.regular_price = updated.regular_price;
						item.sale_price = updated.sale_price;
						item.is_on_sale = updated.is_on_sale;
						item.has_empty_price = updated.has_empty_price;
					}
				});
			}
		}

		/* =====================================================================
		   DOM Renderers
		   ===================================================================== */

		function buildInlineEditor(item, field) {
			const cfg = U.getConfig();
			const initialRaw = field === 'regular' ? item.regular_price : item.sale_price;
			const hintNode = el('span', { className: 'tz-num', text: '' });

			function updateHint(val) {
				const parsed = U.normalizeNumber(val);
				if (val.trim() === '') {
					hintNode.textContent = field === 'sale' ? 'حذف فروش ویژه' : 'بدون قیمت';
				} else if (parsed === null || parsed < 0) {
					hintNode.textContent = 'عدد نامعتبر';
				} else {
					hintNode.textContent = U.formatPriceValue(parsed) + ' ' + cfg.currencySymbol;
				}
			}

			const inputNode = el('input', {
				type: 'text',
				inputmode: 'decimal',
				id: 'tz-inline-price-input',
				className: 'tz-input tz-input-num tz-inline-input',
				value: initialRaw === null || initialRaw === undefined ? '' : String(initialRaw),
				placeholder: field === 'sale' ? 'خالی = حذف تخفیف' : 'قیمت به تومان',
				disabled: activeEdit.saving,
				onInput: function (ev) {
					updateHint(ev.target.value);
				},
				onKeydown: function (ev) {
					if (ev.key === 'Enter') {
						ev.preventDefault();
						saveInlineEdit(inputNode.value);
					} else if (ev.key === 'Escape') {
						ev.preventDefault();
						ev.stopPropagation();
						cancelInlineEdit();
					}
				}
			});

			updateHint(inputNode.value);

			const saveBtn = el('button', {
				type: 'button',
				className: 'tz-inline-btn tz-inline-btn-save',
				'aria-label': 'ذخیره قیمت',
				title: 'ذخیره (Enter)',
				disabled: activeEdit.saving,
				onClick: function () {
					saveInlineEdit(inputNode.value);
				}
			}, activeEdit.saving ? el('span', { className: 'tz-spinner' }) : icon('check', { size: 15 }));

			const cancelBtn = el('button', {
				type: 'button',
				className: 'tz-inline-btn tz-inline-btn-cancel',
				'aria-label': 'انصراف از ویرایش',
				title: 'انصراف (Esc)',
				disabled: activeEdit.saving,
				onClick: cancelInlineEdit
			}, icon('x', { size: 15 }));

			const children = [
				el('div', { className: 'tz-inline-editor-row' }, [inputNode, saveBtn, cancelBtn]),
				el('div', { className: 'tz-inline-meta' }, [
					hintNode,
					el('span', { text: 'Enter ذخیره · Esc لغو' })
				])
			];

			if (activeEdit.error) {
				children.push(el('div', { className: 'tz-inline-error', role: 'alert', text: activeEdit.error }));
			}

			return el('div', { className: 'tz-inline-editor' }, children);
		}

		function buildPriceCell(item, field) {
			const cfg = U.getConfig();
			const cellKey = item.id + ':' + field;
			const isFlashed = lastFlashedCellKey === cellKey;
			const tdAttrs = { className: isFlashed ? 'tz-cell-flash' : '' };

			if (item.type === 'variable') {
				return buildVariablePriceCell(item, field, tdAttrs);
			}

			if (activeEdit && activeEdit.id === item.id && activeEdit.field === field) {
				return el('td', tdAttrs, buildInlineEditor(item, field));
			}

			const rawVal = field === 'regular' ? item.regular_price : item.sale_price;
			const formatted = U.formatPriceValue(rawVal);

			let valNode;
			if (formatted) {
				const parts = [
					el('span', { className: 'tz-num', text: formatted }),
					el('span', { className: 'tz-price-currency', text: cfg.currencySymbol })
				];
				if (field === 'sale') {
					const discount = U.calcDiscountPercent(item.regular_price, item.sale_price);
					if (discount !== null && discount > 0) {
						parts.push(el('span', { className: 'tz-discount-badge', text: '-' + discount + '%' }));
					}
				}
				valNode = el('span', { className: 'tz-price-val' }, parts);
			} else {
				valNode = el('span', {
					className: 'tz-price-empty',
					text: field === 'regular' ? 'تماس بگیرید (بدون قیمت)' : '—'
				});
			}

			const trigger = el('button', {
				type: 'button',
				className: 'tz-price-trigger',
				'aria-label': (field === 'regular' ? 'ویرایش قیمت عادی ' : 'ویرایش قیمت فروش ویژه ') + (item.title || ''),
				onClick: function () {
					startInlineEdit(item, field);
				}
			}, [
				valNode,
				el('span', { className: 'tz-edit-cue' }, icon('edit', { size: 14 }))
			]);

			return el('td', tdAttrs, trigger);
		}

		function buildVariablePriceCell(item, field, tdAttrs) {
			const cfg = U.getConfig();
			const minVal = field === 'regular'
				? (item.regular_min !== undefined && item.regular_min !== '' ? item.regular_min : item.price_min)
				: item.sale_min;
			const maxVal = field === 'regular'
				? (item.regular_max !== undefined && item.regular_max !== '' ? item.regular_max : item.price_max)
				: item.sale_max;

			const minFmt = U.formatPriceValue(minVal);
			const maxFmt = U.formatPriceValue(maxVal);

			if (!minFmt && !maxFmt) {
				return el('td', tdAttrs, el('span', {
					className: 'tz-price-empty',
					text: field === 'regular' ? 'تماس بگیرید (بدون قیمت)' : '—'
				}));
			}

			const rangeText = (minFmt && maxFmt && minFmt !== maxFmt)
				? minFmt + ' – ' + maxFmt
				: (minFmt || maxFmt);

			const content = [
				el('span', { className: 'tz-price-range' }, [
					el('span', { className: 'tz-num', text: rangeText }),
					el('span', { className: 'tz-price-currency', text: cfg.currencySymbol })
				])
			];

			if (field === 'regular') {
				content.push(el('span', { className: 'tz-price-hint', text: 'برای ویرایش جزئی، متغیرها را باز کنید' }));
			}

			return el('td', tdAttrs, content);
		}

		function buildProductRow(item) {
			const selState = getParentSelectionState(item);
			const isExpanded = state.expandedIds.has(item.id);
			const stock = U.stockLabel(item.stock_status);

			const checkbox = el('input', {
				type: 'checkbox',
				className: 'tz-checkbox',
				checked: selState.checked,
				'aria-label': 'انتخاب محصول ' + (item.title || ''),
				onChange: function (ev) {
					toggleParentSelection(item, ev.target.checked);
				}
			});
			checkbox.indeterminate = selState.indeterminate;

			const expandControl = item.type === 'variable'
				? el('button', {
					type: 'button',
					className: 'tz-expand-btn' + (isExpanded ? ' tz-expanded' : ''),
					'aria-expanded': isExpanded ? 'true' : 'false',
					'aria-label': (isExpanded ? 'بستن متغیرهای ' : 'نمایش متغیرهای ') + (item.title || ''),
					onClick: function () {
						toggleExpandVariable(item.id);
					}
				}, icon('chevronLeft', { size: 15 }))
				: el('span', { className: 'tz-expand-spacer', 'aria-hidden': 'true' });

			const thumbNode = item.thumbnail
				? el('img', {
					className: 'tz-thumb',
					src: item.thumbnail,
					alt: '',
					loading: 'lazy',
					width: '44',
					height: '44'
				})
				: el('div', { className: 'tz-thumb', 'aria-hidden': 'true' }, icon('image', { size: 18 }));

			const titleNode = item.edit_url
				? el('a', {
					className: 'tz-product-title',
					href: item.edit_url,
					target: '_blank',
					rel: 'noopener noreferrer',
					text: item.title || ('محصول #' + item.id)
				})
				: el('span', {
					className: 'tz-product-title',
					text: item.title || ('محصول #' + item.id)
				});

			const metaChildren = [
				el('span', { className: 'tz-num', text: '#' + item.id })
			];
			if (item.sku) {
				metaChildren.push(el('span', { className: 'tz-sku-chip', text: 'SKU: ' + item.sku }));
			}
			if (Array.isArray(item.categories) && item.categories.length > 0) {
				item.categories.slice(0, 3).forEach(function (cat) {
					metaChildren.push(el('span', { className: 'tz-cat-chip', text: cat.name }));
				});
				if (item.categories.length > 3) {
					metaChildren.push(el('span', { className: 'tz-cat-chip tz-num', text: '+' + (item.categories.length - 3) }));
				}
			}

			const typeBadge = item.type === 'variable'
				? el('span', { className: 'tz-badge tz-badge-primary' }, [
					icon('layers', { size: 12 }),
					'متغیر',
					item.variation_count ? el('span', { className: 'tz-num', text: '(' + item.variation_count + ')' }) : null
				])
				: el('span', { className: 'tz-badge tz-badge-neutral' }, [
					icon('package', { size: 12 }),
					'ساده'
				]);

			const stockChildren = [
				el('span', { className: 'tz-badge tz-badge-' + stock.tone, text: stock.text })
			];
			if (item.stock_quantity !== null && item.stock_quantity !== undefined && item.stock_quantity !== '') {
				stockChildren.push(el('span', { className: 'tz-sub-meta tz-num', text: 'تعداد: ' + U.formatNumber(item.stock_quantity) }));
			}

			return el('tr', {
				className: 'tz-row' + (selState.checked ? ' tz-row-selected' : ''),
				dataset: { productId: item.id }
			}, [
				el('td', { className: 'tz-col-check' }, el('label', { className: 'tz-checkbox-wrap' }, checkbox)),
				el('td', { className: 'tz-col-product' }, el('div', { className: 'tz-product-cell' }, [
					expandControl,
					thumbNode,
					el('div', { className: 'tz-product-info' }, [
						el('div', { className: 'tz-product-title-row' }, titleNode),
						el('div', { className: 'tz-product-meta' }, metaChildren)
					])
				])),
				el('td', { className: 'tz-col-type' }, typeBadge),
				el('td', { className: 'tz-col-stock' }, stockChildren),
				buildPriceCell(item, 'regular'),
				buildPriceCell(item, 'sale')
			]);
		}

		function buildVariationRows(parentItem) {
			const rows = [];
			const parentId = parentItem.id;

			if (state.loadingVariations.has(parentId)) {
				rows.push(
					el('tr', { className: 'tz-variation-loading-row' },
						el('td', { colspan: '6' }, el('div', { className: 'tz-variation-cell' }, [
							el('span', { className: 'tz-spinner' }),
							el('span', { text: 'در حال بارگذاری متغیرهای محصول...' })
						]))
					)
				);
				return rows;
			}

			if (state.variationErrors[parentId]) {
				rows.push(
					el('tr', { className: 'tz-variation-loading-row' },
						el('td', { colspan: '6' }, el('div', { className: 'tz-variation-cell' }, [
							icon('alertCircle', { size: 15 }),
							el('span', { text: state.variationErrors[parentId] }),
							el('button', {
								type: 'button',
								className: 'tz-btn tz-btn-secondary tz-btn-sm',
								text: 'تلاش مجدد',
								onClick: function () {
									delete state.variationsCache[parentId];
									state.expandedIds.delete(parentId);
									toggleExpandVariable(parentId);
								}
							})
						]))
					)
				);
				return rows;
			}

			const variations = state.variationsCache[parentId] || [];
			if (variations.length === 0) {
				rows.push(
					el('tr', { className: 'tz-variation-loading-row' },
						el('td', { colspan: '6' }, el('div', { className: 'tz-variation-cell' }, [
							el('span', { className: 'tz-variation-connector' }),
							el('span', { text: 'این محصول متغیر فعالی ندارد.' })
						]))
					)
				);
				return rows;
			}

			variations.forEach(function (variation) {
				const isChecked = isVariationSelected(variation.id, parentId);
				const stock = U.stockLabel(variation.stock_status);

				const checkbox = el('input', {
					type: 'checkbox',
					className: 'tz-checkbox',
					checked: isChecked,
					'aria-label': 'انتخاب متغیر ' + (variation.attributes_label || variation.title || ('#' + variation.id)),
					onChange: function (ev) {
						toggleVariationSelection(variation, parentId, ev.target.checked);
					}
				});

				const attrNodes = [];
				if (Array.isArray(variation.attributes) && variation.attributes.length > 0) {
					variation.attributes.forEach(function (attr) {
						attrNodes.push(
							el('span', { className: 'tz-attr-pill' }, [
								attr.name ? el('span', { className: 'tz-attr-name', text: attr.name + ':' }) : null,
								el('span', { text: attr.value || 'هر مقداری' })
							])
						);
					});
				} else {
					attrNodes.push(el('span', { className: 'tz-attr-pill', text: variation.attributes_label || variation.title || ('متغیر #' + variation.id) }));
				}

				const varMeta = [el('span', { className: 'tz-num', text: '#' + variation.id })];
				if (variation.sku) {
					varMeta.push(el('span', { className: 'tz-sku-chip', text: 'SKU: ' + variation.sku }));
				}

				const stockChildren = [
					el('span', { className: 'tz-badge tz-badge-' + stock.tone, text: stock.text })
				];
				if (variation.stock_quantity !== null && variation.stock_quantity !== undefined && variation.stock_quantity !== '') {
					stockChildren.push(el('span', { className: 'tz-sub-meta tz-num', text: 'تعداد: ' + U.formatNumber(variation.stock_quantity) }));
				}

				rows.push(
					el('tr', {
						className: 'tz-row tz-variation-row' + (isChecked ? ' tz-row-selected' : ''),
						dataset: { variationId: variation.id, parentId: parentId }
					}, [
						el('td', { className: 'tz-col-check' }, el('label', { className: 'tz-checkbox-wrap' }, checkbox)),
						el('td', { className: 'tz-col-product' }, el('div', { className: 'tz-variation-cell' }, [
							el('span', { className: 'tz-variation-connector', 'aria-hidden': 'true' }),
							el('div', { className: 'tz-product-info' }, [
								el('div', { className: 'tz-attr-pills' }, attrNodes),
								el('div', { className: 'tz-product-meta' }, varMeta)
							])
						])),
						el('td', { className: 'tz-col-type' }, el('span', { className: 'tz-badge tz-badge-neutral', text: 'متغیر فرعی' })),
						el('td', { className: 'tz-col-stock' }, stockChildren),
						buildPriceCell(variation, 'regular'),
						buildPriceCell(variation, 'sale')
					])
				);
			});

			return rows;
		}

		function renderSkeletonRows(tbody) {
			for (let i = 0; i < 6; i += 1) {
				tbody.appendChild(
					el('tr', {}, [
						el('td', { className: 'tz-col-check' }, el('div', { className: 'tz-skeleton-bar', style: { width: '18px', height: '18px', margin: '0 auto' } })),
						el('td', {}, el('div', { className: 'tz-product-cell' }, [
							el('div', { className: 'tz-skeleton-bar tz-skeleton-thumb' }),
							el('div', { className: 'tz-product-info', style: { width: '100%' } }, [
								el('div', { className: 'tz-skeleton-bar', style: { width: (55 + (i % 3) * 14) + '%' } }),
								el('div', { className: 'tz-skeleton-bar', style: { width: '35%', height: '10px', marginTop: '4px' } })
							])
						])),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '68px', height: '22px', borderRadius: '999px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '62px', height: '22px', borderRadius: '999px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '110px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '90px' } }))
					])
				);
			}
		}

		function renderEmptyState(tbody) {
			const hasFilters = typeof callbacks.hasActiveFilters === 'function' && callbacks.hasActiveFilters();
			const children = [
				el('div', { className: 'tz-empty-icon' }, icon('search', { size: 22 })),
				el('h3', { className: 'tz-empty-title', text: hasFilters ? 'هیچ محصولی مطابق فیلترها یافت نشد' : 'محصولی در فروشگاه ثبت نشده است' }),
				el('p', {
					className: 'tz-empty-desc',
					text: hasFilters
						? 'معیارهای جستجو، دسته‌بندی یا بازه قیمت را تغییر دهید تا محصولات نمایش داده شوند.'
						: 'پس از افزودن محصولات در ووکامرس، می‌توانید قیمت آن‌ها را به‌صورت گروهی اینجا مدیریت کنید.'
				})
			];

			if (hasFilters && typeof callbacks.onResetFilters === 'function') {
				children.push(
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-primary',
						text: 'پاکسازی فیلترها',
						onClick: callbacks.onResetFilters
					})
				);
			}

			tbody.appendChild(
				el('tr', {}, el('td', { colspan: '6' }, el('div', { className: 'tz-empty-state' }, children)))
			);
		}

		function renderErrorBanner() {
			const nodes = getNodes();
			if (!nodes.errorBox) {
				return;
			}
			U.clearNode(nodes.errorBox);
			if (!state.productsError) {
				nodes.errorBox.hidden = true;
				return;
			}

			nodes.errorBox.hidden = false;
			nodes.errorBox.appendChild(
				el('div', { className: 'tz-alert-content' }, [
					icon('alertCircle', { size: 18 }),
					el('span', { text: state.productsError })
				])
			);
			nodes.errorBox.appendChild(
				el('button', {
					type: 'button',
					className: 'tz-btn tz-btn-secondary tz-btn-sm',
					text: 'تلاش مجدد',
					onClick: function () {
						if (typeof callbacks.onRetry === 'function') {
							callbacks.onRetry();
						}
					}
				})
			);
		}

		function renderSummary() {
			const nodes = getNodes();
			if (!nodes.summary) {
				return;
			}
			if (state.loadingProducts) {
				nodes.summary.textContent = 'در حال بارگذاری محصولات...';
				return;
			}
			if (state.total === 0) {
				nodes.summary.textContent = '۰ محصول یافت شد';
				return;
			}
			const start = (state.page - 1) * state.perPage + 1;
			const end = Math.min(state.total, start + state.items.length - 1);
			U.clearNode(nodes.summary);
			nodes.summary.appendChild(document.createTextNode('نمایش '));
			nodes.summary.appendChild(el('strong', { className: 'tz-num', text: U.formatNumber(start) + '–' + U.formatNumber(end) }));
			nodes.summary.appendChild(document.createTextNode(' از '));
			nodes.summary.appendChild(el('strong', { className: 'tz-num', text: U.formatNumber(state.total) }));
			nodes.summary.appendChild(document.createTextNode(' محصول'));
		}

		function renderPagination() {
			const nodes = getNodes();
			if (!nodes.pagination) {
				return;
			}
			U.clearNode(nodes.pagination);

			if (state.totalPages <= 1) {
				nodes.pagination.hidden = true;
				return;
			}
			nodes.pagination.hidden = false;

			const info = el('div', { className: 'tz-pagination-info' }, [
				'صفحه ',
				el('strong', { className: 'tz-num', text: U.formatNumber(state.page) }),
				' از ',
				el('strong', { className: 'tz-num', text: U.formatNumber(state.totalPages) })
			]);

			const buttons = [];
			buttons.push(
				el('button', {
					type: 'button',
					className: 'tz-page-btn',
					disabled: state.page <= 1,
					'aria-label': 'صفحه قبل',
					onClick: function () {
						if (typeof callbacks.onPageChange === 'function') {
							callbacks.onPageChange(state.page - 1);
						}
					}
				}, [icon('chevronRight', { size: 15 }), 'قبلی'])
			);

			const pages = computePageNumbers(state.page, state.totalPages);
			pages.forEach(function (p) {
				if (p === '...') {
					buttons.push(el('span', { className: 'tz-page-ellipsis', text: '…' }));
				} else {
					buttons.push(
						el('button', {
							type: 'button',
							className: 'tz-page-btn tz-num' + (p === state.page ? ' tz-page-active' : ''),
							'aria-current': p === state.page ? 'page' : null,
							text: String(p),
							onClick: function () {
								if (p !== state.page && typeof callbacks.onPageChange === 'function') {
									callbacks.onPageChange(p);
								}
							}
						})
					);
				}
			});

			buttons.push(
				el('button', {
					type: 'button',
					className: 'tz-page-btn',
					disabled: state.page >= state.totalPages,
					'aria-label': 'صفحه بعد',
					onClick: function () {
						if (typeof callbacks.onPageChange === 'function') {
							callbacks.onPageChange(state.page + 1);
						}
					}
				}, ['بعدی', icon('chevronLeft', { size: 15 })])
			);

			nodes.pagination.appendChild(info);
			nodes.pagination.appendChild(el('div', { className: 'tz-pagination-buttons' }, buttons));
		}

		function computePageNumbers(current, total) {
			if (total <= 7) {
				const arr = [];
				for (let i = 1; i <= total; i += 1) {
					arr.push(i);
				}
				return arr;
			}
			const result = [1];
			if (current > 3) {
				result.push('...');
			}
			const start = Math.max(2, current - 1);
			const end = Math.min(total - 1, current + 1);
			for (let i = start; i <= end; i += 1) {
				result.push(i);
			}
			if (current < total - 2) {
				result.push('...');
			}
			result.push(total);
			return result;
		}

		function render() {
			const nodes = getNodes();
			if (!nodes.tbody) {
				return;
			}
			U.clearNode(nodes.tbody);
			renderErrorBanner();
			renderSummary();

			if (state.loadingProducts) {
				renderSkeletonRows(nodes.tbody);
				renderSelectAllCheckbox();
				renderSelectionBanner();
				renderPagination();
				return;
			}

			if (state.items.length === 0) {
				renderEmptyState(nodes.tbody);
				renderSelectAllCheckbox();
				renderSelectionBanner();
				renderPagination();
				return;
			}

			const frag = document.createDocumentFragment();
			state.items.forEach(function (item) {
				frag.appendChild(buildProductRow(item));
				if (item.type === 'variable' && state.expandedIds.has(item.id)) {
					const subRows = buildVariationRows(item);
					subRows.forEach(function (sr) {
						frag.appendChild(sr);
					});
				}
			});
			nodes.tbody.appendChild(frag);
			renderSelectAllCheckbox();
			renderSelectionBanner();
			renderPagination();
		}

		function bindEvents() {
			const nodes = getNodes();
			if (nodes.selectAll) {
				nodes.selectAll.addEventListener('change', function (ev) {
					toggleSelectAllPage(ev.target.checked);
				});
			}
		}

		function hasActiveEdit() {
			return Boolean(activeEdit);
		}

		return {
			bindEvents: bindEvents,
			render: render,
			clearSelection: clearSelection,
			getSelectionCount: getSelectionCount,
			hasAnySelection: hasAnySelection,
			hasActiveEdit: hasActiveEdit,
			cancelInlineEdit: cancelInlineEdit
		};
	}

	window.TarazGheymat.Table = {
		create: createTableController
	};
})(window, document);
