/**
 * TarazGheymat — REST API Client (taraz-gheymat/v1).
 * Sends same-origin credentials and X-WP-Nonce on every request.
 */
(function (window) {
	'use strict';

	window.TarazGheymat = window.TarazGheymat || {};

	function buildUrl(path, queryParams) {
		const cfg = window.TarazGheymat.Utils.getConfig();
		const base = cfg.restUrl.replace(/\/+$/, '');
		const cleanPath = path.charAt(0) === '/' ? path : '/' + path;
		let url = base + cleanPath;

		if (queryParams && typeof queryParams === 'object') {
			const pairs = [];
			Object.keys(queryParams).forEach(function (key) {
				const val = queryParams[key];
				if (val === undefined || val === null || val === '') {
					return;
				}
				pairs.push(encodeURIComponent(key) + '=' + encodeURIComponent(String(val)));
			});
			if (pairs.length > 0) {
				url += (url.indexOf('?') === -1 ? '?' : '&') + pairs.join('&');
			}
		}

		return url;
	}

	/**
	 * Map WP REST API error responses into clear Persian user messages.
	 */
	function parseRestError(status, payload) {
		const code = payload && typeof payload.code === 'string' ? payload.code : '';
		const serverMessage = payload && typeof payload.message === 'string' ? payload.message.trim() : '';

		if (code === 'rest_cookie_invalid_nonce' || code === 'tz_gheymat_invalid_nonce' || status === 401) {
			return serverMessage || 'نشست کاربری یا کلید امنیتی (Nonce) منقضی شده است. لطفاً صفحه را یک‌بار بازخوانی (Refresh) کنید.';
		}
		if (code === 'rest_forbidden' || code === 'tz_gheymat_forbidden' || status === 403) {
			return serverMessage || 'شما مجوز لازم (manage_woocommerce) برای انجام این عملیات را ندارید.';
		}
		if (status === 404) {
			return serverMessage || 'منبع درخواستی یا محصول مورد نظر در سرور یافت نشد.';
		}
		if (serverMessage) {
			return serverMessage;
		}
		if (status >= 500) {
			return 'خطای داخلی سرور رخ داد (کد ' + status + '). لطفاً چند لحظه بعد دوباره تلاش کنید.';
		}
		if (status === 400 || status === 422) {
			return 'مقادیر واردشده معتبر نیستند. لطفاً ورودی‌ها را بررسی کنید.';
		}
		return 'خطا در برقراری ارتباط با سرور (کد ' + status + ').';
	}

	/**
	 * Core safe fetch wrapper attaching same-origin cookies and WP REST nonce.
	 */
	async function request(method, path, options) {
		const opts = options || {};
		const cfg = window.TarazGheymat.Utils.getConfig();
		const url = buildUrl(path, opts.query);

		const headers = {
			'Accept': 'application/json',
			'X-WP-Nonce': cfg.nonce
		};

		const fetchOptions = {
			method: method,
			credentials: 'same-origin',
			headers: headers
		};

		if (opts.signal) {
			fetchOptions.signal = opts.signal;
		}

		if (method !== 'GET' && method !== 'HEAD') {
			headers['Content-Type'] = 'application/json';
			fetchOptions.body = JSON.stringify(opts.body !== undefined ? opts.body : {});
		}

		let response;
		try {
			response = await window.fetch(url, fetchOptions);
		} catch (networkErr) {
			if (networkErr && networkErr.name === 'AbortError') {
				throw networkErr;
			}
			const err = new Error('ارتباط با سرور برقرار نشد. اتصال اینترنت یا وضعیت سرور را بررسی کنید.');
			err.code = 'network_error';
			err.isRetryable = true;
			throw err;
		}

		let payload = null;
		const contentType = response.headers ? (response.headers.get('content-type') || '') : '';
		if (contentType.indexOf('application/json') !== -1) {
			try {
				payload = await response.json();
			} catch (jsonErr) {
				payload = null;
			}
		} else {
			try {
				const rawText = await response.text();
				if (rawText) {
					payload = JSON.parse(rawText);
				}
			} catch (parseErr) {
				payload = null;
			}
		}

		if (!response.ok) {
			const error = new Error(parseRestError(response.status, payload));
			error.status = response.status;
			error.code = payload && payload.code ? payload.code : 'http_' + response.status;
			error.data = payload && payload.data ? payload.data : null;
			error.isRetryable = response.status >= 500 || response.status === 429 || response.status === 408;
			throw error;
		}

		return payload;
	}

	/**
	 * Retry wrapper for transient failures during idempotent chunk execution.
	 */
	async function withRetry(fn, opts) {
		const options = opts || {};
		const maxRetries = typeof options.retries === 'number' ? options.retries : 2;
		const delayMs = typeof options.delayMs === 'number' ? options.delayMs : 900;
		let attempt = 0;

		while (true) {
			try {
				return await fn(attempt);
			} catch (err) {
				if (err && err.name === 'AbortError') {
					throw err;
				}
				const retryable = Boolean(err && err.isRetryable);
				if (!retryable || attempt >= maxRetries) {
					throw err;
				}
				attempt += 1;
				await new Promise(function (resolve) {
					window.setTimeout(resolve, delayMs * attempt);
				});
			}
		}
	}

	function getProducts(params, signal) {
		return request('GET', '/products', { query: params, signal: signal });
	}

	function getVariations(productId) {
		return request('GET', '/products/' + encodeURIComponent(String(productId)) + '/variations');
	}

	function quickPrice(productId, body) {
		return request('POST', '/products/' + encodeURIComponent(String(productId)) + '/quick-price', { body: body });
	}

	function bulkPreview(body) {
		return request('POST', '/bulk/preview', { body: body });
	}

	function bulkStart(body) {
		return request('POST', '/bulk/start', { body: body });
	}

	function bulkChunk(body) {
		return request('POST', '/bulk/chunk', { body: body });
	}

	function getHistory(params, signal) {
		return request('GET', '/history', { query: params, signal: signal });
	}

	function getHistoryDetail(historyId) {
		return request('GET', '/history/' + encodeURIComponent(String(historyId)));
	}

	function rollbackHistory(historyId, body) {
		return request('POST', '/history/' + encodeURIComponent(String(historyId)) + '/rollback', { body: body });
	}

	window.TarazGheymat.Api = {
		request: request,
		withRetry: withRetry,
		getProducts: getProducts,
		getVariations: getVariations,
		quickPrice: quickPrice,
		bulkPreview: bulkPreview,
		bulkStart: bulkStart,
		bulkChunk: bulkChunk,
		getHistory: getHistory,
		getHistoryDetail: getHistoryDetail,
		rollbackHistory: rollbackHistory
	};
})(window);
