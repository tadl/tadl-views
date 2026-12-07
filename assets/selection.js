(() => {
	'use strict';

	const picker = document.getElementById('tadl-view-picker');
	if (!picker) return;
	const field = key => document.getElementById('tadl-view-' + key);
	const input = field('selected_ids');
	const selected = field('picks');
	const matches = field('matches');
	const search = field('find-title');
	const status = field('find-status');
	const type = field('post_type');
	const mode = field('selection');
	const arrange = field('arrange');
	const arrangeStatus = field('arrange-status');
	const names = new Map(Object.entries(JSON.parse(picker.dataset.titles)));
	const drafts = new Map();
	let contentType = type.value;
	let generation = 0;

	function currentIds() {
		return [...new Set(input.value.trim().split(/[\s,]+/).filter(Boolean))];
	}

	function refreshArrange() {
		field('arrange-row').hidden = field('source').value !== 'wordpress' || mode.value !== 'all';
		const action = input.value.trim() ? 'resume' : 'start';
		arrange.textContent = arrange.dataset[action];
		const help = field('arrange-help');
		help.textContent = help.dataset[action];
		arrangeStatus.textContent = '';
	}

	function startPicking() {
		const moveFocus = document.activeElement === arrange;
		mode.value = 'picked';
		mode.dispatchEvent(new Event('change', {bubbles: true}));
		display();
		if (moveFocus) (field('pick-order').hidden ? input : selected).focus();
		status.textContent = status.dataset.arranged;
	}

	function viewSettings() {
		const settings = new URLSearchParams();
		for (const [key, value] of new FormData(picker.closest('form'))) {
			if (key.startsWith('tadl_view_settings[')) settings.append(key, value);
		}
		return settings.toString();
	}

	async function arrangeMatches() {
		if (arrange.getAttribute('aria-disabled') === 'true') return;
		if (input.value.trim()) {
			startPicking();
			return;
		}
		for (const control of field('options').querySelectorAll('input:enabled, select:enabled')) {
			if (!control.reportValidity()) return;
		}
		const snapshot = viewSettings();
		const request = new URLSearchParams(snapshot);
		request.set('action', 'tadl_views_preview');
		request.set('view', arrange.dataset.view);
		request.set('nonce', arrange.dataset.nonce);
		request.set('result', 'selection');
		arrange.setAttribute('aria-disabled', 'true');
		arrangeStatus.textContent = arrangeStatus.dataset.loading;
		try {
			const response = await fetch(window.ajaxurl, {method: 'POST', body: request});
			const result = await response.json();
			if (snapshot !== viewSettings() || input.value.trim()) {
				arrangeStatus.textContent = arrangeStatus.dataset.changed;
				return;
			}
			if (!response.ok || !result.success || !Array.isArray(result.data)) {
				arrangeStatus.textContent = typeof result.data === 'string' ? result.data : arrangeStatus.dataset.error;
				return;
			}
			if (!result.data.length) {
				arrangeStatus.textContent = arrangeStatus.dataset.empty;
				return;
			}
			for (const item of result.data) names.set(item.id, item.title);
			input.value = result.data.map(item => item.id).join(', ');
			field('picked_limit_mode').value = 'limit';
			startPicking();
		} catch {
			arrangeStatus.textContent = arrangeStatus.dataset.error;
		} finally {
			arrange.removeAttribute('aria-disabled');
		}
	}

	function updateButtons() {
		const index = selected.selectedIndex;
		field('up').disabled = index <= 0;
		field('down').disabled = index < 0 || index >= selected.length - 1;
		field('reverse').disabled = selected.length < 2;
		field('remove').disabled = index < 0;
	}

	function display(current) {
		const ids = currentIds();
		const parts = input.value.trim().split(/[\s,]+/);
		const max = input.dataset.maxId;
		const invalid = parts.length > 250 || ids.some(id => id.length > max.length || (id.length === max.length && id > max));
		input.setCustomValidity(invalid ? input.dataset.invalid : '');
		selected.replaceChildren(...ids.map(id => new Option(names.get(id) ? names.get(id) + ' (#' + id + ')' : '#' + id, id)));
		selected.value = ids.includes(current) ? current : ids[0] || '';
		field('pick-order').hidden = !ids.length || input.validity.patternMismatch;
		updateButtons();
	}

	function changeOrder(offset) {
		if (!input.reportValidity() || selected.selectedIndex < 0) return;
		const ids = currentIds();
		const index = selected.selectedIndex;
		const id = ids.splice(index, 1)[0];
		if (offset) ids.splice(index + offset, 0, id);
		input.value = ids.join(', ');
		display(offset ? id : ids[Math.min(index, ids.length - 1)]);
		(field('pick-order').hidden ? input : selected).focus();
		const message = offset ? status.dataset.moved.replace('%2$d', String(index + offset + 1)) : status.dataset.removed;
		status.textContent = message.replace(offset ? '%1$s' : '%s', () => names.get(id) || '#' + id);
	}

	function clearMatches() {
		generation++;
		field('find-matches').hidden = true;
		matches.replaceChildren();
		status.textContent = '';
	}

	async function findTitles(origin) {
		clearMatches();
		const query = search.value.trim();
		if (!query) return;
		const request = generation;
		status.textContent = status.dataset.loading;
		const url = new URL(window.ajaxurl, window.location.href);
		url.search = new URLSearchParams({action: 'tadl_views_selection', nonce: picker.dataset.nonce, post_type: type.value, search: query});
		try {
			const response = await fetch(url);
			if (!response.ok) throw new Error();
			const result = await response.json();
			if (request !== generation) return;
			if (!result.success) throw new Error();
			for (const item of result.data) {
				names.set(item.id, item.title);
				matches.add(new Option(item.title + ' (#' + item.id + ')', item.id));
			}
			field('find-matches').hidden = !matches.length;
			status.textContent = matches.length ? status.dataset.done : status.dataset.empty;
			if (matches.length && document.activeElement === origin) matches.focus();
		} catch {
			if (request === generation) status.textContent = status.dataset.error;
		}
	}

	input.addEventListener('input', () => display(selected.value));
	input.addEventListener('paste', event => {
		const text = event.clipboardData?.getData('text/plain');
		if (!text || !/[\r\n]/.test(text)) return;
		// A single-line input otherwise joins IDs when pasted from separate lines.
		event.preventDefault();
		input.setRangeText(text.replace(/[\r\n]+/g, ' '), input.selectionStart, input.selectionEnd, 'end');
		input.dispatchEvent(new Event('input', {bubbles: true}));
	});
	selected.addEventListener('change', updateButtons);
	field('up').addEventListener('click', () => changeOrder(-1));
	field('down').addEventListener('click', () => changeOrder(1));
	field('reverse').addEventListener('click', () => {
		if (!input.reportValidity()) return;
		input.value = currentIds().reverse().join(', ');
		display(selected.value);
		selected.focus();
		status.textContent = status.dataset.reversed;
	});
	field('remove').addEventListener('click', () => changeOrder(0));
	field('find').addEventListener('click', event => findTitles(event.currentTarget));
	search.addEventListener('input', clearMatches);
	search.addEventListener('keydown', event => {
		if (event.key !== 'Enter') return;
		event.preventDefault();
		findTitles(search);
	});
	field('pick').addEventListener('click', () => {
		if (!matches.value || !input.reportValidity()) return;
		const ids = currentIds();
		const existing = ids.includes(matches.value);
		if (!existing && ids.length >= 250) {
			status.textContent = input.dataset.invalid;
			return;
		}
		if (!existing) ids.push(matches.value);
		input.value = ids.join(', ');
		display(matches.value);
		selected.focus();
		status.textContent = (existing ? status.dataset.existing : status.dataset.added).replace('%s', () => names.get(matches.value) || '#' + matches.value);
	});
	type.addEventListener('change', () => {
		clearMatches();
		drafts.set(contentType, input.value);
		contentType = type.value;
		input.value = drafts.get(contentType) || '';
		search.value = '';
		display();
		refreshArrange();
	});
	for (const control of [field('source'), mode]) {
		control.addEventListener('change', () => {
			clearMatches();
			refreshArrange();
		});
	}
	arrange.addEventListener('click', arrangeMatches);
	display();
	refreshArrange();
})();
