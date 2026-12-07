(() => {
	'use strict';

	const table = document.getElementById('tadl-view-options');
	if (!table) return;

	const field = key => table.querySelector('#tadl-view-' + key);
	const choices = JSON.parse(table.dataset.choices);
	const metaSelects = ['meta_key', 'sort_meta_key'];

	function setOptions(select, items) {
		const placeholder = select.options[0];
		select.replaceChildren(placeholder);
		for (const [value, label] of Object.entries(items)) {
			select.add(new Option(label, value));
		}
		select.selectedIndex = 0;
	}

	function clearTerms() {
		field('term_slug').value = '';
		clearTermMatches();
	}

	function refresh() {
		const native = field('source').value === 'wordpress';
		const picked = native && field('selection').value === 'picked';
		const image = !!table.querySelector('#tadl-view-fields-list > li[data-key="image"]');
		for (const value of ['meta_text', 'meta_number']) {
			const option = field('orderby').querySelector('option[value="' + value + '"]');
			option.hidden = !native;
			option.disabled = !native;
		}
		if (!native && field('orderby').value.startsWith('meta_')) field('orderby').value = 'date';
		const visible = {
			native,
			picked,
			grid: field('layout').value === 'grid',
			itemLimit: !picked || field('picked_limit_mode').value === 'limit',
			automaticOrder: !picked,
			image,
			nativeImage: native && image,
			term: native && field('taxonomy').value !== '',
			filter: native && field('meta_key').value !== '',
			value: native && field('meta_key').value !== '' && field('meta_compare').value === 'equals',
			sort: native && !picked && field('orderby').value.startsWith('meta_')
		};
		for (const row of table.querySelectorAll('tr[data-group]')) {
			if (!row.dataset.group) continue;
			row.hidden = !visible[row.dataset.group];
			for (const control of row.querySelectorAll('input, select, button')) {
				// Keep the chosen column count when a view is switched to a list and saved.
				control.disabled = row.hidden && row.dataset.group !== 'grid';
			}
		}
		field('term_slug').required = visible.term;
		field('sort_meta_key').required = visible.sort;
		field('limit').max = picked ? '250' : '50';
	}

	let generation = 0;
	const termStatus = field('term-status');
	const terms = field('terms');
	const termSearch = field('find-terms');
	function clearTermMatches() {
		generation++;
		field('term-results').hidden = true;
		terms.replaceChildren();
		termStatus.textContent = '';
	}

	async function suggestTerms() {
		clearTermMatches();
		const request = generation;
		const input = field('term_slug');
		const taxonomy = field('taxonomy').value;
		const type = field('post_type').value;
		if (input.disabled || !taxonomy) return;
		termStatus.textContent = termStatus.dataset.loading;
		const url = new URL(window.ajaxurl, window.location.href);
		url.search = new URLSearchParams({action: 'tadl_views_terms', nonce: table.dataset.termNonce, post_type: type, taxonomy, search: input.value.trim()});
		try {
			const response = await fetch(url);
			if (!response.ok) throw new Error();
			const result = await response.json();
			if (request !== generation) return;
			if (!result.success) throw new Error();
			for (const [slug, name] of Object.entries(result.data)) {
				terms.add(new Option(name, slug));
			}
			field('term-results').hidden = !terms.length;
			termStatus.textContent = terms.length ? termStatus.dataset.done : termStatus.dataset.empty;
			if (terms.length && document.activeElement === termSearch) terms.focus();
		} catch {
			if (request === generation) termStatus.textContent = termStatus.dataset.error;
		}
	}

	field('post_type').addEventListener('change', () => {
		const selected = choices[field('post_type').value];
		setOptions(field('taxonomy'), selected?.taxonomies || {});
		for (const key of metaSelects) setOptions(field(key), selected?.fields || {});
		clearTerms();
		field('meta_value').value = '';
		refresh();
	});
	field('taxonomy').addEventListener('change', () => { clearTerms(); refresh(); });
	field('source').addEventListener('change', () => { clearTermMatches(); refresh(); });
	field('selection').addEventListener('change', refresh);
	field('picked_limit_mode').addEventListener('change', refresh);
	field('meta_key').addEventListener('change', refresh);
	field('meta_compare').addEventListener('change', refresh);
	field('orderby').addEventListener('change', refresh);
	field('layout').addEventListener('change', refresh);
	table.addEventListener('tadl-view-fields-change', refresh);
	termSearch.addEventListener('click', suggestTerms);
	field('term_slug').addEventListener('input', clearTermMatches);
	field('use-term').addEventListener('click', () => {
		const input = field('term_slug');
		input.value = terms.value;
		clearTermMatches();
		input.focus();
		termStatus.textContent = termStatus.dataset.selected;
	});

	const previewButton = document.getElementById('tadl-view-preview-button');
	if (previewButton) {
		const results = document.getElementById('tadl-view-preview-results');
		const status = document.getElementById('tadl-view-preview-status');
		previewButton.addEventListener('click', async () => {
			if (previewButton.getAttribute('aria-disabled') === 'true') return;
			for (const field of table.querySelectorAll('input:enabled, select:enabled')) {
				if (!field.reportValidity()) return;
			}
			const request = new FormData();
			request.set('action', 'tadl_views_preview');
			request.set('view', previewButton.dataset.view);
			request.set('nonce', previewButton.dataset.nonce);
			for (const [key, value] of new FormData(table.closest('form'))) {
				if (key.startsWith('tadl_view_settings[')) request.append(key, value);
			}
			previewButton.setAttribute('aria-disabled', 'true');
			results.setAttribute('aria-busy', 'true');
			status.textContent = previewButton.dataset.pending;
			try {
				const response = await fetch(window.ajaxurl, {method: 'POST', body: request});
				const result = await response.json();
				if (response.ok && result.success && typeof result.data === 'string') {
					results.innerHTML = result.data;
					status.textContent = previewButton.dataset.done;
				} else {
					results.replaceChildren();
					status.textContent = typeof result?.data === 'string' ? result.data : previewButton.dataset.error;
				}
			} catch {
				results.replaceChildren();
				status.textContent = previewButton.dataset.error;
			} finally {
				previewButton.removeAttribute('aria-disabled');
				results.removeAttribute('aria-busy');
			}
		});
	}

	refresh();
})();
