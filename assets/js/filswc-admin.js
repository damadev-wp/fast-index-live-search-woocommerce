/**
 * Fast Index Live Search for WooCommerce — Admin JS
 * Handles 5-tab switching, list filtering, wp.media uploader, Chiaro/Scuro presets,
 * dynamic keyword redirects, live preview synchronization, and cursor-based AJAX batch reindexing.
 */
(function () {
	'use strict';

	if (typeof window.filswcAdmin === 'undefined') {
		return;
	}

	var cfg = window.filswcAdmin;
	var i18n = cfg.i18n || {};

	// 1. Tab switching.
	var tabButtons = document.querySelectorAll('[data-filswc-tab]');
	var tabPanels = document.querySelectorAll('[data-filswc-panel]');
	var activeTabInput = document.getElementById('filswc-active-tab-input');

	function switchTab(tabName) {
		for (var i = 0; i < tabButtons.length; i++) {
			var isMatch = tabButtons[i].getAttribute('data-filswc-tab') === tabName;
			tabButtons[i].classList.toggle('nav-tab-active', isMatch);
		}
		for (var j = 0; j < tabPanels.length; j++) {
			var show = tabPanels[j].getAttribute('data-filswc-panel') === tabName;
			tabPanels[j].hidden = !show;
		}
		if (activeTabInput) {
			activeTabInput.value = tabName;
		}
	}

	for (var t = 0; t < tabButtons.length; t++) {
		tabButtons[t].addEventListener('click', function () {
			switchTab(this.getAttribute('data-filswc-tab'));
		});
	}

	// 2. Scrollable taxonomy list quick filter.
	var filterInputs = document.querySelectorAll('.filswc-filter-list');
	for (var f = 0; f < filterInputs.length; f++) {
		filterInputs[f].addEventListener('input', function () {
			var targetId = this.getAttribute('data-target');
			var container = document.getElementById(targetId);
			if (!container) return;
			var term = this.value.toLowerCase().trim();
			var rows = container.querySelectorAll('.filswc-check-item');
			for (var r = 0; r < rows.length; r++) {
				var txt = rows[r].textContent.toLowerCase();
				rows[r].style.display = !term || txt.indexOf(term) !== -1 ? '' : 'none';
			}
		});
	}

	// 3. WordPress Media Uploader (wp.media) for custom search button logo/icon.
	var uploadBtn = document.getElementById('filswc-upload-icon-btn');
	var removeBtn = document.getElementById('filswc-remove-icon-btn');
	var iconIdInput = document.getElementById('filswc-icon-id');
	var iconPreview = document.getElementById('filswc-icon-preview');
	var mediaFrame = null;

	if (uploadBtn && window.wp && window.wp.media) {
		uploadBtn.addEventListener('click', function (e) {
			e.preventDefault();
			if (mediaFrame) {
				mediaFrame.open();
				return;
			}
			mediaFrame = window.wp.media({
				title: i18n.mediaTitle || 'Select Search Icon',
				button: { text: i18n.mediaButton || 'Use Image' },
				multiple: false,
				library: { type: 'image' }
			});
			mediaFrame.on('select', function () {
				var attachment = mediaFrame.state().get('selection').first().toJSON();
				if (attachment && attachment.id) {
					if (iconIdInput) iconIdInput.value = String(attachment.id);
					var url = (attachment.sizes && attachment.sizes.thumbnail) ? attachment.sizes.thumbnail.url : attachment.url;
					if (iconPreview && url) {
						iconPreview.src = url;
						iconPreview.hidden = false;
					}
					if (removeBtn) removeBtn.hidden = false;
					syncLivePreview();
				}
			});
			mediaFrame.open();
		});
	}

	if (removeBtn) {
		removeBtn.addEventListener('click', function () {
			if (iconIdInput) iconIdInput.value = '0';
			if (iconPreview) {
				iconPreview.src = cfg.placeholderImg || '';
				iconPreview.hidden = true;
			}
			removeBtn.hidden = true;
			syncLivePreview();
		});
	}

	// 3b. Light / Dark Presets (Chiaro / Scuro).
	function applyPreset(presetKey) {
		var presets = cfg.presets || {};
		var map = presets[presetKey];
		if (!map) return;

		Object.keys(map).forEach(function (colorKey) {
			var input = document.querySelector('[data-filswc-color="' + colorKey + '"]');
			if (input) {
				input.value = map[colorKey];
			}
			var hexInput = document.querySelector('[data-filswc-hex="' + colorKey + '"]');
			if (hexInput) {
				hexInput.value = map[colorKey];
				hexInput.classList.remove('is-invalid');
			}
		});
		syncLivePreview();
	}

	var presetLightBtn = document.getElementById('filswc-preset-light');
	var presetDarkBtn = document.getElementById('filswc-preset-dark');
	if (presetLightBtn) {
		presetLightBtn.addEventListener('click', function () { applyPreset('light'); });
	}
	if (presetDarkBtn) {
		presetDarkBtn.addEventListener('click', function () { applyPreset('dark'); });
	}

	// 4. Live Design Preview inside Tab 3.
	var previewRoot = document.getElementById('filswc-live-preview-root');
	var pvDetails = document.getElementById('filswc-pv-details');
	var pvSearchBtn = document.getElementById('filswc-pv-search-btn');
	var pvVoiceBtn = document.getElementById('filswc-pv-voice-btn');
	var pvBtnContent = document.getElementById('filswc-pv-btn-content');
	var pvGroups = document.getElementById('filswc-pv-groups');
	var pvQty = document.getElementById('filswc-pv-qty');
	var pvDetailsImgWrap = document.getElementById('filswc-pv-details-img-wrap');
	var pvDetailsPrice = document.getElementById('filswc-pv-details-price');
	var pvDetailsSku = document.getElementById('filswc-pv-details-sku');
	var pvDetailsMetaTop = document.getElementById('filswc-pv-details-meta-top');
	var pvDetailsDesc = document.getElementById('filswc-pv-details-desc');
	var pvDetailsTags = document.getElementById('filswc-pv-details-tags');
	var pvDetailsBtn = document.getElementById('filswc-pv-details-btn');
	var pvDpActions = document.getElementById('filswc-pv-dp-actions');
	var btnModeSelect = document.getElementById('filswc-btn-mode');
	var btnTextInput = document.getElementById('filswc-search-btn-text');
	var animSelect = document.getElementById('filswc-anim-style');
	var actionTextInput = document.getElementById('filswc-action-text');
	var showSubmitCheck = document.getElementById('filswc-show-submit');
	var enableVoiceCheck = document.getElementById('filswc-enable-voice');
	var borderRadiusInput = document.getElementById('filswc-border-radius');
	var maxWidthInput = document.getElementById('filswc-max-width');
	var dropdownMaxHeightInput = document.getElementById('filswc-dropdown-max-height');
	var listImageFitSelect = document.getElementById('filswc-list-image-fit');
	var listImageSizeInput = document.getElementById('filswc-list-image-size');
	var detailsImageFitSelect = document.getElementById('filswc-details-image-fit');
	var detailsImgMaxHeightInput = document.getElementById('filswc-details-img-max-height');
	var pvDesktopBtn = document.getElementById('filswc-pv-mode-desktop');
	var pvMobileBtn = document.getElementById('filswc-pv-mode-mobile');

	var pvInput = document.getElementById('filswc-pv-input');
	var placeholderInput = document.getElementById('filswc-search-placeholder');

	function setPreviewViewport(mode) {
		if (!previewRoot) return;
		var isMobile = mode === 'mobile';
		previewRoot.classList.toggle('is-mobile', isMobile);
		if (pvDesktopBtn) {
			pvDesktopBtn.classList.toggle('button-primary', !isMobile);
			pvDesktopBtn.classList.toggle('button-secondary', isMobile);
		}
		if (pvMobileBtn) {
			pvMobileBtn.classList.toggle('button-primary', isMobile);
			pvMobileBtn.classList.toggle('button-secondary', !isMobile);
		}
	}

	if (pvDesktopBtn) {
		pvDesktopBtn.addEventListener('click', function () { setPreviewViewport('desktop'); });
	}
	if (pvMobileBtn) {
		pvMobileBtn.addEventListener('click', function () { setPreviewViewport('mobile'); });
	}

	function isPreviewToggleChecked(key, fallback) {
		var bulkyDetailsMount = document.getElementById('filswc-bulky-details-elements');
		if (bulkyDetailsMount && (key.indexOf('details_') === 0 || key === 'show_details_qty')) {
			var lookupVal = key === 'show_details_qty' ? 'details_show_qty' : key;
			return Boolean(
				bulkyDetailsMount.querySelector('input[type="hidden"][value="' + lookupVal + '"]') ||
				(key === 'show_details_qty' && bulkyDetailsMount.querySelector('input[type="hidden"][value="show_details_qty"]'))
			);
		}
		var el = document.querySelector('[data-filswc-preview-toggle="' + key + '"]');
		return el ? Boolean(el.checked) : fallback;
	}

	function syncLivePreview() {
		if (!previewRoot) return;

		var colorInputs = document.querySelectorAll('[data-filswc-color]');
		for (var i = 0; i < colorInputs.length; i++) {
			var key = colorInputs[i].getAttribute('data-filswc-color');
			var val = colorInputs[i].value;
			var hexEl = colorInputs[i].parentNode ? colorInputs[i].parentNode.querySelector('[data-filswc-hex]') : null;
			if (hexEl && document.activeElement !== hexEl) {
				hexEl.value = val;
				hexEl.classList.remove('is-invalid');
			}
			previewRoot.style.setProperty('--' + key.replace(/_/g, '-'), val);
		}

		if (borderRadiusInput) {
			var rVal = Math.max(0, Math.min(30, Number(borderRadiusInput.value) || 0));
			previewRoot.style.setProperty('--filswc-pv-radius', rVal + 'px');
		}

		if (maxWidthInput) {
			var mwVal = Math.max(0, Number(maxWidthInput.value) || 0);
			previewRoot.style.setProperty('--filswc-pv-max-width', mwVal > 0 ? mwVal + 'px' : '100%');
		}

		if (dropdownMaxHeightInput) {
			var mhVal = Math.max(220, Math.min(900, Number(dropdownMaxHeightInput.value) || 450));
			previewRoot.style.setProperty('--filswc-pv-max-height', mhVal + 'px');
		}

		if (listImageFitSelect) {
			var listFitVal = listImageFitSelect.value === 'contain' ? 'contain' : 'cover';
			previewRoot.style.setProperty('--filswc-pv-list-fit', listFitVal);
		}

		if (listImageSizeInput) {
			var listSizeVal = Math.max(28, Math.min(96, Number(listImageSizeInput.value) || 48));
			previewRoot.style.setProperty('--filswc-pv-list-size', Math.min(48, listSizeVal) + 'px');
		}

		if (detailsImageFitSelect) {
			var dpFitVal = detailsImageFitSelect.value === 'cover' ? 'cover' : 'contain';
			previewRoot.setAttribute('data-details-fit', dpFitVal);
			previewRoot.style.setProperty('--filswc-pv-details-fit', dpFitVal);
		}

		if (detailsImgMaxHeightInput) {
			var dpMaxH = Math.max(100, Math.min(400, Number(detailsImgMaxHeightInput.value) || 220));
			previewRoot.style.setProperty('--filswc-pv-details-max-h', Math.min(180, dpMaxH) + 'px');
		}

		if (pvSearchBtn && showSubmitCheck) {
			pvSearchBtn.style.display = showSubmitCheck.checked ? '' : 'none';
		}

		if (pvVoiceBtn && enableVoiceCheck) {
			pvVoiceBtn.hidden = !enableVoiceCheck.checked;
		}

		if (pvInput && placeholderInput) {
			pvInput.placeholder = placeholderInput.value || i18n.defaultPlaceholder || 'Search products...';
		}

		if (pvBtnContent && btnModeSelect) {
			var mode = btnModeSelect.value;
			var fallbackSearchTxt = i18n.defaultSearchBtnText || 'Search';
			var txt = btnTextInput ? btnTextInput.value : fallbackSearchTxt;
			while (pvBtnContent.firstChild) pvBtnContent.removeChild(pvBtnContent.firstChild);

			if (mode === 'custom_image' && iconPreview && !iconPreview.hidden && iconPreview.src) {
				var img = document.createElement('img');
				img.src = iconPreview.src;
				img.alt = '';
				img.style.width = '18px';
				img.style.height = '18px';
				img.style.objectFit = 'contain';
				pvBtnContent.appendChild(img);
			} else if (mode === 'text') {
				pvBtnContent.textContent = txt || fallbackSearchTxt;
			} else if (mode === 'icon_text') {
				pvBtnContent.textContent = '🔍 ' + (txt || fallbackSearchTxt);
			} else {
				pvBtnContent.textContent = '🔍';
			}
		}

		if (pvDetails) {
			pvDetails.style.display = isPreviewToggleChecked('enable_details_panel', true) ? 'flex' : 'none';
		}
		if (pvDetailsImgWrap) {
			pvDetailsImgWrap.style.display = isPreviewToggleChecked('details_show_image', true) ? 'block' : 'none';
		}
		var showDpPrice = isPreviewToggleChecked('details_show_price', true);
		var showDpSku = isPreviewToggleChecked('details_show_sku', true);
		if (pvDetailsPrice) pvDetailsPrice.style.display = showDpPrice ? '' : 'none';
		if (pvDetailsSku) pvDetailsSku.style.display = showDpSku ? '' : 'none';
		if (pvDetailsMetaTop) pvDetailsMetaTop.style.display = (showDpPrice || showDpSku) ? 'flex' : 'none';
		if (pvDetailsDesc) {
			pvDetailsDesc.style.display = isPreviewToggleChecked('details_show_short_desc', true) ? '' : 'none';
		}
		if (pvDetailsTags) {
			var showTax = isPreviewToggleChecked('details_show_categories', true) || isPreviewToggleChecked('details_show_tags', true);
			pvDetailsTags.style.display = showTax ? '' : 'none';
		}

		if (pvGroups) {
			var grpCatsInput = document.querySelector('#filswc-bulky-visible-elements input[type="hidden"][value="group:product_cat"]');
			pvGroups.style.display = grpCatsInput ? 'block' : 'none';
		}

		var showDpBtn = isPreviewToggleChecked('details_show_button', true);
		if (pvDetailsBtn) pvDetailsBtn.style.display = showDpBtn ? '' : 'none';
		if (pvQty) pvQty.style.display = (showDpBtn && isPreviewToggleChecked('show_details_qty', true)) ? 'inline-block' : 'none';
		if (pvDpActions) pvDpActions.style.display = showDpBtn ? 'flex' : 'none';

		if (actionTextInput) {
			var actBtns = previewRoot.querySelectorAll('.filswc-pv-action-btn');
			for (var a = 0; a < actBtns.length; a++) {
				actBtns[a].textContent = actionTextInput.value || i18n.defaultActionBtnText || 'Add';
			}
		}

		if (animSelect) {
			previewRoot.setAttribute('data-anim', animSelect.value);
		}
	}

	function normalizeHexColor(raw, allowShorthand) {
		var cleaned = String(raw || '').trim();
		var m6 = cleaned.match(/^#?([0-9a-fA-F]{6})$/);
		if (m6) {
			return '#' + m6[1].toLowerCase();
		}
		if (allowShorthand) {
			var m3 = cleaned.match(/^#?([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/);
			if (m3) {
				return ('#' + m3[1] + m3[1] + m3[2] + m3[2] + m3[3] + m3[3]).toLowerCase();
			}
		}
		return '';
	}

	var hexInputs = document.querySelectorAll('[data-filswc-hex]');
	for (var h = 0; h < hexInputs.length; h++) {
		(function (hexInput) {
			var colorKey = hexInput.getAttribute('data-filswc-hex');
			var colorInput = colorKey ? document.querySelector('[data-filswc-color="' + colorKey + '"]') : null;
			if (!colorInput) return;

			hexInput.addEventListener('input', function () {
				var raw = hexInput.value.trim();
				var valid6 = normalizeHexColor(raw, false);
				if (valid6) {
					colorInput.value = valid6;
					hexInput.classList.remove('is-invalid');
					syncLivePreview();
				} else {
					var partialValid = raw === '' || /^#?[0-9a-fA-F]{0,6}$/.test(raw);
					hexInput.classList.toggle('is-invalid', !partialValid);
				}
			});

			hexInput.addEventListener('blur', function () {
				var valid = normalizeHexColor(hexInput.value, true);
				if (valid) {
					colorInput.value = valid;
					hexInput.value = valid;
					hexInput.classList.remove('is-invalid');
					syncLivePreview();
				} else {
					hexInput.value = colorInput.value;
					hexInput.classList.remove('is-invalid');
				}
			});
		})(hexInputs[h]);
	}

	var liveTriggers = document.querySelectorAll('[data-filswc-color], #filswc-btn-mode, #filswc-search-btn-text, #filswc-anim-style, #filswc-action-text, #filswc-search-placeholder, #filswc-show-submit, #filswc-enable-voice, #filswc-border-radius, #filswc-max-width, #filswc-dropdown-max-height, #filswc-list-image-fit, #filswc-list-image-size, #filswc-details-image-fit, #filswc-details-img-max-height, [data-filswc-preview-toggle]');
	for (var l = 0; l < liveTriggers.length; l++) {
		liveTriggers[l].addEventListener('input', syncLivePreview);
		liveTriggers[l].addEventListener('change', syncLivePreview);
	}
	syncLivePreview();

	// 4b. Auto-sync default frontend UI texts & preview RTL when Frontend Language changes or button is clicked.
	var frontLangSelect = document.getElementById('filswc-front-lang');
	var applyLangDefaultsBtn = document.getElementById('filswc-apply-lang-defaults');
	var langDefaultsMsg = document.getElementById('filswc-lang-defaults-msg');
	var noResultsInput = document.getElementById('filswc-no-results');
	var viewAllInput = document.getElementById('filswc-view-all');

	function resolveTargetLocale(raw) {
		if (!raw || raw === 'auto') {
			return cfg.siteLocale || 'en_US';
		}
		var map = cfg.defaultTextsByLang || {};
		if (map[raw]) return raw;
		var shortCode = String(raw).split('_')[0];
		var locales = Object.keys(map);
		for (var i = 0; i < locales.length; i++) {
			if (locales[i].split('_')[0] === shortCode) return locales[i];
		}
		return 'en_US';
	}

	function isKnownDefaultTextForField(fieldKey, val) {
		var trimmed = String(val || '').trim();
		if (!trimmed) return true;
		var map = cfg.defaultTextsByLang || {};
		var locales = Object.keys(map);
		for (var i = 0; i < locales.length; i++) {
			if (map[locales[i]] && map[locales[i]][fieldKey] === trimmed) {
				return true;
			}
		}
		return false;
	}

	function updatePreviewRtlForLocale(locale) {
		if (!previewRoot) return;
		var rtlList = Array.isArray(cfg.rtlLocales) ? cfg.rtlLocales : ['ar', 'he', 'fa', 'ur'];
		var isRtl = rtlList.indexOf(String(locale)) !== -1 || rtlList.indexOf(String(locale).split('_')[0]) !== -1;
		previewRoot.setAttribute('dir', isRtl ? 'rtl' : 'ltr');
		previewRoot.classList.toggle('filswc-pv-rtl', isRtl);
	}

	function applyFrontendLanguageDefaults(forceAll) {
		if (!frontLangSelect) return;
		var targetLocale = resolveTargetLocale(frontLangSelect.value);
		var map = cfg.defaultTextsByLang || {};
		var defs = map[targetLocale] || map.en_US;
		if (!defs) return;

		var pairs = [
			{ el: placeholderInput, key: 'search_placeholder' },
			{ el: noResultsInput, key: 'text_no_results' },
			{ el: viewAllInput, key: 'text_view_all' },
			{ el: actionTextInput, key: 'action_btn_text' },
			{ el: btnTextInput, key: 'search_btn_text' }
		];

		pairs.forEach(function (pair) {
			if (!pair.el || !defs[pair.key]) return;
			if (forceAll || isKnownDefaultTextForField(pair.key, pair.el.value)) {
				pair.el.value = defs[pair.key];
			}
		});

		updatePreviewRtlForLocale(targetLocale);
		syncLivePreview();
	}

	if (frontLangSelect) {
		frontLangSelect.addEventListener('change', function () {
			applyFrontendLanguageDefaults(false);
		});
	}

	if (applyLangDefaultsBtn) {
		applyLangDefaultsBtn.addEventListener('click', function () {
			applyFrontendLanguageDefaults(true);
			if (langDefaultsMsg) {
				langDefaultsMsg.textContent = i18n.langDefaultsApplied || 'Language default texts applied.';
				langDefaultsMsg.hidden = false;
			}
		});
	}

	// Confirm before resetting Analytics.
	var resetAnalyticsBtn = document.getElementById('filswc-reset-analytics-btn');
	if (resetAnalyticsBtn) {
		resetAnalyticsBtn.addEventListener('click', function (e) {
			if (!window.confirm(i18n.confirmReset || 'Reset all collected search analytics?')) {
				e.preventDefault();
			}
		});
	}

	// 5. Dynamic Redirects Table (Add / Remove row).
	var redirectsTbody = document.getElementById('filswc-redirects-tbody');
	var addRedirectBtn = document.getElementById('filswc-add-redirect-row');
	var redirectIndex = redirectsTbody ? redirectsTbody.querySelectorAll('tr').length : 0;

	if (addRedirectBtn && redirectsTbody) {
		addRedirectBtn.addEventListener('click', function () {
			var idx = redirectIndex++;
			var tr = document.createElement('tr');

			var tdKw = document.createElement('td');
			var inpKw = document.createElement('input');
			inpKw.type = 'text';
			inpKw.name = 'filswc[keyword_redirects][' + idx + '][keyword]';
			inpKw.className = 'regular-text';
			inpKw.placeholder = i18n.kwPlaceholder || 'e.g. sale';
			tdKw.appendChild(inpKw);

			var tdUrl = document.createElement('td');
			var inpUrl = document.createElement('input');
			inpUrl.type = 'text';
			inpUrl.name = 'filswc[keyword_redirects][' + idx + '][url]';
			inpUrl.className = 'large-text';
			inpUrl.placeholder = i18n.urlPlaceholder || 'e.g. /category/electronics/';
			tdUrl.appendChild(inpUrl);

			var tdAct = document.createElement('td');
			var rmBtn = document.createElement('button');
			rmBtn.type = 'button';
			rmBtn.className = 'button filswc-remove-redirect-row';
			rmBtn.textContent = i18n.removeRow || 'Remove';
			tdAct.appendChild(rmBtn);

			tr.appendChild(tdKw);
			tr.appendChild(tdUrl);
			tr.appendChild(tdAct);
			redirectsTbody.appendChild(tr);
		});

		redirectsTbody.addEventListener('click', function (e) {
			if (e.target && e.target.classList.contains('filswc-remove-redirect-row')) {
				var row = e.target.closest('tr');
				if (row) row.remove();
			}
		});
	}

	// 6. AJAX Batch Indexer (200 products per block by default).
	var btnStart = document.getElementById('filswc-btn-start-reindex');
	var btnPause = document.getElementById('filswc-btn-pause-reindex');
	var btnCancel = document.getElementById('filswc-btn-cancel-reindex');
	var btnCleanup = document.getElementById('filswc-btn-cleanup-orphans');
	var chkTruncate = document.getElementById('filswc-truncate-before');
	var batchInput = document.getElementById('filswc-batch-size');

	var progressTrack = document.getElementById('filswc-progress-track');
	var progressFill = document.getElementById('filswc-progress-fill');
	var progressStatus = document.getElementById('filswc-progress-status');
	var progressCounter = document.getElementById('filswc-progress-counter');

	var statTotal = document.getElementById('filswc-stat-total');
	var statIndexed = document.getElementById('filswc-stat-indexed');
	var statSize = document.getElementById('filswc-stat-size');
	var statUpdated = document.getElementById('filswc-stat-updated');

	function postAjax(action, payload) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		if (payload) {
			Object.keys(payload).forEach(function (k) {
				body.append(k, String(payload[k]));
			});
		}
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (res) {
			if (!res.ok) throw new Error('HTTP ' + res.status);
			return res.json();
		});
	}

	if (btnStart) {
		var batchState = {
			running: false,
			paused: false,
			cancelled: false,
			lastId: 0,
			processed: 0,
			total: 0,
			retries: 0
		};

		function updateStatsUI(stats) {
			if (!stats) return;
			if (statTotal && typeof stats.total_products !== 'undefined') {
				statTotal.textContent = Number(stats.total_products || 0).toLocaleString();
			}
			if (statIndexed && typeof stats.indexed_rows !== 'undefined') {
				statIndexed.textContent = Number(stats.indexed_rows || 0).toLocaleString();
			}
			if (statSize && typeof stats.size_mb !== 'undefined') {
				statSize.textContent = Number(stats.size_mb || 0).toFixed(2) + ' MB';
			}
			if (statUpdated && typeof stats.last_updated !== 'undefined') {
				statUpdated.textContent = stats.last_updated ? stats.last_updated : (i18n.never || 'Never');
			}
		}

		function updateProgressUI(processed, total, msg) {
			var pct = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : 100;
			if (progressFill) progressFill.style.width = pct + '%';
			if (progressTrack) progressTrack.setAttribute('aria-valuenow', String(pct));
			if (progressCounter) {
				progressCounter.textContent = processed.toLocaleString() + ' / ' + total.toLocaleString() + ' (' + pct + '%)';
			}
			if (progressStatus && msg) {
				progressStatus.textContent = msg;
			}
		}

		function setBatchButtons(running) {
			btnStart.disabled = running;
			if (btnCleanup) btnCleanup.disabled = running;
			if (chkTruncate) chkTruncate.disabled = running;
			if (btnPause) btnPause.disabled = !running;
			if (btnCancel) btnCancel.disabled = !running;
		}

		function runNextBatch() {
			if (!batchState.running || batchState.paused || batchState.cancelled) return;
			var currentBatchSize = batchInput ? Math.max(25, Math.min(500, Number(batchInput.value) || 200)) : (cfg.defaultBatchSize || 200);

			postAjax('filswc_reindex_batch', {
				last_id: batchState.lastId,
				batch_size: currentBatchSize
			})
				.then(function (resp) {
					if (!resp || !resp.success || !resp.data) throw new Error('Invalid response');
					var data = resp.data;
					batchState.retries = 0;
					batchState.lastId = Number(data.last_id || batchState.lastId);
					batchState.processed += Number(data.processed || 0);
					updateStatsUI(data.stats);

					if (data.has_more) {
						updateProgressUI(
							Math.min(batchState.processed, batchState.total),
							batchState.total,
							batchState.paused
								? (i18n.paused || 'Indexing paused.')
								: (i18n.processing || 'Indexing in progress:') + ' ID > ' + batchState.lastId
						);
						if (!batchState.paused && !batchState.cancelled) {
							runNextBatch();
						}
					} else {
						batchState.running = false;
						setBatchButtons(false);
						updateProgressUI(batchState.total, batchState.total, i18n.completed || 'Indexing completed successfully!');
					}
				})
				.catch(function () {
					if (batchState.retries < 3 && batchState.running && !batchState.cancelled) {
						batchState.retries++;
						updateProgressUI(
							Math.min(batchState.processed, batchState.total),
							batchState.total,
							(i18n.errorRetry || 'Temporary batch error, retrying...') + ' (' + batchState.retries + '/3)'
						);
						setTimeout(runNextBatch, 1500);
					} else {
						batchState.running = false;
						setBatchButtons(false);
						updateProgressUI(
							Math.min(batchState.processed, batchState.total),
							batchState.total,
							i18n.errorFatal || 'Network error during request.'
						);
					}
				});
		}

		btnStart.addEventListener('click', function () {
			var trunc = chkTruncate && chkTruncate.checked ? '1' : '0';
			if (trunc === '1' && !window.confirm(i18n.confirmTrunc || 'Truncate the index table before rebuilding the entire catalog?')) {
				return;
			}
			batchState.running = true;
			batchState.paused = false;
			batchState.cancelled = false;
			batchState.lastId = 0;
			batchState.processed = 0;
			batchState.retries = 0;
			setBatchButtons(true);
			if (btnPause) btnPause.textContent = i18n.pauseBtn || 'Pause';
			updateProgressUI(0, 0, i18n.starting || 'Initializing indexing...');

			postAjax('filswc_prepare_reindex', { truncate: trunc })
				.then(function (resp) {
					if (!resp || !resp.success) throw new Error('Prepare failed');
					updateStatsUI(resp.data.stats || resp.data);
					batchState.total = Number(resp.data.total_products || 0);
					updateProgressUI(0, batchState.total, i18n.processing || 'Indexing in progress...');
					if (batchState.total === 0) {
						batchState.running = false;
						setBatchButtons(false);
						updateProgressUI(0, 0, i18n.completed || 'No products to index.');
						return;
					}
					runNextBatch();
				})
				.catch(function () {
					batchState.running = false;
					setBatchButtons(false);
					updateProgressUI(0, 0, i18n.errorFatal || 'Network error during request.');
				});
		});

		if (btnPause) {
			btnPause.addEventListener('click', function () {
				if (!batchState.running) return;
				batchState.paused = !batchState.paused;
				if (batchState.paused) {
					btnPause.textContent = i18n.resumeBtn || 'Resume';
					updateProgressUI(Math.min(batchState.processed, batchState.total), batchState.total, i18n.paused || 'Paused.');
				} else {
					btnPause.textContent = i18n.pauseBtn || 'Pause';
					runNextBatch();
				}
			});
		}

		if (btnCancel) {
			btnCancel.addEventListener('click', function () {
				batchState.cancelled = true;
				batchState.running = false;
				setBatchButtons(false);
				updateProgressUI(Math.min(batchState.processed, batchState.total), batchState.total, i18n.cancelled || 'Operation cancelled.');
			});
		}

		if (btnCleanup) {
			btnCleanup.addEventListener('click', function () {
				btnCleanup.disabled = true;
				if (progressStatus) progressStatus.textContent = i18n.cleaning || 'Removing orphan rows...';
				postAjax('filswc_cleanup_orphans', {})
					.then(function (resp) {
						if (resp && resp.success && resp.data) {
							updateStatsUI(resp.data.stats);
							if (progressStatus) {
								progressStatus.textContent = (i18n.orphansRemoved || 'Orphan rows removed:') + ' ' + Number(resp.data.removed || 0);
							}
						}
					})
					.finally(function () {
						btnCleanup.disabled = false;
					});
			});
		}
	}

	var btnApplyRecommended = document.getElementById('filswc-apply-recommended-batch');
	if (btnApplyRecommended && batchInput) {
		btnApplyRecommended.addEventListener('click', function () {
			var rec = Number(btnApplyRecommended.getAttribute('data-recommended-batch') || cfg.recommendedBatchSize || 200);
			batchInput.value = String(Math.max(25, Math.min(500, rec)));
		});
	}

	// 7. Bulky-style Searchable Chip Selector Factory (Tab 1 & Tab 2).
	var selectorsCfg = cfg.selectors || {};
	var activeBulkyInstances = [];

	function closeAllBulkyExcept(exceptInstance) {
		for (var i = 0; i < activeBulkyInstances.length; i++) {
			if (activeBulkyInstances[i] !== exceptInstance) {
				activeBulkyInstances[i].close();
			}
		}
	}

	document.addEventListener('click', function (e) {
		for (var i = 0; i < activeBulkyInstances.length; i++) {
			if (!activeBulkyInstances[i].root.contains(e.target)) {
				activeBulkyInstances[i].close();
			}
		}
	});

	function createBulkySelector(mountEl, config) {
		if (!mountEl) return null;

		var fieldName = config.fieldName;
		var objectMode = Boolean(config.objectMode);
		var ajaxSearch = Boolean(config.ajaxSearch);
		var allowCustom = Boolean(config.allowCustom);
		var placeholder = config.placeholder || i18n.selectPlaceholder || 'Search or select...';
		var options = Array.isArray(config.options) ? config.options.slice() : [];
		var selected = Array.isArray(config.selected) ? config.selected.slice() : [];
		var onChange = typeof config.onChange === 'function' ? config.onChange : null;

		var isOpen = false;
		var isLoading = false;
		var ajaxTimer = null;
		var ajaxCache = {};
		var lastAjaxItems = [];

		mountEl.className = 'filswc-bulky-select';

		var box = document.createElement('div');
		box.className = 'filswc-bulky-box';
		box.setAttribute('tabindex', '-1');

		var chipsWrap = document.createElement('div');
		chipsWrap.className = 'filswc-bulky-chips';

		var searchInput = document.createElement('input');
		searchInput.type = 'text';
		searchInput.className = 'filswc-bulky-input';
		searchInput.placeholder = placeholder;
		searchInput.setAttribute('autocomplete', 'off');

		var caretBtn = document.createElement('button');
		caretBtn.type = 'button';
		caretBtn.className = 'filswc-bulky-caret';
		caretBtn.setAttribute('aria-label', placeholder);
		caretBtn.textContent = '▾';

		var hiddenWrap = document.createElement('div');
		hiddenWrap.hidden = true;

		var dropdown = document.createElement('div');
		dropdown.className = 'filswc-bulky-dropdown';
		dropdown.hidden = true;

		box.appendChild(chipsWrap);
		chipsWrap.appendChild(searchInput);
		box.appendChild(caretBtn);
		mountEl.appendChild(box);
		mountEl.appendChild(hiddenWrap);
		mountEl.appendChild(dropdown);

		function isSelectedVal(val) {
			for (var i = 0; i < selected.length; i++) {
				if (selected[i].value === val) return true;
			}
			return false;
		}

		function syncHiddenInputs() {
			while (hiddenWrap.firstChild) hiddenWrap.removeChild(hiddenWrap.firstChild);
			selected.forEach(function (item, idx) {
				if (objectMode) {
					var hVal = document.createElement('input');
					hVal.type = 'hidden';
					hVal.name = 'filswc[' + fieldName + '][' + idx + '][value]';
					hVal.value = item.value;

					var hLbl = document.createElement('input');
					hLbl.type = 'hidden';
					hLbl.name = 'filswc[' + fieldName + '][' + idx + '][label]';
					hLbl.value = item.label || item.value;

					var hGrp = document.createElement('input');
					hGrp.type = 'hidden';
					hGrp.name = 'filswc[' + fieldName + '][' + idx + '][group]';
					hGrp.value = item.group || '';

					hiddenWrap.appendChild(hVal);
					hiddenWrap.appendChild(hLbl);
					hiddenWrap.appendChild(hGrp);
				} else {
					var hSingle = document.createElement('input');
					hSingle.type = 'hidden';
					hSingle.name = 'filswc[' + fieldName + '][]';
					hSingle.value = item.value;
					hiddenWrap.appendChild(hSingle);
				}
			});
		}

		function renderChips() {
			var existingChips = chipsWrap.querySelectorAll('.filswc-bulky-chip');
			for (var c = 0; c < existingChips.length; c++) {
				existingChips[c].remove();
			}

			selected.forEach(function (item) {
				var chip = document.createElement('span');
				chip.className = 'filswc-bulky-chip';
				chip.title = (item.group ? item.group + ' — ' : '') + (item.meta || item.value);

				var txt = document.createElement('span');
				txt.className = 'filswc-bulky-chip-label';
				txt.textContent = item.label || item.value;
				chip.appendChild(txt);

				if (item.group && ajaxSearch) {
					var badge = document.createElement('span');
					badge.className = 'filswc-bulky-chip-group';
					badge.textContent = item.group;
					chip.appendChild(badge);
				}

				var rm = document.createElement('button');
				rm.type = 'button';
				rm.className = 'filswc-bulky-chip-remove';
				rm.textContent = '×';
				rm.setAttribute('aria-label', i18n.removeRow || 'Remove');
				rm.addEventListener('click', function (e) {
					e.stopPropagation();
					removeItem(item.value);
				});
				chip.appendChild(rm);

				chipsWrap.insertBefore(chip, searchInput);
			});

			syncHiddenInputs();
		}

		function toggleItem(item) {
			if (isSelectedVal(item.value)) {
				selected = selected.filter(function (s) { return s.value !== item.value; });
			} else {
				selected.push({
					value: item.value,
					label: item.label || item.value,
					group: item.group || '',
					meta: item.meta || ''
				});
			}
			renderChips();
			renderDropdown();
			if (onChange) onChange(selected);
		}

		function removeItem(val) {
			selected = selected.filter(function (s) { return s.value !== val; });
			renderChips();
			if (isOpen) renderDropdown();
			if (onChange) onChange(selected);
		}

		function renderDropdown() {
			while (dropdown.firstChild) dropdown.removeChild(dropdown.firstChild);

			var q = (searchInput.value || '').trim();
			var qLow = q.toLowerCase();

			if (ajaxSearch && isLoading) {
				var loadDiv = document.createElement('div');
				loadDiv.className = 'filswc-bulky-status';
				loadDiv.textContent = i18n.searchingTerms || 'Searching...';
				dropdown.appendChild(loadDiv);
				return;
			}

			var sourceList = ajaxSearch ? (lastAjaxItems.length ? lastAjaxItems : options) : options;
			var filtered = sourceList.filter(function (opt) {
				if (!qLow || ajaxSearch) return true;
				var hay = ((opt.label || '') + ' ' + (opt.meta || '') + ' ' + (opt.group || '') + ' ' + (opt.value || '')).toLowerCase();
				return hay.indexOf(qLow) !== -1;
			});

			var grouped = {};
			var groupOrder = [];
			filtered.forEach(function (opt) {
				var g = opt.group || i18n.optionsGroup || 'Options';
				if (!grouped[g]) {
					grouped[g] = [];
					groupOrder.push(g);
				}
				grouped[g].push(opt);
			});

			if (allowCustom && q !== '' && !options.some(function (o) { return o.value === q; })) {
				var customOpt = document.createElement('button');
				customOpt.type = 'button';
				customOpt.className = 'filswc-bulky-option filswc-bulky-option-custom';
				customOpt.textContent = '+ ' + (i18n.addCustomMeta || 'Add meta key:') + ' "' + q + '"';
				customOpt.addEventListener('click', function (e) {
					e.stopPropagation();
					var cleanKey = q.replace(/[^a-zA-Z0-9_\-]/g, '');
					if (!cleanKey) return;
					var newItem = { value: cleanKey, label: cleanKey, meta: cleanKey, group: i18n.customGroup || 'Custom' };
					options.push(newItem);
					toggleItem(newItem);
					searchInput.value = '';
					searchInput.focus();
				});
				dropdown.appendChild(customOpt);
			}

			if (!groupOrder.length) {
				var emptyDiv = document.createElement('div');
				emptyDiv.className = 'filswc-bulky-status';
				emptyDiv.textContent = i18n.noOptionsMatch || 'No matching options.';
				dropdown.appendChild(emptyDiv);
				return;
			}

			groupOrder.forEach(function (gName) {
				var gHdr = document.createElement('div');
				gHdr.className = 'filswc-bulky-group-title';
				gHdr.textContent = gName;
				dropdown.appendChild(gHdr);

				grouped[gName].forEach(function (opt) {
					var btn = document.createElement('button');
					btn.type = 'button';
					var active = isSelectedVal(opt.value);
					btn.className = 'filswc-bulky-option' + (active ? ' is-selected' : '');

					var left = document.createElement('span');
					left.className = 'filswc-bulky-opt-main';

					var lblSpan = document.createElement('span');
					lblSpan.className = 'filswc-bulky-opt-label';
					lblSpan.textContent = opt.label || opt.value;
					left.appendChild(lblSpan);

					if (opt.meta) {
						var metaSpan = document.createElement('span');
						metaSpan.className = 'filswc-bulky-opt-meta';
						metaSpan.textContent = opt.meta;
						left.appendChild(metaSpan);
					}

					var checkSpan = document.createElement('span');
					checkSpan.className = 'filswc-bulky-opt-check';
					checkSpan.textContent = active ? '✓' : '+';

					btn.appendChild(left);
					btn.appendChild(checkSpan);
					btn.addEventListener('click', function (e) {
						e.stopPropagation();
						toggleItem(opt);
						searchInput.focus();
					});
					dropdown.appendChild(btn);
				});
			});

			if (ajaxSearch) {
				var hintDiv = document.createElement('div');
				hintDiv.className = 'filswc-bulky-hint';
				hintDiv.textContent = i18n.ajaxSearchHint || 'Type to search terms across all taxonomies (max 30 results)...';
				dropdown.appendChild(hintDiv);
			}
		}

		function triggerAjaxFetch(queryStr) {
			if (!ajaxSearch) return;
			var key = queryStr.trim().toLowerCase();
			if (typeof ajaxCache[key] !== 'undefined') {
				lastAjaxItems = ajaxCache[key];
				isLoading = false;
				renderDropdown();
				return;
			}
			isLoading = true;
			renderDropdown();
			postAjax('filswc_search_terms', { q: queryStr.trim() })
				.then(function (resp) {
					var fetched = resp && resp.success && resp.data && Array.isArray(resp.data.items) ? resp.data.items : [];
					ajaxCache[key] = fetched;
					lastAjaxItems = fetched;
				})
				.catch(function () {
					lastAjaxItems = options;
				})
				.finally(function () {
					isLoading = false;
					if (isOpen) renderDropdown();
				});
		}

		var instance = {
			root: mountEl,
			open: function () {
				closeAllBulkyExcept(instance);
				isOpen = true;
				mountEl.classList.add('is-open');
				dropdown.hidden = false;
				if (ajaxSearch && !lastAjaxItems.length) {
					triggerAjaxFetch(searchInput.value || '');
				} else {
					renderDropdown();
				}
			},
			close: function () {
				isOpen = false;
				mountEl.classList.remove('is-open');
				dropdown.hidden = true;
			},
			setOptions: function (nextOptions) {
				options = Array.isArray(nextOptions) ? nextOptions.slice() : [];
				if (isOpen) renderDropdown();
			},
			getSelectedValues: function () {
				return selected.map(function (s) { return s.value; });
			}
		};

		activeBulkyInstances.push(instance);

		box.addEventListener('click', function () {
			searchInput.focus();
			if (!isOpen) instance.open();
		});

		caretBtn.addEventListener('click', function (e) {
			e.stopPropagation();
			if (isOpen) {
				instance.close();
			} else {
				instance.open();
				searchInput.focus();
			}
		});

		searchInput.addEventListener('focus', function () {
			if (!isOpen) instance.open();
		});

		searchInput.addEventListener('input', function () {
			if (!isOpen) instance.open();
			if (ajaxSearch) {
				clearTimeout(ajaxTimer);
				var val = searchInput.value;
				ajaxTimer = setTimeout(function () {
					triggerAjaxFetch(val);
				}, 220);
			} else {
				renderDropdown();
			}
		});

		searchInput.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				if (allowCustom) {
					var cleanKey = (searchInput.value || '').trim().replace(/[^a-zA-Z0-9_\-]/g, '');
					if (cleanKey && !isSelectedVal(cleanKey)) {
						var customObj = { value: cleanKey, label: cleanKey, meta: cleanKey, group: i18n.customGroup || 'Custom' };
						if (!options.some(function (o) { return o.value === cleanKey; })) {
							options.push(customObj);
						}
						toggleItem(customObj);
						searchInput.value = '';
					}
				}
			} else if (e.key === 'Backspace' && searchInput.value === '' && selected.length) {
				selected.pop();
				renderChips();
				if (isOpen) renderDropdown();
				if (onChange) onChange(selected);
			} else if (e.key === 'Escape') {
				instance.close();
			}
		});

		renderChips();
		return instance;
	}

	var scopeSelector = createBulkySelector(document.getElementById('filswc-bulky-scope'), {
		fieldName: 'scope_fields',
		objectMode: false,
		ajaxSearch: false,
		options: selectorsCfg.scopeOptions || [],
		selected: selectorsCfg.scopeSelected || [],
		placeholder: i18n.selectPlaceholder || 'Search or select fields and taxonomies...'
	});

	var acfMetaSelector = createBulkySelector(document.getElementById('filswc-bulky-acf-meta'), {
		fieldName: 'acf_meta_keys',
		objectMode: false,
		ajaxSearch: false,
		allowCustom: true,
		options: selectorsCfg.metaOptions || [],
		selected: selectorsCfg.metaSelected || [],
		placeholder: i18n.selectPlaceholder || 'Search meta fields or type a key...'
	});

	createBulkySelector(document.getElementById('filswc-bulky-excl-index'), {
		fieldName: 'excluded_index_items',
		objectMode: true,
		ajaxSearch: true,
		options: selectorsCfg.exclStaticOptions || [],
		selected: selectorsCfg.exclIndexSelected || [],
		placeholder: i18n.ajaxSearchHint || 'Search terms, taxonomies, or fields to exclude...'
	});

	createBulkySelector(document.getElementById('filswc-bulky-hidden-display'), {
		fieldName: 'hidden_display_items',
		objectMode: true,
		ajaxSearch: true,
		options: selectorsCfg.exclStaticOptions || [],
		selected: selectorsCfg.hiddenDisplaySelected || [],
		placeholder: i18n.ajaxSearchHint || 'Search terms, taxonomies, or fields to hide...'
	});

	createBulkySelector(document.getElementById('filswc-bulky-visible-elements'), {
		fieldName: 'visible_elements',
		objectMode: false,
		ajaxSearch: false,
		options: selectorsCfg.visibleOptions || [],
		selected: selectorsCfg.visibleSelected || [],
		placeholder: i18n.selectPlaceholder || 'Search visible elements or taxonomy sections...',
		onChange: function () {
			syncLivePreview();
		}
	});

	createBulkySelector(document.getElementById('filswc-bulky-details-elements'), {
		fieldName: 'details_elements',
		objectMode: false,
		ajaxSearch: false,
		options: selectorsCfg.detailsOptions || [],
		selected: selectorsCfg.detailsSelected || [],
		placeholder: i18n.selectPlaceholder || 'Search or select Details Panel elements...',
		onChange: function () {
			syncLivePreview();
		}
	});
	syncLivePreview();

	// 8. Ordered Tag Prefix Chip Editor (Tab 1).
	var prefixesHidden = document.getElementById('filswc-tag-prefixes');
	var prefixesMount = document.getElementById('filswc-prefixes-editor');
	if (prefixesHidden && prefixesMount) {
		var prefixList = (prefixesHidden.value || '')
			.split(',')
			.map(function (s) { return s.trim(); })
			.filter(Boolean);

		var pChipsWrap = document.createElement('div');
		pChipsWrap.className = 'filswc-prefix-chips';

		var pInputRow = document.createElement('div');
		pInputRow.className = 'filswc-prefix-add-row';

		var pInput = document.createElement('input');
		pInput.type = 'text';
		pInput.id = 'filswc-tag-prefixes-input';
		pInput.className = 'regular-text';
		pInput.placeholder = i18n.prefixPlaceholder || 'New prefix (e.g. Brand:) and press Enter';

		var pAddBtn = document.createElement('button');
		pAddBtn.type = 'button';
		pAddBtn.className = 'button button-secondary';
		pAddBtn.textContent = i18n.addCustomPrefix || 'Add';

		pInputRow.appendChild(pInput);
		pInputRow.appendChild(pAddBtn);
		prefixesMount.appendChild(pChipsWrap);
		prefixesMount.appendChild(pInputRow);

		function syncPrefixHidden() {
			prefixesHidden.value = prefixList.join(', ');
		}

		function renderPrefixChips() {
			while (pChipsWrap.firstChild) pChipsWrap.removeChild(pChipsWrap.firstChild);
			prefixList.forEach(function (pref, idx) {
				var chip = document.createElement('span');
				chip.className = 'filswc-prefix-chip';

				var num = document.createElement('span');
				num.className = 'filswc-prefix-rank';
				num.textContent = String(idx + 1) + '.';
				chip.appendChild(num);

				var lbl = document.createElement('span');
				lbl.className = 'filswc-prefix-text';
				lbl.textContent = pref;
				chip.appendChild(lbl);

				if (idx > 0) {
					var leftBtn = document.createElement('button');
					leftBtn.type = 'button';
					leftBtn.className = 'filswc-prefix-move';
					leftBtn.textContent = '←';
					leftBtn.title = i18n.moveLeft || 'Move before';
					leftBtn.addEventListener('click', function () {
						var tmp = prefixList[idx - 1];
						prefixList[idx - 1] = prefixList[idx];
						prefixList[idx] = tmp;
						syncPrefixHidden();
						renderPrefixChips();
					});
					chip.appendChild(leftBtn);
				}

				if (idx < prefixList.length - 1) {
					var rightBtn = document.createElement('button');
					rightBtn.type = 'button';
					rightBtn.className = 'filswc-prefix-move';
					rightBtn.textContent = '→';
					rightBtn.title = i18n.moveRight || 'Move after';
					rightBtn.addEventListener('click', function () {
						var tmp = prefixList[idx + 1];
						prefixList[idx + 1] = prefixList[idx];
						prefixList[idx] = tmp;
						syncPrefixHidden();
						renderPrefixChips();
					});
					chip.appendChild(rightBtn);
				}

				var rmBtn = document.createElement('button');
				rmBtn.type = 'button';
				rmBtn.className = 'filswc-prefix-rm';
				rmBtn.textContent = '×';
				rmBtn.setAttribute('aria-label', i18n.removeRow || 'Remove');
				rmBtn.addEventListener('click', function () {
					prefixList.splice(idx, 1);
					syncPrefixHidden();
					renderPrefixChips();
				});
				chip.appendChild(rmBtn);

				pChipsWrap.appendChild(chip);
			});
			syncPrefixHidden();
		}

		function addPrefixFromInput() {
			var raw = (pInput.value || '').trim();
			if (!raw) return;
			raw.split(',').forEach(function (part) {
				var clean = part.trim();
				if (clean && prefixList.indexOf(clean) === -1) {
					prefixList.push(clean);
				}
			});
			pInput.value = '';
			renderPrefixChips();
		}

		pAddBtn.addEventListener('click', addPrefixFromInput);
		pInput.addEventListener('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				addPrefixFromInput();
			}
		});

		renderPrefixChips();
	}

	// 9. Searchable Dropdown Token Picker (Tab 2).
	var templateInputs = document.querySelectorAll('[data-filswc-template-input]');
	var tokenPickerMount = document.getElementById('filswc-token-picker');
	var lastTemplateInput = document.getElementById('filswc-tpl-row-meta') || (templateInputs.length ? templateInputs[0] : null);
	var tokenCatalogList = Array.isArray(selectorsCfg.tokenCatalog) ? selectorsCfg.tokenCatalog.slice() : [];
	var tokenTargetBadge = null;

	function updateActiveTemplateHighlight() {
		for (var i = 0; i < templateInputs.length; i++) {
			templateInputs[i].classList.toggle('filswc-tpl-active', templateInputs[i] === lastTemplateInput);
		}
		if (tokenTargetBadge && lastTemplateInput) {
			var lbl = lastTemplateInput.getAttribute('data-filswc-field-label') || lastTemplateInput.id;
			tokenTargetBadge.textContent = (i18n.activeTargetLabel || 'Inserting into field:') + ' ' + lbl;
		}
	}

	for (var ti = 0; ti < templateInputs.length; ti++) {
		templateInputs[ti].addEventListener('focus', function () {
			lastTemplateInput = this;
			updateActiveTemplateHighlight();
		});
		templateInputs[ti].addEventListener('click', function () {
			lastTemplateInput = this;
			updateActiveTemplateHighlight();
		});
	}

	var refreshTokenDropdown = function () {};
	if (tokenPickerMount) {
		tokenTargetBadge = document.createElement('div');
		tokenTargetBadge.className = 'filswc-token-target-badge';

		var tkSearchWrap = document.createElement('div');
		tkSearchWrap.className = 'filswc-token-dropdown-wrap';

		var tkInput = document.createElement('input');
		tkInput.type = 'text';
		tkInput.className = 'filswc-token-search-input';
		tkInput.placeholder = i18n.tokenPlaceholder || 'Search placeholders ({title}, {tax:...}, {meta:...})...';
		tkInput.setAttribute('autocomplete', 'off');

		var tkMenu = document.createElement('div');
		tkMenu.className = 'filswc-bulky-dropdown filswc-token-menu';
		tkMenu.hidden = true;

		tkSearchWrap.appendChild(tkInput);
		tkSearchWrap.appendChild(tkMenu);
		tokenPickerMount.appendChild(tokenTargetBadge);
		tokenPickerMount.appendChild(tkSearchWrap);

		function insertTokenIntoActive(token) {
			if (!token || !lastTemplateInput) return;
			var start = typeof lastTemplateInput.selectionStart === 'number' ? lastTemplateInput.selectionStart : lastTemplateInput.value.length;
			var end = typeof lastTemplateInput.selectionEnd === 'number' ? lastTemplateInput.selectionEnd : lastTemplateInput.value.length;
			var val = lastTemplateInput.value || '';
			var prefix = start > 0 && val.charAt(start - 1) !== ' ' ? ' ' : '';
			lastTemplateInput.value = val.slice(0, start) + prefix + token + val.slice(end);
			var caret = start + prefix.length + token.length;
			lastTemplateInput.focus();
			if (typeof lastTemplateInput.setSelectionRange === 'function') {
				lastTemplateInput.setSelectionRange(caret, caret);
			}
			updateActiveTemplateHighlight();
		}

		refreshTokenDropdown = function () {
			while (tkMenu.firstChild) tkMenu.removeChild(tkMenu.firstChild);
			var qLow = (tkInput.value || '').trim().toLowerCase();
			var grouped = {};
			var order = [];

			tokenCatalogList.forEach(function (tk) {
				var hay = ((tk.label || '') + ' ' + (tk.token || '') + ' ' + (tk.sample || '') + ' ' + (tk.group || '')).toLowerCase();
				if (qLow && hay.indexOf(qLow) === -1) return;
				var g = tk.group || i18n.tokenGroup || 'Placeholders';
				if (!grouped[g]) {
					grouped[g] = [];
					order.push(g);
				}
				grouped[g].push(tk);
			});

			if (!order.length) {
				var empty = document.createElement('div');
				empty.className = 'filswc-bulky-status';
				empty.textContent = i18n.noOptionsMatch || 'No matching placeholders.';
				tkMenu.appendChild(empty);
				return;
			}

			order.forEach(function (gName) {
				var hdr = document.createElement('div');
				hdr.className = 'filswc-bulky-group-title';
				hdr.textContent = gName;
				tkMenu.appendChild(hdr);

				grouped[gName].forEach(function (tk) {
					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'filswc-bulky-option';

					var left = document.createElement('span');
					left.className = 'filswc-bulky-opt-main';

					var lbl = document.createElement('span');
					lbl.className = 'filswc-bulky-opt-label';
					lbl.textContent = tk.label || tk.token;
					left.appendChild(lbl);

					if (tk.sample) {
						var smp = document.createElement('span');
						smp.className = 'filswc-bulky-opt-meta';
						smp.textContent = tk.sample;
						left.appendChild(smp);
					}

					var codePill = document.createElement('code');
					codePill.className = 'filswc-token-code-pill';
					codePill.textContent = tk.token;

					btn.appendChild(left);
					btn.appendChild(codePill);
					btn.addEventListener('mousedown', function (e) {
						e.preventDefault();
						insertTokenIntoActive(tk.token);
						tkMenu.hidden = true;
					});
					tkMenu.appendChild(btn);
				});
			});
		};

		tkInput.addEventListener('focus', function () {
			refreshTokenDropdown();
			tkMenu.hidden = false;
		});
		tkInput.addEventListener('click', function (e) {
			e.stopPropagation();
			refreshTokenDropdown();
			tkMenu.hidden = false;
		});
		tkInput.addEventListener('input', function () {
			refreshTokenDropdown();
			tkMenu.hidden = false;
		});
		tkInput.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				tkMenu.hidden = true;
			}
		});
		document.addEventListener('click', function (e) {
			if (!tokenPickerMount.contains(e.target)) {
				tkMenu.hidden = true;
			}
		});
		updateActiveTemplateHighlight();
	}

	// 10. On-demand ACF / postmeta key discovery (updates Bulky selectors & Token Picker live).
	var btnDiscoverMeta = document.getElementById('filswc-btn-discover-meta');
	var discoverMetaStatus = document.getElementById('filswc-discover-meta-status');
	if (btnDiscoverMeta) {
		btnDiscoverMeta.addEventListener('click', function () {
			btnDiscoverMeta.disabled = true;
			if (discoverMetaStatus) {
				discoverMetaStatus.hidden = false;
				discoverMetaStatus.textContent = i18n.discoveringMeta || 'Sampling products...';
			}

			postAjax('filswc_discover_meta_keys', {})
				.then(function (resp) {
					var keys = resp && resp.success && resp.data && Array.isArray(resp.data.keys) ? resp.data.keys : [];
					if (!keys.length) {
						if (discoverMetaStatus) {
							discoverMetaStatus.textContent = i18n.discoverMetaEmpty || 'No public custom fields found in the sample.';
						}
						return;
					}

					var nextMetaOptions = keys.map(function (mk) {
						var smp = mk.sample ? (' · ' + (i18n.examplePrefix || 'e.g.:') + ' ' + mk.sample) : '';
						return {
							value: String(mk.key || ''),
							label: String(mk.label || mk.key || ''),
							meta: String(mk.key || '') + smp,
							group: String(mk.source || i18n.postMetaGroup || 'Post Meta')
						};
					});

					if (acfMetaSelector) {
						acfMetaSelector.setOptions(nextMetaOptions);
					}

					if (scopeSelector) {
						var baseScope = (selectorsCfg.scopeOptions || []).filter(function (o) {
							return String(o.value || '').indexOf('meta:') !== 0 || o.value === 'meta:__all__';
						});
						var metaScopeItems = nextMetaOptions.map(function (mo) {
							return {
								value: 'meta:' + mo.value,
								label: mo.label,
								meta: mo.meta,
								group: i18n.metaAcfGroup || 'Meta / ACF'
							};
						});
						scopeSelector.setOptions(baseScope.concat(metaScopeItems));
					}

					// Update Tab 2 token catalog with newly discovered meta tokens + samples.
					tokenCatalogList = tokenCatalogList.filter(function (tk) {
						return String(tk.token || '').indexOf('{meta:') !== 0;
					});
					nextMetaOptions.forEach(function (mo) {
						tokenCatalogList.push({
							token: '{meta:' + mo.value + '}',
							label: mo.label,
							group: i18n.metaAcfGroup || 'Meta / ACF',
							sample: mo.meta
						});
					});
					refreshTokenDropdown();

					if (discoverMetaStatus) {
						discoverMetaStatus.textContent = (i18n.discoverMetaDone || 'Fields detected from sample:') + ' ' + keys.length;
					}
				})
				.catch(function () {
					if (discoverMetaStatus) {
						discoverMetaStatus.textContent = i18n.discoverMetaError || 'Error while detecting custom fields.';
					}
				})
				.finally(function () {
					btnDiscoverMeta.disabled = false;
				});
		});
	}

	// 11. Tab 5 Analytics zero-results filter & quick jump to Tab 1 Synonyms.
	var analyticsFilterBtns = document.querySelectorAll('[data-filswc-analytics-filter]');
	var analyticsTables = document.querySelectorAll('.filswc-analytics-table');

	for (var af = 0; af < analyticsFilterBtns.length; af++) {
		analyticsFilterBtns[af].addEventListener('click', function () {
			var mode = this.getAttribute('data-filswc-analytics-filter') || 'all';
			for (var b = 0; b < analyticsFilterBtns.length; b++) {
				var active = analyticsFilterBtns[b] === this;
				analyticsFilterBtns[b].classList.toggle('button-primary', active);
				analyticsFilterBtns[b].classList.toggle('button-secondary', !active);
			}
			for (var tIdx = 0; tIdx < analyticsTables.length; tIdx++) {
				var tbl = analyticsTables[tIdx];
				var rows = tbl.querySelectorAll('tbody tr');
				var visibleCount = 0;
				for (var rIdx = 0; rIdx < rows.length; rIdx++) {
					var cnt = Number(rows[rIdx].getAttribute('data-results-count') || '0');
					var showRow = mode !== 'zero' || cnt === 0;
					rows[rIdx].style.display = showRow ? '' : 'none';
					if (showRow) visibleCount++;
				}
				var card = tbl.parentNode;
				var emptyMsg = card ? card.querySelector('.filswc-analytics-empty-msg') : null;
				if (emptyMsg) {
					emptyMsg.hidden = visibleCount > 0;
				}
			}
		});
	}

	var jumpSynonymsBtn = document.getElementById('filswc-jump-synonyms');
	if (jumpSynonymsBtn) {
		jumpSynonymsBtn.addEventListener('click', function () {
			switchTab('scope');
			var synBox = document.getElementById('filswc-synonyms');
			if (synBox) {
				synBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
				synBox.focus();
			}
		});
	}
})();
