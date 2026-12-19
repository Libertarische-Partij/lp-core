/* Positie-editor voor de tekst op de pijler-afbeelding: slepen, klikken, schuifjes en snelknoppen. */
(function () {
	var root = document.querySelector('.lp-pos');
	if (!root) return;
	var stage = root.querySelector('.lp-pos__stage');
	var text = root.querySelector('.lp-pos__text');
	var overlay = root.querySelector('.lp-overlay');
	var rx = root.querySelector('input[data-axis="x"]');
	var ry = root.querySelector('input[data-axis="y"]');
	var slogan = document.getElementById('lp-slogan');

	function clamp(v) { return Math.max(0, Math.min(100, Math.round(v))); }
	function set(x, y) {
		x = clamp(x); y = clamp(y);
		rx.value = x; ry.value = y;
		rx.nextElementSibling.textContent = x;
		ry.nextElementSibling.textContent = y;
		root.style.setProperty('--lp-x', x);
		root.style.setProperty('--lp-y', y);
	}
	function syncText() {
		// zelfde toegestane opmaak als op de site: <u>, <em>, <strong>, <br>
		var tmp = document.createElement('div');
		tmp.textContent = slogan ? slogan.value : '';
		text.innerHTML = tmp.innerHTML.replace(/&lt;(\/?)(u|em|strong)&gt;/g, '<$1$2>').replace(/&lt;br\s*\/?&gt;/g, '<br>');
	}

	// Muispositie -> X/Y zo omrekenen dat het midden van de tekst onder de muis komt.
	function fromPointer(e, grab) {
		var o = overlay.getBoundingClientRect(), t = text.getBoundingClientRect();
		var freeW = Math.max(1, o.width - t.width), freeH = Math.max(1, o.height - t.height);
		var left = e.clientX - o.left - grab.x, top = e.clientY - o.top - grab.y;
		set(left / freeW * 100, top / freeH * 100);
	}

	var dragging = null;
	stage.addEventListener('pointerdown', function (e) {
		var t = text.getBoundingClientRect();
		var onText = e.target === text || text.contains(e.target);
		dragging = onText ? { x: e.clientX - t.left, y: e.clientY - t.top } : { x: t.width / 2, y: t.height / 2 };
		stage.setPointerCapture(e.pointerId);
		root.classList.add('is-dragging');
		fromPointer(e, dragging);
		e.preventDefault();
	});
	stage.addEventListener('pointermove', function (e) { if (dragging) fromPointer(e, dragging); });
	stage.addEventListener('pointerup', function () { dragging = null; root.classList.remove('is-dragging'); });

	[rx, ry].forEach(function (r) { r.addEventListener('input', function () { set(rx.value, ry.value); }); });
	root.querySelectorAll('.lp-pos__presets [data-x]').forEach(function (b) {
		b.addEventListener('click', function () { set(+b.dataset.x, +b.dataset.y); });
	});
	if (slogan) slogan.addEventListener('input', syncText);
	syncText();
	set(rx.value, ry.value);
})();
