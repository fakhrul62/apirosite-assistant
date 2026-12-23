(function () {
	'use strict';

	var STORAGE_KEY = 'apiras_chat';

	function decodeConfig(root) {
		try {
			return JSON.parse(atob(root.getAttribute('data-config') || 'e30='));
		} catch (error) {
			return {};
		}
	}

	function getSavedHistory() {
		try {
			var data = localStorage.getItem(STORAGE_KEY);
			return data ? JSON.parse(data) : [];
		} catch (e) { return []; }
	}

	function saveHistory(history) {
		try {
			localStorage.setItem(STORAGE_KEY, JSON.stringify(history));
		} catch (e) {}
	}

	function clearHistory() {
		try {
			localStorage.removeItem(STORAGE_KEY);
		} catch (e) {}
	}

	function textMessage(role, text) {
		var el = document.createElement('div');
		el.className = 'apiras-message ' + role;
		el.textContent = text;
		return el;
	}

	function init(root) {
		var config = decodeConfig(root);
		var bubble = root.querySelector('#apiras-bubble');
		var win = root.querySelector('#apiras-window');
		var close = root.querySelector('.apiras-close');
		var messages = root.querySelector('#apiras-messages');
		var input = root.querySelector('#apiras-input');
		var send = root.querySelector('#apiras-send');
		var history = getSavedHistory();

		function open() {
			root.classList.add('is-open');
			win.setAttribute('aria-hidden', 'false');
			input.focus();
		}
		function closeWindow() {
			root.classList.remove('is-open');
			win.setAttribute('aria-hidden', 'true');
		}
		function scroll() {
			messages.scrollTop = messages.scrollHeight;
		}
		function add(role, text, persist) {
			messages.appendChild(textMessage(role, text));
			if (persist !== false && (role === 'user' || role === 'model')) {
				history.push({ role: role, text: text });
				history = history.slice(-20);
				saveHistory(history);
			}
			scroll();
		}
		function restoreHistory() {
			messages.innerHTML = '';
			history.forEach(function (msg) {
				messages.appendChild(textMessage(msg.role, msg.text));
			});
			scroll();
		}
		function typing() {
			var el = document.createElement('div');
			el.className = 'apiras-message model';
			el.setAttribute('data-typing', '1');
			el.innerHTML = '<span class="apiras-typing"><span></span><span></span><span></span></span>';
			messages.appendChild(el);
			scroll();
			return el;
		}
		function autoresize() {
			input.style.height = 'auto';
			input.style.height = Math.min(input.scrollHeight, 112) + 'px';
		}
		function sendMessage() {
			var message = input.value.trim();
			if (!message || send.disabled) {
				return;
			}
			add('user', message);
			input.value = '';
			autoresize();
			send.disabled = true;
			var indicator = typing();
			fetch(config.rest_url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce || '' },
				body: JSON.stringify({ message: message, conversation: history.slice(0, -1) })
			}).then(function (response) {
				return response.json().then(function (json) {
					if (!response.ok) {
						throw new Error(json.message || 'Request failed');
					}
					return json;
				});
			}).then(function (json) {
				indicator.remove();
				add('model', json.response || '', true);
			}).catch(function () {
				indicator.remove();
				messages.appendChild(textMessage('error', 'Something went wrong. Please try again in a moment.'));
				scroll();
			}).finally(function () {
				send.disabled = false;
				input.focus();
			});
		}

		// Restore previous chat history
		if (history.length > 0) {
			restoreHistory();
		} else if (config.welcome_message) {
			add('model', config.welcome_message, true);
		}

		if (root.classList.contains('apiras-inline')) {
			open();
		}
		bubble.addEventListener('click', function () { root.classList.contains('is-open') ? closeWindow() : open(); });
		close.addEventListener('click', closeWindow);
		send.addEventListener('click', sendMessage);
		input.addEventListener('input', autoresize);
		input.addEventListener('keydown', function (event) {
			if (event.key === 'Enter' && !event.shiftKey) {
				event.preventDefault();
				sendMessage();
			}
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('#apiras-root').forEach(init);
	});
}());