/**
 * History bar: hides the oldest elements (on the left) when space is missing, and opens the panel.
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
	const toggle = bar.querySelector('.usernavhistory__toggle');
	const more = bar.querySelector('.usernavhistory__more');
	const panel = bar.querySelector('.usernavhistory__panel');
	const close = bar.querySelector('.usernavhistory__close');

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

	function openPanel() {
		panel.hidden = false;
		toggle.setAttribute('aria-expanded', 'true');
		panel.focus({preventScroll: true});
	}

	function closePanel(giveFocusBack) {
		if (panel.hidden) {
			return;
		}
		panel.hidden = true;
		toggle.setAttribute('aria-expanded', 'false');
		if (giveFocusBack) {
			toggle.focus({preventScroll: true});
		}
	}

	bar.classList.add('usernavhistory--ready');
	fit();

	toggle.addEventListener('click', function () {
		if (panel.hidden) {
			openPanel();
		} else {
			closePanel(true);
		}
	});
	close.addEventListener('click', function () {
		closePanel(true);
	});
	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			closePanel(true);
		}
	});
	document.addEventListener('click', function (event) {
		if (!panel.contains(event.target) && !toggle.contains(event.target)) {
			closePanel(false);
		}
	});

	// The width of the bar changes with the window and the left menu. The pictos change it too, once their font is loaded
	if ('ResizeObserver' in window) {
		let lastWidth = bar.clientWidth;
		new ResizeObserver(function () {
			if (bar.clientWidth !== lastWidth) {
				lastWidth = bar.clientWidth;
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
