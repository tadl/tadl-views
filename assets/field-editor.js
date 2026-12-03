(() => {
	'use strict';

	const picker = document.getElementById('tadl-view-fields');
	if (!picker) return;
	const list = document.getElementById('tadl-view-fields-list');
	const template = document.getElementById('tadl-view-field-template');
	const select = document.getElementById('tadl-view-add-field');
	const add = document.getElementById('tadl-view-add-field-button');
	const status = document.getElementById('tadl-view-field-status');
	const source = document.getElementById('tadl-view-source');
	const postType = document.getElementById('tadl-view-post_type');
	const catalogs = JSON.parse(picker.dataset.catalogs);
	const drafts = new Map();
	const dateFormats = ['date', 'datetime', 'weekday', 'custom'];
	const scopeKey = () => source.value === 'wordpress' ? 'wordpress:' + postType.value : source.value;
	let scope = scopeKey();
	let panelId = 0;
	const catalog = () => catalogs[scope] || {};
	const field = (row, prop) => row.querySelector('[data-prop="' + prop + '"]');
	const action = (row, name) => row.querySelector('[data-action="' + name + '"]');

	function readRows() {
		return Array.from(list.children, row => Object.fromEntries(
			Array.from(row.querySelectorAll('[data-prop]:enabled'), input => [input.dataset.prop, input.value])
		));
	}

	function group(key) {
		if (key.startsWith('tax:')) return 'tax';
		if (key.startsWith('meta:') || key === 'page_button') return 'meta';
		if (key.startsWith('source:')) return 'source';
		return 'core';
	}

	function refreshList() {
		const rows = Array.from(list.children);
		rows.forEach((row, i) => {
			action(row, 'up').disabled = i === 0;
			action(row, 'down').disabled = i === rows.length - 1;
			for (const input of row.querySelectorAll('[data-prop]')) {
				input.name = 'tadl_view_settings[fields][' + i + '][' + input.dataset.prop + ']';
			}
		});
		document.getElementById('tadl-view-no-fields').hidden = rows.length > 0;
		const used = new Set(rows.map(row => row.dataset.key));
		const grouped = new Map();
		for (const [key, definition] of Object.entries(catalog())) {
			if (used.has(key)) continue;
			const name = group(key);
			if (!grouped.has(name)) {
				const optgroup = document.createElement('optgroup');
				optgroup.label = select.dataset[name];
				grouped.set(name, optgroup);
			}
			grouped.get(name).append(new Option(definition.label, key));
		}
		select.replaceChildren(new Option(select.dataset.prompt, ''), ...grouped.values());
		select.disabled = !grouped.size || rows.length >= Number(picker.dataset.limit);
		add.disabled = true;
		picker.dispatchEvent(new Event('tadl-view-fields-change', {bubbles: true}));
	}

	function showOption(row, name, visible) {
		const part = row.querySelector('[data-option="' + name + '"]');
		part.hidden = !visible;
		for (const input of part.querySelectorAll('input, select')) input.disabled = !visible;
	}

	function refreshOptions(row, kind) {
		const format = field(row, 'format').value;
		const linked = kind === 'link' || ['link', 'button'].includes(format);
		const caption = field(row, 'link_text_field').value;
		const button = format === 'button';
		showOption(row, 'textAlignment', kind === 'body');
		showOption(row, 'imageLink', kind === 'image');
		showOption(row, 'format', ['meta', 'link', 'date'].includes(kind));
		showOption(row, 'date', format === 'custom');
		showOption(row, 'caption', linked);
		showOption(row, 'width', button);
		showOption(row, 'alignment', button && field(row, 'button_width').value !== 'full');
		showOption(row, 'appearance', button);
		showOption(row, 'buttonStyle', button && field(row, 'button_style').value === 'custom');
		showOption(row, 'link', linked && caption !== 'title');
		const label = row.querySelector('[data-link-label]');
		label.textContent = caption ? label.dataset.fallback : label.dataset.text;
	}

	function createRow(values) {
		const key = values.key;
		const definition = catalog()[key];
		if (!definition) return null;
		const row = template.content.firstElementChild.cloneNode(true);
		row.dataset.key = key;
		const toggle = action(row, 'toggle');
		const options = row.querySelector('.tadl-field-options');
		const id = 'tadl-view-field-' + (++panelId);
		options.id = id;
		toggle.setAttribute('aria-controls', id);
		for (const label of options.querySelectorAll('[data-select-label]')) {
			const control = label.parentElement.querySelector('select');
			label.id = id + '-' + control.dataset.prop + '-label';
			control.setAttribute('aria-labelledby', label.id);
		}
		const name = row.querySelector('[data-name]');
		name.textContent = definition.label;
		name.id = id + '-name';
		for (const button of row.querySelectorAll('.tadl-field-actions button')) {
			button.id = id + '-' + button.dataset.action;
			button.setAttribute('aria-labelledby', button.id + ' ' + name.id);
		}
		const kind = definition.kind;
		if (kind === 'image') {
			const imageLink = field(row, 'image_link');
			for (const [target, label] of Object.entries(definition.link_targets)) {
				imageLink.add(new Option(label, target));
			}
			imageLink.value = Object.hasOwn(definition.link_targets, values.image_link) ? values.image_link : definition.default_target;
		}
		const formats = field(row, 'format');
		let allowed = ['auto'];
		if (kind === 'date') allowed = ['auto', ...dateFormats];
		if (kind === 'link') allowed = ['link', 'button'];
		if (kind === 'meta') {
			allowed = ['auto', 'text', ...dateFormats, 'link', 'button'];
			if (key.startsWith('meta:')) allowed.push('shortcode');
		}
		for (const option of Array.from(formats.options)) {
			if (!allowed.includes(option.value)) option.remove();
		}
		const caption = field(row, 'link_text_field');
		for (const [other, data] of Object.entries(catalog())) {
			if (other.startsWith('meta:') || other.startsWith('source:')) {
				caption.add(new Option(data.label, other));
			}
		}
		field(row, 'key').value = key;
		field(row, 'text_alignment').value = values.text_alignment === 'center' ? 'center' : 'default';
		field(row, 'align').value = values.align || 'start';
		field(row, 'button_width').value = values.button_width || 'fit';
		field(row, 'button_style').value = values.button_style || 'theme';
		for (const control of row.querySelectorAll('[data-option="buttonStyle"] [data-prop]')) {
			control.value = values[control.dataset.prop] ?? control.defaultValue;
		}
		for (const swatch of row.querySelectorAll('[data-swatch]')) {
			const hex = field(row, swatch.dataset.swatch);
			swatch.value = hex.value || swatch.defaultValue;
			swatch.addEventListener('input', () => { hex.value = swatch.value; });
			hex.addEventListener('input', () => {
				if (/^#[0-9a-f]{6}$/i.test(hex.value)) swatch.value = hex.value;
			});
		}
		row.querySelector('.tadl-button-hover').open = Boolean(values.button_hover_background) || Number(values.button_hover_opacity ?? 100) !== 100;
		field(row, 'label').value = values.label || '';
		field(row, 'link_text').value = values.link_text || '';
		field(row, 'date_time_format').value = values.date_time_format ?? 'l, M jS, g:ia';
		field(row, 'date_only_format').value = values.date_only_format || '';
		formats.value = allowed.includes(values.format) ? values.format : allowed[0];
		caption.value = values.link_text_field || (values.link_text ? '' : 'title');
		if (caption.selectedIndex < 0) caption.value = values.link_text ? '' : 'title';
		refreshOptions(row, kind);
		toggle.addEventListener('click', () => {
			options.hidden = !options.hidden;
			toggle.setAttribute('aria-expanded', String(!options.hidden));
		});
		formats.addEventListener('change', () => refreshOptions(row, kind));
		caption.addEventListener('change', () => refreshOptions(row, kind));
		field(row, 'button_width').addEventListener('change', () => refreshOptions(row, kind));
		field(row, 'button_style').addEventListener('change', () => refreshOptions(row, kind));
		return row;
	}

	function replaceRows(values) {
		list.replaceChildren(...values.map(createRow).filter(Boolean));
		refreshList();
	}

	function changeScope() {
		const next = scopeKey();
		if (scope === next) return;
		const current = readRows();
		const previousImageDefault = catalog().image?.default_target;
		drafts.set(scope, current);
		scope = next;
		const rows = drafts.get(next) || current.filter(row => Object.hasOwn(catalog(), row.key)).map(row =>
			row.key === 'image' && row.image_link === previousImageDefault ? {...row, image_link: catalog().image.default_target} : row
		);
		replaceRows(rows);
		status.textContent = status.dataset.scope;
	}

	select.addEventListener('change', () => { add.disabled = !select.value; });
	add.addEventListener('click', () => {
		const key = select.value;
		const definition = catalog()[key];
		if (!definition || add.disabled) return;
		const row = createRow({key, format: definition.default_link ? 'link' : 'auto'});
		list.append(row);
		refreshList();
		const toggle = action(row, 'toggle');
		toggle.click();
		toggle.focus();
		status.textContent = status.dataset.added.replace('%s', () => definition.label);
		if (list.children.length >= Number(picker.dataset.limit)) status.textContent += ' ' + status.dataset.limit;
	});
	list.addEventListener('click', event => {
		const button = event.target.closest('button[data-action]');
		if (!button || !['up', 'down', 'remove'].includes(button.dataset.action)) return;
		const row = button.closest('li');
		const name = row.querySelector('[data-name]').textContent;
		const direction = button.dataset.action;
		if (direction === 'remove') {
			const next = row.nextElementSibling || row.previousElementSibling;
			row.remove();
			refreshList();
			(next ? action(next, 'toggle') : select).focus();
			status.textContent = status.dataset.removed.replace('%s', () => name);
			return;
		}
		if (direction === 'up' && row.previousElementSibling) {
			list.insertBefore(row, row.previousElementSibling);
		} else if (direction === 'down' && row.nextElementSibling) {
			list.insertBefore(row.nextElementSibling, row);
		} else {
			return;
		}
		refreshList();
		(button.disabled ? action(row, 'toggle') : button).focus();
		const position = Array.from(list.children).indexOf(row) + 1;
		status.textContent = status.dataset.moved.replace('%2$d', String(position)).replace('%1$s', () => name);
	});
	list.addEventListener('invalid', event => {
		const row = event.target.closest('li');
		if (!row) return;
		const toggle = action(row, 'toggle');
		if (toggle.getAttribute('aria-expanded') === 'false') toggle.click();
		const detail = event.target.closest('details');
		if (detail) detail.open = true;
	}, true);
	source.addEventListener('change', changeScope);
	postType.addEventListener('change', changeScope);
	replaceRows(readRows());
})();
