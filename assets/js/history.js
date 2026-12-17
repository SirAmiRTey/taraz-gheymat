/**
 * TarazGheymat — History Log, Batch Details Modal & Chunked One-Click Rollback.
 * Safe DOM construction via createElement/textContent only.
 */
(function (window, document) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	function createHistoryController(options) {
		const U = window.TarazGheymat.Utils;
		const Api = window.TarazGheymat.Api;
		const el = U.el;
		const icon = U.icon;
		const Modal = U.Modal;

		const state = options.state;
		const callbacks = options.callbacks || {};

		let abortCtrl = null;
		let isRollingBack = false;

		function getNodes() {
			return {
				tbody: document.getElementById('tz-history-tbody'),
				errorBox: document.getElementById('tz-history-error'),
				pagination: document.getElementById('tz-history-pagination'),
				refreshBtn: document.getElementById('tz-history-refresh'),
				statusPills: document.querySelectorAll('#tz-panel-history .tz-status-pill')
			};
		}

		function canBatchRollback(batch) {
			if (!batch) {
				return false;
			}
			if (typeof batch.can_rollback === 'boolean') {
				return batch.can_rollback;
			}
			const eligibleStatus = batch.status === 'applied' || batch.status === 'in_progress';
			return eligibleStatus && Number(batch.affected_count || 0) > 0;
		}

		async function load(page) {
			if (typeof page === 'number' && page >= 1) {
				state.history.page = page;
			}
			if (abortCtrl) {
				abortCtrl.abort();
			}
			abortCtrl = typeof window.AbortController === 'function' ? new window.AbortController() : null;

			state.history.loading = true;
			state.history.error = '';
			render();

			try {
				const res = await Api.getHistory({
					status: state.history.status,
					page: state.history.page,
					per_page: state.history.perPage
				}, abortCtrl ? abortCtrl.signal : undefined);

				state.history.items = Array.isArray(res && res.items) ? res.items : [];
				state.history.total = Number((res && res.total) || 0);
				state.history.totalPages = Number((res && res.total_pages) || 1);
				state.history.page = Number((res && res.page) || state.history.page);
				state.history.loaded = true;

				if (state.history.status === 'all' && typeof callbacks.onHistoryCountChange === 'function') {
					callbacks.onHistoryCountChange(state.history.total);
				}
			} catch (err) {
				if (err && err.name === 'AbortError') {
					return;
				}
				state.history.error = err && err.message ? err.message : 'خطا در دریافت تاریخچه عملیات.';
			} finally {
				state.history.loading = false;
				render();
			}
		}

		function renderError() {
			const nodes = getNodes();
			if (!nodes.errorBox) {
				return;
			}
			U.clearNode(nodes.errorBox);
			if (!state.history.error) {
				nodes.errorBox.hidden = true;
				return;
			}
			nodes.errorBox.hidden = false;
			nodes.errorBox.appendChild(
				el('div', { className: 'tz-alert-content' }, [
					icon('alertCircle', { size: 18 }),
					el('span', { text: state.history.error })
				])
			);
			nodes.errorBox.appendChild(
				el('button', {
					type: 'button',
					className: 'tz-btn tz-btn-secondary tz-btn-sm',
					text: 'تلاش مجدد',
					onClick: function () {
						load(state.history.page);
					}
				})
			);
		}

		function renderSkeleton(tbody) {
			for (let i = 0; i < 5; i += 1) {
				tbody.appendChild(
					el('tr', {}, [
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '78px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '68px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '85px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '105px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '180px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '64px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '72px' } })),
						el('td', {}, el('div', { className: 'tz-skeleton-bar', style: { width: '130px' } }))
					])
				);
			}
		}

		function renderEmpty(tbody) {
			tbody.appendChild(
				el('tr', {}, el('td', { colspan: '8' }, el('div', { className: 'tz-empty-state' }, [
					el('div', { className: 'tz-empty-icon' }, icon('history', { size: 22 })),
					el('h3', { className: 'tz-empty-title', text: 'هنوز عملیاتی در تاریخچه ثبت نشده است' }),
					el('p', {
						className: 'tz-empty-desc',
						text: 'هر ویرایش سریع یا تغییر گروهی قیمت به‌طور خودکار در اینجا ذخیره می‌شود تا در صورت نیاز با یک کلیک به قیمت قبل برگردانده شود.'
					})
				])))
			);
		}

		function renderPagination() {
			const nodes = getNodes();
			if (!nodes.pagination) {
				return;
			}
			U.clearNode(nodes.pagination);
			if (state.history.totalPages <= 1) {
				nodes.pagination.hidden = true;
				return;
			}
			nodes.pagination.hidden = false;

			nodes.pagination.appendChild(
				el('div', { className: 'tz-pagination-info' }, [
					'صفحه ',
					el('strong', { className: 'tz-num', text: U.formatNumber(state.history.page) }),
					' از ',
					el('strong', { className: 'tz-num', text: U.formatNumber(state.history.totalPages) }),
					' (',
					el('span', { className: 'tz-num', text: U.formatNumber(state.history.total) }),
					' رکورد)'
				])
			);

			nodes.pagination.appendChild(
				el('div', { className: 'tz-pagination-buttons' }, [
					el('button', {
						type: 'button',
						className: 'tz-page-btn',
						disabled: state.history.page <= 1,
						onClick: function () {
							load(state.history.page - 1);
						}
					}, [icon('chevronRight', { size: 15 }), 'قبلی']),
					el('button', {
						type: 'button',
						className: 'tz-page-btn',
						disabled: state.history.page >= state.history.totalPages,
						onClick: function () {
							load(state.history.page + 1);
						}
					}, ['بعدی', icon('chevronLeft', { size: 15 })])
				])
			);
		}

		function render() {
			const nodes = getNodes();
			if (!nodes.tbody) {
				return;
			}
			U.clearNode(nodes.tbody);
			renderError();

			if (state.history.loading) {
				renderSkeleton(nodes.tbody);
				renderPagination();
				return;
			}

			if (state.history.items.length === 0) {
				renderEmpty(nodes.tbody);
				renderPagination();
				return;
			}

			const frag = document.createDocumentFragment();
			state.history.items.forEach(function (batch) {
				const opInfo = U.operationTypeLabel(batch.operation_type);
				const statusInfo = U.batchStatusLabel(batch.status);
				const rollbackEligible = canBatchRollback(batch);
				const shortUid = batch.batch_uid ? String(batch.batch_uid).slice(0, 8) : '';

				const dateChildren = [el('span', { className: 'tz-num', text: U.formatDate(batch.created_at) })];
				if (batch.reverted_at) {
					dateChildren.push(el('span', { className: 'tz-sub-meta tz-num', text: 'بازگشت: ' + U.formatDate(batch.reverted_at) }));
				}

				const countChildren = [
					el('strong', { className: 'tz-num', text: U.formatNumber(batch.affected_count || 0) }),
					' مورد'
				];
				if (Number(batch.skipped_count || 0) > 0) {
					countChildren.push(el('span', { className: 'tz-sub-meta', text: U.formatNumber(batch.skipped_count) + ' رد شده' }));
				}

				const actionButtons = [
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-secondary tz-btn-sm',
						onClick: function () {
							openDetailModal(batch.id);
						}
					}, [icon('eye', { size: 14 }), 'جزئیات'])
				];

				if (rollbackEligible) {
					actionButtons.push(
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-danger-soft tz-btn-sm',
							onClick: function () {
								confirmAndRollback(batch);
							}
						}, [icon('rotateCcw', { size: 14 }), 'بازگردانی به قیمت قبل'])
					);
				}

				frag.appendChild(
					el('tr', { className: 'tz-row' }, [
						el('td', {}, [
							el('div', { className: 'tz-batch-uid', text: '#' + batch.id }),
							shortUid ? el('span', { className: 'tz-sub-meta tz-num', text: shortUid }) : null
						]),
						el('td', {}, el('span', { className: 'tz-badge tz-badge-' + opInfo.tone, text: opInfo.text })),
						el('td', { text: batch.user_display || '—' }),
						el('td', {}, dateChildren),
						el('td', { text: batch.rule_summary || '—' }),
						el('td', {}, countChildren),
						el('td', {}, el('span', { className: 'tz-badge tz-badge-' + statusInfo.tone, text: statusInfo.text })),
						el('td', {}, el('div', { className: 'tz-history-actions' }, actionButtons))
					])
				);
			});

			nodes.tbody.appendChild(frag);
			renderPagination();
		}

		/* =====================================================================
		   Batch Details Modal
		   ===================================================================== */

		async function openDetailModal(historyId) {
			Modal.open({
				title: 'جزئیات بچ #' + historyId,
				subtitle: 'لیست قیمت‌های قبل و بعد برای محصولات تغییریافته',
				body: el('div', { className: 'tz-modal-loading' }, [
					el('span', { className: 'tz-spinner', style: { width: '24px', height: '24px' } }),
					el('span', { text: 'در حال دریافت جزئیات تاریخچه...' })
				]),
				footer: el('button', {
					type: 'button',
					className: 'tz-btn tz-btn-secondary',
					text: 'بستن',
					onClick: function () {
						Modal.close(false);
					}
				})
			});

			try {
				const res = await Api.getHistoryDetail(historyId);
				const batch = (res && res.batch) || { id: historyId };
				const items = Array.isArray(res && res.items) ? res.items : [];
				const statusInfo = U.batchStatusLabel(batch.status);
				const cfg = U.getConfig();

				const tbody = el('tbody');
				if (items.length === 0) {
					tbody.appendChild(
						el('tr', {}, el('td', { colspan: '3' }, el('div', { className: 'tz-empty-state' }, [
							el('p', { className: 'tz-empty-desc', text: 'هیچ تغییر قیمتی در این بچ ثبت نشده است.' })
						])))
					);
				} else {
					items.forEach(function (item) {
						const oldReg = U.formatPriceValue(item.old_regular);
						const newReg = U.formatPriceValue(item.new_regular);
						const oldSale = U.formatPriceValue(item.old_sale);
						const newSale = U.formatPriceValue(item.new_sale);

						const metaNodes = [el('span', { className: 'tz-num', text: '#' + item.id })];
						if (item.sku) {
							metaNodes.push(el('span', { className: 'tz-sku-chip', text: item.sku }));
						}

						tbody.appendChild(
							el('tr', {}, [
								el('td', {}, el('div', { className: 'tz-product-info' }, [
									el('span', { className: 'tz-product-title', text: item.title || ('محصول #' + item.id) }),
									el('div', { className: 'tz-product-meta' }, metaNodes)
								])),
								el('td', {}, el('div', { className: 'tz-diff-line' }, [
									el('span', { className: 'tz-old-price tz-num', text: oldReg || 'خالی' }),
									icon('arrowLeft', { size: 13 }),
									el('span', { className: 'tz-new-price tz-num', text: newReg ? newReg + ' ' + cfg.currencySymbol : 'خالی' })
								])),
								el('td', {}, el('div', { className: 'tz-diff-line' }, [
									el('span', { className: 'tz-old-price tz-num', text: oldSale || '—' }),
									icon('arrowLeft', { size: 13 }),
									el('span', { className: 'tz-new-price tz-num', text: newSale ? newSale + ' ' + cfg.currencySymbol : '—' })
								]))
							])
						);
					});
				}

				const footerBtns = [
					el('button', {
						type: 'button',
						className: 'tz-btn tz-btn-secondary',
						text: 'بستن',
						onClick: function () {
							Modal.close(false);
						}
					})
				];

				if (canBatchRollback(batch)) {
					footerBtns.push(
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-danger',
							onClick: function () {
								confirmAndRollback(batch);
							}
						}, [icon('rotateCcw', { size: 15 }), 'بازگردانی به قیمت قبل'])
					);
				}

				Modal.setContent({
					title: 'جزئیات بچ #' + batch.id,
					subtitle: (batch.rule_summary || '') + ' · ' + U.formatDate(batch.created_at),
					body: [
						el('div', { className: 'tz-kpi-strip' }, [
							el('div', { className: 'tz-kpi-chip' }, [
								el('span', { className: 'tz-kpi-label', text: 'کاربر' }),
								el('span', { className: 'tz-kpi-value', style: { fontSize: '15px' }, text: batch.user_display || '—' })
							]),
							el('div', { className: 'tz-kpi-chip tz-kpi-chip-success' }, [
								el('span', { className: 'tz-kpi-label', text: 'محصولات تغییریافته' }),
								el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(batch.affected_count || items.length) })
							]),
							el('div', { className: 'tz-kpi-chip tz-kpi-chip-warning' }, [
								el('span', { className: 'tz-kpi-label', text: 'رد شده' }),
								el('span', { className: 'tz-kpi-value tz-num', text: U.formatNumber(batch.skipped_count || 0) })
							]),
							el('div', { className: 'tz-kpi-chip' }, [
								el('span', { className: 'tz-kpi-label', text: 'وضعیت' }),
								el('span', {}, el('span', { className: 'tz-badge tz-badge-' + statusInfo.tone, text: statusInfo.text }))
							])
						]),
						el('div', { className: 'tz-surface-card' }, el('div', { className: 'tz-table-scroll' }, el('table', { className: 'tz-table' }, [
							el('thead', {}, el('tr', {}, [
								el('th', { text: 'محصول' }),
								el('th', { text: 'قیمت عادی (قبل ← بعد)' }),
								el('th', { text: 'فروش ویژه (قبل ← بعد)' })
							])),
							tbody
						])))
					],
					footer: footerBtns
				});
			} catch (err) {
				Modal.setContent({
					body: el('div', { className: 'tz-alert tz-alert-danger', role: 'alert' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertCircle', { size: 18 }),
							el('span', { text: err && err.message ? err.message : 'دریافت جزئیات بچ با خطا مواجه شد.' })
						])
					])
				});
			}
		}

		/* =====================================================================
		   Chunked Rollback Confirmation & Live Execution
		   ===================================================================== */

		function confirmAndRollback(batchOrId) {
			if (isRollingBack) {
				return;
			}
			const isObj = batchOrId && typeof batchOrId === 'object';
			const historyId = isObj ? batchOrId.id : Number(batchOrId);
			if (!historyId) {
				return;
			}

			const summaryText = isObj && batchOrId.rule_summary
				? 'عملیات «' + batchOrId.rule_summary + '» (بچ #' + historyId + ')'
				: 'بچ شماره #' + historyId;
			const countNote = isObj && batchOrId.affected_count
				? 'قیمت عادی و فروش ویژه ' + U.formatNumber(batchOrId.affected_count) + ' محصول دقیقاً به مقادیر پیش از این عملیات بازگردانده می‌شود.'
				: 'قیمت عادی و فروش ویژه تمام محصولات این بچ دقیقاً به مقادیر پیش از تغییر بازگردانده می‌شود.';

			Modal.open({
				size: 'sm',
				title: 'تأیید بازگردانی قیمت‌ها',
				subtitle: summaryText,
				body: [
					el('div', { className: 'tz-alert tz-alert-warning' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertTriangle', { size: 18 }),
							el('span', { text: countNote })
						])
					]),
					el('p', {
						style: { margin: '0', fontSize: '13px' },
						text: 'پس از تکمیل بازگردانی، وضعیت این بچ در تاریخچه به «بازگردانی‌شده» تغییر خواهد کرد.'
					})
				],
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
						className: 'tz-btn tz-btn-danger',
						onClick: function () {
							executeChunkedRollback(historyId);
						}
					}, [icon('rotateCcw', { size: 15 }), 'تأیید و بازگردانی'])
				]
			});
		}

		async function executeChunkedRollback(historyId) {
			if (isRollingBack) {
				return;
			}
			isRollingBack = true;
			Modal.setLocked(true);

			const cfg = U.getConfig();
			const limit = cfg.chunkSize || 20;

			const statusText = el('span', { text: 'در حال بازگردانی قیمت محصولات...' });
			const pctText = el('span', { className: 'tz-num', text: '0%' });
			const fillBar = el('div', { className: 'tz-progress-fill' });
			const statsText = el('div', { className: 'tz-progress-stats', text: 'لطفاً تا پایان بازگردانی پنجره را نبندید.' });

			Modal.setContent({
				title: 'در حال بازگردانی بچ #' + historyId,
				subtitle: 'بازگردانی ایمن دسته‌ای از طریق WooCommerce CRUD',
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
				footer: el('span', { className: 'tz-inline-label', text: 'در حال بازگردانی...' })
			});

			let offset = 0;
			let totalRestored = 0;
			let totalFailed = 0;
			let safetyLoops = 0;

			try {
				while (safetyLoops < 500) {
					safetyLoops += 1;
					const currentOffset = offset;
					const res = await Api.withRetry(function () {
						return Api.rollbackHistory(historyId, { offset: currentOffset, limit: limit });
					}, { retries: 2, delayMs: 900 });

					totalRestored += Number(res.restored_in_chunk || 0);
					totalFailed += Number(res.failed_in_chunk || 0);
					const processed = Number(res.processed_total || (currentOffset + limit));
					const totalItems = Number(res.total_items || processed);
					const pct = Math.min(100, Math.max(0, Math.round(Number(res.progress_pct || (totalItems > 0 ? (processed / totalItems) * 100 : 100)))));

					statusText.textContent = U.formatNumber(Math.min(processed, totalItems)) + ' از ' + U.formatNumber(totalItems) + ' محصول بازگردانی شد';
					pctText.textContent = pct + '%';
					fillBar.style.width = pct + '%';
					if (fillBar.parentNode) {
						fillBar.parentNode.setAttribute('aria-valuenow', String(pct));
					}
					U.clearNode(statsText);
					statsText.appendChild(el('span', {}, ['بازگردانی موفق: ', el('strong', { className: 'tz-num', text: U.formatNumber(totalRestored) })]));
					if (totalFailed > 0) {
						statsText.appendChild(el('span', {}, ['ناموفق/حذف‌شده: ', el('strong', { className: 'tz-num', text: U.formatNumber(totalFailed) })]));
					}

					if (res.done) {
						break;
					}
					offset = typeof res.next_offset === 'number' && res.next_offset > currentOffset
						? res.next_offset
						: currentOffset + limit;
				}

				isRollingBack = false;
				Modal.setLocked(false);
				Modal.close(true);

				if (typeof callbacks.onRollbackComplete === 'function') {
					callbacks.onRollbackComplete();
				}

				U.toast({
					tone: 'success',
					message: 'قیمت ' + U.formatNumber(totalRestored) + ' محصول با موفقیت به حالت قبل بازگردانده شد.'
				});
			} catch (err) {
				isRollingBack = false;
				Modal.setLocked(false);
				Modal.setContent({
					title: 'خطا در بازگردانی قیمت‌ها',
					body: el('div', { className: 'tz-alert tz-alert-danger', role: 'alert' }, [
						el('div', { className: 'tz-alert-content' }, [
							icon('alertCircle', { size: 18 }),
							el('span', { text: err && err.message ? err.message : 'عملیات بازگردانی با خطا مواجه شد.' })
						])
					]),
					footer: [
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-secondary',
							text: 'بستن',
							onClick: function () {
								Modal.close(true);
							}
						}),
						el('button', {
							type: 'button',
							className: 'tz-btn tz-btn-danger',
							text: 'تلاش مجدد',
							onClick: function () {
								executeChunkedRollback(historyId);
							}
						})
					]
				});
			}
		}

		function bindEvents() {
			const nodes = getNodes();
			if (nodes.refreshBtn) {
				nodes.refreshBtn.addEventListener('click', function () {
					load(state.history.page);
				});
			}
			nodes.statusPills.forEach(function (pill) {
				pill.addEventListener('click', function () {
					const nextStatus = pill.dataset.status || 'all';
					state.history.status = nextStatus;
					state.history.page = 1;
					nodes.statusPills.forEach(function (p) {
						p.classList.toggle('tz-status-pill-active', p === pill);
					});
					load(1);
				});
			});
		}

		return {
			bindEvents: bindEvents,
			load: load,
			render: render,
			confirmAndRollback: confirmAndRollback
		};
	}

	window.TarazGheymat.History = {
		create: createHistoryController
	};
})(window, document);
