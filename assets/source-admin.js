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
})();
