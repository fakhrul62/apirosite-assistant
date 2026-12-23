(function () {
	'use strict';

	var state = JSON.parse(JSON.stringify(window.APIRASAdmin.settings || {}));
	var promptDefault = window.APIRASAdmin.prompt || '';

	function restUrl(path, params) {
		var base = new URL(window.APIRASAdmin.restUrl, window.location.origin);
		var queryIndex = path.indexOf('?');
		var cleanPath = queryIndex === -1 ? path : path.slice(0, queryIndex);
		var pathQuery = queryIndex === -1 ? '' : path.slice(queryIndex + 1);

		if (base.searchParams.has('rest_route')) {
			base.searchParams.set('rest_route', base.searchParams.get('rest_route').replace(/\/$/, '') + cleanPath);
		} else {
			base.pathname = base.pathname.replace(/\/$/, '') + cleanPath;
		}

		new URLSearchParams(pathQuery).forEach(function (value, key) {
			base.searchParams.set(key, value);
		});
		Object.keys(params || {}).forEach(function (key) {
			base.searchParams.set(key, params[key]);
		});
		return base.toString();
	}

	function api(path, options) {
		options = options || {};
		options.headers = Object.assign({ 'Content-Type': 'application/json', 'X-WP-Nonce': window.APIRASAdmin.nonce }, options.headers || {});
		return fetch(restUrl(path), options).then(function (response) {
			return response.json().then(function (json) {
				if (!response.ok) {
					throw new Error(json.message || 'Request failed');
				}
				return json;
			});
		});
	}

	function setStatus(el, text, type) {
		if (!el) return;
		el.textContent = text || '';
		el.className = 'apiras-inline-status' + (type ? ' is-' + type : '');
	}

	function escapeHtml(text) {
		var div = document.createElement('div');
		div.textContent = text == null ? '' : String(text);
		return div.innerHTML;
	}

	function escapeAttr(text) {
		return escapeHtml(text).replace(/"/g, '&quot;');
	}

	function setByPath(obj, path, value) {
		var parts = path.split('.');
		var last = parts.pop();
		var cursor = obj;
		parts.forEach(function (part) {
			cursor[part] = cursor[part] || {};
			cursor = cursor[part];
		});
		cursor[last] = value;
	}

	function formToSettings(form) {
		var next = JSON.parse(JSON.stringify(state));
		form.querySelectorAll('input, textarea, select').forEach(function (field) {
			if (!field.name) return;
			var value;
			if (field.type === 'checkbox') {
				value = field.checked;
			} else if (field.type === 'radio') {
				if (!field.checked) return;
				value = field.value === '1' ? true : field.value === '0' ? false : field.value;
			} else if (field.multiple) {
				value = Array.prototype.slice.call(field.selectedOptions).map(function (option) { return parseInt(option.value, 10); });
			} else {
				value = field.value;
			}
			setByPath(next, field.name, value);
		});
		return next;
	}

	function applySelectValues(root) {
		root.querySelectorAll('select').forEach(function (select) {
			var value = select.name.split('.').reduce(function (obj, key) { return obj && obj[key]; }, state);
			if (Array.isArray(value)) {
				Array.prototype.forEach.call(select.options, function (option) { option.selected = value.indexOf(parseInt(option.value, 10)) !== -1; });
			} else if (value !== undefined) {
				select.value = value;
			}
		});
	}

	function saveSettings(next, statusEl, successText) {
		return api('/settings', { method: 'POST', body: JSON.stringify(next) }).then(function (json) {
			state = json.settings;
			promptDefault = json.settings.system_prompt_preview || promptDefault;
			setStatus(statusEl, successText, 'success');
			return json;
		}).catch(function (error) {
			setStatus(statusEl, error.message, 'error');
		});
	}

	function initConfig() {
		var form = document.getElementById('apiras-settings-form');
		if (!form) return;
		applySelectValues(form);
		var cache = form.querySelector('[name="cache_enabled"]');
		var ttl = form.querySelector('[data-cache-ttl]');
		var override = document.getElementById('apiras-override-toggle');
		var prompt = document.getElementById('apiras-prompt-preview');

		// ── Provider card toggle ──
		[].slice.call(form.querySelectorAll('.apiras-provider-header input[type="checkbox"]')).forEach(function (cb) {
			cb.addEventListener('change', function () {
				var card = cb.closest('.apiras-provider-card');
				var body = card.querySelector('.apiras-provider-body');
				body.style.display = cb.checked ? '' : 'none';
				updateProviderStatus(card);
			});
		});

		function updateProviderStatus(card) {
			var provider = card.getAttribute('data-provider');
			var statusEl = document.getElementById(provider + '-status');
			if (!statusEl) return;
			var cb = card.querySelector('.apiras-provider-header input[type="checkbox"]');
			if (!cb.checked) { statusEl.innerHTML = '<span class="apiras-badge">Disabled</span>'; return; }
			if (provider === 'free') { statusEl.innerHTML = '<span class="apiras-badge apiras-badge-green">Active</span>'; return; }
			var keyMasked = card.querySelector('.apiras-note');
			var keyInput = card.querySelector('input[type="password"]');
			if (provider === 'google') {
				var hasKey = (keyMasked && keyMasked.textContent.indexOf('****') >= 0) || (keyInput && keyInput.value.length > 0);
				statusEl.innerHTML = hasKey ? '<span class="apiras-badge apiras-badge-green">Active</span>' : '<span class="apiras-badge apiras-badge-yellow">No key set</span>';
			}
			if (provider === 'custom') {
				var urlInput = card.querySelector('input[type="url"]');
				var hasKey = (keyMasked && keyMasked.textContent.indexOf('****') >= 0) || (keyInput && keyInput.value.length > 0);
				var hasUrl = urlInput && urlInput.value.length > 0;
				statusEl.innerHTML = (hasKey && hasUrl) ? '<span class="apiras-badge apiras-badge-green">Active</span>' : '<span class="apiras-badge apiras-badge-yellow">Incomplete</span>';
			}
		}

		form.addEventListener('input', function (e) {
			var card = e.target.closest('.apiras-provider-card');
			if (card) updateProviderStatus(card);
		});

		// ── Test Key buttons ──
		[].slice.call(form.querySelectorAll('.apiras-test-key')).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var provider = btn.getAttribute('data-provider');
				var status = document.getElementById(provider + '-key-status');
				btn.disabled = true;
				btn.textContent = 'Testing...';
				setStatus(status, '', '');
				var payload = formToSettings(form);
				api('/test-key/' + provider, { method: 'POST', body: JSON.stringify(payload) }).then(function (json) {
					btn.disabled = false;
					btn.textContent = 'Test Key';
					setStatus(status, json.message || 'OK', 'success');
					// Update status badge
					var card = btn.closest('.apiras-provider-card');
					card.querySelector('.apiras-provider-header input[type="checkbox"]').checked = true;
					if (card.querySelector('.apiras-provider-body')) card.querySelector('.apiras-provider-body').style.display = '';
					updateProviderStatus(card);
				}).catch(function (error) {
					btn.disabled = false;
					btn.textContent = 'Test Key';
					setStatus(status, error.message || 'Connection failed', 'error');
				});
			});
		});

		// ── Password toggles ──
		[].slice.call(form.querySelectorAll('[data-toggle-password]')).forEach(function (btn) {
			btn.addEventListener('click', function () {
				var input = btn.parentNode.querySelector('input[type="password"], input[type="text"]');
				if (input) input.type = input.type === 'password' ? 'text' : 'password';
			});
		});

		function sync() {
			ttl.hidden = !cache.checked;
			prompt.readOnly = !override.checked;
			if (!override.checked) prompt.value = promptDefault;
		}
		cache.addEventListener('change', sync);
		override.addEventListener('change', sync);

		// ── Save ──
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var next = formToSettings(form);
			if (!override.checked) next.system_prompt_override = '';
			var btn = form.querySelector('button[type="submit"]');
			btn.disabled = true;
			btn.textContent = 'Saving...';
			saveSettings(next, document.getElementById('apiras-save-status'), 'Configuration saved.').then(function (json) {
				btn.disabled = false;
				btn.textContent = 'Save Configuration';
				sync();
				if (json) {
					var status = document.getElementById('apiras-save-status');
					setStatus(status, 'Configuration saved!', 'success');
				}
			}).catch(function () {
				btn.disabled = false;
				btn.textContent = 'Save Configuration';
			});
		});
		sync();
	}

	function icon() {
		return window.APIRASAdmin.chatIcon || '';
	}

	function initKnowledge() {
		var table = document.getElementById('apiras-knowledge-table');
		if (!table) return;
		var page = 1;
		function badge(text, color) {
			return '<span class="apiras-badge apiras-badge-' + color + '">' + text + '</span>';
		}
		function load() {
			table.innerHTML = '<p>Loading...</p>';
			api('/knowledge?page=' + page + '&per_page=20', { method: 'GET', headers: { 'X-WP-Nonce': window.APIRASAdmin.nonce } }).then(function (json) {
				if (!json.items.length) {
					table.innerHTML = '<div class="apiras-empty">' + icon() + '<span>No content indexed yet. Run a crawl to get started.</span></div>';
					return;
				}
				var rows = json.items.map(function (item) {
					return '<tr data-id="' + item.id + '"><td>' + badge(escapeHtml(item.type), 'green') + '</td><td>' + escapeHtml(item.title) + '</td><td>' + escapeHtml(item.last_synced) + '</td><td>' + (item.is_stale ? badge('Stale', 'yellow') : badge('Synced', 'green')) + '</td><td class="apiras-actions"><button class="apiras-link-button" data-edit>Edit</button>' + (item.is_stale ? '<button class="apiras-link-button" data-resync>Re-sync</button>' : '') + '<button class="apiras-link-button" data-delete>Delete</button></td></tr><tr class="apiras-edit-row" data-edit-row="' + item.id + '" hidden><td colspan="5"><textarea>' + escapeHtml(item.content) + '</textarea><div class="apiras-actions"><button class="apiras-button apiras-button-primary" data-save>Edit Save</button><button class="apiras-button apiras-button-secondary" data-cancel>Cancel</button></div></td></tr>';
				}).join('');
				table.innerHTML = (json.warning ? '<div class="apiras-inline-status is-error">' + escapeHtml(json.warning) + '</div>' : '') + '<table class="apiras-table"><thead><tr><th>Type</th><th>Title</th><th>Last Synced</th><th>Status</th><th>Actions</th></tr></thead><tbody>' + rows + '</tbody></table><div class="apiras-pagination"><button class="apiras-button apiras-button-secondary" data-prev>Previous</button><span>Page ' + json.page + ' of ' + Math.max(1, json.total_pages) + '</span><button class="apiras-button apiras-button-secondary" data-next>Next</button></div>';
				table.querySelector('[data-prev]').disabled = page <= 1;
				table.querySelector('[data-next]').disabled = page >= json.total_pages;
			});
		}
		table.addEventListener('click', function (event) {
			var btn = event.target.closest('button');
			if (!btn) return;
			var row = event.target.closest('tr');
			var id = row ? row.getAttribute('data-id') : null;
			if (btn.hasAttribute('data-prev')) { page--; load(); }
			if (btn.hasAttribute('data-next')) { page++; load(); }
			if (btn.hasAttribute('data-edit')) { table.querySelector('[data-edit-row="' + id + '"]').hidden = false; }
			if (btn.hasAttribute('data-cancel')) { event.target.closest('.apiras-edit-row').hidden = true; }
			if (btn.hasAttribute('data-save')) {
				var editRow = event.target.closest('.apiras-edit-row');
				api('/knowledge/' + editRow.getAttribute('data-edit-row'), { method: 'PUT', body: JSON.stringify({ content: editRow.querySelector('textarea').value }) }).then(load);
			}
			if (btn.hasAttribute('data-delete') && id) api('/knowledge/' + id, { method: 'DELETE' }).then(load);
			if (btn.hasAttribute('data-resync') && id) api('/knowledge/' + id + '/resync', { method: 'POST' }).then(load);
		});
		document.getElementById('apiras-refresh-knowledge').addEventListener('click', load);
		var customForm = document.getElementById('apiras-custom-knowledge-form');
		if (customForm) {
			customForm.addEventListener('submit', function (event) {
				event.preventDefault();
				var status = document.getElementById('apiras-custom-knowledge-status');
				setStatus(status, 'Adding knowledge...', '');
				api('/knowledge', { method: 'POST', body: JSON.stringify(formToSettings(customForm)) }).then(function () {
					customForm.reset();
					setStatus(status, 'Knowledge added.', 'success');
					load();
				}).catch(function (error) {
					setStatus(status, error.message, 'error');
				});
			});
		}
		var bulkPaste = document.getElementById('apiras-bulk-paste');
		var bulkCsv = document.getElementById('apiras-bulk-csv');
		var bulkJson = document.getElementById('apiras-bulk-json');
		var bulkSubmit = document.getElementById('apiras-bulk-submit');
		var bulkStatus = document.getElementById('apiras-bulk-status');
		if (bulkSubmit) {
			document.querySelectorAll('.apiras-bulk-tab').forEach(function (tab) {
				tab.addEventListener('click', function () {
					document.querySelectorAll('.apiras-bulk-tab').forEach(function (t) { t.classList.remove('active'); });
					document.querySelectorAll('.apiras-bulk-panel').forEach(function (p) { p.classList.remove('active'); });
					tab.classList.add('active');
					document.querySelector('[data-panel="' + tab.getAttribute('data-tab') + '"]').classList.add('active');
				});
			});
			if (bulkPaste) {
				bulkPaste.addEventListener('input', function () {
					bulkSubmit.disabled = bulkPaste.value.trim().length === 0;
				});
			}
			if (bulkCsv) {
				var csvFileName = document.getElementById('apiras-csv-file-name');
				bulkCsv.addEventListener('change', function () {
					bulkSubmit.disabled = !bulkCsv.files.length;
					if (csvFileName) csvFileName.textContent = bulkCsv.files.length ? bulkCsv.files[0].name : 'No file chosen';
				});
			}
			if (bulkJson) {
				var jsonFileName = document.getElementById('apiras-json-file-name');
				bulkJson.addEventListener('change', function () {
					bulkSubmit.disabled = !bulkJson.files.length;
					if (jsonFileName) jsonFileName.textContent = bulkJson.files.length ? bulkJson.files[0].name : 'No file chosen';
				});
			}
			function parseCsv(text) {
				var lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
				var items = [];
				var startLine = lines.length > 0 && /^["']?(title|question)["']?\s*[,\t]/i.test(lines[0].trim()) ? 1 : 0;
				for (var i = startLine; i < lines.length; i++) {
					var line = lines[i].trim();
					if (!line) continue;
					var fields = [];
					var current = '';
					var inQuotes = false;
					for (var j = 0; j < line.length; j++) {
						var ch = line[j];
						if (ch === '"') { inQuotes = !inQuotes; }
						else if ((ch === ',' || ch === '\t') && !inQuotes) { fields.push(current.trim()); current = ''; }
						else { current += ch; }
					}
					fields.push(current.trim());
					if (fields.length >= 2 && fields[0] && fields[1]) {
						items.push({ title: fields[0], content: fields.slice(1).join(', ') });
					}
				}
				return items;
			}
			bulkSubmit.addEventListener('click', function () {
				var activePanel = document.querySelector('.apiras-bulk-panel.active');
				var activeTab = activePanel ? activePanel.getAttribute('data-panel') : 'paste';
				var items = [];
				if (activeTab === 'paste' && bulkPaste) {
					var lines = bulkPaste.value.split('\n');
					lines.forEach(function (line) {
						var trimmed = line.trim();
						if (!trimmed) return;
						var parts = trimmed.split('|||');
						if (parts.length >= 2 && parts[0].trim() && parts.slice(1).join('|||').trim()) {
							items.push({ title: parts[0].trim(), content: parts.slice(1).join('|||').trim() });
						}
					});
				} else if (activeTab === 'csv' && bulkCsv && bulkCsv.files.length) {
					var reader = new FileReader();
					reader.onload = function (e) {
						items = parseCsv(e.target.result);
						submitBulk(items);
					};
					reader.readAsText(bulkCsv.files[0]);
					return;
				} else if (activeTab === 'json' && bulkJson && bulkJson.files.length) {
					var jsonReader = new FileReader();
					jsonReader.onload = function (e) {
						try {
							var parsed = JSON.parse(e.target.result);
							if (Array.isArray(parsed)) {
								items = parsed.filter(function (item) { return item.title && item.content; }).map(function (item) { return { title: String(item.title).trim(), content: String(item.content).trim() }; });
							}
							submitBulk(items);
						} catch (err) {
							setStatus(bulkStatus, 'Invalid JSON file.', 'error');
						}
					};
					jsonReader.readAsText(bulkJson.files[0]);
					return;
				}
				submitBulk(items);
			});
			function submitBulk(items) {
				if (!items.length) {
					setStatus(bulkStatus, 'No valid items found.', 'error');
					return;
				}
				bulkSubmit.disabled = true;
				bulkSubmit.textContent = 'Adding...';
				setStatus(bulkStatus, 'Adding ' + items.length + ' items...', '');
				api('/knowledge/bulk', { method: 'POST', body: JSON.stringify({ items: items }) }).then(function (result) {
					bulkSubmit.disabled = false;
					bulkSubmit.textContent = 'Bulk Add Knowledge';
					if (bulkPaste) bulkPaste.value = '';
					if (bulkCsv) bulkCsv.value = '';
					if (bulkJson) bulkJson.value = '';
					setStatus(bulkStatus, 'Done! Added: ' + result.added + ', Failed: ' + result.failed, 'success');
					load();
				}).catch(function (error) {
					bulkSubmit.disabled = false;
					bulkSubmit.textContent = 'Bulk Add Knowledge';
					setStatus(bulkStatus, error.message, 'error');
				});
			}
		}
		load();
		loadStatus();
		initCrawl(function () { load(); loadStatus(); });
	}

	function formatDate(mysqlDate) {
		if (!mysqlDate) return '';
		var d = new Date(mysqlDate.replace(' ', 'T') + 'Z');
		if (isNaN(d.getTime())) return mysqlDate;
		return d.toLocaleString();
	}

	function loadStatus() {
		var summary = document.getElementById('apiras-status-summary');
		if (!summary) return;
		api('/knowledge/status', { method: 'GET' }).then(function (json) {
			var crawlRow = document.getElementById('apiras-crawl-summary-row');
			var trainRow = document.getElementById('apiras-train-summary-row');
			var staleBanner = document.getElementById('apiras-stale-banner');
			var trainError = document.getElementById('apiras-last-train-error');
			var any = false;
			if (json.last_crawled_at) {
				any = true;
				crawlRow.hidden = false;
				document.getElementById('apiras-last-crawled-at').textContent = formatDate(json.last_crawled_at);
				document.getElementById('apiras-last-crawled-counts').textContent = '(' + json.last_crawl_count + ' indexed, ' + json.last_crawl_skipped + ' skipped)';
			}
			if (json.last_trained_at) {
				any = true;
				trainRow.hidden = false;
				document.getElementById('apiras-last-trained-at').textContent = formatDate(json.last_trained_at);
				document.getElementById('apiras-last-trained-counts').textContent = '(' + json.last_train_embeddings + ' semantic chunks indexed)';
			}
			if (json.last_train_status === 'error' && json.last_train_message) {
				any = true;
				trainError.hidden = false;
				trainError.textContent = json.last_train_message;
			} else {
				trainError.hidden = true;
			}
			if (json.stale_count > 0) {
				any = true;
				staleBanner.hidden = false;
				staleBanner.textContent = json.stale_count + ' item(s) are out of date since the last crawl. Re-crawl to refresh them.';
			} else {
				staleBanner.hidden = true;
			}
			summary.hidden = !any;
		});
	}

	function initCrawl(afterDone) {
		var button = document.getElementById('apiras-start-crawl');
		var trainButton = document.getElementById('apiras-start-train');
		if (!button && !trainButton) return;
		var progress = document.querySelector('.apiras-progress');
		var bar = progress.querySelector('span');
		var log = document.getElementById('apiras-crawl-log');
		var status = document.getElementById('apiras-crawl-status');
		function runStream(trigger, endpoint, workingText, completeHandler) {
			button.disabled = true;
			if (trainButton) trainButton.disabled = true;
			progress.hidden = false;
			progress.classList.add('is-indeterminate');
			bar.style.width = '0%';
			log.hidden = false;
			log.innerHTML = '';
			setStatus(status, workingText, '');
			fetch(restUrl(endpoint, { _wpnonce: window.APIRASAdmin.nonce }), { method: 'POST', headers: { 'X-WP-Nonce': window.APIRASAdmin.nonce } }).then(function (response) {
				var reader = response.body.getReader();
				var decoder = new TextDecoder();
				var buffer = '';
				function read() {
					return reader.read().then(function (result) {
						if (result.done) return;
						buffer += decoder.decode(result.value, { stream: true });
						buffer.split('\n\n').slice(0, -1).forEach(function (chunk) {
							var line = chunk.replace(/^data:\s*/, '');
							if (!line) return;
							var item = JSON.parse(line);
							if (item.progress) {
								progress.classList.remove('is-indeterminate');
								bar.style.width = item.progress + '%';
							}
							if (item.title) {
								log.insertAdjacentHTML('beforeend', '<div class="apiras-log-line">' + icon() + '<span>' + escapeHtml(item.type) + ': ' + escapeHtml(item.title) + '</span>' + '<span class="apiras-badge apiras-badge-' + (item.status === 'error' ? 'red' : item.status === 'skipped' ? 'yellow' : 'green') + '">' + escapeHtml(item.status) + '</span></div>');
								log.scrollTop = log.scrollHeight;
							} else if (item.message) {
								log.insertAdjacentHTML('beforeend', '<div class="apiras-log-line">' + icon() + '<span>' + escapeHtml(item.message) + '</span>' + '<span class="apiras-badge apiras-badge-' + (item.status === 'error' || item.status === 'embedding_error' ? 'red' : item.status === 'embeddings_skipped' ? 'yellow' : 'green') + '">' + escapeHtml(item.status) + '</span></div>');
								log.scrollTop = log.scrollHeight;
							}
							if (item.status === 'complete') {
								completeHandler(item);
							}
						});
						buffer = buffer.split('\n\n').pop();
						return read();
					});
				}
				return read();
			}).catch(function (error) {
				setStatus(status, error.message, 'error');
			}).finally(function () {
				button.disabled = false;
				if (trainButton) trainButton.disabled = false;
			});
		}
		if (button) {
			button.addEventListener('click', function () {
				button.disabled = true;
				button.innerHTML = 'Crawling...';
				runStream(button, '/crawl/start', 'Crawling...', function (item) {
					setStatus(status, 'Crawl complete. ' + item.count + ' items indexed, ' + (item.skipped || 0) + ' skipped.', 'success');
					button.innerHTML = 'Crawl Site';
					afterDone();
				});
			});
		}
		if (trainButton) {
			trainButton.addEventListener('click', function () {
				trainButton.disabled = true;
				trainButton.innerHTML = 'Training...';
				runStream(trainButton, '/train/start', 'Training site...', function (item) {
					setStatus(status, 'Training complete. Summary saved. ' + (item.embeddings || 0) + ' semantic chunks indexed.', 'success');
					trainButton.innerHTML = 'Train Site';
					afterDone();
				});
			});
		}
	}

	function previewSettings(form) {
		return formToSettings(form).widget || {};
	}

	function renderPreview(form) {
		var target = document.getElementById('apiras-widget-preview');
		if (!target) return;
		var w = previewSettings(form);
		var avatar = w.bot_avatar_url ? '<img class="apiras-preview-avatar" src="' + escapeAttr(w.bot_avatar_url) + '" alt="">' : '<span class="apiras-preview-avatar"></span>';
		var bubbleIcon = w.bubble_icon === 'custom' && w.bubble_icon_url ? '<img src="' + escapeAttr(w.bubble_icon_url) + '" alt="">' : window.APIRASAdmin.chatIcon;
		target.innerHTML = '<div class="apiras-preview-root" style="--bubble:' + escapeAttr(w.bubble_color) + ';--window-bg:' + escapeAttr(w.window_bg) + ';--header-bg:' + escapeAttr(w.header_bg) + ';--header-text:' + escapeAttr(w.header_text_color) + ';--user-bg:' + escapeAttr(w.user_msg_bg) + ';--user-text:' + escapeAttr(w.user_msg_color) + ';--bot-bg:' + escapeAttr(w.bot_msg_bg) + ';--bot-text:' + escapeAttr(w.bot_msg_color) + ';--radius:' + parseInt(w.border_radius || 0, 10) + 'px;--width:' + parseInt(w.window_width || 360, 10) + 'px;--height:' + parseInt(w.window_height || 520, 10) + 'px;--shadow:' + (w.shadow ? '0 18px 60px rgba(0,0,0,.18)' : 'none') + ';font-size:' + parseInt(w.font_size || 14, 10) + 'px;font-family:' + escapeAttr(w.font_family) + '"><div class="apiras-preview-window"><div class="apiras-preview-header">' + avatar + '<span class="apiras-preview-name">' + escapeHtml(w.bot_name) + '</span><button class="apiras-preview-close">' + window.APIRASAdmin.xIcon + '</button></div><div class="apiras-preview-messages"><div class="apiras-preview-msg bot">' + escapeHtml(w.welcome_message) + '</div><div class="apiras-preview-msg user">Can you help me?</div><div class="apiras-preview-msg bot">Yes, I can help with questions about this site.</div></div><div class="apiras-preview-input"><span>' + escapeHtml(w.input_placeholder) + '</span><button class="apiras-preview-send">' + window.APIRASAdmin.sendIcon + '</button></div></div><button class="apiras-preview-bubble">' + bubbleIcon + '</button></div>';
	}

	function initMedia(root) {
		root.addEventListener('click', function (event) {
			var btn = event.target.closest('[data-media-target]');
			if (!btn || !window.wp || !window.wp.media) return;
			var frame = window.wp.media({ title: 'Select image', multiple: false, library: { type: 'image' } });
			frame.on('select', function () {
				var file = frame.state().get('selection').first().toJSON();
				var input = root.querySelector('[name="' + btn.getAttribute('data-media-target') + '"]');
				if (input) {
					input.value = file.url;
					input.dispatchEvent(new Event('input', { bubbles: true }));
				}
			});
			frame.open();
		});
	}

	function initDesigner() {
		var form = document.getElementById('apiras-widget-form');
		if (!form) return;
		applySelectValues(form);
		initMedia(form);
		form.addEventListener('input', function () { renderPreview(form); });
		form.addEventListener('change', function () { renderPreview(form); });
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			saveSettings(formToSettings(form), document.getElementById('apiras-widget-status'), 'Widget saved.');
		});
		renderPreview(form);
	}

	function initPlacement() {
		var form = document.getElementById('apiras-placement-form');
		if (!form) return;
		applySelectValues(form);
		function sync() {
			var shortcode = form.querySelector('[name="widget.shortcode_mode"][value="1"]').checked;
			var position = form.querySelector('[name="widget.position"]').value;
			form.querySelector('[data-floating-controls]').hidden = shortcode;
			form.querySelector('[data-custom-position]').hidden = position !== 'custom' || shortcode;
		}
		form.addEventListener('change', sync);
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			saveSettings(formToSettings(form), document.getElementById('apiras-placement-status'), 'Placement saved.');
		});
		document.getElementById('apiras-copy-shortcode').addEventListener('click', function () {
			navigator.clipboard.writeText('[apiras]');
			this.textContent = 'Copied: [apiras]';
		});
		sync();
	}

	function initSetup() {
		var publishBtn = document.getElementById('apiras-publish-btn');
		var unpublishBtn = document.getElementById('apiras-unpublish-btn');
		var statusEl = document.getElementById('apiras-publish-status');
		function setPublished(published) {
			if (published) {
				if (publishBtn) publishBtn.hidden = true;
				if (unpublishBtn) unpublishBtn.hidden = false;
				setStatus(statusEl, 'Chat assistant is live on your site.', 'success');
			} else {
				if (publishBtn) publishBtn.hidden = false;
				if (unpublishBtn) unpublishBtn.hidden = true;
				setStatus(statusEl, '', '');
			}
		}
		if (publishBtn) {
			publishBtn.addEventListener('click', function () {
				publishBtn.disabled = true;
				publishBtn.textContent = 'Publishing...';
				api('/publish', { method: 'POST', body: JSON.stringify({ published: true }) }).then(function (result) {
					publishBtn.disabled = false;
					publishBtn.textContent = 'Publish & Go Live';
					setPublished(true);
					window.location.reload();
				}).catch(function (error) {
					publishBtn.disabled = false;
					publishBtn.textContent = 'Publish & Go Live';
					setStatus(statusEl, error.message, 'error');
				});
			});
		}
		if (unpublishBtn) {
			unpublishBtn.addEventListener('click', function () {
				if (!confirm('Unpublish the chat assistant? It will be removed from your site until you publish again.')) return;
				unpublishBtn.disabled = true;
				unpublishBtn.textContent = 'Unpublishing...';
				api('/publish', { method: 'POST', body: JSON.stringify({ published: false }) }).then(function (result) {
					unpublishBtn.disabled = false;
					unpublishBtn.textContent = 'Unpublish';
					setPublished(false);
					window.location.reload();
				}).catch(function (error) {
					unpublishBtn.disabled = false;
					unpublishBtn.textContent = 'Unpublish';
					setStatus(statusEl, error.message, 'error');
				});
			});
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		initConfig();
		initKnowledge();
		initDesigner();
		initPlacement();
		initSetup();
	});
}());
