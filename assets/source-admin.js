(function () {
	'use strict';

	const type = document.getElementById('tadl-source-kind');
	const mapping = document.getElementById('tadl-source-mapping');
	if (!type || !mapping) {
		return;
	}

	function updateMapping() {
		const useJson = type.value === 'json';
		mapping.hidden = !useJson;
		mapping.disabled = !useJson;
		document.getElementById('tadl-source-field-title').required = useJson;
	}

	type.addEventListener('change', updateMapping);
	updateMapping();

	const rows = document.getElementById('tadl-source-extra-rows');
	const add = document.getElementById('tadl-source-add-field');
	const status = document.getElementById('tadl-source-field-status');
	const blank = rows.lastElementChild.cloneNode(true);
	const limit = Number(add.dataset.limit);

	function updateRows() {
		add.disabled = rows.childElementCount >= limit;
	}
	add.addEventListener('click', () => {
		const row = blank.cloneNode(true);
		rows.append(row);
		row.querySelector('input[type=text]').focus();
		updateRows();
		status.textContent = status.dataset.added;
	});
	rows.addEventListener('click', (event) => {
		if (!event.target.closest('[data-remove-field]')) return;
		const row = event.target.closest('p');
		const next = row.nextElementSibling || row.previousElementSibling;
		row.remove();
		updateRows();
		(next?.querySelector('input[type=text]') || add).focus();
		status.textContent = status.dataset.removed;
	});
	if (rows.childElementCount > limit) rows.lastElementChild.remove();
	updateRows();
})();
