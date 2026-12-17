/**
 * TarazGheymat — Shared Utilities, Safe DOM Builder, SVG Icon Factory, Formatters & Toasts.
 * Safe DOM construction via createElement/textContent only for strict XSS immunity.
 */
(function (window, document) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	const SVG_NS = 'http://www.w3.org/2000/svg';

	/**
	 * Static trusted SVG icon primitives (16-20px clean stroke icons, zero emojis).
	 */
	const ICONS = {
		chevronLeft: {
			viewBox: '0 0 24 24',
			nodes: [['polyline', { points: '15 18 9 12 15 6' }]]
		},
		chevronRight: {
			viewBox: '0 0 24 24',
			nodes: [['polyline', { points: '9 18 15 12 9 6' }]]
		},
		chevronDown: {
			viewBox: '0 0 24 24',
			nodes: [['polyline', { points: '6 9 12 15 18 9' }]]
		},
		edit: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M12 20h9' }],
				['path', { d: 'M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z' }]
			]
		},
		check: {
			viewBox: '0 0 24 24',
			nodes: [['polyline', { points: '20 6 9 17 4 12' }]]
		},
		x: {
			viewBox: '0 0 24 24',
			nodes: [
				['line', { x1: '18', y1: '6', x2: '6', y2: '18' }],
				['line', { x1: '6', y1: '6', x2: '18', y2: '18' }]
			]
		},
		package: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z' }],
				['polyline', { points: '3.27 6.96 12 12.01 20.73 6.96' }],
				['line', { x1: '12', y1: '22.08', x2: '12', y2: '12' }]
			]
		},
		layers: {
			viewBox: '0 0 24 24',
			nodes: [
				['polygon', { points: '12 2 2 7 12 12 22 7 12 2' }],
				['polyline', { points: '2 17 12 22 22 17' }],
				['polyline', { points: '2 12 12 17 22 12' }]
			]
		},
		alertTriangle: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z' }],
				['line', { x1: '12', y1: '9', x2: '12', y2: '13' }],
				['line', { x1: '12', y1: '17', x2: '12.01', y2: '17' }]
			]
		},
		alertCircle: {
			viewBox: '0 0 24 24',
			nodes: [
				['circle', { cx: '12', cy: '12', r: '10' }],
				['line', { x1: '12', y1: '8', x2: '12', y2: '12' }],
				['line', { x1: '12', y1: '16', x2: '12.01', y2: '16' }]
			]
		},
		info: {
			viewBox: '0 0 24 24',
			nodes: [
				['circle', { cx: '12', cy: '12', r: '10' }],
				['line', { x1: '12', y1: '16', x2: '12', y2: '12' }],
				['line', { x1: '12', y1: '8', x2: '12.01', y2: '8' }]
			]
		},
		rotateCcw: {
			viewBox: '0 0 24 24',
			nodes: [
				['polyline', { points: '1 4 1 10 7 10' }],
				['path', { d: 'M3.51 15a9 9 0 1 0 2.13-9.36L1 10' }]
			]
		},
		eye: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z' }],
				['circle', { cx: '12', cy: '12', r: '3' }]
			]
		},
		search: {
			viewBox: '0 0 24 24',
			nodes: [
				['circle', { cx: '11', cy: '11', r: '8' }],
				['line', { x1: '21', y1: '21', x2: '16.65', y2: '16.65' }]
			]
		},
		history: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8' }],
				['path', { d: 'M3 3v5h5' }],
				['path', { d: 'M12 7v5l4 2' }]
			]
		},
		arrowUp: [
			{ tag: 'line', attrs: { x1: '12', y1: '19', x2: '12', y2: '5' } },
			{ tag: 'polyline', attrs: { points: '5 12 12 5 19 12' } }
		],
		arrowDown: [
			{ tag: 'line', attrs: { x1: '12', y1: '5', x2: '12', y2: '19' } },
			{ tag: 'polyline', attrs: { points: '19 12 12 19 5 12' } }
		],
		sliders: [
			{ tag: 'line', attrs: { x1: '4', y1: '21', x2: '4', y2: '14' } },
			{ tag: 'line', attrs: { x1: '4', y1: '10', x2: '4', y2: '3' } },
			{ tag: 'line', attrs: { x1: '12', y1: '21', x2: '12', y2: '12' } },
			{ tag: 'line', attrs: { x1: '12', y1: '8', x2: '12', y2: '3' } },
			{ tag: 'line', attrs: { x1: '20', y1: '21', x2: '20', y2: '16' } },
			{ tag: 'line', attrs: { x1: '20', y1: '12', x2: '20', y2: '3' } },
			{ tag: 'line', attrs: { x1: '1', y1: '14', x2: '7', y2: '14' } },
			{ tag: 'line', attrs: { x1: '9', y1: '8', x2: '15', y2: '8' } },
			{ tag: 'line', attrs: { x1: '17', y1: '16', x2: '23', y2: '16' } }
		],
		arrowLeft: {
			viewBox: '0 0 24 24',
			nodes: [
				['line', { x1: '19', y1: '12', x2: '5', y2: '12' }],
				['polyline', { points: '12 19 5 12 12 5' }]
			]
		},
		checkCircle: {
			viewBox: '0 0 24 24',
			nodes: [
				['path', { d: 'M22 11.08V12a10 10 0 1 1-5.93-9.14' }],
				['polyline', { points: '22 4 12 14.01 9 11.01' }]
			]
		},
		refresh: {
			viewBox: '0 0 24 24',
			nodes: [
				['polyline', { points: '23 4 23 10 17 10' }],
				['polyline', { points: '1 20 1 14 7 14' }],
				['path', { d: 'M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15' }]
			]
		},
		image: {
			viewBox: '0 0 24 24',
			nodes: [
				['rect', { x: '3', y: '3', width: '18', height: '18', rx: '2', ry: '2' }],
				['circle', { cx: '8.5', cy: '8.5', r: '1.5' }],
				['polyline', { points: '21 15 16 10 5 21' }]
			]
		}
	};

	/**
	 * Read localized WordPress config with safe fallbacks.
	 */
	function getConfig() {
		const raw = window.tarazGheymatConfig || {};
		return {
			restUrl: typeof raw.restUrl === 'string' ? raw.restUrl : '/wp-json/taraz-gheymat/v1',
			nonce: typeof raw.nonce === 'string' ? raw.nonce : '',
			currencySymbol: typeof raw.currencySymbol === 'string' && raw.currencySymbol ? raw.currencySymbol : 'تومان',
			currencyCode: typeof raw.currencyCode === 'string' ? raw.currencyCode : 'IRT',
			priceDecimals: Number.isFinite(Number(raw.priceDecimals)) ? Math.max(0, parseInt(raw.priceDecimals, 10)) : 0,
			chunkSize: Number.isFinite(Number(raw.chunkSize)) && Number(raw.chunkSize) > 0 ? parseInt(raw.chunkSize, 10) : 20,
			isRtl: typeof raw.isRtl === 'boolean' ? raw.isRtl : true,
			adminUrl: typeof raw.adminUrl === 'string' ? raw.adminUrl : '',
			pluginVersion: typeof raw.pluginVersion === 'string' ? raw.pluginVersion : '1.0.0'
		};
	}

	/**
	 * Remove all children from a DOM node safely.
	 */
	function clearNode(node) {
		if (!node) {
			return;
		}
		while (node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	/**
	 * Safe DOM element builder (createElement + textContent only).
	 */
	function el(tag, attrs, children) {
		const node = document.createElement(tag);
		if (attrs && typeof attrs === 'object') {
			Object.keys(attrs).forEach(function (key) {
				const val = attrs[key];
				if (val === undefined || val === null || val === false) {
					return;
				}
				if (key === 'className') {
					node.className = String(val);
				} else if (key === 'text') {
					node.textContent = String(val);
				} else if (key === 'dataset' && typeof val === 'object') {
					Object.keys(val).forEach(function (dataKey) {
						if (val[dataKey] !== undefined && val[dataKey] !== null) {
							node.dataset[dataKey] = String(val[dataKey]);
						}
					});
				} else if (key === 'style' && typeof val === 'object') {
					Object.keys(val).forEach(function (styleKey) {
						node.style[styleKey] = val[styleKey];
					});
				} else if (key.indexOf('on') === 0 && typeof val === 'function') {
					node.addEventListener(key.slice(2).toLowerCase(), val);
				} else if (key === 'checked' || key === 'disabled' || key === 'selected' || key === 'hidden' || key === 'readOnly' || key === 'required') {
					node[key] = Boolean(val);
				} else if (key === 'value') {
					node.value = String(val);
				} else {
					node.setAttribute(key, val === true ? '' : String(val));
				}
			});
		}

		appendChildren(node, children);
		return node;
	}

	function appendChildren(parent, children) {
		if (children === undefined || children === null || children === false) {
			return;
		}
		if (Array.isArray(children)) {
			children.forEach(function (child) {
				appendChildren(parent, child);
			});
			return;
		}
		if (children instanceof window.Node) {
			parent.appendChild(children);
		} else {
			parent.appendChild(document.createTextNode(String(children)));
		}
	}

	/**
	 * Create a clean inline SVG icon element via createElementNS.
	 */
	function icon(name, opts) {
		const spec = ICONS[name] || ICONS.info;
		const options = opts || {};
		const size = options.size || 16;
		const svg = document.createElementNS(SVG_NS, 'svg');
		svg.setAttribute('class', options.className ? 'tz-icon ' + options.className : 'tz-icon');
		svg.setAttribute('width', String(size));
		svg.setAttribute('height', String(size));
		svg.setAttribute('viewBox', spec.viewBox);
		svg.setAttribute('fill', 'none');
		svg.setAttribute('stroke', 'currentColor');
		svg.setAttribute('stroke-width', String(options.strokeWidth || 1.9));
		svg.setAttribute('stroke-linecap', 'round');
		svg.setAttribute('stroke-linejoin', 'round');
		svg.setAttribute('aria-hidden', 'true');

		spec.nodes.forEach(function (entry) {
			const shape = document.createElementNS(SVG_NS, entry[0]);
			const attrs = entry[1];
			Object.keys(attrs).forEach(function (k) {
				shape.setAttribute(k, attrs[k]);
			});
			svg.appendChild(shape);
		});

		return svg;
	}

	/**
	 * Convert Persian (۰-۹) and Arabic-Indic (٠-٩) digits to ASCII (0-9).
	 */
	function toEnglishDigits(input) {
		if (input === null || input === undefined) {
			return '';
		}
		const str = String(input);
		return str
			.replace(/[\u06F0-\u06F9]/g, function (ch) {
				return String(ch.charCodeAt(0) - 0x06F0);
			})
			.replace(/[\u0660-\u0669]/g, function (ch) {
				return String(ch.charCodeAt(0) - 0x0660);
			});
	}

	/**
	 * Normalize user-typed numeric input into a finite Number or null.
	 */
	function normalizeNumber(raw) {
		if (raw === null || raw === undefined) {
			return null;
		}
		let str = toEnglishDigits(String(raw)).trim();
		if (str === '') {
			return null;
		}
		// Normalize Arabic/Persian minus variants and decimal separator (٫).
		str = str.replace(/[\u2212\u2013\u2014]/g, '-');
		str = str.replace(/\u066B/g, '.');
		// Strip thousand separators (ASCII comma, Arabic thousands ٬, Arabic/Persian comma ،), spaces, ZWNJ, and currency tokens.
		str = str.replace(/[,٬،\s_\u200C\u200E\u200F\u00A0]/g, '');
		str = str.replace(/تومان|تومن|ریال|IRR|IRT|irr|irt|%|٪/g, '');
		// Support single Persian decimal slash (e.g., 12/5) when no dot is present.
		if (str.indexOf('.') === -1 && str.split('/').length === 2) {
			str = str.replace('/', '.');
		}
		if (str === '' || str === '-' || str === '+' || str === '.') {
			return null;
		}
		if (!/^[+-]?(?:\d+\.?\d*|\.\d+)$/.test(str)) {
			return null;
		}
		const num = Number(str);
		return Number.isFinite(num) ? num : null;
	}

	/**
	 * Format an integer/number with thousand separators for LTR tabular display.
	 */
	function formatNumber(val, decimals) {
		const num = typeof val === 'number' ? val : normalizeNumber(val);
		if (num === null) {
			return '';
		}
		const dec = typeof decimals === 'number' ? decimals : 0;
		const fixed = dec > 0 ? num.toFixed(dec) : String(Math.round(num));
		const parts = fixed.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		return parts.length > 1 ? parts[0] + '.' + parts[1] : parts[0];
	}

	/**
	 * Format a price value cleanly using configured currency decimals.
	 */
	function formatPriceValue(val) {
		if (val === '' || val === null || val === undefined) {
			return '';
		}
		const num = normalizeNumber(val);
		if (num === null) {
			return '';
		}
		const cfg = getConfig();
		return formatNumber(num, cfg.priceDecimals);
	}

	/**
	 * Compute rounded discount percentage if sale < regular.
	 */
	function calcDiscountPercent(regular, sale) {
		const regNum = normalizeNumber(regular);
		const saleNum = normalizeNumber(sale);
		if (regNum === null || saleNum === null || regNum <= 0 || saleNum <= 0 || saleNum >= regNum) {
			return null;
		}
		return Math.round(((regNum - saleNum) / regNum) * 100);
	}

	/**
	 * Format MySQL / ISO datetime string cleanly in Persian calendar when supported.
	 */
	function formatDate(rawDate) {
		if (!rawDate) {
			return '—';
		}
		const normalized = String(rawDate).indexOf('T') === -1
			? String(rawDate).replace(' ', 'T')
			: String(rawDate);
		const date = new Date(normalized);
		if (Number.isNaN(date.getTime())) {
			return String(rawDate);
		}
		try {
			return new Intl.DateTimeFormat('fa-IR', {
				year: 'numeric',
				month: '2-digit',
				day: '2-digit',
				hour: '2-digit',
				minute: '2-digit'
			}).format(date);
		} catch (err) {
			return String(rawDate);
		}
	}

	/**
	 * Debounce helper.
	 */
	function debounce(fn, delay) {
		let timer = null;
		return function () {
			const ctx = this;
			const args = arguments;
			if (timer) {
				window.clearTimeout(timer);
			}
			timer = window.setTimeout(function () {
				timer = null;
				fn.apply(ctx, args);
			}, delay);
		};
	}

	/**
	 * Consistent Persian labels for domain enums.
	 */
	function stockLabel(status) {
		switch (status) {
			case 'instock':
				return { text: 'موجود', tone: 'success' };
			case 'outofstock':
				return { text: 'ناموجود', tone: 'danger' };
			case 'onbackorder':
				return { text: 'پیش‌خرید', tone: 'warning' };
			default:
				return { text: 'نامشخص', tone: 'neutral' };
		}
	}

	function batchStatusLabel(status) {
		switch (status) {
			case 'applied':
				return { text: 'اعمال‌شده', tone: 'success' };
			case 'in_progress':
				return { text: 'ناتمام', tone: 'warning' };
			case 'reverted':
				return { text: 'بازگردانی‌شده', tone: 'info' };
			default:
				return { text: String(status || 'نامشخص'), tone: 'neutral' };
		}
	}

	function operationTypeLabel(opType) {
		if (opType === 'inline') {
			return { text: 'ویرایش سریع', tone: 'neutral' };
		}
		return { text: 'گروهی', tone: 'primary' };
	}

	function skipReasonLabel(code, fallbackLabel) {
		if (fallbackLabel) {
			return String(fallbackLabel);
		}
		switch (code) {
			case 'empty_price':
				return 'بدون قیمت پایه (تماس بگیرید)';
			case 'no_sale_to_clear':
				return 'فاقد قیمت فروش ویژه';
			case 'negative_or_zero_prevented':
				return 'جلوگیری از قیمت صفر یا منفی';
			case 'sale_exceeds_regular':
				return 'قیمت فروش ویژه بیشتر یا مساوی قیمت عادی';
			default:
				return 'رد شده';
		}
	}

	/**
	 * Accessible Toast notification manager with optional one-click action (e.g. Undo).
	 */
	function toast(options) {
		const container = document.getElementById('tz-toast-container');
		if (!container) {
			return;
		}
		const opts = typeof options === 'string' ? { message: options } : (options || {});
		const tone = opts.tone || 'success';
		const duration = typeof opts.duration === 'number' ? opts.duration : (opts.action ? 8000 : 4500);

		const iconName = tone === 'error' ? 'alertCircle' : (tone === 'warning' ? 'alertTriangle' : 'checkCircle');
		const actions = [];

		let dismissTimer = null;
		let dismissed = false;

		function dismiss() {
			if (dismissed) {
				return;
			}
			dismissed = true;
			if (dismissTimer) {
				window.clearTimeout(dismissTimer);
			}
			if (toastNode.parentNode) {
				toastNode.parentNode.removeChild(toastNode);
			}
		}

		if (opts.action && opts.action.label && typeof opts.action.onClick === 'function') {
			actions.push(
				el('button', {
					type: 'button',
					className: 'tz-toast-action-btn',
					text: opts.action.label,
					onClick: function () {
						dismiss();
						opts.action.onClick();
					}
				})
			);
		}

		actions.push(
			el('button', {
				type: 'button',
				className: 'tz-btn-icon-dark',
				'aria-label': 'بستن اعلان',
				onClick: dismiss
			}, icon('x', { size: 14 }))
		);

		const toastNode = el('div', {
			className: 'tz-toast' + (tone === 'error' ? ' tz-toast-error' : ''),
			role: tone === 'error' ? 'alert' : 'status'
		}, [
			el('div', { className: 'tz-toast-body' }, [
				icon(iconName, { size: 18 }),
				el('span', { text: opts.message || '' })
			]),
			el('div', { className: 'tz-toast-actions' }, actions)
		]);

		function startTimer() {
			if (duration > 0) {
				dismissTimer = window.setTimeout(dismiss, duration);
			}
		}

		toastNode.addEventListener('mouseenter', function () {
			if (dismissTimer) {
				window.clearTimeout(dismissTimer);
				dismissTimer = null;
			}
		});
		toastNode.addEventListener('mouseleave', startTimer);

		container.appendChild(toastNode);
		startTimer();
		return dismiss;
	}

	/**
	 * Shared Accessible Modal Controller.
	 */
	const Modal = (function () {
		let isLocked = false;
		let previousFocus = null;
		let onCloseCb = null;

		function getEls() {
			return {
				backdrop: document.getElementById('tz-modal'),
				dialog: document.querySelector('#tz-modal .tz-modal-dialog'),
				title: document.getElementById('tz-modal-title'),
				subtitle: document.getElementById('tz-modal-subtitle'),
				closeBtn: document.getElementById('tz-modal-close'),
				body: document.getElementById('tz-modal-body'),
				footer: document.getElementById('tz-modal-footer')
			};
		}

		function open(opts) {
			const nodes = getEls();
			if (!nodes.backdrop) {
				return;
			}
			const options = opts || {};
			previousFocus = document.activeElement;
			onCloseCb = typeof options.onClose === 'function' ? options.onClose : null;
			isLocked = Boolean(options.locked);

			nodes.title.textContent = options.title || '';
			if (options.subtitle) {
				nodes.subtitle.textContent = options.subtitle;
				nodes.subtitle.hidden = false;
			} else {
				nodes.subtitle.textContent = '';
				nodes.subtitle.hidden = true;
			}

			if (nodes.dialog) {
				nodes.dialog.classList.toggle('tz-modal-sm', options.size === 'sm');
			}

			clearNode(nodes.body);
			if (options.body) {
				appendChildren(nodes.body, options.body);
			}

			clearNode(nodes.footer);
			if (options.footer) {
				appendChildren(nodes.footer, options.footer);
			}

			if (nodes.closeBtn) {
				nodes.closeBtn.disabled = isLocked;
			}

			nodes.backdrop.hidden = false;
			if (nodes.closeBtn && !isLocked) {
				nodes.closeBtn.focus();
			}
		}

		function setContent(opts) {
			const nodes = getEls();
			if (!nodes.backdrop) {
				return;
			}
			const options = opts || {};
			if (typeof options.title === 'string') {
				nodes.title.textContent = options.title;
			}
			if (options.subtitle !== undefined) {
				nodes.subtitle.textContent = options.subtitle || '';
				nodes.subtitle.hidden = !options.subtitle;
			}
			if (options.body !== undefined) {
				clearNode(nodes.body);
				appendChildren(nodes.body, options.body);
			}
			if (options.footer !== undefined) {
				clearNode(nodes.footer);
				appendChildren(nodes.footer, options.footer);
			}
			if (typeof options.locked === 'boolean') {
				setLocked(options.locked);
			}
		}

		function setLocked(locked) {
			isLocked = Boolean(locked);
			const nodes = getEls();
			if (nodes.closeBtn) {
				nodes.closeBtn.disabled = isLocked;
			}
		}

		function close(force) {
			if (isLocked && !force) {
				return false;
			}
			const nodes = getEls();
			if (!nodes.backdrop || nodes.backdrop.hidden) {
				return false;
			}
			nodes.backdrop.hidden = true;
			isLocked = false;
			clearNode(nodes.body);
			clearNode(nodes.footer);
			if (onCloseCb) {
				const cb = onCloseCb;
				onCloseCb = null;
				cb();
			}
			if (previousFocus && typeof previousFocus.focus === 'function') {
				previousFocus.focus();
			}
			previousFocus = null;
			return true;
		}

		function isOpen() {
			const nodes = getEls();
			return Boolean(nodes.backdrop && !nodes.backdrop.hidden);
		}

		function bindEvents() {
			const nodes = getEls();
			if (!nodes.backdrop) {
				return;
			}
			if (nodes.closeBtn) {
				nodes.closeBtn.addEventListener('click', function () {
					close(false);
				});
			}
			nodes.backdrop.addEventListener('click', function (ev) {
				if (ev.target === nodes.backdrop) {
					close(false);
				}
			});
		}

		return {
			open: open,
			setContent: setContent,
			setLocked: setLocked,
			close: close,
			isOpen: isOpen,
			bindEvents: bindEvents
		};
	})();

	window.TarazGheymat.Utils = {
		getConfig: getConfig,
		el: el,
		clearNode: clearNode,
		icon: icon,
		toEnglishDigits: toEnglishDigits,
		normalizeNumber: normalizeNumber,
		formatNumber: formatNumber,
		formatPriceValue: formatPriceValue,
		calcDiscountPercent: calcDiscountPercent,
		formatDate: formatDate,
		debounce: debounce,
		stockLabel: stockLabel,
		batchStatusLabel: batchStatusLabel,
		operationTypeLabel: operationTypeLabel,
		skipReasonLabel: skipReasonLabel,
		toast: toast,
		Modal: Modal
	};
})(window, document);
