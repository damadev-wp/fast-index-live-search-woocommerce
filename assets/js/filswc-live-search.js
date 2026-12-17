/**
 * Fast Index Live Search for WooCommerce — Frontend Vanilla JS
 * - Configurable debounce + AbortController
 * - Highlighting of matched query tokens (XSS-safe DOM nodes)
 * - Configurable visible fields + Hover Details Panel
 * - Customizable action button (AJAX add-to-cart or product link)
 * - Quick keyword redirects
 */
(function () {
	'use strict';

	if (typeof window.filswcConfig === 'undefined') {
		return;
	}

	var cfg = window.filswcConfig;
	var parsedDebounce = Number(cfg.debounceMs);
	var debounceMs = isFinite(parsedDebounce) ? Math.max(0, Math.min(1500, parsedDebounce)) : 150;
	var minChars = Math.max(1, Math.min(5, Number(cfg.minChars) || 2));
	var maxResults = Math.max(1, Math.min(50, Number(cfg.maxResults) || 20));
	var vis = cfg.visibility || {};
	var tpl = cfg.templates || {};
	var i18n = cfg.i18n || {};
	var HISTORY_KEY = 'filswc_recent_searches';

	function sanitizeUrl(url) {
		if (!url || typeof url !== 'string') return '#';
		var trimmed = url.trim();
		if (trimmed.charAt(0) === '/' || trimmed.charAt(0) === '?') return trimmed;
		try {
			var parsed = new URL(trimmed, window.location.origin);
			if (parsed.protocol === 'http:' || parsed.protocol === 'https:') return parsed.href;
		} catch (e) {
			return '#';
		}
		return '#';
	}

	function escapeRegex(str) {
		return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	/**
	 * Central XSS-safe highlighter: escapes HTML (&, <, >, ", ') and wraps
	 * case-insensitive query occurrences with <mark class="filswc-hl filswc-highlight">.
	 */
	function highlightText(text, query) {
		var source = String(text || '');
		if (!source) return '';

		var trimmedQuery = String(query || '').trim();
		var tokens = trimmedQuery
			.split(/\s+/)
			.filter(function (t) { return t.length >= 2; });

		if (!tokens.length && trimmedQuery.length >= 1) {
			tokens = [trimmedQuery];
		}

		tokens = tokens
			.sort(function (a, b) { return b.length - a.length; })
			.map(escapeRegex);

		if (!tokens.length) {
			return escapeHtml(source);
		}

		var regex = new RegExp('(' + tokens.join('|') + ')', 'gi');
		var html = '';
		var lastIndex = 0;
		var match;

		while ((match = regex.exec(source)) !== null) {
			if (match[0].length === 0) {
				regex.lastIndex++;
				continue;
			}
			if (match.index > lastIndex) {
				html += escapeHtml(source.slice(lastIndex, match.index));
			}
			html += '<mark class="filswc-hl filswc-highlight">' + escapeHtml(match[0]) + '</mark>';
			lastIndex = regex.lastIndex;
		}

		if (lastIndex < source.length) {
			html += escapeHtml(source.slice(lastIndex));
		}

		return html;
	}

	function getHistory() {
		try {
			var raw = window.localStorage.getItem(HISTORY_KEY);
			var arr = raw ? JSON.parse(raw) : [];
			return Array.isArray(arr) ? arr.slice(0, 5) : [];
		} catch (e) {
			return [];
		}
	}

	function pushHistory(q) {
		if (!cfg.enableHistory || !q || q.length < minChars) return;
		try {
			var list = getHistory().filter(function (item) {
				return String(item).toLowerCase() !== q.toLowerCase();
			});
			list.unshift(q);
			window.localStorage.setItem(HISTORY_KEY, JSON.stringify(list.slice(0, 5)));
		} catch (e) {}
	}

	function clearHistoryStorage() {
		try {
			window.localStorage.removeItem(HISTORY_KEY);
		} catch (e) {}
	}

	function initInstance(wrapper) {
		var input = wrapper.querySelector('[data-filswc-input]');
		var inputGroup = wrapper.querySelector('.filswc-input-group');
		var popover = wrapper.querySelector('[data-filswc-popover]');
		var resultsCol = wrapper.querySelector('[data-filswc-results]');
		var detailsPanel = wrapper.querySelector('[data-filswc-details]');
		var clearBtn = wrapper.querySelector('[data-filswc-clear]');
		var voiceBtn = wrapper.querySelector('[data-filswc-voice]');
		var spinner = wrapper.querySelector('[data-filswc-spinner]');
		var backdrop = wrapper.querySelector('[data-filswc-backdrop]');
		var overlayClose = wrapper.querySelector('[data-filswc-overlay-close]');

		if (!input || !popover || !resultsCol) return;

		var debounceTimer = null;
		var settledTimer = null;
		var activeController = null;
		var activeIndex = -1;
		var currentQuery = '';
		var currentItems = [];
		var lastLoggedKey = '';
		var MAX_CACHE_ENTRIES = 30;
		var queryCache = typeof Map === 'function' ? new Map() : null;
		var form = wrapper.querySelector('form');
		var popoverAnchor = popover.parentNode;
		var popoverNextSibling = popover.nextSibling;
		var portalListenersBound = false;
		var repositionRaf = null;

		function cancelSettledLog() {
			if (settledTimer) {
				clearTimeout(settledTimer);
				settledTimer = null;
			}
		}

		function sendAnalyticsLog(query, count, searchType) {
			if (!cfg.analyticsUrl) return;
			var clean = String(query || '').trim();
			var mode = searchType === 'submit' ? 'submit' : 'autocomplete';
			var minLogLen = mode === 'submit' ? 2 : Math.max(3, minChars);
			if (clean.length < minLogLen) return;

			var dedupKey = mode + ':' + clean.toLowerCase();
			if (dedupKey === lastLoggedKey) return;
			lastLoggedKey = dedupKey;

			fetch(cfg.analyticsUrl, {
				method: 'POST',
				keepalive: true,
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					q: clean,
					count: Math.max(0, Number(count) || 0),
					type: mode
				})
			}).catch(function () {});
		}

		function scheduleSettledLog(query, count) {
			cancelSettledLog();
			var clean = String(query || '').trim();
			if (clean.length < Math.max(3, minChars)) return;
			settledTimer = setTimeout(function () {
				settledTimer = null;
				sendAnalyticsLog(clean, count, 'autocomplete');
			}, 1200);
		}

		function setLoading(loading) {
			if (spinner) {
				spinner.hidden = !(loading && cfg.showPreloader);
			}
		}

		function syncThemeVars() {
			if (!wrapper) return;
			var isRtl = Boolean(cfg.isRtl) || wrapper.classList.contains('filswc-rtl') || wrapper.getAttribute('dir') === 'rtl';
			popover.setAttribute('dir', isRtl ? 'rtl' : 'ltr');
			popover.classList.toggle('filswc-rtl', isRtl);
			var listFit = wrapper.getAttribute('data-list-fit');
			var detailsFit = wrapper.getAttribute('data-details-fit');
			if (listFit) popover.setAttribute('data-list-fit', listFit);
			if (detailsFit) popover.setAttribute('data-details-fit', detailsFit);
			if (!wrapper.style) return;
			for (var i = 0; i < wrapper.style.length; i++) {
				var prop = wrapper.style[i];
				if (prop && prop.indexOf('--filswc-') === 0) {
					popover.style.setProperty(prop, wrapper.style.getPropertyValue(prop));
				}
			}
		}

		function positionPopover() {
			var targetEl = inputGroup || form || wrapper;
			if (!targetEl) return;
			var rect = targetEl.getBoundingClientRect();
			var viewportW = document.documentElement.clientWidth || window.innerWidth;
			var maxAllowedWidth = Math.max(0, viewportW - 20);
			var width = Math.min(rect.width, maxAllowedWidth);
			var left = Math.max(10, Math.min(rect.left, viewportW - width - 10));
			var top = rect.bottom + 6;

			popover.style.position = 'fixed';
			popover.style.top = Math.round(top) + 'px';
			popover.style.left = Math.round(left) + 'px';
			popover.style.width = Math.round(width) + 'px';
			popover.style.zIndex = '999999';
		}

		function scheduleReposition() {
			if (popover.hidden || wrapper.classList.contains('is-mobile-overlay')) return;
			if (repositionRaf) return;
			repositionRaf = window.requestAnimationFrame(function () {
				repositionRaf = null;
				if (!popover.hidden && !wrapper.classList.contains('is-mobile-overlay')) {
					positionPopover();
				}
			});
		}

		function handleResize() {
			if (popover.hidden) return;
			setOpen(true);
		}

		function bindPortalListeners() {
			if (portalListenersBound) return;
			portalListenersBound = true;
			window.addEventListener('scroll', scheduleReposition, true);
			window.addEventListener('resize', handleResize);
		}

		function unbindPortalListeners() {
			if (!portalListenersBound) return;
			portalListenersBound = false;
			window.removeEventListener('scroll', scheduleReposition, true);
			window.removeEventListener('resize', handleResize);
		}

		function restorePopoverHome() {
			if (repositionRaf) {
				window.cancelAnimationFrame(repositionRaf);
				repositionRaf = null;
			}
			unbindPortalListeners();
			popover.style.position = '';
			popover.style.top = '';
			popover.style.left = '';
			popover.style.width = '';
			popover.style.zIndex = '';
			if (popoverAnchor && popover.parentNode !== popoverAnchor) {
				if (popoverNextSibling && popoverNextSibling.parentNode === popoverAnchor) {
					popoverAnchor.insertBefore(popover, popoverNextSibling);
				} else {
					popoverAnchor.appendChild(popover);
				}
			}
		}

		function setOpen(open) {
			input.setAttribute('aria-expanded', open ? 'true' : 'false');
			wrapper.classList.toggle('is-open', open);

			var isMobile = window.innerWidth <= (Number(cfg.mobileBreakpoint) || 768);
			var useOverlay = open && cfg.mobileOverlay && isMobile;
			wrapper.classList.toggle('is-mobile-overlay', useOverlay);
			if (overlayClose) overlayClose.hidden = !useOverlay;
			if (backdrop) backdrop.hidden = !(open && cfg.darkenedBg && !useOverlay);

			if (open) {
				if (useOverlay) {
					restorePopoverHome();
				} else {
					syncThemeVars();
					if (popover.parentNode !== document.body) {
						document.body.appendChild(popover);
					}
					positionPopover();
					bindPortalListeners();
				}
				popover.hidden = false;
			} else {
				popover.hidden = true;
				restorePopoverHome();
				activeIndex = -1;
				if (detailsPanel) detailsPanel.hidden = true;
			}
		}

		function clearNode(node) {
			while (node && node.firstChild) {
				node.removeChild(node.firstChild);
			}
		}

		function renderMessage(msg, isError) {
			clearNode(resultsCol);
			if (detailsPanel) detailsPanel.hidden = true;
			var div = document.createElement('div');
			div.className = 'filswc-state-msg' + (isError ? ' is-error' : '');
			div.textContent = msg;
			resultsCol.appendChild(div);
			setOpen(true);
		}

		function handleActionClick(e, btn, item) {
			var behavior = cfg.actionBtnBehavior || 'ajax_add_to_cart';
			if (behavior === 'product_link') {
				return;
			}

			var targetUrl = sanitizeUrl(item.add_to_cart_url || item.permalink);
			if (targetUrl === '#' || targetUrl.indexOf('add-to-cart=') === -1) {
				return;
			}

			e.preventDefault();
			e.stopPropagation();

			if (btn.getAttribute('data-busy') === '1') return;
			btn.setAttribute('data-busy', '1');
			btn.classList.add('is-loading');
			var originalText = btn.textContent;
			btn.textContent = i18n.requesting || '...';

			fetch(targetUrl, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			})
				.then(function (res) {
					if (!res.ok) throw new Error('HTTP ' + res.status);
					btn.classList.remove('is-loading');
					btn.classList.add('is-done');
					btn.textContent = (cfg.actionBtnText || i18n.actionBtnLabel || 'Add') + ' ' + (i18n.requested || '✓');

					if (window.jQuery && window.jQuery(document.body).trigger) {
						window.jQuery(document.body).trigger('wc_fragment_refresh');
					}
					document.dispatchEvent(
						new CustomEvent('filswc_product_requested', {
							detail: { productId: item.id, title: item.title, addToCartUrl: targetUrl }
						})
					);
				})
				.catch(function () {
					btn.textContent = originalText;
					window.location.assign(targetUrl);
				})
				.finally(function () {
					btn.removeAttribute('data-busy');
				});
		}

		function renderDetailsPanel(item) {
			if (!detailsPanel || !vis.detailsPanel || !item) {
				if (detailsPanel) detailsPanel.hidden = true;
				return;
			}

			clearNode(detailsPanel);

			if (vis.detailsImage !== false) {
				var imgWrap = document.createElement('a');
				imgWrap.className = 'filswc-dp-img-wrap';
				imgWrap.href = sanitizeUrl(item.permalink);

				var img = document.createElement('img');
				img.className = 'filswc-dp-img';
				img.alt = item.title ? String(item.title) : '';
				img.src = sanitizeUrl(item.thumb_url || cfg.placeholderImg);
				img.addEventListener('error', function () {
					if (cfg.placeholderImg && img.src !== cfg.placeholderImg) {
						img.src = cfg.placeholderImg;
					}
				});
				imgWrap.appendChild(img);
				detailsPanel.appendChild(imgWrap);
			}

			var titleLink = document.createElement('a');
			titleLink.className = 'filswc-dp-title';
			titleLink.href = sanitizeUrl(item.permalink);
			titleLink.innerHTML = highlightText(item.title || '', currentQuery);
			detailsPanel.appendChild(titleLink);

			var showDpPrice = vis.detailsPrice !== false && item.price_html && !tpl.detailsHasPrice;
			var showDpSku = vis.detailsSku !== false && item.sku && !tpl.detailsHasSku;
			if (showDpPrice || showDpSku) {
				var metaTop = document.createElement('div');
				metaTop.className = 'filswc-dp-meta-top';
				if (showDpPrice) {
					var pr = document.createElement('span');
					pr.className = 'filswc-dp-price';
					pr.textContent = String(item.price_html);
					metaTop.appendChild(pr);
				}
				if (showDpSku) {
					var sk = document.createElement('span');
					sk.className = 'filswc-dp-sku';
					sk.innerHTML = escapeHtml((i18n.skuLabel || 'SKU:') + ' ') + highlightText(item.sku, currentQuery);
					metaTop.appendChild(sk);
				}
				detailsPanel.appendChild(metaTop);
			}

			if (vis.detailsShortDesc !== false && item.short_desc_full) {
				var desc = document.createElement('p');
				desc.className = 'filswc-dp-desc';
				desc.innerHTML = highlightText(item.short_desc_full, currentQuery);
				detailsPanel.appendChild(desc);
			}

			var showDpCats = vis.detailsCategories !== false && item.categories;
			var showDpTags = vis.detailsTags !== false && item.tags;
			if (typeof item.details_meta === 'string' && item.details_meta !== '') {
				if (vis.detailsCategories !== false || vis.detailsTags !== false) {
					var customTaxBox = document.createElement('div');
					customTaxBox.className = 'filswc-dp-tax';
					var lineDiv = document.createElement('div');
					lineDiv.innerHTML = highlightText(item.details_meta, currentQuery);
					customTaxBox.appendChild(lineDiv);
					detailsPanel.appendChild(customTaxBox);
				}
			} else if (showDpCats || showDpTags) {
				var taxBox = document.createElement('div');
				taxBox.className = 'filswc-dp-tax';
				if (showDpCats) {
					var cDiv = document.createElement('div');
					cDiv.innerHTML = escapeHtml((i18n.catsLabel || 'Categorie:') + ' ') + highlightText(item.categories, currentQuery);
					taxBox.appendChild(cDiv);
				}
				if (showDpTags) {
					var tDiv = document.createElement('div');
					tDiv.innerHTML = escapeHtml((i18n.tagsLabel || 'Tag:') + ' ') + highlightText(item.tags, currentQuery);
					taxBox.appendChild(tDiv);
				}
				detailsPanel.appendChild(taxBox);
			}

			if (vis.detailsActionBtn !== false) {
				var qtyVal = 1;
				var actRow = document.createElement('div');
				actRow.className = 'filswc-dp-action-row';

				var bigBtn = document.createElement('a');
				bigBtn.className = 'filswc-action-btn filswc-dp-btn';
				var baseHref = sanitizeUrl(cfg.actionBtnBehavior === 'product_link' ? item.permalink : (item.add_to_cart_url || item.permalink));
				bigBtn.href = baseHref;
				bigBtn.textContent = cfg.actionBtnText || i18n.actionBtnLabel || 'Add';

				if (vis.detailsQty && cfg.actionBtnBehavior !== 'product_link') {
					var qtyBox = document.createElement('div');
					qtyBox.className = 'filswc-dp-qty';

					var minus = document.createElement('button');
					minus.type = 'button';
					minus.textContent = '-';

					var qtyNum = document.createElement('span');
					qtyNum.textContent = '1';

					var plus = document.createElement('button');
					plus.type = 'button';
					plus.textContent = '+';

					function updateQty(next) {
						qtyVal = Math.max(1, Math.min(99, next));
						qtyNum.textContent = String(qtyVal);
						if (baseHref.indexOf('add-to-cart=') !== -1) {
							bigBtn.href = baseHref + (baseHref.indexOf('?') === -1 ? '?' : '&') + 'quantity=' + qtyVal;
						}
					}

					minus.addEventListener('click', function (e) {
						e.preventDefault();
						updateQty(qtyVal - 1);
					});
					plus.addEventListener('click', function (e) {
						e.preventDefault();
						updateQty(qtyVal + 1);
					});

					qtyBox.appendChild(minus);
					qtyBox.appendChild(qtyNum);
					qtyBox.appendChild(plus);
					actRow.appendChild(qtyBox);
				}

				bigBtn.addEventListener('click', function (e) {
					var itemCopy = Object.assign({}, item, { add_to_cart_url: bigBtn.href });
					handleActionClick(e, bigBtn, itemCopy);
				});

				actRow.appendChild(bigBtn);
				detailsPanel.appendChild(actRow);
			}

			detailsPanel.hidden = false;
		}

		function setActiveRow(idx) {
			activeIndex = idx;
			var rows = resultsCol.querySelectorAll('.filswc-row');
			for (var i = 0; i < rows.length; i++) {
				rows[i].classList.toggle('is-active', i === idx);
			}
			if (idx >= 0 && currentItems[idx]) {
				renderDetailsPanel(currentItems[idx]);
			}
		}

		function renderRedirect(data) {
			clearNode(resultsCol);
			if (detailsPanel) detailsPanel.hidden = true;

			var card = document.createElement('a');
			card.className = 'filswc-redirect-card';
			card.href = sanitizeUrl(data.redirect_url);
			card.setAttribute('role', 'option');

			var textBox = document.createElement('div');
			textBox.className = 'filswc-redirect-text';

			var title = document.createElement('strong');
			title.textContent = (i18n.redirectBanner || 'Vai alla categoria dedicata') + ' (' + String(data.keyword || '').toUpperCase() + ')';

			var sub = document.createElement('span');
			sub.textContent = sanitizeUrl(data.redirect_url);

			textBox.appendChild(title);
			textBox.appendChild(sub);

			var cta = document.createElement('span');
			cta.className = 'filswc-action-btn';
			cta.textContent = i18n.redirectCta || 'Apri link';

			card.appendChild(textBox);
			card.appendChild(cta);
			card.addEventListener('click', function () {
				cancelSettledLog();
				sendAnalyticsLog(currentQuery, 1, 'autocomplete');
			});
			resultsCol.appendChild(card);
			setOpen(true);
		}

		function appendTermGroup(label, terms) {
			if (!Array.isArray(terms) || !terms.length) return;
			var head = document.createElement('div');
			head.className = 'filswc-group-head';
			head.textContent = label;
			resultsCol.appendChild(head);

			var box = document.createElement('div');
			box.className = 'filswc-tax-group';
			terms.forEach(function (term) {
				var link = document.createElement('a');
				link.className = 'filswc-tax-item filswc-chip';
				link.href = sanitizeUrl(term.url);
				var nameSpan = document.createElement('span');
				nameSpan.className = 'filswc-tax-name';
				nameSpan.innerHTML = highlightText(term.name || '', currentQuery);
				link.appendChild(nameSpan);
				if (term.count) {
					link.appendChild(document.createTextNode(' (' + term.count + ')'));
				}
				box.appendChild(link);
			});
			resultsCol.appendChild(box);
		}

		function renderHistoryList() {
			if (!cfg.enableHistory) return false;
			var hist = getHistory();
			if (!hist.length) return false;
			clearNode(resultsCol);
			if (detailsPanel) detailsPanel.hidden = true;

			var head = document.createElement('div');
			head.className = 'filswc-group-head';
			var headTxt = document.createElement('span');
			headTxt.textContent = i18n.recentSearches || 'Ricerche recenti';
			var clr = document.createElement('button');
			clr.type = 'button';
			clr.className = 'filswc-history-clear';
			clr.textContent = i18n.clearHistory || 'Cancella';
			clr.addEventListener('click', function (e) {
				e.preventDefault();
				clearHistoryStorage();
				setOpen(false);
			});
			head.appendChild(headTxt);
			head.appendChild(clr);
			resultsCol.appendChild(head);

			var box = document.createElement('div');
			box.className = 'filswc-tax-group';
			hist.forEach(function (term) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'filswc-tax-item';
				btn.style.background = 'transparent';
				btn.style.cursor = 'pointer';
				btn.textContent = term;
				btn.addEventListener('click', function () {
					input.value = term;
					if (clearBtn) clearBtn.hidden = false;
					performSearch(term);
				});
				box.appendChild(btn);
			});
			resultsCol.appendChild(box);
			setOpen(true);
			return true;
		}

		function appendContentGroup(label, entries, showListThumb) {
			if (!Array.isArray(entries) || !entries.length) return;
			var head = document.createElement('div');
			head.className = 'filswc-group-head';
			head.textContent = label;
			resultsCol.appendChild(head);

			var list = document.createElement('div');
			list.className = 'filswc-content-list';
			entries.forEach(function (entry) {
				var a = document.createElement('a');
				a.className = 'filswc-content-row';
				a.href = sanitizeUrl(entry.permalink);

				if (showListThumb && entry.thumb_url) {
					var cImg = document.createElement('img');
					cImg.className = 'filswc-content-thumb';
					cImg.alt = String(entry.title || '');
					cImg.loading = 'lazy';
					cImg.src = sanitizeUrl(entry.thumb_url);
					a.appendChild(cImg);
				}

				var cTitle = document.createElement('span');
				cTitle.className = 'filswc-content-title';
				cTitle.innerHTML = highlightText(entry.title, currentQuery);
				a.appendChild(cTitle);

				list.appendChild(a);
			});
			resultsCol.appendChild(list);
		}

		function renderResults(data) {
			clearNode(resultsCol);
			var items = Array.isArray(data.results) ? data.results.slice(0, maxResults) : [];
			var catGroup = vis.groupCategories ? (data.categories_group || []) : [];
			var tagGroup = vis.groupTags ? (data.tags_group || []) : [];
			var extraGroups = Array.isArray(data.extra_groups)
				? data.extra_groups.filter(function (eg) {
						return eg && eg.label && Array.isArray(eg.items) && eg.items.length > 0;
				  })
				: [];
			var postEntries = Array.isArray(data.posts_results) ? data.posts_results : [];
			var pageEntries = Array.isArray(data.pages_results) ? data.pages_results : [];
			var showListThumb = typeof vis.listThumb !== 'undefined' ? Boolean(vis.listThumb) : Boolean(vis.thumb);
			var showListPrice = typeof vis.listPrice !== 'undefined' ? Boolean(vis.listPrice) : Boolean(vis.price);
			var showListSku = typeof vis.listSku !== 'undefined' ? Boolean(vis.listSku) : Boolean(vis.sku);
			var showListDesc = typeof vis.listShortDesc !== 'undefined' ? Boolean(vis.listShortDesc) : Boolean(vis.shortDesc);
			var showListCats = typeof vis.listCategories !== 'undefined' ? Boolean(vis.listCategories) : Boolean(vis.categories);
			var showListTags = typeof vis.listTags !== 'undefined' ? Boolean(vis.listTags) : Boolean(vis.tags);
			var showListBtn = typeof vis.listActionBtn !== 'undefined' ? Boolean(vis.listActionBtn) : Boolean(vis.actionBtn);

			currentItems = items;

			if (!items.length && !catGroup.length && !tagGroup.length && !extraGroups.length && !postEntries.length && !pageEntries.length) {
				renderMessage(i18n.noResults || 'Nessun prodotto trovato.', false);
				return;
			}

			appendTermGroup(i18n.groupCats || 'CATEGORIE', catGroup);
			appendTermGroup(i18n.groupTags || 'TAG', tagGroup);
			extraGroups.forEach(function (eg) {
				appendTermGroup(String(eg.label).toUpperCase(), eg.items);
			});

			if (items.length && (catGroup.length || tagGroup.length || extraGroups.length || postEntries.length || pageEntries.length)) {
				var prodHead = document.createElement('div');
				prodHead.className = 'filswc-group-head';
				prodHead.textContent = i18n.groupProducts || 'PRODOTTI';
				resultsCol.appendChild(prodHead);
			}

			if (items.length) {
				var ul = document.createElement('ul');
				ul.className = 'filswc-list';

				items.forEach(function (item, idx) {
					var li = document.createElement('li');
					li.className = 'filswc-row';
					li.setAttribute('role', 'option');

					li.addEventListener('mouseenter', function () {
						setActiveRow(idx);
					});

					if (showListThumb) {
						var thumbLink = document.createElement('a');
						thumbLink.className = 'filswc-thumb-link';
						thumbLink.href = sanitizeUrl(item.permalink);
						thumbLink.tabIndex = -1;

						var img = document.createElement('img');
						img.className = 'filswc-thumb';
						img.alt = item.title ? String(item.title) : '';
						img.loading = 'lazy';
						img.width = 48;
						img.height = 48;
						img.src = sanitizeUrl(item.thumb_url || cfg.placeholderImg);
						img.addEventListener('error', function () {
							if (cfg.placeholderImg && img.src !== cfg.placeholderImg) {
								img.src = cfg.placeholderImg;
							}
						});

						thumbLink.appendChild(img);
						li.appendChild(thumbLink);
					}

					var info = document.createElement('div');
					info.className = 'filswc-info';

					var titleLine = document.createElement('div');
					titleLine.className = 'filswc-title-line';

					var titleLink = document.createElement('a');
					titleLink.className = 'filswc-title';
					titleLink.href = sanitizeUrl(item.permalink);
					titleLink.innerHTML = highlightText(item.row_title || item.title, currentQuery);
					titleLine.appendChild(titleLink);

					if (showListPrice && item.price_html && !tpl.titleHasPrice && !tpl.metaHasPrice) {
						var priceSpan = document.createElement('span');
						priceSpan.className = 'filswc-price';
						priceSpan.textContent = String(item.price_html);
						titleLine.appendChild(priceSpan);
					}

					info.appendChild(titleLine);

					var metaParts = [];
					if (typeof item.row_meta === 'string') {
						if (item.row_meta) metaParts.push(String(item.row_meta));
					} else {
						if (showListCats && item.categories) metaParts.push(String(item.categories));
						if (showListTags && item.tags) metaParts.push(String(item.tags));
					}
					if (showListSku && item.sku && !tpl.metaHasSku && !tpl.titleHasSku) {
						metaParts.push((i18n.skuLabel || 'SKU:') + ' ' + String(item.sku));
					}

					if (metaParts.length > 0) {
						var metaDiv = document.createElement('div');
						metaDiv.className = 'filswc-meta';
						metaDiv.innerHTML = highlightText(metaParts.join(' · '), currentQuery);
						info.appendChild(metaDiv);
					}

					var rowDescText = (typeof item.row_desc === 'string') ? item.row_desc : (showListDesc ? item.short_desc : '');
					if (rowDescText && (showListDesc || tpl.hasCustomRowDesc)) {
						var descDiv = document.createElement('div');
						descDiv.className = 'filswc-short-desc';
						descDiv.innerHTML = highlightText(rowDescText, currentQuery);
						info.appendChild(descDiv);
					}

					li.appendChild(info);

					if (showListBtn) {
						var actBtn = document.createElement('a');
						actBtn.className = 'filswc-action-btn';
						actBtn.href = sanitizeUrl(cfg.actionBtnBehavior === 'product_link' ? item.permalink : (item.add_to_cart_url || item.permalink));
						actBtn.textContent = cfg.actionBtnText || i18n.actionBtnLabel || 'Add';
						actBtn.addEventListener('click', function (e) {
							handleActionClick(e, actBtn, item);
						});
						li.appendChild(actBtn);
					}

					li.addEventListener('click', function () {
						cancelSettledLog();
						sendAnalyticsLog(currentQuery, currentItems.length + postEntries.length + pageEntries.length, 'autocomplete');
					});

					ul.appendChild(li);
				});

				resultsCol.appendChild(ul);
			}

			appendContentGroup(i18n.groupPosts || 'ARTICOLI', postEntries, showListThumb);
			appendContentGroup(i18n.groupPages || 'PAGINE', pageEntries, showListThumb);

			if (items.length && data.view_all_url && i18n.viewAll) {
				var footer = document.createElement('a');
				footer.className = 'filswc-view-all';
				footer.href = sanitizeUrl(data.view_all_url);
				footer.textContent = String(i18n.viewAll);
				footer.addEventListener('click', function () {
					cancelSettledLog();
					sendAnalyticsLog(currentQuery, currentItems.length + postEntries.length + pageEntries.length, 'autocomplete');
				});
				resultsCol.appendChild(footer);
			}

			setOpen(true);
			if (vis.detailsPanel && items[0]) {
				setActiveRow(0);
			} else if (detailsPanel) {
				detailsPanel.hidden = true;
			}
		}

		function setCachedPayload(key, data) {
			if (!queryCache || !key || !data) return;
			if (queryCache.has(key)) {
				queryCache.delete(key);
			} else if (queryCache.size >= MAX_CACHE_ENTRIES) {
				var oldestKey = queryCache.keys().next().value;
				if (typeof oldestKey !== 'undefined') {
					queryCache.delete(oldestKey);
				}
			}
			queryCache.set(key, data);
		}

		function applySearchPayload(query, data) {
			setLoading(false);
			if (!data || typeof data !== 'object') {
				renderMessage(i18n.noResults || 'Nessun prodotto trovato.', false);
				return;
			}
			pushHistory(query);
			if (data.mode === 'redirect' && data.redirect_url) {
				renderRedirect(data);
				scheduleSettledLog(query, 1);
				return;
			}
			if (data.max_results) {
				maxResults = Math.max(1, Math.min(50, Number(data.max_results) || maxResults));
			}
			renderResults(data);
			var totalHits = currentItems.length + (Array.isArray(data.posts_results) ? data.posts_results.length : 0) + (Array.isArray(data.pages_results) ? data.pages_results.length : 0);
			scheduleSettledLog(query, totalHits);
		}

		function performSearch(query) {
			if (activeController) {
				activeController.abort();
				activeController = null;
			}

			if (!query || query.length < minChars) {
				setLoading(false);
				clearNode(resultsCol);
				setOpen(false);
				return;
			}

			var cacheKey = query.toLowerCase();
			if (queryCache && queryCache.has(cacheKey)) {
				var cachedData = queryCache.get(cacheKey);
				queryCache.delete(cacheKey);
				queryCache.set(cacheKey, cachedData);
				currentQuery = query;
				applySearchPayload(query, cachedData);
				return;
			}

			currentQuery = query;
			var reqController = new AbortController();
			activeController = reqController;
			setLoading(true);
			if (popover.hidden || !resultsCol.querySelector('.filswc-list, .filswc-content-list, .filswc-redirect-card')) {
				renderMessage(i18n.searching || 'Ricerca in corso...', false);
			}

			var url = cfg.restUrl + (cfg.restUrl.indexOf('?') === -1 ? '?' : '&') + 'q=' + encodeURIComponent(query);

			fetch(url, {
				method: 'GET',
				cache: 'no-store',
				signal: reqController.signal,
				headers: { Accept: 'application/json' }
			})
				.then(function (res) {
					if (!res.ok) throw new Error('HTTP ' + res.status);
					return res.json();
				})
				.then(function (data) {
					if (reqController !== activeController) return;
					activeController = null;
					if (data && typeof data === 'object') {
						setCachedPayload(cacheKey, data);
					}
					applySearchPayload(query, data);
				})
				.catch(function (err) {
					if ((err && err.name === 'AbortError') || reqController !== activeController) return;
					activeController = null;
					setLoading(false);
					renderMessage(i18n.error || 'Errore temporaneo.', true);
				});
		}

		input.addEventListener('input', function () {
			var val = input.value.trim();
			if (clearBtn) clearBtn.hidden = val.length === 0;
			if (debounceTimer) {
				clearTimeout(debounceTimer);
				debounceTimer = null;
			}
			cancelSettledLog();
			if (activeController) {
				activeController.abort();
				activeController = null;
			}

			if (val.length < minChars) {
				setLoading(false);
				if (val.length === 0 && renderHistoryList()) {
					return;
				}
				clearNode(resultsCol);
				setOpen(false);
				return;
			}

			var cacheHit = Boolean(queryCache && queryCache.has(val.toLowerCase()));
			if (debounceMs === 0 || cacheHit) {
				performSearch(val);
				return;
			}

			debounceTimer = setTimeout(function () {
				debounceTimer = null;
				performSearch(val);
			}, debounceMs);
		});

		function handleFocusOrClickOpen() {
			var val = input.value.trim();
			if (val.length >= minChars) {
				if (resultsCol.children.length > 0) {
					setOpen(true);
				} else {
					performSearch(val);
				}
			} else if (val.length === 0) {
				renderHistoryList();
			}
		}

		input.addEventListener('focus', handleFocusOrClickOpen);
		input.addEventListener('click', handleFocusOrClickOpen);

		// Voice search via client-side Web Speech API (hidden automatically if unsupported).
		var SpeechRecognitionApi = window.SpeechRecognition || window.webkitSpeechRecognition;
		if (voiceBtn && cfg.enableVoiceSearch && SpeechRecognitionApi) {
			voiceBtn.hidden = false;
			var recognition = null;
			var isListening = false;

			voiceBtn.addEventListener('click', function () {
				if (isListening && recognition) {
					try { recognition.stop(); } catch (e) {}
					return;
				}
				try {
					recognition = new SpeechRecognitionApi();
					recognition.lang = cfg.voiceLang || document.documentElement.lang || 'en-US';
					recognition.interimResults = false;
					recognition.maxAlternatives = 1;

					recognition.onstart = function () {
						isListening = true;
						voiceBtn.classList.add('is-listening');
						voiceBtn.setAttribute('aria-label', i18n.voiceListening || 'In ascolto...');
					};
					recognition.onresult = function (evt) {
						var transcript = (evt && evt.results && evt.results[0] && evt.results[0][0]) ? String(evt.results[0][0].transcript || '').trim() : '';
						if (transcript) {
							input.value = transcript;
							if (clearBtn) clearBtn.hidden = false;
							performSearch(transcript);
						}
					};
					recognition.onerror = function () {
						isListening = false;
						voiceBtn.classList.remove('is-listening');
						voiceBtn.setAttribute('aria-label', i18n.voiceStart || 'Ricerca vocale');
					};
					recognition.onend = function () {
						isListening = false;
						voiceBtn.classList.remove('is-listening');
						voiceBtn.setAttribute('aria-label', i18n.voiceStart || 'Ricerca vocale');
					};
					recognition.start();
				} catch (err) {
					isListening = false;
					voiceBtn.classList.remove('is-listening');
				}
			});
		}

		if (overlayClose) {
			overlayClose.addEventListener('click', function () {
				setOpen(false);
			});
		}
		if (backdrop) {
			backdrop.addEventListener('click', function () {
				setOpen(false);
			});
		}

		input.addEventListener('keydown', function (e) {
			if (popover.hidden) return;
			var rows = resultsCol.querySelectorAll('.filswc-row, .filswc-redirect-card');
			if (!rows.length) {
				if (e.key === 'Escape') setOpen(false);
				return;
			}

			if (e.key === 'ArrowDown') {
				e.preventDefault();
				var nextIdx = (activeIndex + 1) % rows.length;
				setActiveRow(nextIdx);
				rows[nextIdx].scrollIntoView({ block: 'nearest' });
			} else if (e.key === 'ArrowUp') {
				e.preventDefault();
				var prevIdx = activeIndex <= 0 ? rows.length - 1 : activeIndex - 1;
				setActiveRow(prevIdx);
				rows[prevIdx].scrollIntoView({ block: 'nearest' });
			} else if (e.key === 'Escape') {
				setOpen(false);
			} else if (e.key === 'Enter' && activeIndex >= 0 && rows[activeIndex]) {
				var target = rows[activeIndex].matches('a') ? rows[activeIndex] : rows[activeIndex].querySelector('.filswc-title');
				if (target && target.href) {
					e.preventDefault();
					cancelSettledLog();
					sendAnalyticsLog(currentQuery, currentItems.length || 1, 'autocomplete');
					window.location.assign(target.href);
				}
			}
		});

		if (form) {
			form.addEventListener('submit', function () {
				var val = input.value.trim();
				if (val.length >= 2) {
					cancelSettledLog();
					var submittedCount = (val.toLowerCase() === currentQuery.toLowerCase()) ? currentItems.length : 0;
					sendAnalyticsLog(val, submittedCount, 'submit');
				}
			});
		}

		if (clearBtn) {
			clearBtn.addEventListener('click', function () {
				input.value = '';
				clearBtn.hidden = true;
				if (debounceTimer) clearTimeout(debounceTimer);
				cancelSettledLog();
				if (activeController) activeController.abort();
				clearNode(resultsCol);
				setOpen(false);
				input.focus();
			});
		}

		document.addEventListener('click', function (e) {
			if (!wrapper.contains(e.target) && !popover.contains(e.target)) {
				setOpen(false);
			}
		});
	}

	function boot() {
		var bars = document.querySelectorAll('[data-filswc-search]');
		for (var i = 0; i < bars.length; i++) {
			initInstance(bars[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
