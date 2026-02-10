/**
 * Heatmap Capture Script
 *
 * This script runs on the frontend when the page is opened with capture mode parameters.
 * It captures the page content along with the heatmap overlay and sends the result
 * back to the parent window via postMessage.
 */
(function() {
	'use strict';

	// Check if we're in capture mode
	const urlParams = new URLSearchParams(window.location.search);
	if (urlParams.get('opti_capture_mode') !== '1') {
		return; // Not in capture mode, do nothing
	}

	// Get capture parameters
	const width = parseInt(urlParams.get('opti_width')) || document.body.scrollWidth;
	const height = parseInt(urlParams.get('opti_height')) || document.body.scrollHeight;
	const scale = parseInt(urlParams.get('opti_scale')) || 2;
	const assetsUrl = urlParams.get('opti_assets_url') || '';
	const captureId = urlParams.get('opti_capture_id');

	// Get heatmap data from localStorage (shared across same origin)
	let heatmapDataUrl = null;
	if (captureId) {
		try {
			heatmapDataUrl = localStorage.getItem(captureId);
			// Clean up
			localStorage.removeItem(captureId);
		} catch (e) {
			console.warn('[Opti-Capture] Could not access localStorage:', e);
		}
	}

	console.log('[Opti-Capture] Starting capture mode', { width, height, scale, hasHeatmap: !!heatmapDataUrl });

	// Wait for page to fully load
	window.addEventListener('load', function() {
		// Give a bit more time for images and fonts to load
		setTimeout(startCapture, 1000);
	});

	async function startCapture() {
		try {
			console.log('[Opti-Capture] Loading html2canvas...');

			// Load html2canvas if not already loaded
			if (typeof html2canvas !== 'function') {
				await loadScript(assetsUrl + 'js/html2canvas.min.js');
			}

			console.log('[Opti-Capture] html2canvas loaded');

			// Add heatmap overlay if we have it
			if (heatmapDataUrl) {
				console.log('[Opti-Capture] Adding heatmap overlay...');

				const overlay = document.createElement('div');
				overlay.id = 'opti-heatmap-capture-overlay';
				overlay.style.cssText = `
					position: absolute;
					top: 0;
					left: 0;
					width: ${width}px;
					height: ${height}px;
					pointer-events: none;
					z-index: 999999;
				`;

				const heatmapImg = document.createElement('img');
				heatmapImg.src = heatmapDataUrl;
				heatmapImg.style.cssText = 'width: 100%; height: 100%;';
				overlay.appendChild(heatmapImg);

				// Make sure body is positioned relatively
				document.body.style.position = 'relative';
				document.body.appendChild(overlay);

				// Wait for heatmap image to load
				await new Promise((resolve) => {
					if (heatmapImg.complete) {
						resolve();
					} else {
						heatmapImg.onload = resolve;
						heatmapImg.onerror = resolve; // Continue even if image fails
					}
				});

				console.log('[Opti-Capture] Heatmap overlay added');
			}

			// Small delay for DOM to settle
			await new Promise(resolve => setTimeout(resolve, 500));

			console.log('[Opti-Capture] Starting html2canvas capture...');

			// Capture with html2canvas
			const canvas = await html2canvas(document.body, {
				useCORS: true,
				allowTaint: true,
				backgroundColor: '#ffffff',
				scale: scale,
				logging: false,
				width: width,
				height: height,
				windowWidth: width,
				windowHeight: height,
				scrollX: 0,
				scrollY: 0,
				onclone: function(clonedDoc) {
					// Remove the capture parameters from any links in the cloned document
					const links = clonedDoc.querySelectorAll('a[href*="opti_capture_mode"]');
					links.forEach(link => {
						const url = new URL(link.href);
						url.searchParams.delete('opti_capture_mode');
						url.searchParams.delete('opti_width');
						url.searchParams.delete('opti_height');
						url.searchParams.delete('opti_scale');
						url.searchParams.delete('opti_assets_url');
						url.searchParams.delete('opti_capture_id');
						link.href = url.toString();
					});
				}
			});

			const dataUrl = canvas.toDataURL('image/png');
			console.log('[Opti-Capture] Capture complete, sending result to opener...');

			// Send result back to opener
			if (window.opener) {
				window.opener.postMessage({
					type: 'heatmapCaptureResult',
					dataUrl: dataUrl
				}, '*');
			}

			// Close this window after a short delay
			setTimeout(() => {
				window.close();
			}, 500);

		} catch (error) {
			console.error('[Opti-Capture] Capture failed:', error);

			// Send error back to opener
			if (window.opener) {
				window.opener.postMessage({
					type: 'heatmapCaptureResult',
					dataUrl: null,
					error: error.message
				}, '*');
			}

			// Close this window
			setTimeout(() => {
				window.close();
			}, 500);
		}
	}

	function loadScript(src) {
		return new Promise((resolve, reject) => {
			const script = document.createElement('script');
			script.src = src;
			script.onload = resolve;
			script.onerror = reject;
			document.head.appendChild(script);
		});
	}

})();
