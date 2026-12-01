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
		document.getElementById('tadl-view-terms').replaceChildren();
	}

	function refresh() {
		const native = field('source').value === 'wordpress';
		const picked = native && field('selection').value === 'picked';
		const display = native && field('display_meta_key').value !== '';
		const displayFormat = display && field('display_meta_key').value !== '@page_button';
		const image = field('show_image').checked;
		for (const value of ['meta_text', 'meta_number']) {
			const option = field('orderby').querySelector('option[value="' + value + '"]');
			option.hidden = !native;
			option.disabled = !native;
		}
		if (!native && field('orderby').value.startsWith('meta_')) field('orderby').value = 'date';
		const visible = {
			native,
			picked,
			itemLimit: !picked || field('picked_limit_mode').value === 'limit',
			automaticOrder: !picked,
			display,
			displayFormat,
			image,
			nativeImage: native && image,
			customDate: displayFormat && field('field_format').value === 'custom',
			term: native && field('taxonomy').value !== '',
			filter: native && field('meta_key').value !== '',
			value: native && field('meta_key').value !== '' && field('meta_compare').value === 'equals',
			sort: native && !picked && field('orderby').value.startsWith('meta_')
		};
		for (const row of table.querySelectorAll('tr[data-group]')) {
			if (!row.dataset.group) continue;
			row.hidden = !visible[row.dataset.group];
			for (const control of row.querySelectorAll('input, select')) {
				control.disabled = row.hidden;
			}
		}
		field('term_slug').required = visible.term;
		field('sort_meta_key').required = visible.sort;
		field('limit').max = picked ? '250' : '50';
	}

	let generation = 0;
	let timer;
	function suggestTerms() {
		clearTimeout(timer);
		const request = ++generation;
		const input = field('term_slug');
		const search = input.value;
		const taxonomy = field('taxonomy').value;
		const type = field('post_type').value;
		if (input.disabled || !taxonomy) return;
		timer = setTimeout(async () => {
			const url = new URL(window.ajaxurl, window.location.href);
			url.search = new URLSearchParams({action: 'tadl_views_terms', nonce: table.dataset.termNonce, post_type: type, taxonomy, search});
			try {
				const response = await fetch(url);
				if (!response.ok || request !== generation) return;
				const result = await response.json();
				if (!result.success || request !== generation || taxonomy !== field('taxonomy').value || type !== field('post_type').value) return;
				const options = Object.entries(result.data).map(([slug, name]) => new Option(name, slug));
				document.getElementById('tadl-view-terms').replaceChildren(...options);
			} catch {
				// The slug field also accepts direct entry when suggestions are unavailable.
			}
		}, 180);
	}

	field('post_type').addEventListener('change', () => {
		const selected = choices[field('post_type').value];
		setOptions(field('taxonomy'), selected?.taxonomies || {});
		for (const key of metaSelects) setOptions(field(key), selected?.fields || {});
		setOptions(field('display_meta_key'), selected?.display_fields || {});
		clearTerms();
		field('meta_value').value = '';
		refresh();
	});
	field('taxonomy').addEventListener('change', () => { clearTerms(); refresh(); });
	field('source').addEventListener('change', refresh);
	field('selection').addEventListener('change', refresh);
	field('picked_limit_mode').addEventListener('change', refresh);
	field('meta_key').addEventListener('change', refresh);
	field('meta_compare').addEventListener('change', refresh);
	field('orderby').addEventListener('change', refresh);
	field('display_meta_key').addEventListener('change', refresh);
	field('field_format').addEventListener('change', refresh);
	field('show_image').addEventListener('change', refresh);
	field('term_slug').addEventListener('focus', suggestTerms);
	field('term_slug').addEventListener('input', suggestTerms);

	const previewButton = document.getElementById('tadl-view-preview-button');
	if (previewButton) {
		const results = document.getElementById('tadl-view-preview-results');
		const status = document.getElementById('tadl-view-preview-status');
		previewButton.addEventListener('click', async () => {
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
			previewButton.disabled = true;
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
				previewButton.disabled = false;
				results.removeAttribute('aria-busy');
			}
		});
	}

	refresh();
})();
