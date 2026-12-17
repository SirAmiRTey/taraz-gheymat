/**
 * TarazGheymat — Main Application Controller.
 * Coordinates tabs, debounced filters, table selection, bulk operations, and history/rollback.
 * Safe DOM construction via createElement/textContent only.
 */
(function (window, document) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	function boot() {
		const root = document.getElementById('tz-app');
		if (!root) {
			return;
		}

		const U = window.TarazGheymat.Utils;
		const Api = window.TarazGheymat.Api;
		const el = U.el;
		const Modal = U.Modal;

		const state = {
			activeTab: 'products',
			loadingProducts: false,
			productsError: '',
			items: [],
			total: 0,
			totalPages: 1,
			page: 1,
			perPage: 25,
			categoriesLoaded: false,
			categoriesTree: [],
			expandedIds: new Set(),
			variationsCache: {},
			loadingVariations: new Set(),
			variationErrors: {},
			filters: {
				search: '',
				category: '',
				type: 'all',
				stock_status: 'all',
				sale_status: 'all',
				min_price: '',
				max_price: ''
			},
			selection: {
				mode: 'selected',
				selectedIds: new Set(),
				excludedIds: new Set()
			},
			history: {
				loaded: false,
				loading: false,
				error: '',
				status: 'all',
				page: 1,
				perPage: 20,
				items: [],
				total: 0,
				totalPages: 1
			}
		};

		let productsAbortCtrl = null;
		let tableCtrl = null;
		let bulkBarCtrl = null;
		let historyCtrl = null;

		function getFilterNodes() {
			return {
				search: document.getElementById('tz-filter-search'),
				searchClear: document.getElementById('tz-search-clear'),
				category: document.getElementById('tz-filter-category'),
				type: document.getElementById('tz-filter-type'),
				stock: document.getElementById('tz-filter-stock'),
				sale: document.getElementById('tz-filter-sale'),
				minPrice: document.getElementById('tz-filter-min-price'),
				maxPrice: document.getElementById('tz-filter-max-price'),
				resetBtn: document.getElementById('tz-reset-filters'),
				mobileToggle: document.getElementById('tz-mobile-filter-toggle'),
				mobileCount: document.getElementById('tz-active-filter-count'),
				filterGrid: document.getElementById('tz-filter-grid'),
				perPage: document.getElementById('tz-per-page'),
				historyBadge: document.getElementById('tz-history-badge')
			};
		}

		function updateHistoryBadge(count) {
			const nodes = getFilterNodes();
			if (nodes.historyBadge && typeof count === 'number' && !Number.isNaN(count)) {
				nodes.historyBadge.textContent = U.formatNumber(count);
			}
		}

		function getNormalizedFilters() {
			const f = state.filters;
			const minNum = f.min_price ? U.normalizeNumber(f.min_price) : null;
			const maxNum = f.max_price ? U.normalizeNumber(f.max_price) : null;

			const out = {
				search: f.search ? f.search.trim() : '',
				category: f.category || '',
				type: f.type || 'all',
				stock_status: f.stock_status || 'all',
				sale_status: f.sale_status || 'all',
				min_price: minNum !== null && minNum >= 0 ? String(minNum) : '',
				max_price: maxNum !== null && maxNum >= 0 ? String(maxNum) : ''
			};

			// Also align price_status for backward compatibility when filtering on_sale.
			if (out.sale_status === 'on_sale') {
				out.price_status = 'on_sale';
			} else {
				out.price_status = 'all';
			}

			return out;
		}

		function countActiveFilters() {
			const f = state.filters;
			let count = 0;
			if (f.search && f.search.trim() !== '') {
				count += 1;
			}
			if (f.category) {
				count += 1;
			}
			if (f.type && f.type !== 'all') {
				count += 1;
			}
			if (f.stock_status && f.stock_status !== 'all') {
				count += 1;
			}
			if (f.sale_status && f.sale_status !== 'all') {
				count += 1;
			}
			if (f.min_price && f.min_price.trim() !== '') {
				count += 1;
			}
			if (f.max_price && f.max_price.trim() !== '') {
				count += 1;
			}
			return count;
		}

		function syncFilterControlsUI() {
			const nodes = getFilterNodes();
			const activeCount = countActiveFilters();

			if (nodes.searchClear) {
				nodes.searchClear.hidden = !(state.filters.search && state.filters.search.length > 0);
			}
			if (nodes.resetBtn) {
				nodes.resetBtn.hidden = activeCount === 0;
			}
			if (nodes.mobileCount) {
				nodes.mobileCount.textContent = String(activeCount);
				nodes.mobileCount.hidden = activeCount === 0;
			}
		}

		function populateCategories(tree) {
			const nodes = getFilterNodes();
			if (!nodes.category || !Array.isArray(tree)) {
				return;
			}
			const currentVal = nodes.category.value;
			U.clearNode(nodes.category);
			nodes.category.appendChild(el('option', { value: '', text: 'همه دسته‌بندی‌ها' }));

			tree.forEach(function (cat) {
				const depth = Math.max(0, Number(cat.depth || 0));
				const prefix = depth > 0 ? '— '.repeat(depth) : '';
				const countLabel = typeof cat.count === 'number' ? ' (' + U.formatNumber(cat.count) + ')' : '';
				nodes.category.appendChild(
					el('option', {
						value: String(cat.id),
						text: prefix + (cat.name || '') + countLabel
					})
				);
			});

			if (currentVal) {
				nodes.category.value = currentVal;
			}
			state.categoriesLoaded = true;
		}

		
		function getSampleSelectedProduct() {
			const isAll = state.selection.mode === 'all_filtered';
			for (let i = 0; i < state.items.length; i += 1) {
				const item = state.items[i];
				const itemId = Number(item.id);
				if (item.type === 'variable') {
					const vars = state.variationsCache[itemId];
					if (Array.isArray(vars)) {
						for (let j = 0; j < vars.length; j += 1) {
							const v = vars[j];
							const vid = Number(v.id);
							const selected = isAll
								? !state.selection.excludedIds.has(itemId) && !state.selection.excludedIds.has(vid)
								: (state.selection.selectedIds.has(vid) || (state.selection.selectedIds.has(itemId) && !state.selection.excludedIds.has(vid)));
							if (selected && v.regular_price !== '' && v.regular_price !== null) {
								return {
									title: item.title + (v.attributes_label ? ' (' + v.attributes_label + ')' : ''),
									regular_price: Number(v.regular_price),
									sale_price: v.sale_price !== '' && v.sale_price !== null ? Number(v.sale_price) : null
								};
							}
						}
					}
					const parentSelected = isAll ? !state.selection.excludedIds.has(itemId) : state.selection.selectedIds.has(itemId);
					if (parentSelected && item.regular_min !== '' && item.regular_min !== null && item.regular_min !== undefined) {
						return {
							title: item.title,
							regular_price: Number(item.regular_min),
							sale_price: item.sale_min !== '' && item.sale_min !== null && item.sale_min !== undefined ? Number(item.sale_min) : null
						};
					}
					continue;
				}
				const isSel = isAll ? !state.selection.excludedIds.has(itemId) : state.selection.selectedIds.has(itemId);
				if (isSel && item.regular_price !== '' && item.regular_price !== null) {
					return {
						title: item.title,
						regular_price: Number(item.regular_price),
						sale_price: item.sale_price !== '' && item.sale_price !== null ? Number(item.sale_price) : null
					};
				}
			}
			return null;
		}

		function getSelectionPayload() {
			if (!tableCtrl || !tableCtrl.hasAnySelection()) {
				return null;
			}
			return {
				mode: state.selection.mode,
				ids: Array.from(state.selection.selectedIds),
				excluded_ids: Array.from(state.selection.excludedIds),
				filters: getNormalizedFilters()
			};
		}

		async function loadProducts(page, opts) {
			const options = opts || {};
			if (typeof page === 'number' && page >= 1) {
				state.page = page;
			}

			if (options.clearVariationsCache) {
				state.variationsCache = {};
				state.variationErrors = {};
			}

			if (productsAbortCtrl) {
				productsAbortCtrl.abort();
			}
			productsAbortCtrl = typeof window.AbortController === 'function' ? new window.AbortController() : null;

			state.loadingProducts = true;
			state.productsError = '';
			tableCtrl.render();

			const normalized = getNormalizedFilters();
			const query = {
				search: normalized.search,
				category: normalized.category,
				type: normalized.type,
				stock_status: normalized.stock_status,
				sale_status: normalized.sale_status,
				price_status: normalized.price_status,
				min_price: normalized.min_price,
				max_price: normalized.max_price,
				page: state.page,
				per_page: state.perPage
			};

			try {
				const res = await Api.getProducts(query, productsAbortCtrl ? productsAbortCtrl.signal : undefined);
				state.items = Array.isArray(res && res.items) ? res.items : [];
				state.total = Number((res && res.total) || 0);
				state.totalPages = Math.max(1, Number((res && res.total_pages) || 1));
				state.page = Number((res && res.page) || state.page);

				if (!state.categoriesLoaded && Array.isArray(res && res.categories_tree)) {
					state.categoriesTree = res.categories_tree;
					populateCategories(res.categories_tree);
				}

				if (res && typeof res.history_count === 'number') {
					updateHistoryBadge(res.history_count);
				}

				// Reload variations for any variable products currently expanded after a bulk/rollback refresh.
				if (options.clearVariationsCache && state.expandedIds.size > 0) {
					refreshExpandedVariations();
				}
			} catch (err) {
				if (err && err.name === 'AbortError') {
					return;
				}
				state.productsError = err && err.message ? err.message : 'بارگذاری لیست محصولات با خطا مواجه شد.';
			} finally {
				state.loadingProducts = false;
				tableCtrl.render();
				syncBulkBar();
			}
		}

		async function refreshExpandedVariations() {
			const visibleVariableIds = state.items
				.filter(function (item) {
					return item.type === 'variable' && state.expandedIds.has(item.id);
				})
				.map(function (item) {
					return item.id;
				});

			for (let i = 0; i < visibleVariableIds.length; i += 1) {
				const id = visibleVariableIds[i];
				state.loadingVariations.add(id);
				tableCtrl.render();
				try {
					const res = await Api.getVariations(id);
					state.variationsCache[id] = Array.isArray(res && res.variations) ? res.variations : [];
				} catch (err) {
					state.variationErrors[id] = err && err.message ? err.message : 'خطا در بروزرسانی متغیرها.';
				} finally {
					state.loadingVariations.delete(id);
					tableCtrl.render();
				}
			}
		}

		function syncBulkBar() {
			if (!bulkBarCtrl || !tableCtrl) {
				return;
			}
			const isProductsTab = state.activeTab === 'products';
			const hasSel = isProductsTab && tableCtrl.hasAnySelection();
			const count = hasSel ? tableCtrl.getSelectionCount() : 0;
			bulkBarCtrl.syncVisibility(count, hasSel);
		}

		function switchTab(tabName) {
			const nextTab = tabName === 'history' ? 'history' : 'products';
			state.activeTab = nextTab;

			const tabProducts = document.getElementById('tz-tab-products');
			const tabHistory = document.getElementById('tz-tab-history');
			const panelProducts = document.getElementById('tz-panel-products');
			const panelHistory = document.getElementById('tz-panel-history');

			if (tabProducts && tabHistory) {
				tabProducts.classList.toggle('tz-tab-active', nextTab === 'products');
				tabProducts.setAttribute('aria-selected', nextTab === 'products' ? 'true' : 'false');
				tabHistory.classList.toggle('tz-tab-active', nextTab === 'history');
				tabHistory.setAttribute('aria-selected', nextTab === 'history' ? 'true' : 'false');
			}
			if (panelProducts && panelHistory) {
				panelProducts.hidden = nextTab !== 'products';
				panelHistory.hidden = nextTab !== 'history';
			}

			syncBulkBar();

			if (nextTab === 'history') {
				historyCtrl.load(state.history.loaded ? state.history.page : 1);
			}
		}

		function resetFilters() {
			const nodes = getFilterNodes();
			state.filters = {
				search: '',
				category: '',
				type: 'all',
				stock_status: 'all',
				sale_status: 'all',
				min_price: '',
				max_price: ''
			};

			if (nodes.search) {
				nodes.search.value = '';
			}
			if (nodes.category) {
				nodes.category.value = '';
			}
			if (nodes.type) {
				nodes.type.value = 'all';
			}
			if (nodes.stock) {
				nodes.stock.value = 'all';
			}
			if (nodes.sale) {
				nodes.sale.value = 'all';
			}
			if (nodes.minPrice) {
				nodes.minPrice.value = '';
			}
			if (nodes.maxPrice) {
				nodes.maxPrice.value = '';
			}

			syncFilterControlsUI();
			tableCtrl.clearSelection();
			loadProducts(1);
		}

		const triggerFilterReload = U.debounce(function () {
			tableCtrl.clearSelection();
			loadProducts(1);
		}, 300);

		function bindFilterEvents() {
			const nodes = getFilterNodes();

			if (nodes.search) {
				nodes.search.addEventListener('input', function (ev) {
					state.filters.search = ev.target.value;
					syncFilterControlsUI();
					triggerFilterReload();
				});
			}

			if (nodes.searchClear) {
				nodes.searchClear.addEventListener('click', function () {
					state.filters.search = '';
					if (nodes.search) {
						nodes.search.value = '';
						nodes.search.focus();
					}
					syncFilterControlsUI();
					tableCtrl.clearSelection();
					loadProducts(1);
				});
			}

			if (nodes.category) {
				nodes.category.addEventListener('change', function (ev) {
					state.filters.category = ev.target.value;
					syncFilterControlsUI();
					tableCtrl.clearSelection();
					loadProducts(1);
				});
			}

			if (nodes.type) {
				nodes.type.addEventListener('change', function (ev) {
					state.filters.type = ev.target.value;
					syncFilterControlsUI();
					tableCtrl.clearSelection();
					loadProducts(1);
				});
			}

			if (nodes.stock) {
				nodes.stock.addEventListener('change', function (ev) {
					state.filters.stock_status = ev.target.value;
					syncFilterControlsUI();
					tableCtrl.clearSelection();
					loadProducts(1);
				});
			}

			if (nodes.sale) {
				nodes.sale.addEventListener('change', function (ev) {
					state.filters.sale_status = ev.target.value;
					syncFilterControlsUI();
					tableCtrl.clearSelection();
					loadProducts(1);
				});
			}

			if (nodes.minPrice) {
				nodes.minPrice.addEventListener('input', function (ev) {
					state.filters.min_price = ev.target.value;
					syncFilterControlsUI();
					triggerFilterReload();
				});
			}

			if (nodes.maxPrice) {
				nodes.maxPrice.addEventListener('input', function (ev) {
					state.filters.max_price = ev.target.value;
					syncFilterControlsUI();
					triggerFilterReload();
				});
			}

			if (nodes.resetBtn) {
				nodes.resetBtn.addEventListener('click', resetFilters);
			}

			if (nodes.mobileToggle && nodes.filterGrid) {
				nodes.mobileToggle.addEventListener('click', function () {
					const isOpen = nodes.filterGrid.classList.toggle('tz-filters-open');
					nodes.mobileToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
				});
			}

			if (nodes.perPage) {
				nodes.perPage.addEventListener('change', function (ev) {
					const val = parseInt(ev.target.value, 10);
					if (val > 0) {
						state.perPage = val;
						loadProducts(1);
					}
				});
			}
		}

		function bindTabEvents() {
			const tabs = document.querySelectorAll('#tz-app .tz-tab');
			tabs.forEach(function (tab) {
				tab.addEventListener('click', function () {
					switchTab(tab.dataset.tab);
				});
			});
		}

		function bindGlobalKeyboard() {
			document.addEventListener('keydown', function (ev) {
				if (ev.key !== 'Escape') {
					return;
				}
				if (Modal.isOpen()) {
					Modal.close(false);
					return;
				}
				if (tableCtrl && tableCtrl.hasActiveEdit()) {
					tableCtrl.cancelInlineEdit();
				}
			});
		}

		// Instantiate modules.
		Modal.bindEvents();

		historyCtrl = window.TarazGheymat.History.create({
			state: state,
			callbacks: {
				onHistoryCountChange: updateHistoryBadge,
				onRollbackComplete: function () {
					loadProducts(state.page, { clearVariationsCache: true });
					historyCtrl.load(state.history.page);
				}
			}
		});

		tableCtrl = window.TarazGheymat.Table.create({
			state: state,
			callbacks: {
				onSelectionChange: syncBulkBar,
				onHistoryCountChange: updateHistoryBadge,
				onQuickUndo: function (historyId) {
					historyCtrl.confirmAndRollback(historyId);
				},
				onPageChange: function (nextPage) {
					loadProducts(nextPage);
				},
				onRetry: function () {
					loadProducts(state.page);
				},
				onResetFilters: resetFilters,
				hasActiveFilters: function () {
					return countActiveFilters() > 0;
				}
			}
		});

		bulkBarCtrl = window.TarazGheymat.BulkBar.create({
			callbacks: {
				getSelectionPayload: getSelectionPayload,
					getSampleSelectedProduct: getSampleSelectedProduct,
				onClearSelection: function () {
					tableCtrl.clearSelection();
				},
				onBatchComplete: function (historyId, clearSel) {
					if (clearSel) {
						tableCtrl.clearSelection();
					}
					loadProducts(state.page, { clearVariationsCache: true });
					if (state.history.loaded || state.activeTab === 'history') {
						historyCtrl.load(1);
					}
				},
				onOpenHistoryTab: function () {
					switchTab('history');
				},
				onQuickUndo: function (historyId) {
					historyCtrl.confirmAndRollback(historyId);
				}
			}
		});

		tableCtrl.bindEvents();
		bulkBarCtrl.bindEvents();
		historyCtrl.bindEvents();
		bindFilterEvents();
		bindTabEvents();
		bindGlobalKeyboard();
		syncFilterControlsUI();

		// Initial product catalog load.
		loadProducts(1);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(window, document);
