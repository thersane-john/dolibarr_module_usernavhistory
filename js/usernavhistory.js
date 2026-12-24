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
	const items = Array.from(list.children);
	const more = bar.querySelector('.usernavhistory__more');
	const panel = bar.querySelector('.usernavhistory__panel');
	const close = bar.querySelector('.usernavhistory__close');
	// Each button opens the block named by its aria-controls: the panel or a menu of tabs
	const toggles = Array.from(bar.querySelectorAll('button[aria-controls]'));
	let opened = null;

	/**
	 * Show as many elements as possible, whole, the most recent first. The last one always stays.
	 */
	function fit() {
		items.forEach(function (item) {
			item.hidden = false;
		});
		more.hidden = true;

		let hiddenCount = 0;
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
			panel.focus({preventScroll: true});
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
		if (event.key === 'Escape') {
			closeOpened(true);
		}
	});
	document.addEventListener('click', function (event) {
		if (opened && !opened.block.contains(event.target) && !opened.toggle.contains(event.target)) {
			closeOpened(false);
		}
	});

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
