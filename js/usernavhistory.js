/**
 * History bar: hides the oldest elements (on the left) when space is missing, opens the panel and the menus of tabs.
 * Loaded right after the bar, see ActionsUserNavHistory::getBarHtml()
 */
(function () {
	'use strict';

	const bar = document.querySelector('.usernavhistory');
	if (!bar || bar.classList.contains('usernavhistory--ready')) {
		return;
	}

	const list = bar.querySelector('.usernavhistory__list');
	let items = Array.from(list.children);
	const more = bar.querySelector('.usernavhistory__more');
	const panel = bar.querySelector('.usernavhistory__panel');
	const close = bar.querySelector('.usernavhistory__close');
	// Each button opens the block named by its aria-controls: the panel or a menu of tabs
	const toggles = Array.from(bar.querySelectorAll('button[aria-controls]'));
	let opened = null;

	const texts = JSON.parse(panel.dataset.texts);
	const search = panel.querySelector('.usernavhistory__search');
	const type = panel.querySelector('.usernavhistory__type');
	const scroll = panel.querySelector('.usernavhistory__scroll');
	const rows = panel.querySelector('.usernavhistory__rows');
	const message = panel.querySelector('.usernavhistory__message');
	const retry = panel.querySelector('.usernavhistory__retry');
	const reset = panel.querySelector('.usernavhistory__reset');
	const loadMore = panel.querySelector('.usernavhistory__loadmore');
	const clearButton = panel.querySelector('.usernavhistory__clear');
	const confirmBox = panel.querySelector('.usernavhistory__confirm');
	const confirmError = panel.querySelector('.usernavhistory__confirmerror');
	const doClear = panel.querySelector('.usernavhistory__doclear');
	let loaded = false; // True once the panel has been loaded
	let request = null; // Request in progress
	let searchTimer = 0;
	let retryMore = false;
	let cursor = ''; // Position of the next page
	let lastDay = ''; // Day of the last row, its title is not repeated by the next page

	/**
	 * Show as many elements as possible, whole, the most recent first. The last one always stays.
	 */
	function fit() {
		items.forEach(function (item) {
			item.hidden = false;
		});
		more.hidden = true;

		let hiddenCount = 0;
		if (!items.length) {
			return;
		}
		// The last element can shrink: compare its natural width too, to hide older elements before shortening it
		const last = items[items.length - 1];
		last.style.flexShrink = '0';
		while (hiddenCount < items.length - 1 && list.scrollWidth > list.clientWidth) {
			items[hiddenCount].hidden = true;
			hiddenCount++;
			more.textContent = '+' + hiddenCount;
			more.hidden = false;
		}
		last.style.flexShrink = '';
	}

	/**
	 * Show a message in place of the rows, or after them
	 *
	 * @param {string} text Text, empty to hide the message
	 * @param {HTMLElement|null} button Button to show under it
	 */
	function showMessage(text, button) {
		message.querySelector('p').textContent = text;
		message.hidden = text === '';
		retry.hidden = button !== retry;
		reset.hidden = button !== reset;
	}

	/**
	 * Load the history
	 *
	 * @param {boolean} next True to add the next page, false to start again with the current filters
	 */
	function load(next) {
		clearTimeout(searchTimer);
		if (request) {
			request.abort(); // Only the answer of the last filters matters
		}
		const current = request = new AbortController();
		const filtered = search.value.trim() !== '' || type.value !== '';
		const params = new URLSearchParams({search: search.value.trim(), element: type.value});
		if (next) {
			params.set('cursor', cursor);
			params.set('lastday', lastDay);
		}

		loaded = true;
		showMessage('', null);
		loadMore.disabled = true;
		rows.setAttribute('aria-busy', 'true');
		rows.setAttribute('aria-label', texts.loading);
		if (!rows.querySelector('.usernavhistory__row')) {
			rows.innerHTML = '<div class="usernavhistory__skeleton"></div>'.repeat(6);
		}

		fetch(panel.dataset.url + '?' + params.toString(), {
			credentials: 'same-origin',
			headers: {Accept: 'application/json'},
			signal: current.signal
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('HTTP ' + response.status);
			}
			return response.json(); // Fails on the login page, if the session is over
		}).then(function (data) {
			const previousCount = next ? rows.querySelectorAll('.usernavhistory__row').length : 0;
			if (next) {
				rows.insertAdjacentHTML('beforeend', data.html);
			} else {
				rows.innerHTML = data.html;
				scroll.scrollTop = 0;
				fillTypes(data.elements);
			}
			cursor = data.cursor;
			lastDay = data.lastday;
			markCurrent();

			const all = rows.querySelectorAll('.usernavhistory__row');
			loadMore.hidden = !cursor;
			if (!filtered) {
				clearButton.hidden = !all.length && !cursor;
			}
			if (!all.length && !cursor) {
				showMessage(filtered ? texts.emptySearch : texts.empty, filtered ? reset : null);
			}
			// The button may be gone: continue the keyboard navigation on the first new row
			if (next && all[previousCount]) {
				all[previousCount].querySelector('a').focus({preventScroll: true});
			}
			end();
		}).catch(function (error) {
			if (error.name === 'AbortError') {
				return; // Replaced by a more recent request
			}
			if (!next) {
				rows.innerHTML = '';
				loadMore.hidden = true;
				loaded = false; // Try again at the next opening too
			}
			retryMore = next;
			showMessage(texts.error, retry);
			end();
		});

		function end() {
			request = null;
			loadMore.disabled = false;
			rows.removeAttribute('aria-busy');
			rows.removeAttribute('aria-label');
		}
	}

	/**
	 * Fill the list of types, without losing the selected one
	 *
	 * @param {Array} elements Types: code and label
	 */
	function fillTypes(elements) {
		const selected = type.value;
		while (type.options.length > 1) {
			type.remove(1);
		}
		elements.forEach(function (element) {
			type.add(new Option(element.label, element.code));
		});
		type.value = selected;
		if (type.selectedIndex < 0) {
			type.value = '';
		}
	}

	/**
	 * Mark the rows of the object of the current page
	 */
	function markCurrent() {
		const current = list.querySelector('[aria-current]');
		if (!current) {
			return;
		}
		rows.querySelectorAll('.usernavhistory__row').forEach(function (row) {
			if (row.dataset.key === current.dataset.key) {
				row.setAttribute('aria-current', 'page');
			}
		});
	}

	/**
	 * Delete the history, after the confirmation
	 */
	function clearHistory() {
		const token = document.querySelector('meta[name=anti-csrf-currenttoken]');
		doClear.disabled = true;
		confirmError.hidden = true;
		fetch(panel.dataset.url, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams({action: 'clear', token: token ? token.content : ''})
		}).then(function (response) {
			if (!response.ok) {
				throw new Error('HTTP ' + response.status);
			}
			return response.json();
		}).then(function (data) {
			// With a token no longer valid, Dolibarr drops the action but answers without error
			if (!data.cleared) {
				throw new Error('Not cleared');
			}
			confirmBox.close();
			// Only the object of the current page stays in the bar
			items.forEach(function (item) {
				const tabs = item.querySelector('.usernavhistory__tabstoggle');
				if (tabs) {
					document.getElementById(tabs.getAttribute('aria-controls')).remove();
					tabs.remove();
				}
				if (!item.hasAttribute('aria-current')) {
					item.remove();
				}
			});
			items = Array.from(list.children);
			fit();
			search.value = '';
			type.value = '';
			rows.innerHTML = '';
			panel.focus({preventScroll: true});
			load(false);
		}).catch(function () {
			confirmError.textContent = texts.clearError;
			confirmError.hidden = false;
		}).then(function () {
			doClear.disabled = false;
		});
	}

	/**
	 * Close the opened block
	 *
	 * @param {boolean} giveFocusBack True to put the focus back on its button
	 */
	function closeOpened(giveFocusBack) {
		if (!opened) {
			return;
		}
		const toggle = opened.toggle;
		opened.block.hidden = true;
		toggle.setAttribute('aria-expanded', 'false');
		opened = null;
		if (giveFocusBack) {
			toggle.focus({preventScroll: true});
		}
	}

	/**
	 * Open the block of a button
	 *
	 * @param {HTMLElement} toggle Button
	 */
	function openBlock(toggle) {
		closeOpened(false);
		const block = document.getElementById(toggle.getAttribute('aria-controls'));
		block.hidden = false;
		toggle.setAttribute('aria-expanded', 'true');
		opened = {toggle: toggle, block: block};

		if (block === panel) {
			// On a touch screen, the focus on the search would open the keyboard over the list
			const touch = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
			(touch ? panel : search).focus({preventScroll: true});
			if (!loaded) {
				load(false);
			}
			return;
		}
		// Menu of tabs: under its element, without going over the right edge of the bar
		const left = toggle.parentElement.getBoundingClientRect().left - bar.getBoundingClientRect().left;
		block.style.left = Math.max(0, Math.min(left, bar.clientWidth - block.offsetWidth)) + 'px';
		block.querySelector('a').focus({preventScroll: true});
	}

	bar.classList.add('usernavhistory--ready');
	fit();

	toggles.forEach(function (toggle) {
		toggle.addEventListener('click', function () {
			if (opened && opened.toggle === toggle) {
				closeOpened(true);
			} else {
				openBlock(toggle);
			}
		});
	});
	close.addEventListener('click', function () {
		closeOpened(true);
	});
	document.addEventListener('keydown', function (event) {
		// The confirmation closes itself
		if (event.key === 'Escape' && !(confirmBox && confirmBox.open)) {
			closeOpened(true);
		}
	});
	document.addEventListener('click', function (event) {
		if (opened && !opened.block.contains(event.target) && !opened.toggle.contains(event.target)) {
			closeOpened(false);
		}
	});

	search.addEventListener('input', function () {
		clearTimeout(searchTimer);
		searchTimer = setTimeout(function () {
			load(false);
		}, 300);
	});
	type.addEventListener('change', function () {
		load(false);
	});
	loadMore.addEventListener('click', function () {
		load(true);
	});
	retry.addEventListener('click', function () {
		load(retryMore);
	});
	reset.addEventListener('click', function () {
		search.value = '';
		type.value = '';
		search.focus();
		load(false);
	});
	clearButton.addEventListener('click', function () {
		confirmError.hidden = true;
		confirmBox.showModal();
	});
	confirmBox.querySelector('.usernavhistory__cancel').addEventListener('click', function () {
		confirmBox.close();
	});
	doClear.addEventListener('click', clearHistory);

	// The width of the bar changes with the window and the left menu. The pictos change it too, once their font is loaded
	if ('ResizeObserver' in window) {
		let lastWidth = bar.clientWidth;
		new ResizeObserver(function () {
			if (bar.clientWidth !== lastWidth) {
				lastWidth = bar.clientWidth;
				if (opened && opened.block !== panel) {
					closeOpened(false); // Its element may have moved or be hidden now
				}
				fit();
			}
		}).observe(bar);
	} else {
		window.addEventListener('resize', fit);
	}
	if (document.fonts && document.fonts.ready) {
		document.fonts.ready.then(fit);
	}
})();
