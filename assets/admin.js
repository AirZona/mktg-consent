(function () {
	var ind = document.getElementById('mc-industry'), note = document.querySelector('.mc-preset');
	function show() { note.textContent = JSON.parse(note.dataset.notes)[ind.value] || ''; note.hidden = !note.textContent; }
	if (ind && note) {
		show();
		ind.addEventListener('change', function () {
			show();
			var p = window.mktgcPresets[ind.value] || {};
			Object.keys(p).forEach(function (k) {
				var f = document.getElementById('mc-' + k);
				if (f) { if (f.type === 'checkbox') { f.checked = p[k] == 1; } else { f.value = p[k]; } return; }
				// Banner settings live on another tab; carry them along with this form.
				var h = ind.form.querySelector('input[data-preset="' + k + '"]') || document.createElement('input');
				h.type = 'hidden'; h.name = 's[' + k + ']'; h.value = p[k]; h.dataset.preset = k; ind.form.appendChild(h);
			});
		});
	}
	document.querySelectorAll('form[data-confirm]').forEach(function (f) {
		f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) { e.preventDefault(); } });
	});
})();
