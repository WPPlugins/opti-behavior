/**
 * Opti Behavior - Post Metabox Analytics
 * Handles analytics display in the WordPress post editor metabox
 */
(function() {
	'use strict';

	document.addEventListener('DOMContentLoaded', function() {
		var box = document.querySelector('.optibehavior-analytics-container');
		if (!box) return;

		// Get data from localized script
		var data = window.optiBehaviorMetaboxData || {};
		var pid = data.postId || box.getAttribute('data-post-id');
		var nonce = data.nonce || box.getAttribute('data-nonce');
		var ajax = data.ajaxUrl || (typeof window.ajaxurl === 'string' ? window.ajaxurl : null);
		
		if (!ajax || !pid || !nonce) return;

		var fmt = function(n) {
			try {
				return new Intl.NumberFormat().format(n);
			} catch (e) {
				return n;
			}
		};

		var fmtDur = function(s) {
			s = parseInt(s || 0, 10);
			var m = Math.floor(s / 60);
			var r = s % 60;
			return m > 0 ? (m + 'm ' + r + 's') : (s + 's');
		};

		var qs = function(sel) {
			return document.querySelector(sel);
		};

		function applyScrollable(listEl) {
			try {
				var items = listEl.querySelectorAll('.optibehavior-list-item');
				if (!items || items.length <= 5) {
					listEl.style.maxHeight = '';
					listEl.style.overflow = 'visible';
					listEl.style.overflowX = 'hidden';
					return;
				}
				var first = items[0];
				var h = first.getBoundingClientRect().height || 40; // fallback height
				var gap = 8; // grid gap matches .optibehavior-list
				var maxH = (h * 5) + (gap * 4);
				listEl.style.maxHeight = Math.round(maxH) + 'px';
				listEl.style.overflowY = 'auto';
				listEl.style.overflowX = 'hidden';
				listEl.classList.add('optibehavior-scroll-area');
			} catch (e) {}
		}

		// Calculate post age and determine appropriate time range
		var postDate = new Date(data.postDate);
		var now = new Date();
		var ageInHours = (now - postDate) / (1000 * 60 * 60);
		var defaultRange = ageInHours < 24 ? '24h' : '7d';

		// Load initial analytics data
		fetch(ajax, {
			method: 'POST',
			headers: {'Content-Type': 'application/x-www-form-urlencoded'},
			body: 'action=optibehavior_post_analytics&post_id=' + encodeURIComponent(pid) + '&nonce=' + encodeURIComponent(nonce)
		})
		.then(function(r) { return r.json(); })
		.then(function(resp) {
			if (!resp || !resp.success || !resp.data) {
				qs('#optibehavior-empty').style.display = 'block';
				qs('#optibehavior-chart').style.display = 'none';
				return;
			}
			// Hide empty message and show chart when data is available
			qs('#optibehavior-empty').style.display = 'none';
			qs('#optibehavior-chart').style.display = 'block';

			qs('#optibehavior-int').textContent = fmt(resp.data.total_interactions || 0);
			qs('#optibehavior-avg').textContent = fmtDur(resp.data.avg_time);
			// Device split with Lucide icons
			var splitEl = qs('#optibehavior-split');
			splitEl.innerHTML = (resp.data.mobile_pct || 0) + '% <i data-lucide="smartphone" style="width:14px;height:14px;vertical-align:middle;"></i> / ' + (100 - (resp.data.mobile_pct || 0)) + '% <i data-lucide="monitor" style="width:14px;height:14px;vertical-align:middle;"></i>';
			// Re-initialize Lucide icons for the new elements
			if (typeof lucide !== 'undefined') {
				lucide.createIcons();
			}
			qs('#optibehavior-upd').textContent = resp.data.last_updated || '—';
			var pc = qs('#optibehavior-view-pc');
			var mb = qs('#optibehavior-view-mob');
			if (resp.data.view_pc_url) {
				pc.href = resp.data.view_pc_url;
				pc.querySelector('span').textContent = 'PC (' + fmt(resp.data.pc_clicks || 0) + ')';
			}
			if (resp.data.view_mobile_url) {
				mb.href = resp.data.view_mobile_url;
				mb.querySelector('span').textContent = 'Mobile (' + fmt(resp.data.mobile_clicks || 0) + ')';
			}
			// Chart.js is now enqueued via wp_enqueue_script, wait for it to load
			var chartLoadAttempts = 0;
			var waitForChart = setInterval(function() {
				if (typeof Chart !== 'undefined' || chartLoadAttempts++ > 50) {
					clearInterval(waitForChart);
					if (typeof Chart !== 'undefined') {
						buildChart(defaultRange);
						// Highlight the active range button
						qs('[data-range="' + defaultRange + '"]').classList.add('active');
					}
				}
			}, 100);
		})
		.catch(function() {
			qs('#optibehavior-empty').style.display = 'block';
		});

		function buildChart(range) {
			var body = 'action=optibehavior_post_timeseries&post_id=' + encodeURIComponent(pid) + '&nonce=' + encodeURIComponent(nonce) + '&range=' + encodeURIComponent(range);
			fetch(ajax, {
				method: 'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: body
			})
			.then(function(r) { return r.json(); })
			.then(function(resp) {
				if (!resp || !resp.success || !resp.data) { return; }
				var data = resp.data;
				var canvas = document.getElementById('optibehavior-chart');
				if (!canvas) return;
				// Fix canvas size to avoid responsive resize loops within WP editor meta boxes
				var container = canvas.parentElement;
				var width = (container && container.clientWidth) ? container.clientWidth : (canvas.clientWidth || 600);
				canvas.width = Math.max(300, width);
				canvas.height = 220; // fixed height for stability
				var ctx = canvas.getContext('2d');
				if (window.optibehaviorChart) {
					window.optibehaviorChart.destroy();
				}
				const i18n = (window.optiBehaviorMetaboxData && window.optiBehaviorMetaboxData.i18n) || {};
				const desktopLabel = i18n.desktop || 'Desktop';
				const mobileLabel = i18n.mobile || 'Mobile';

				window.optibehaviorChart = new Chart(ctx, {
					type: 'line',
					data: {
						labels: data.labels,
						datasets: [
							{label: desktopLabel, data: data.pc, borderColor: '#2563eb', backgroundColor: 'rgba(37,99,235,.2)', tension: 0.25, fill: true},
							{label: mobileLabel, data: data.mobile, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,.2)', tension: 0.25, fill: true}
						]
					},
					options: {
						responsive: false,
						animation: false,
						plugins: {legend: {display: true}, tooltip: {enabled: true}},
						interaction: {mode: 'nearest', intersect: false},
						scales: {y: {beginAtZero: true, ticks: {precision: 0}}}
					}
				});
			});
		}

		// Time filter buttons
		Array.prototype.forEach.call(document.querySelectorAll('.optibehavior-time-filter'), function(btn) {
			btn.addEventListener('click', function(e) {
				e.preventDefault();
				var r = this.getAttribute('data-range');
				if (!r) return;
				// Reset all buttons
				document.querySelectorAll('.optibehavior-time-filter').forEach(function(b) {
					b.classList.remove('active');
				});
				// Set clicked button as active
				this.classList.add('active');
				buildChart(r);
			});
		});

		// Load referrer data
		loadReferrerData();

		// Load outbound click data
		loadOutboundClickData();

		function loadReferrerData() {
			fetch(ajax, {
				method: 'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: 'action=optibehavior_post_referrers&post_id=' + encodeURIComponent(pid) + '&nonce=' + encodeURIComponent(nonce)
			})
			.then(function(r) { return r.json(); })
			.then(function(resp) {
				var loading = document.getElementById('optibehavior-referrers-loading');
				var list = document.getElementById('optibehavior-referrers-list');
				var empty = document.getElementById('optibehavior-referrers-empty');

				loading.style.display = 'none';

				// Check if we have valid data
				if (resp && resp.success) {
					// If data exists and has items, display them
					if (resp.data && resp.data.length > 0) {
						var html = '<div class="optibehavior-list">';
						resp.data.forEach(function(item) {
							// Use Lucide icons instead of emojis
							var typeIcon = item.referrer_type === 'direct' ? '<i data-lucide="link" style="width:16px;height:16px;"></i>' : (item.referrer_type === 'internal' ? '<i data-lucide="home" style="width:16px;height:16px;"></i>' : '<i data-lucide="globe" style="width:16px;height:16px;"></i>');
							var fullUrl = item.referrer_url || '';
							var isDirect = item.referrer_type === 'direct' || !fullUrl;
							var displayUrl = isDirect ? 'Direct Visit' : fullUrl;

							html += '<div class="optibehavior-list-item optibehavior-entry-item" style="display:grid;grid-template-columns:1fr auto;align-items:center;column-gap:2px;padding:8px 2px 8px 2px;background:#f8fafc;border-radius:6px;border-left:3px solid #3b82f6;">';
							html += '<div style="display:flex;align-items:center;gap:8px;min-width:0;flex:1;"><span style="margin-right:6px;">' + typeIcon + '</span>';
							if (isDirect) {
								html += '<strong style="font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1;min-width:0;display:block;box-sizing:border-box;max-width:calc(100% - 12px);padding-right:12px;">' + displayUrl + '</strong>';
							} else {
								html += '<a href="' + fullUrl + '" target="_blank" rel="noopener" class="optibehavior-url" title="' + fullUrl + '" style="font-weight:600;font-size:10px;color:#0f172a;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1;min-width:0;display:block;box-sizing:border-box;max-width:calc(100% - 12px);padding-right:12px;">' + displayUrl + '</a>';
							}
							html += '</div>';
							html += '<div style="text-align:right;white-space:nowrap;flex:0 0 48px;min-width:48px;width:48px;margin-left:8px;"><span style="font-weight:600;color:#1e40af;">' + item.count + '</span><br><small style="color:#64748b;">visits</small></div>';
							html += '</div>';
						});
						html += '</div>';
						list.innerHTML = html;
						list.style.display = 'block';
						empty.style.display = 'none';
						applyScrollable(list);
						// Re-initialize Lucide icons for the new elements
						if (typeof lucide !== 'undefined') {
							lucide.createIcons();
						}
					} else {
						// Empty data array means no visitors yet - show friendly message
						empty.innerHTML = 'No visitors have accessed this page yet. Once visitors arrive, their referrer sources will appear here.';
						empty.style.display = 'block';
						list.style.display = 'none';
					}
				} else {
					// Error response - show generic error message
					empty.innerHTML = 'Unable to load referrer data. Please try refreshing the page.';
					empty.style.display = 'block';
					list.style.display = 'none';
				}
			})
			.catch(function() {
				document.getElementById('optibehavior-referrers-loading').style.display = 'none';
				var empty = document.getElementById('optibehavior-referrers-empty');
				empty.innerHTML = 'Unable to load referrer data. Please try refreshing the page.';
				empty.style.display = 'block';
			});
		}

		function loadOutboundClickData() {
			fetch(ajax, {
				method: 'POST',
				headers: {'Content-Type': 'application/x-www-form-urlencoded'},
				body: 'action=optibehavior_post_outbound_clicks&post_id=' + encodeURIComponent(pid) + '&nonce=' + encodeURIComponent(nonce)
			})
			.then(function(r) { return r.json(); })
			.then(function(resp) {
				var loading = document.getElementById('optibehavior-outbound-loading');
				var list = document.getElementById('optibehavior-outbound-list');
				var empty = document.getElementById('optibehavior-outbound-empty');

				loading.style.display = 'none';

				// Check if we have valid data
				if (resp && resp.success) {
					// If data exists and has items, display them
					if (resp.data && resp.data.length > 0) {
						var html = '<div class="optibehavior-list">';
						resp.data.forEach(function(item) {
							// Use Lucide icons instead of emojis
							var typeIcon = (item.click_type === 'external') ? '<i data-lucide="external-link" style="width:16px;height:16px;"></i>' : (item.click_type === 'left' ? '<i data-lucide="log-out" style="width:16px;height:16px;"></i>' : '<i data-lucide="link" style="width:16px;height:16px;"></i>');
							var fullUrl = item.target_url || '';
							var isLeft = item.click_type === 'left' || !fullUrl;
							var displayUrl = isLeft ? 'Left page' : fullUrl;

							html += '<div class="optibehavior-list-item optibehavior-exit-item" style="display:grid;grid-template-columns:1fr auto;align-items:center;column-gap:2px;padding:8px 2px 8px 2px;background:#f8fafc;border-radius:6px;border-left:3px solid #10b981;">';
							html += '<div style="display:flex;align-items:center;gap:8px;min-width:0;flex:1;"><span style="margin-right:6px;">' + typeIcon + '</span>';
							if (isLeft) {
								html += '<strong style="font-size:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1;min-width:0;display:block;box-sizing:border-box;max-width:calc(100% - 12px);padding-right:12px;">' + displayUrl + '</strong>';
							} else {
								html += '<a href="' + fullUrl + '" target="_blank" rel="noopener" class="optibehavior-url" title="' + fullUrl + '" style="font-weight:600;font-size:10px;color:#0f172a;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1;min-width:0;display:block;box-sizing:border-box;max-width:calc(100% - 12px);padding-right:12px;">' + displayUrl + '</a>';
							}
							html += '</div>';
							html += '<div style="text-align:right;white-space:nowrap;flex:0 0 64px;min-width:64px;width:64px;margin-left:8px;"><span style="font-weight:600;color:#059669;">' + item.count + '</span><br><small style="color:#64748b;">clicks</small></div>';
							html += '</div>';
						});
						html += '</div>';
						list.innerHTML = html;
						list.style.display = 'block';
						empty.style.display = 'none';
						applyScrollable(list);
						// Re-initialize Lucide icons for the new elements
						if (typeof lucide !== 'undefined') {
							lucide.createIcons();
						}
					} else {
						// Empty data array means no outbound clicks yet - show friendly message
						empty.innerHTML = 'No outbound clicks recorded yet. Once visitors click links on this page, they will appear here.';
						empty.style.display = 'block';
						list.style.display = 'none';
					}
				} else {
					// Error response - show generic error message
					empty.innerHTML = 'Unable to load outbound click data. Please try refreshing the page.';
					empty.style.display = 'block';
					list.style.display = 'none';
				}
			})
			.catch(function() {
				document.getElementById('optibehavior-outbound-loading').style.display = 'none';
				var empty = document.getElementById('optibehavior-outbound-empty');
				empty.innerHTML = 'Unable to load outbound click data. Please try refreshing the page.';
				empty.style.display = 'block';
			});
		}
	});
})();

