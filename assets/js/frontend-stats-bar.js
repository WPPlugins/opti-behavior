/**
 * Frontend Stats Bar — JavaScript
 *
 * Loads stats via AJAX, populates the skeleton bar, and manages
 * hide/unhide toggle with localStorage persistence.
 *
 * No jQuery dependency — vanilla JS only.
 *
 * @package opti-behavior
 * @since   1.2.3
 */

(function () {
	'use strict';

	var STORAGE_KEY = 'opti_behavior_stats_bar_collapsed';
	var config      = window.optiBehaviorStatsBar || {};
	var bar         = document.getElementById('opti-stats-bar');
	var pill        = document.getElementById('opti-stats-bar-pill');

	if (!bar || !pill || !config.ajax_url) {
		return;
	}

	/* ------------------------------------------------------------------
	   Body offset — push page content below the fixed bar
	   ------------------------------------------------------------------ */
	function updateBodyOffset() {
		if (bar.style.display === 'none' || bar.offsetHeight === 0) {
			document.body.classList.remove('opti-stats-bar-active');
			document.body.classList.add('opti-stats-bar-collapsed');
		} else {
			var barHeight = bar.offsetHeight;
			document.body.style.setProperty('--osb-bar-height', barHeight + 'px');
			document.body.classList.add('opti-stats-bar-active');
			document.body.classList.remove('opti-stats-bar-collapsed');
		}
	}

	/* ------------------------------------------------------------------
	   Lucide icons — create them if the global lucide object exists
	   ------------------------------------------------------------------ */
	function initIcons() {
		if (window.lucide && typeof window.lucide.createIcons === 'function') {
			window.lucide.createIcons();
		}
	}

	/* ------------------------------------------------------------------
	   Collapse / Expand
	   ------------------------------------------------------------------ */
	function isCollapsed() {
		try {
			return localStorage.getItem(STORAGE_KEY) === '1';
		} catch (e) {
			return false;
		}
	}

	function setCollapsed(val) {
		try {
			localStorage.setItem(STORAGE_KEY, val ? '1' : '0');
		} catch (e) {
			// localStorage not available — fail silently.
		}
	}

	function collapse() {
		bar.style.transform = 'translateY(-100%)';
		bar.style.opacity   = '0';
		document.body.classList.remove('opti-stats-bar-active');
		document.body.classList.add('opti-stats-bar-collapsed');
		setTimeout(function () {
			bar.style.display  = 'none';
			pill.style.display = 'flex';
			initIcons();
		}, 300);
		setCollapsed(true);
	}

	function expand() {
		pill.style.display = 'none';
		bar.style.display  = 'block';
		// Force reflow before animating.
		void bar.offsetHeight;
		bar.style.transform = 'translateY(0)';
		bar.style.opacity   = '1';
		setCollapsed(false);
		updateBodyOffset();
		initIcons();
	}

	// Apply initial state.
	if (isCollapsed()) {
		bar.style.display  = 'none';
		bar.style.transform = 'translateY(-100%)';
		bar.style.opacity   = '0';
		pill.style.display = 'flex';
		document.body.classList.add('opti-stats-bar-collapsed');
	} else {
		updateBodyOffset();
	}

	// Bind toggle button.
	var toggleBtn = bar.querySelector('.opti-stats-bar__toggle');
	if (toggleBtn) {
		toggleBtn.addEventListener('click', function (e) {
			e.preventDefault();
			collapse();
		});
	}

	pill.addEventListener('click', function (e) {
		e.preventDefault();
		expand();
	});

	/* ------------------------------------------------------------------
	   AJAX: Load stats asynchronously
	   ------------------------------------------------------------------ */
	function setLoading(on) {
		var values = bar.querySelectorAll('.opti-stats-bar__value');
		for (var i = 0; i < values.length; i++) {
			if (on) {
				values[i].setAttribute('data-loading', 'true');
				values[i].textContent = '';
			} else {
				values[i].removeAttribute('data-loading');
			}
		}
	}

	/**
	 * Resolve a dotted key like "pro.recordings" against a data object.
	 */
	function resolveKey(obj, key) {
		var parts = key.split('.');
		var val = obj;
		for (var i = 0; i < parts.length; i++) {
			if (val === undefined || val === null) return '—';
			val = val[parts[i]];
		}
		return (val !== undefined && val !== null) ? val : '—';
	}

	function populateStats(data) {
		var values = bar.querySelectorAll('.opti-stats-bar__value');
		for (var i = 0; i < values.length; i++) {
			var key = values[i].getAttribute('data-key');
			if (key) {
				var val = resolveKey(data, key);
				values[i].textContent = (typeof val === 'number') ? val.toLocaleString() : val;
			}
		}
	}

	function loadStats() {
		setLoading(true);

		var xhr = new XMLHttpRequest();
		xhr.open('POST', config.ajax_url, true);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');

		xhr.onreadystatechange = function () {
			if (xhr.readyState !== 4) return;

			setLoading(false);

			if (xhr.status === 200) {
				try {
					var resp = JSON.parse(xhr.responseText);
					if (resp.success && resp.data) {
						populateStats(resp.data);
					}
				} catch (e) {
					// JSON parse failed — leave placeholders.
				}
			}
		};

		xhr.send(
			'action=opti_behavior_frontend_stats&nonce=' + encodeURIComponent(config.nonce) +
			'&page_url=' + encodeURIComponent(window.location.href)
		);
	}

	/* ------------------------------------------------------------------
	   Boot
	   ------------------------------------------------------------------ */
	initIcons();
	loadStats();

})();
