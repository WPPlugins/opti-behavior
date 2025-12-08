
		// Consolidated Device Types Widget Initialization - Single Entry Point
		(function(){
		  function colors(n){ const base=['#6366F1','#10B981','#F59E0B','#EF4444','#3B82F6','#8B5CF6','#14B8A6','#F472B6','#84CC16','#06B6D4']; return Array.from({length:n}, (_,i)=>base[i%base.length]); }

		  // Master Device Types Widget Initialization - Prevents Multiple Refreshes
		  function initDeviceTypesWidget() {
		    // Prevent multiple initializations
		    if (window.deviceTypesInitialized) return;

		    const devEl = document.getElementById('device-types-pie');
		    if (!devEl) return;

		    // Check if chart already exists
		    const existingChart = Chart.getChart(devEl);
		    if (existingChart) {
		      window.deviceTypesInitialized = true;
		      return;
		    }

		    try {
		      const dash = window.opti_behaviorData && window.opti_behaviorData.dashboard ? window.opti_behaviorData.dashboard : null;
		      const charts = dash && dash.charts ? dash.charts : {};
		      let items = (charts.device_types || []).filter(i => i && i.name && (i.count || 0) > 0);

		      // Fallback: try to extract from visitors data if device_types is empty
		      if (!items.length && dash && dash.visitors) {
		        const map = {};
		        (dash.visitors || []).forEach(function(v) {
		          const raw = (v.device_type || v.device || '').toString().trim().toLowerCase();
		          const key = (raw === 'mobile' || raw === 'phone' || raw === 'smartphone') ? 'Mobile' :
		                     ((raw === 'tablet' || raw === 'ipad') ? 'Tablet' :
		                     (raw ? 'Desktop' : ''));
		          if (key) map[key] = (map[key] || 0) + 1;
		        });
		        items = Object.keys(map).map(k => ({ name: k, count: map[k] })).filter(i => (i.count || 0) > 0);
		      }

		      // Single decision point: chart OR empty state - never both
		      if (items && items.length > 0) {
		        const labels = items.map(i => String(i.name).trim());
		        const data = items.map(i => i.count || 0);
		        const hasActualData = data.some(v => v > 0);

		        if (hasActualData) {
		          // Ensure canvas is visible and remove any existing empty state
		          devEl.style.display = '';
		          const existingEmpty = devEl.parentElement.querySelector('.optibehavior-empty-state');
		          if (existingEmpty) {
		            existingEmpty.style.display = 'none';
		          }

		          // Create chart
		          window.deviceTypesPie = new Chart(devEl, {
		            type: 'pie',
		            data: {
		              labels: labels,
		              datasets: [{
		                data: data,
		                backgroundColor: colors(data.length)
		              }]
		            },
		            options: {
		              responsive: true,
		              maintainAspectRatio: false,
		              plugins: {
		                legend: { display: false }, // Hide Chart.js legend - using custom HTML legend instead
		                tooltip: {
		                  callbacks: {
		                    label: function(ctx) {
		                      try {
		                        const total = (ctx.dataset && ctx.dataset.data || []).reduce((a, b) => a + (+b || 0), 0);
		                        const v = ctx.parsed || 0;
		                        const pct = total ? ((v / total) * 100).toFixed(1) : 0;
		                        return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
		                      } catch(e) {
		                        return (ctx.label || '') + ': ' + (ctx.parsed || 0);
		                      }
		                    }
		                  }
		                }
		              }
		            }
		          });
		          window.deviceTypesInitialized = true;
		          return;
		        }
		      }

		      // Show empty state if no data - hide canvas to prevent flicker
		      devEl.style.display = 'none';
		      if (window.optibehavior_showEmptyStateForCanvas) {
		        optibehavior_showEmptyStateForCanvas('device-types-pie', 'device');
		      }
		      // Don't set deviceTypesInitialized = true here, so function can retry when data becomes available

		    } catch(e) {
		      // Show empty state on error - hide canvas to prevent flicker
		      devEl.style.display = 'none';
		      if (window.optibehavior_showEmptyStateForCanvas) {
		        optibehavior_showEmptyStateForCanvas('device-types-pie', 'device');
		      }
		      // Don't set deviceTypesInitialized = true here, so function can retry when data becomes available
		    }
		  }

		  function tryInit(){
		    if (typeof Chart==='undefined') { setTimeout(tryInit,300); return; }
    // Apply global Chart.js defaults for consistent, readable charts
    try {
      Chart.defaults.color = '#334155';
      Chart.defaults.font.family = ['Inter','system-ui','-apple-system','Segoe UI','Roboto','Helvetica Neue','Arial','Noto Sans','Apple Color Emoji','Segoe UI Emoji'].join(',');
      Chart.defaults.font.size = 12;
      Chart.defaults.responsive = true;
      Chart.defaults.maintainAspectRatio = false;
      Chart.defaults.animation = false; // prevent deformation on hover/resize
      Chart.defaults.interaction = { mode: 'index', intersect: false };
      Chart.defaults.resizeDelay = 200;
      // Number formatting for numeric axes
      Chart.defaults.scales = Chart.defaults.scales || {};
      Chart.defaults.scales.linear = Chart.defaults.scales.linear || {};
      Chart.defaults.scales.linear.ticks = Chart.defaults.scales.linear.ticks || {};
      Chart.defaults.scales.linear.ticks.callback = function(value){ try{ return new Intl.NumberFormat().format(value); }catch(e){ return value; } };
      // Legibility for legends and tooltips
      Chart.defaults.plugins = Chart.defaults.plugins || {};
      Chart.defaults.plugins.legend = Chart.defaults.plugins.legend || {};
      Chart.defaults.plugins.legend.labels = { color: '#334155', font: { size: 12 } };
      Chart.defaults.plugins.tooltip = Chart.defaults.plugins.tooltip || {};
      Chart.defaults.plugins.tooltip.callbacks = Chart.defaults.plugins.tooltip.callbacks || {};

				// Helper: toggle a modern empty-state for a chart canvas when there is no data
				function ensureEmptyStateForCanvas(id, message){
					try{
						var cv = document.getElementById(id); if(!cv) return;
						var wrap = cv.parentElement || cv; if(!wrap) return;
						var empty = wrap.querySelector('.optibehavior-empty-state');
						if(!empty){
							empty = document.createElement('div');
							empty.className = 'optibehavior-empty-state';
							empty.innerHTML = '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='3' width='18' height='14' rx='2'/><path d='M3 14l4-4 4 4 5-5 2 2'/></svg>'+
								'<div class='optibehavior-empty-title'>'+ (message || (window.opti_behaviorData&&opti_behaviorData.strings&&opti_behaviorData.strings.noData) || 'No data yet') +'</div>'+
								'<div class='optibehavior-empty-sub'>'+ ('Try broadening the date range or check back later.') +'</div>';
							wrap.appendChild(empty);
						}
						var inst = (typeof Chart!=='undefined') ? Chart.getChart(cv) : null;
						var has = false;
						if(inst && inst.data && inst.data.datasets && inst.data.datasets[0]){
							var ds = inst.data.datasets[0].data || [];
							has = ds.some(function(v){ return Number(v) > 0; });
						}
						cv.style.display = has ? '' : 'none';
						empty.style.display = has ? 'none' : 'flex';
					}catch(e){}
				}

      Chart.defaults.plugins.tooltip.callbacks.label = function(ctx){ var v = ctx.raw || 0; var name = (ctx.dataset && ctx.dataset.label) ? ctx.dataset.label+': ' : ''; try{ return name + new Intl.NumberFormat().format(v); }catch(e){ return name + v; } };
      // Line elements: no point radius to avoid wobbles
      Chart.defaults.elements = Chart.defaults.elements || {};
      Chart.defaults.elements.point = Object.assign({}, Chart.defaults.elements.point || {}, { radius: 0, hoverRadius: 3, hitRadius: 6 });
      Chart.defaults.elements.line  = Object.assign({}, Chart.defaults.elements.line  || {}, { tension: 0.3, borderWidth: 2 });
    } catch(e) {}


			// Plugin: draw value labels to the right of each horizontal bar (Top Countries)
			(function(){
				var plugin = {
					id: 'optibehaviorValueLabels',
					afterDatasetsDraw: function(chart, args, opts){
						try{
							var ctx = chart.ctx;
							var area = chart.chartArea || {};
							var ds = (chart.data && chart.data.datasets && chart.data.datasets[0]) ? chart.data.datasets[0] : null;
							var meta = chart.getDatasetMeta ? chart.getDatasetMeta(0) : null;
							if(!ds || !meta || !meta.data) return;
							ctx.save();
							ctx.fillStyle = (opts && opts.color) || '#111827';
							ctx.font = (opts && opts.font) || '700 13px system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif';
							ctx.textBaseline = 'middle';
							var gap = (opts && typeof opts.gap==='number') ? opts.gap : 8; // distance from bar end
							for (var i=0; i<meta.data.length; i++){
								var el = meta.data[i];
								var v = (ds.data && ds.data[i] != null) ? ds.data[i] : null;
								if (v == null) continue;
								var p = el.getProps ? el.getProps(['x','y','base','width','height'], true) : {x:el.x, y:el.y, base:el.base, width:el.width, height:el.height};
								var rightEdge = Math.max(p.x || 0, p.base || 0);
								var x = rightEdge + gap + 2; // small fudge to ensure clear separation from rounded bar edge
								// Keep labels within canvas, not clipped by chartArea
var padR = (chart.options && chart.options.layout && chart.options.layout.padding && chart.options.layout.padding.right) || 0;
var maxX = (chart.width || (area && area.right) || 0) - 4;
// we purposely do NOT subtract padR because padding is already part of canvas width
x = Math.min(x, maxX);
								ctx.textAlign = 'left';
								ctx.fillText(String(v), x, p.y);
							}
							ctx.restore();
						}catch(_){ }
					}
				};
				// expose globally and locally
				window.optibehaviorValueLabelsPlugin = plugin;
				var optibehaviorValueLabelsPlugin = plugin; // local alias for current scope
			})();

		    // Pull latest data from opti_behaviorData if available
		    var dash = window.opti_behaviorData && window.opti_behaviorData.dashboard ? window.opti_behaviorData.dashboard : null;
		    var charts = dash && dash.charts ? dash.charts : ({});

		    // Device Types Widget - initialize immediately
		    initDeviceTypesWidget();

		    // Browsers
		    var brEl = document.getElementById('browsers-chart');
		    if (brEl && charts.browsers) {
		      var items = charts.browsers.filter(i=> i && i.browser && String(i.browser).toLowerCase() !== 'unknown');
		      var bl = items.map(i=>i.browser);
		      var bd = items.map(i=>i.count||0);
		      (function(){ try{ var inst = Chart.getChart(brEl); if(inst){ inst.data.labels = bl; inst.data.datasets[0].data = bd; inst.update('none'); } else { new Chart(brEl, { type:'bar', data:{ labels: bl, datasets: [{ label: 'Browsers', data: bd, backgroundColor: colors(bd.length) }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []), options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } }, plugins: { legend: { display: false } }, elements: { bar: { borderRadius: 6, borderSkipped: false } }, scales: { x: { display: false, grid: { display: false, drawBorder: false } }, y: {  ticks: { color: '#6b7280', font: { size: 12 } }, grid: { display: false } } } } }); } } catch(e){ try{ new Chart(brEl, { type:'bar', data:{ labels: bl, datasets: [{ label: 'Browsers', data: bd, backgroundColor: colors(bd.length) }] }, options: { responsive: true, maintainAspectRatio: false, layout: { padding: { top: 8, right: 8, bottom: 24, left: 8 } }, plugins: { legend: { display: false } }, elements: { bar: { borderRadius: 6, borderSkipped: false } }, scales: { x: { grid: { display: false }, ticks: { autoSkip: false, maxRotation: 45, minRotation: 45, align: 'end', color: '#6b7280', font: { size: 12 } } }, y: { beginAtZero: true, ticks: { color: '#6b7280', font: { size: 12 } }, grid: { color: '#E5E7EB' } } } } }); }catch(_e){} } })();
		    }
		    // Operating Systems (prefer server data; fallback to visitors table)
		    var osEl = document.getElementById('os-chart');
		    if (osEl) {
		      var raw = (charts.operating_systems||[]);
      var items = raw.filter(function(i){ var s=(i&&i.os?String(i.os).trim():''); s=s.toLowerCase(); return s && s!=='unknown' && s!=='undefined' && s!=='other'; })
                     .map(function(i){ return { name: String(i.os).trim(), count: (i.count||0) }; });
		      if (!items.length && dash && dash.visitors) {
		        var map = {};
		        (dash.visitors||[]).forEach(function(v){ var k=(v.os?String(v.os).trim():''); var lk=k.toLowerCase(); if(!k||lk==='unknown'||lk==='undefined'||lk==='other') return; map[k]=(map[k]||0)+1; });
		        items = Object.keys(map).map(function(k){ return { name:k, count: map[k] }; });
		      }
		      var ol = items.map(function(i){ return i.name; });
		      var od = items.map(function(i){ return i.count; });
		      if (ol.length) {
		        new Chart(osEl, {
		          type: 'pie',
		          data: {
		            labels: ol,
		            datasets: [{
		              label: 'Operating Systems',
		              data: od,
		              backgroundColor: colors(od.length)
		            }]
		          },
		          options: {
		            responsive: true,
		            maintainAspectRatio: false,
		            plugins: {
		              legend: { position: 'right' },
		              tooltip: {
		                callbacks: {
		                  label: function (ctx) {
		                    try {
		                      var total = (ctx.dataset && ctx.dataset.data || []).reduce(function (a, b) { return a + (+b || 0); }, 0);
		                      var v = ctx.parsed || 0;
		                      var pct = total ? ((v / total) * 100).toFixed(1) : 0;
		                      return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
		                    } catch (e) {
		                      return (ctx.label || '') + ': ' + (ctx.parsed || 0);
		                    }
		                  }
		                }
		              }
		            }
		          }
		        });
		      }
		    }
		    // Countries
		    var cEl = document.getElementById('countries-chart');
		    if (cEl && charts.countries) {
		      var cl = charts.countries.map(i=>i.country_name||i.country||'Unknown');
		      var cd = charts.countries.map(i=>i.count||0);
		      new Chart(cEl, {
		        type: 'bar',
		        data: { labels: cl, datasets: [{ label: 'Countries', data: cd, backgroundColor: colors(cd.length) }] },
		        plugins: [optibehaviorValueLabelsPlugin],
		        options: {
		          indexAxis: 'y',
		          responsive: true,
		          maintainAspectRatio: false,
		          layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
		          plugins: { legend: { display: false } },
		          elements: { bar: { borderRadius: 6, borderSkipped: false } },
		          scales: {
		            x: { display: false, grid: { display: false, drawBorder: false } },
		            y: { ticks: { autoSkip: false, color: '#6b7280', font: { size: 12 } }, grid: { display: false } }
		          }
		        }
		      });

				// Referrers (new)
				var rEl = document.getElementById('referrers-chart');
				if (rEl && charts.referrers) {
				  var rl = charts.referrers.map(function(i){return i.referrer||'Direct / None'});
				  var rd = charts.referrers.map(function(i){return i.count||0});
				  new Chart(rEl, {
				    type: 'bar',
				    data: { labels: rl, datasets: [{ label: 'Referrers', data: rd, backgroundColor: colors(rd.length) }] },
            plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
				    options: {
				      indexAxis: 'y',
				      responsive: true,
				      maintainAspectRatio: false,
				      layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
				      plugins: { legend: { display: false } },
				      elements: { bar: { borderRadius: 6, borderSkipped: false } },
				      scales: {
				        x: {
				          grid: { display: false, drawBorder: false },
				          display: false
				        },
				        y: {

				          ticks: { color: '#6b7280', font: { size: 12 } },
				          grid: { display: false }
				        }
				      }
				    }
				  });
				}

		    }
		  }


  window.optibehavior_initCharts = tryInit;
  window.initDeviceTypesWidget = initDeviceTypesWidget;

		  tryInit();
		})();


			// Global helper: show a modern empty-state inside a widget canvas container based on type
			window.optibehavior_showEmptyStateForCanvas = function(id, type, message){
				try{
					var cv = document.getElementById(id); if(!cv) return;
					var wrap = cv.parentElement || cv; if(!wrap) return;
					var empty = wrap.querySelector('.optibehavior-empty-state');
					var icons = {
						'sessions': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M3 3h18v14H3z'/><path d='M4 14l4-3 3 2 5-4 4 3'/></svg>',
						'browsers': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='4' width='18' height='16' rx='2'/><path d='M3 8h18'/></svg>',
						'os': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><rect x='4' y='4' width='16' height='12' rx='2'/><path d='M8 20h8'/></svg>',
						'countries': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><circle cx='12' cy='12' r='9'/><path d='M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18'/></svg>',
						'referrers': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M10 13a5 5 0 0 1 0-7l2-2a5 5 0 1 1 7 7l-1 1'/><path d='M14 11a5 5 0 0 1 0 7l-2 2a5 5 0 1 1-7-7l1-1'/></svg>',
						'device': '<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='4' width='12' height='9' rx='2'/><rect x='17' y='9' width='4' height='7' rx='1'/></svg>'
					};
					if(!empty){
						empty = document.createElement('div');
						empty.className = 'optibehavior-empty-state';
						var title = (message || (window.opti_behaviorData&&opti_behaviorData.strings&&opti_behaviorData.strings.noData) || 'No data yet');
						empty.innerHTML = (icons[type]||icons['sessions'])+
							'<div class='optibehavior-empty-title'>'+ title +'</div>'+
							'<div class='optibehavior-empty-sub'>Try broadening the date range or check back later.</div>';
						wrap.appendChild(empty);
					}
					function getInst(el){
						var C = window.Chart; var inst = null;
						if (C && typeof C.getChart === 'function'){
							try { inst = C.getChart(el) || C.getChart(el.id); } catch(_) {}
						}
						if (!inst && C && C.instances){
							try{
								var insts = C.instances;
								if (Array.isArray(insts)){
									for (var i=0;i<insts.length;i++){ var c = insts[i]; if (!c) continue; var cand=c.chart||c; if (cand && (cand.canvas===el || cand.id===el.id)) { inst=cand; break; } }
								} else {
									var keys = Object.keys(insts);
									for (var k=0;k<keys.length;k++){ var c = insts[keys[k]]; if (!c) continue; var cand=c.chart||c; if (cand && (cand.canvas===el || cand.id===el.id)) { inst=cand; break; } }
								}
							}catch(_){ }
						}
						if (!inst){
							var map = { 'sessions-chart': (window.sessionsChart||null), 'browsers-chart': (window.browsersBar||null), 'os-chart': (window.osPie||null), 'countries-chart': (window.countriesBar||null), 'referrers-chart': (window.referrersBar||null) };
							inst = map[id] || null;
						}
						return inst;
					}
					var inst = getInst(cv);
					var has = false;
					try{
						if(inst && inst.data){
							var dsets = Array.isArray(inst.data.datasets) ? inst.data.datasets : [];
							for (var d=0; d<dsets.length && !has; d++){
								var ds = (dsets[d] && dsets[d].data) ? dsets[d].data : [];
								for (var j=0; j<ds.length; j++){ var v = Number(ds[j]) || 0; if (v > 0){ has = true; break; } }
							}
							if (!has){
								var labels = inst.data.labels || [];
								if (labels.length && dsets.some(function(x){ return x && x.data && x.data.length; })){
									has = true; // avoid flicker when zero-only but chart is rendered
								}
							}
						}
					}catch(e){}
					cv.style.display = has ? '' : 'none';
					empty.style.display = has ? 'none' : 'flex';
				}catch(e){}
			};

// Ensure OS pie empty-state syncs AFTER charts initialize and after late CSS/layout settles
(function(){
  try{
    var attempts = 0; var max = 16; // ~4.8s @300ms
    var iv = setInterval(function(){
      attempts++;
      try{ if (window.optibehavior_showEmptyStateForCanvas) { optibehavior_showEmptyStateForCanvas('os-chart','os'); } else if (typeof ensureEmptyStateForCanvas==='function'){ ensureEmptyStateForCanvas('os-chart'); } }catch(e){}
      if (attempts>=max){ clearInterval(iv); }
    }, 300);
    var el = document.getElementById('os-chart');
    if (el){ el.addEventListener('mouseenter', function(){ try{ if(window.optibehavior_showEmptyStateForCanvas){ optibehavior_showEmptyStateForCanvas('os-chart','os'); } }catch(e){} }); }
  }catch(e){}
})();

// Device Types widget initialization is now handled by the master initDeviceTypesWidget() function


		// Guard: ensure charts render after navigation/cached restores
		(function(){
		  var attempts = 0, maxAttempts = 20; // ~10s total
		  function hasData(el){
		    try { var inst = (typeof Chart!=='undefined') ? Chart.getChart(el) : null; return !!(inst && inst.data && inst.data.datasets && inst.data.datasets[0] && (inst.data.datasets[0].data||[]).length); } catch(e){ return false; }
		  }
		  function buildCharts(){
		    try {
		      var dash = window.opti_behaviorData && window.opti_behaviorData.dashboard ? window.opti_behaviorData.dashboard : null;
		      var charts = dash && dash.charts ? dash.charts : {};
		      // Device Types - retry initialization in case data is now available
		      if (typeof initDeviceTypesWidget === 'function') {
		        initDeviceTypesWidget();
		      }
		      // Browsers
		      var brEl = document.getElementById('browsers-chart');
		      if (brEl) {
		        (function(){ try{ var inst = Chart.getChart(brEl); var items = (charts.browsers||[]).filter(function(i){ var n=(i&&i.browser)?String(i.browser).trim():''; return n && n.toLowerCase()!=='unknown'; }); var bl = items.map(function(i){ return i.browser; }); var bd = items.map(function(i){ return i.count||0; }); if (!bl.length) return; if(inst){ inst.data.labels = bl; inst.data.datasets[0].data = bd; inst.data.datasets[0].backgroundColor = colors(bd.length); inst.update('none'); } else { new Chart(brEl, { type:'bar', data:{ labels: bl, datasets:[{ label:'Browsers', data: bd, backgroundColor: colors(bd.length) }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []), options:{ indexAxis:'y', responsive:true, maintainAspectRatio:false, layout:{ padding:{ top:8, right:64, bottom:8, left:12 } }, plugins:{ legend:{ display:false } }, elements:{ bar:{ borderRadius:6, borderSkipped:false } }, scales:{ x:{ display:false, grid:{ display:false, drawBorder:false } }, y:{  ticks:{ color:'#6b7280', font:{ size:12 } }, grid:{ display:false } } } } }); } } catch(e){} })();
		      }
			  function colors(n){ var base=['#6366F1','#10B981','#F59E0B','#EF4444','#3B82F6','#8B5CF6','#14B8A6','#F472B6','#84CC16','#06B6D4']; return Array.from({length:n}, function(_,i){ return base[i%base.length]; }); }

		      // OS
		      var osEl = document.getElementById('os-chart');
		      if (osEl) {
		        (function () {
          try {
            var inst = Chart.getChart(osEl);
            var items = (charts.operating_systems || []).filter(function (i) {
              var n = (i && i.os) ? String(i.os).trim() : '';
              var l = n.toLowerCase();
              return n && l !== 'unknown' && l !== 'undefined' && l !== 'other';
            });
            var ol = items.map(function (i) { return i.os; });
            var od = items.map(function (i) { return i.count || 0; });
            if (!ol.length) return;
            if (inst) {
              inst.data.labels = ol;
              inst.data.datasets[0].data = od;
              inst.data.datasets[0].backgroundColor = colors(od.length);
              inst.update('none');
            } else {
              new Chart(osEl, {
                type: 'pie',
                data: {
                  labels: ol,
                  datasets: [{
                    label: 'Operating Systems',
                    data: od,
                    backgroundColor: colors(od.length)
                  }]
                },
                options: {
                  responsive: true,
                  maintainAspectRatio: false,
                  plugins: {
                    legend: { position: 'right' },
                    tooltip: {
                      callbacks: {
                        label: function (ctx) {
                          try {
                            var total = (ctx.dataset && ctx.dataset.data || []).reduce(function (a, b) { return a + (+b || 0); }, 0);
                            var v = ctx.parsed || 0;
                            var pct = total ? ((v / total) * 100).toFixed(1) : 0;
                            return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
                          } catch (e) {
                            return (ctx.label || '') + ': ' + (ctx.parsed || 0);
                          }
                        }
                      }
                    }
                  }
                }
              });
            }
          } catch (e) { }
        })();
		      }
		      // Countries
		      var cEl = document.getElementById('countries-chart');

		      if (cEl) {
		        (function(){ try{ var inst = Chart.getChart(cEl); var cl = (charts.countries||[]).map(function(i){ return i.country_name||i.country||'Unknown'; }); var cd = (charts.countries||[]).map(function(i){ return i.count||0; }); if (!cl.length) return; if(inst){ inst.data.labels = cl; inst.data.datasets[0].data = cd; inst.data.datasets[0].backgroundColor = colors(cd.length); inst.update('none'); } else { new Chart(cEl, { type:'bar', data:{ labels: cl, datasets:[{ label:'Countries', data: cd, backgroundColor: colors(cd.length) }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []), options:{ indexAxis:'y', responsive:true, maintainAspectRatio:false, layout:{ padding:{ top:8, right:64, bottom:8, left:12 } }, plugins:{ legend:{ display:false } }, elements:{ bar:{ borderRadius:6, borderSkipped:false } }, scales:{ x:{ display:false, grid:{ display:false, drawBorder:false } }, y:{ ticks:{ autoSkip:false, color:'#6b7280', font:{ size:12 } }, grid:{ display:false } } } } }); } } catch(e){} })();
		      }
			      // Referrers
			      var rEl = document.getElementById('referrers-chart');
			      if (rEl) {
			        (function(){ try{ var inst = Chart.getChart(rEl); var rItems = (charts.referrers||[]); var rl = rItems.map(function(i){ return i.referrer || 'Direct / None'; }); var rd = rItems.map(function(i){ return i.count || 0; }); if (!rl.length) return; if(inst){ inst.data.labels = rl; inst.data.datasets[0].data = rd; inst.data.datasets[0].backgroundColor = colors(rd.length); inst.update('none'); } else { new Chart(rEl, { type:'bar', data:{ labels: rl, datasets:[{ label:'Referrers', data: rd, backgroundColor: colors(rd.length) }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []), options:{ indexAxis:'y', responsive:true, maintainAspectRatio:false, layout:{ padding:{ top:8, right:64, bottom:8, left:12 } }, plugins:{ legend:{ display:false } }, elements:{ bar:{ borderRadius:6, borderSkipped:false } }, scales:{ x:{ display:false, grid:{ display:false, drawBorder:false }, display:false }, y:{  ticks:{ color:'#6b7280', font:{ size:12 } }, grid:{ display:false } } } } }); } } catch(e){} })();
			      // Show empty-states immediately while awaiting data (device-types-pie handled by master function)
			      try{
			        var typeMap = {'sessions-chart':'sessions','browsers-chart':'browsers','os-chart':'os','countries-chart':'countries','referrers-chart':'referrers'};
			        Object.keys(typeMap).forEach(function(cid){ if(window.optibehavior_showEmptyStateForCanvas){ optibehavior_showEmptyStateForCanvas(cid, typeMap[cid]||'sessions'); } });
			      }catch(e){}

			      }

		    } catch(err) { /* swallow to retry */ }
		  }
		  function ensure(){
		    if (!document.getElementById('opti-behavior-dashboard-root') && !document.querySelector('.dashboard-grid')) return; // wrong page
		    if (attempts++ > maxAttempts) return;
		    if (typeof Chart==='undefined'){ setTimeout(ensure, 500); return; }
		    // If we don't have dashboard data yet (e.g., returned from another page), fetch it then build
		    var dash = (window.opti_behaviorData && window.opti_behaviorData.dashboard) ? window.opti_behaviorData.dashboard : null;
		    var charts = dash && dash.charts ? dash.charts : null;
		    var hasAnyData = !!(charts && ((charts.device_types&&charts.device_types.length) || (charts.browsers&&charts.browsers.length) || (charts.operating_systems&&charts.operating_systems.length) || (charts.countries&&charts.countries.length) || (charts.referrers&&charts.referrers.length)));
		    if (!hasAnyData){
		      var ajaxUrl = (window.opti_behaviorData && (window.opti_behaviorData.ajaxUrl||window.opti_behaviorData.ajaxurl)) || (window.ajaxurl) || '/wp-admin/admin-ajax.php';
		      var per = document.getElementById('dashboard-period') ? (document.getElementById('dashboard-period').value||'last7days') : 'last7days';
		      var s = document.getElementById('start-date') ? (document.getElementById('start-date').value||'') : '';
		      var e = document.getElementById('end-date') ? (document.getElementById('end-date').value||'') : '';
		      var body = 'action=optibehavior_dashboard_data&period=' + encodeURIComponent(per) + '&nonce=' + encodeURIComponent((window.opti_behaviorData&&window.opti_behaviorData.nonce)||'');
		      if (per==='custom' && s && e){ body += '&start_date='+encodeURIComponent(s)+'&end_date='+encodeURIComponent(e); }
		      fetch(ajaxUrl, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body })
		        .then(function(r){ return r.json(); })
		        .then(function(resp){ if(resp && resp.success && resp.data){ window.opti_behaviorData = window.opti_behaviorData||{}; window.opti_behaviorData.dashboard = resp.data; buildCharts(); } })
		        .finally(function(){ setTimeout(ensure, 500); });
		      return;
		    }
		    var needsInit = false;
		    var ids = ['sessions-chart','browsers-chart','os-chart','countries-chart','referrers-chart'];
		    for (var i=0;i<ids.length;i++){
		      var el = document.getElementById(ids[i]);
		      if (el && !hasData(el)) { needsInit = true; break; }
		    }

			    // Reflect empty-states for all known chart widgets (device-types-pie handled by master function)
			    try{
			      var typeMap = {'sessions-chart':'sessions','browsers-chart':'browsers','os-chart':'os','countries-chart':'countries','referrers-chart':'referrers'};
			      var all = ['sessions-chart','browsers-chart','os-chart','countries-chart','referrers-chart'];
			      all.forEach(function(cid){ if(window.optibehavior_showEmptyStateForCanvas){ optibehavior_showEmptyStateForCanvas(cid, typeMap[cid]||'sessions'); } });
			    }catch(e){}

		    if (needsInit) { buildCharts(); setTimeout(ensure, 500); }
		  }
		  window.addEventListener('pageshow', function(){ attempts=0; setTimeout(ensure, 300); });
		  document.addEventListener('visibilitychange', function(){ if (!document.hidden){ attempts=0; setTimeout(ensure, 300); } });
		  // Initial guard after load
		  setTimeout(ensure, 600);
		})();

		// Date range wiring
		document.getElementById('apply-range')?.addEventListener('click', function(){
			const s = document.getElementById('start-date')?.value;
			const e = document.getElementById('end-date')?.value;
			if(!s || !e){ alert('Please select start and end dates.'); return; }
			const ps = document.getElementById('dashboard-period');
			if(ps) ps.value = 'custom';
			const params = new URLSearchParams(window.location.search);
			params.set('period','custom'); params.set('start_date', s); params.set('end_date', e);
			const newUrl = window.location.pathname + '?' + params.toString();
			window.location.href = newUrl; // full page reload with selected range
		});

		document.getElementById('dashboard-period')?.addEventListener('change', function(){
			const period = this.value;
			if(period !== 'custom'){
				const params = new URLSearchParams(window.location.search);
				params.set('period', period); params.delete('start_date'); params.delete('end_date');
				const newUrl = window.location.pathname + '?' + params.toString();
				window.location.href = newUrl; // full page reload for preset periods
			}
		});

		// Initialize Traffic Overview Chart (Chart.js v4.5.0 compatible)
		(function initTrafficOverviewChart() {
			// Wait for both DOM and Chart.js to be ready
			function initChart() {
				if (typeof Chart === 'undefined') {
					setTimeout(initChart, 100);
					return;
				}

				const ctx = document.getElementById('sessions-chart');
				if (!ctx) {
					setTimeout(initChart, 100);
					return;
				}

				// Prevent duplicate initialization
				if (window.sessionsChart) {
					return;
				}

				const chartData = dash.charts && dash.charts.sessions_chart ? dash.charts.sessions_chart : [];
				const labels = chartData.map(item => item.date);
				const sessions = chartData.map(item => item.sessions || 0);
				const visitors = chartData.map(item => item.visitors || 0);
				const pageviews = chartData.map(item => item.pageviews || 0);

				// Create the chart with enhanced options
				window.sessionsChart = new Chart(ctx, {
					type: 'line',
					data: {
						labels: labels,
						datasets: [
							{
								label: 'Visitors',
								data: visitors,
								borderColor: '#1f77b4',
								backgroundColor: 'rgba(31,119,180,0.15)',
								borderWidth: 2,
								fill: false,
								tension: 0.35,
								pointRadius: 4,
								pointHoverRadius: 6,
								pointBackgroundColor: '#1f77b4',
								pointBorderColor: '#fff',
								pointBorderWidth: 2
							},
							{
								label: 'Sessions',
								data: sessions,
								borderColor: '#ff7f0e',
								backgroundColor: 'rgba(255,127,14,0.15)',
								borderWidth: 2,
								fill: true,
								tension: 0.35,
								pointRadius: 4,
								pointHoverRadius: 6,
								pointBackgroundColor: '#ff7f0e',
								pointBorderColor: '#fff',
								pointBorderWidth: 2
							},
							{
								label: 'Page Views',
								data: pageviews,
								borderColor: '#2ca02c',
								backgroundColor: 'rgba(44,160,44,0.15)',
								borderWidth: 2,
								fill: false,
								tension: 0.35,
								pointRadius: 4,
								pointHoverRadius: 6,
								pointBackgroundColor: '#2ca02c',
								pointBorderColor: '#fff',
								pointBorderWidth: 2
							}
						]
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						interaction: {
							mode: 'index',
							intersect: false
						},
						plugins: {
							legend: {
								display: true,
								position: 'top',
								labels: {
									usePointStyle: true,
									padding: 15,
									font: {
										size: 12,
										weight: '500'
									}
								}
							},
							tooltip: {
								enabled: true,
								mode: 'index',
								intersect: false,
								backgroundColor: 'rgba(0, 0, 0, 0.8)',
								titleFont: {
									size: 13,
									weight: 'bold'
								},
								bodyFont: {
									size: 12
								},
								padding: 12,
								cornerRadius: 6,
								displayColors: true,
								callbacks: {
									label: function(context) {
										let label = context.dataset.label || '';
										if (label) {
											label += ': ';
										}
										label += context.parsed.y;
										return label;
									}
								}
							}
						},
						scales: {
							y: {
								beginAtZero: true,
								grid: {
									color: '#f1f3f4',
									drawBorder: false
								},
								ticks: {
									font: {
										size: 11
									},
									color: '#6b7280',
									padding: 8
								}
							},
							x: {
								grid: {
									display: false,
									drawBorder: false
								},
								ticks: {
									font: {
										size: 11
									},
									color: '#6b7280',
									padding: 8
								}
							}
						},
						animation: {
							duration: 750,
							easing: 'easeInOutQuart'
						}
					}
				});
			}

			// Start initialization
			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', initChart);
			} else {
				initChart();
			}
		})();

		// Device types pie + new widgets
		(function initCharts(){
			  if (typeof Chart === 'undefined') { setTimeout(initCharts, 300); return; }
			  // Helpers
			  function colors(n){ const base=['#6366F1','#10B981','#F59E0B','#EF4444','#3B82F6','#8B5CF6','#14B8A6','#F472B6','#84CC16','#06B6D4']; return Array.from({length:n}, (_,i)=>base[i%base.length]); }
			  // DEVICE TYPES PIE - handled by master initDeviceTypesWidget() function
			  // BROWSERS BAR
			  const brEl = document.getElementById('browsers-chart');
			  if (brEl && window.opti_behaviorData && window.opti_behaviorData.dashboard) {
			    const items = (window.opti_behaviorData.dashboard.charts?.browsers)||[];
			    // Aggregate duplicate labels (e.g., multiple 'Unknown' buckets)
			    const labelMap = new Map();
			    for (const it of items) {
			      let key = (it && it.browser) ? String(it.browser).trim() : '';
			      key = key ? key : 'Unknown';
			      const low = key.toLowerCase();
			      if (low === 'unknown' || low === 'undefined' || low === 'other') key = 'Unknown';
			      labelMap.set(key, (labelMap.get(key) || 0) + Number(it?.count || 0));
			    }
			    labelMap.delete('Unknown');
			    const labels = Array.from(labelMap.keys());
			    const data = Array.from(labelMap.values());
			    // Destroy existing chart if it exists
			    const existingChart = Chart.getChart(brEl);
			    if (existingChart) existingChart.destroy();
			    new Chart(brEl, {
			      type: 'bar',
			      data: { labels, datasets: [{ label: 'Browsers', data, backgroundColor: colors(data.length) }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
			      options: { indexAxis: 'y',
			        responsive: true,
			        maintainAspectRatio: false,
			        layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
			        plugins: { legend: { display: false } },
			        elements: { bar: { borderRadius: 6, borderSkipped: false } },
			        scales: {
			          x: { display: false,
			            grid: { display: false, drawBorder: false },
			            ticks: { autoSkip: false, maxRotation: 45, minRotation: 45, align: 'end', color: '#6b7280', font: { size: 12 } }
			          },
			          y: {

			            ticks: { color: '#6b7280', font: { size: 12 } },
			            grid: { display: false }
			          }
			        }
			      }
			    });
			  }
			  // OS PIE (prefer server-provided operating_systems; fallback to deriving from visitors)
			  const osEl = document.getElementById('operating-systems-chart');
			  if (osEl && window.opti_behaviorData && window.opti_behaviorData.dashboard) {
			    const osItems = (window.opti_behaviorData.dashboard.charts?.operating_systems)||[];
			    const filtered = osItems.filter(i=>{ const s=(i?.os||'').trim().toLowerCase(); return s && s!=='unknown' && s!=='undefined' && s!=='other'; });
			    let labels = filtered.map(i=>i.os);
			    let data = filtered.map(i=>i.count||0);
			    if (!labels.length && window.opti_behaviorData.dashboard.visitors) {
			      const arr = window.opti_behaviorData.dashboard.visitors || [];
			      const map = {};
			      arr.forEach(v=>{ const raw=(v.os||''); const k=raw.trim(); const lk=k.toLowerCase(); if(!k||lk==='unknown'||lk==='undefined'||lk==='other') return; map[k]=(map[k]||0)+1; });
			      labels = Object.keys(map);
			      data = labels.map(l=>map[l]);
			    }
			    if (labels.length) {
      // Destroy existing chart if it exists
      const existingOsChart = Chart.getChart(osEl);
      if (existingOsChart) existingOsChart.destroy();
      new Chart(osEl, {
        type: 'pie',
        data: {
          labels,
          datasets: [{
            label: 'Operating Systems',
            data,
            backgroundColor: colors(data.length)
          }]
        },
        options: {
          responsive: true,
          plugins: {
            legend: { display: false }, // Hide Chart.js legend - using custom HTML legend instead
            tooltip: {
              callbacks: {
                label: function (ctx) {
                  try {
                    var total = (ctx.dataset && ctx.dataset.data || []).reduce(function (a, b) { return a + (+b || 0); }, 0);
                    var v = ctx.parsed || 0;
                    var pct = total ? ((v / total) * 100).toFixed(1) : 0;
                    return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
                  } catch (e) {
                    return (ctx.label || '') + ': ' + (ctx.parsed || 0);
                  }
                }
              }
            }
          }
        }
      });
    }
			  }
			  // COUNTRIES HORIZONTAL BAR
			  const cEl = document.getElementById('countries-chart');
			  if (cEl && window.opti_behaviorData && window.opti_behaviorData.dashboard) {
			    const items = (window.opti_behaviorData.dashboard.charts?.countries)||[];
			    const labels = items.map(i=>i.country_name||i.country||'Unknown');
			    const data = items.map(i=>i.count||0);
			    // Destroy existing chart if it exists
			    const existingCountriesChart = Chart.getChart(cEl);
			    if (existingCountriesChart) existingCountriesChart.destroy();
			    new Chart(cEl, {
			      type: 'bar',
			      data: { labels, datasets: [{ label: 'Countries', data, backgroundColor: colors(data.length) }] },
			      plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
			      options: {
			        indexAxis: 'y',
			        responsive: true,
			        maintainAspectRatio: false,
			        layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
			        plugins: { legend: { display: false } },
			        elements: { bar: { borderRadius: 6, borderSkipped: false } },
			        scales: {
			          x: { display: false, grid: { display: false, drawBorder: false } },
			          y: { ticks: { autoSkip: false, color: '#6b7280', font: { size: 12 } }, grid: { display: false } }
			        }
			      }
			    });
			  }
			  // Referrers (fallback init)
			  const rEl = document.getElementById('referrers-chart');
			  if (rEl && window.opti_behaviorData && window.opti_behaviorData.dashboard) {
			    const items = (window.opti_behaviorData.dashboard.charts?.referrers)||[];
			    const labels = items.map(i=>i.referrer||'Direct / None');
			    const data = items.map(i=>i.count||0);
			    // Destroy existing chart if it exists
			    const existingReferrersChart = Chart.getChart(rEl);
			    if (existingReferrersChart) existingReferrersChart.destroy();
			    new Chart(rEl, {
      plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
			      type: 'bar',
			      data: { labels, datasets: [{ label: 'Referrers', data, backgroundColor: colors(data.length) }] },
			      options: {
        indexAxis: 'y',
			        responsive: true,
			        maintainAspectRatio: false,
			        layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
			        plugins: { legend: { display: false } },
			        elements: { bar: { borderRadius: 6, borderSkipped: false } },
			        scales: {
			          x: {
			            grid: { display: false, drawBorder: false },
			            display: false
			          },
			          y: {

			            ticks: { color: '#6b7280', font: { size: 12 } },
			            grid: { display: false }
			          }
			        }
			      }
			    });
			  }

			  // USER INTENT PIE
			  const intentEl = document.getElementById('user-intent-chart');
			  if (intentEl) {
			    // Get intent data from the rendered HTML legend
			    const intentWidget = document.querySelector('.user-intent-widget');
			    if (intentWidget) {
			      const legendItems = intentWidget.querySelectorAll('.legend-item');
			      const labels = [];
			      const data = [];
			      const backgroundColors = ['#e91e63', '#7c3aed', '#f59e0b']; // low, medium, high

			      legendItems.forEach((item, index) => {
			        const label = item.querySelector('.legend-label')?.textContent?.trim() || '';
			        const sessionText = item.querySelector('.legend-sessions')?.textContent?.trim() || '0';
			        const sessions = parseInt(sessionText.replace(/[^\d]/g, '')) || 0;

			        if (sessions > 0) {
			          labels.push(label);
			          data.push(sessions);
			        }
			      });

			      if (labels.length > 0) {
			        // Destroy existing chart if it exists
			        const existingIntentChart = Chart.getChart(intentEl);
			        if (existingIntentChart) existingIntentChart.destroy();

			        new Chart(intentEl, {
			          type: 'pie',
			          data: {
			            labels: labels,
			            datasets: [{
			              label: 'User Intent',
			              data: data,
			              backgroundColor: backgroundColors.slice(0, data.length)
			            }]
			          },
			          options: {
			            responsive: true,
			            maintainAspectRatio: false,
			            plugins: {
			              legend: { display: false }, // Hide Chart.js legend - using custom HTML legend instead
			              tooltip: {
			                callbacks: {
			                  label: function(ctx) {
			                    try {
			                      const total = (ctx.dataset && ctx.dataset.data || []).reduce((a, b) => a + (+b || 0), 0);
			                      const v = ctx.parsed || 0;
			                      const pct = total ? ((v / total) * 100).toFixed(1) : 0;
			                      return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
			                    } catch(e) {
			                      return (ctx.label || '') + ': ' + (ctx.parsed || 0);
			                    }
			                  }
			                }
			              }
			            }
			          }
			        });
			      }
			    }
			  }
			})();

		// Refresh button functionality
		document.getElementById('refresh-dashboard')?.addEventListener('click', function() {
			// Full page reload to ensure all widgets reflect server-rendered data
			window.location.reload();
		});

		// Period selector change handler
		document.getElementById('dashboard-period')?.addEventListener('change', function() {
			const period = this.value;
			if (period !== 'custom') {
				const params = new URLSearchParams(window.location.search);
				params.set('period', period); params.delete('start_date'); params.delete('end_date');
				const newUrl = window.location.pathname + '?' + params.toString();
				window.location.href = newUrl;
			}
		});

		// Safe auto-refresh for real-time visitors every 30 seconds with guards
		(function(){
			let optibehaviorRefreshing = false;
			setInterval(function(){
				if (document.hidden) return;
				if (optibehaviorRefreshing) return;
				optibehaviorRefreshing = true;
				const period = document.getElementById('dashboard-period')?.value || 'last7days';
				fetch(ajaxurl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: 'action=optibehavior_dashboard_data&period=' + encodeURIComponent(period) + '&nonce=' + encodeURIComponent(opti_behaviorData?.nonce || '')
				})
				.then(r => r.json())
				.then(data => {
					if (data && data.success && data.data && data.data.realtime) {
						updateRealtimeVisitors(data.data.realtime.active_visitors || []);
					}
				})
				.catch(() => {})
				.finally(() => { optibehaviorRefreshing = false; });
			}, 30000);
		})();

		function refreshDashboard(period) {
			// Show loading state
			const refreshBtn = document.getElementById('refresh-dashboard');
			if (refreshBtn) {
				refreshBtn.disabled = true;
				refreshBtn.innerHTML = '<span class="refresh-icon">⏳</span> Loading...';
			}

			const s = document.getElementById('start-date')?.value || '';
			const e = document.getElementById('end-date')?.value || '';
			fetch(ajaxurl, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded',
				},
				body: 'action=optibehavior_dashboard_data&period=' + encodeURIComponent(period) + '&start_date=' + encodeURIComponent(s) + '&end_date=' + encodeURIComponent(e) + '&nonce=' + (opti_behaviorData?.nonce || '')
			})
			.then(response => response.json())
			.then(data => {
				if (data.success) {
					updateDashboardData(data.data);
				}
			})
			.catch(error => {
				// console.error('Dashboard refresh failed:', error);
			})
			.finally(() => {
				// Reset button state
				if (refreshBtn) {
					refreshBtn.disabled = false;
					refreshBtn.innerHTML = '<span class="refresh-icon">🔄</span> Refresh';
				}
			});
		}

		function fmtMMSS(sec){ sec = Math.max(0, parseInt(sec||0,10)); var m = Math.floor(sec/60), s = sec%60; return m+':'+(s<10?('0'+s):s); }
		function updateDashboardData(data) {
			// Update statistics values
			if (data.stats) {
				updateStatCard('visitors', data.stats.visitors);
				updateStatCard('sessions', data.stats.sessions);
				updateStatCard('pageviews', data.stats.pageviews);
				updateStatCard('avg_session_time', fmtMMSS(data.stats.avg_session_time));
				if (typeof data.stats.avg_scroll_depth !== 'undefined') {
					updateStatCard('avg_scroll_depth', (data.stats.avg_scroll_depth||0) + '%');
				}
				updateStatCard('bounce_rate', (data.stats.bounce_rate||0) + '%');
			}

			// Update change badges if provided
			if (data.changes) {
				const upd = (key, delta) => { try {
					const card = document.querySelector('.stat-card[data-stat="' + key + '"]') || Array.from(document.querySelectorAll('.stat-card')).find(c => (c.querySelector('.stat-label')?.textContent||'').toLowerCase().includes(key.replace(/_/g,'')) );
					if (!card) return;
					const el = card.querySelector('.stat-change'); if (!el) return;
					const d = Math.round(delta||0);
					el.textContent = (d>0?'+':'') + d + '% vs last period';
					el.classList.remove('positive','negative','neutral');
					el.classList.add(d>0?'positive':(d<0?'negative':'neutral'));
				} catch(e){} };
				upd('visitors', data.changes.visitors);
				upd('sessions', data.changes.sessions);
				upd('pageviews', data.changes.pageviews);
				upd('avg_session_time', data.changes.avg_session_time);
				upd('avg_scroll_depth', data.changes.avg_scroll_depth);
				upd('bounce_rate', data.changes.bounce_rate);
			}

			// Update real-time visitors
			if (data.realtime && data.realtime.active_visitors) {
				updateRealtimeVisitors(data.realtime.active_visitors);
			}


			// Update browsers bar
			if (data.charts && data.charts.browsers) {
				updateBrowsers(data.charts.browsers);
			}

			// Update operating systems bar
			if (data.charts && (data.charts.operating_systems || data.visitors)) {
				updateOperatingSystems(data.charts.operating_systems || []);
			}

			// Update countries bar (horizontal)
			if (data.charts && data.charts.countries) {
				updateCountries(data.charts.countries);
			}

			// Update top pages
			if (data.charts && data.charts.top_pages) {
				updateTopPages(data.charts.top_pages);
			}
			// Update referrers
			if (data.charts && data.charts.referrers) {
				updateReferrers(data.charts.referrers);
			}

			// Update sessions chart
			if (data.charts && data.charts.sessions_chart && window.sessionsChart) {
				updateSessionsChart(data.charts.sessions_chart);
			}
		}

		function updateStatCard(type, value) {
			const statCards = document.querySelectorAll('.stat-card');
			const normalize = s => (s||'').toLowerCase().replace(/[^a-z]/g, '');
			const needle = normalize(type);
			statCards.forEach(card => {
				const raw = card.querySelector('.stat-label')?.textContent || '';
				const label = normalize(raw);
				if (label && label.includes(needle)) {
					const valueElement = card.querySelector('.stat-value');
					if (valueElement) {
						valueElement.textContent = value;
					}
				}
			});
		}


		function truncateUrl(url, maxLen){
			if(!url) return '';
			var limit = maxLen || 80;
			if(url.length <= limit) return url;
			var left = Math.ceil((limit-1)/2);
			var right = Math.floor((limit-1)/2);
			return url.substring(0,left) + '…' + url.substring(url.length-right);
		}

		function updateTopPages(topPages) {
			const container = document.querySelector('.top-pages');
			if (!container) return;

			let html = '';
			topPages.forEach(page => {
				html += `
					<div class="page-item">
						<div class="page-info">
							<div class="page-title-row"><div class="page-title">\${page.title}</div><div class="page-actions"><a class="optibehavior-heatmap-btn" target="_blank" href="\${page.pc_heatmap||'#'}" aria-label="Open PC heatmap for \${page.title}">🖥️ PC</a> <a class="optibehavior-heatmap-btn alt" target="_blank" href="\${page.mobile_heatmap||'#'}" aria-label="Open Mobile heatmap for \${page.title}">📱 Mobile</a></div></div>
							<a class="page-url" href="\${page.url}" target="_blank" rel="noopener noreferrer" title="\${page.url}">\${truncateUrl(page.url, 80)}</a>
						</div>
						<div class="page-stats">
							<span class="page-views">\${page.views}</span>
							
								<a class="optibehavior-heatmap-btn" target="_blank" href="\${page.pc_heatmap||'#'}" aria-label="Open PC heatmap for \${page.title}">🖥️ PC</a>
								<a class="optibehavior-heatmap-btn alt" target="_blank" href="\${page.mobile_heatmap||'#'}" aria-label="Open Mobile heatmap for \${page.title}">📱 Mobile</a>
						</div>
					</div>
				`;
			});
			container.innerHTML = html;
		}

		function updateSessionsChart(chartData) {
			if (!window.sessionsChart) return;
			const labels = chartData.map(item => item.date);
			const sessions = chartData.map(item => item.sessions || 0);
			const visitors = chartData.map(item => item.visitors || 0);
			const pageviews = chartData.map(item => item.pageviews || 0);
			window.sessionsChart.data.labels = labels;
			window.sessionsChart.data.datasets = [
				{ label: 'Visitors', data: visitors, borderColor: '#1f77b4', backgroundColor: 'rgba(31,119,180,0.15)', borderWidth: 2, fill: false, tension: 0.35 },
				{ label: 'Sessions', data: sessions, borderColor: '#ff7f0e', backgroundColor: 'rgba(255,127,14,0.15)', borderWidth: 2, fill: true, tension: 0.35 },
				{ label: 'Page Views', data: pageviews, borderColor: '#2ca02c', backgroundColor: 'rgba(44,160,44,0.15)', borderWidth: 2, fill: false, tension: 0.35 }
			];
			window.sessionsChart.update();
		}


			function updateBrowsers(items){
				const el = document.getElementById('browsers-chart');
				if(!el || typeof Chart==='undefined') return;
				// Aggregate duplicate labels and normalize Unknown
				const labelMap = new Map();
				(items||[]).forEach(it => {
					let key = (it && it.browser) ? String(it.browser).trim() : '';
					key = key ? key : 'Unknown';
					const low = key.toLowerCase();
					if (low === 'unknown' || low === 'undefined' || low === 'other') key = 'Unknown';
					labelMap.set(key, (labelMap.get(key) || 0) + Number(it?.count || 0));
				});
				labelMap.delete('Unknown');
				const labels = Array.from(labelMap.keys());
				const data = Array.from(labelMap.values());
				if(!window.browsersBar){ window.browsersBar = new Chart(el,{
					type:'bar',
					data:{ labels, datasets:[{ label:'Browsers', data, backgroundColor:['#6366F1','#10B981','#F59E0B','#EF4444','#3B82F6','#8B5CF6','#14B8A6'] }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
					options:{ indexAxis:'y',
						responsive:true,
						maintainAspectRatio:false,
						layout:{ padding:{ top:8,right:64,bottom:8,left:12 } },
						plugins:{ legend:{ display:false } },
						elements:{ bar:{ borderRadius:6, borderSkipped:false } },
						scales:{ x:{ display:false, grid:{ display:false, drawBorder:false } }, y:{  ticks:{ color:'#6b7280', font:{ size:12 } }, grid:{ display:false } } }
					}
				}); }
				else { window.browsersBar.data.labels = labels; window.browsersBar.data.datasets[0].data = data; window.browsersBar.update(); }
			}

			function updateOperatingSystems(items){
				const el = document.getElementById('operating-systems-chart');
				if(!el || typeof Chart==='undefined') return;
				const cleaned = (items||[]).filter(it=>{ const s=((it?.os)||(it?.name)||'').trim().toLowerCase(); return s && s!=='unknown' && s!=='undefined' && s!=='other'; });
				let labels = cleaned.map(i=>i.os||i.name);
				let data = cleaned.map(i=>i.count||0);
				if(!labels.length && window.opti_behaviorData?.dashboard?.visitors){
					const map={}; (window.opti_behaviorData.dashboard.visitors||[]).forEach(v=>{ const k=(v.os?String(v.os).trim():''); const lk=k.toLowerCase(); if(!k||lk==='unknown'||lk==='undefined'||lk==='other') return; map[k]=(map[k]||0)+1; });
					labels = Object.keys(map); data = labels.map(k=>map[k]);
				}
				if(!labels.length) return;
				if(!window.osPie){
					window.osPie = new Chart(el,{
						type:'pie',
						data:{
							labels,
							datasets:[{
								label:'Operating Systems',
								data,
								backgroundColor:['#06B6D4','#84CC16','#8B5CF6','#F472B6','#F59E0B']
							}]
						},
						options:{
							responsive:true,
							maintainAspectRatio:false,
							plugins:{
								legend:{ display: false }, // Hide Chart.js legend - using custom HTML legend instead
								tooltip:{
									callbacks:{
										label:function(ctx){
											try{
												var total=(ctx.dataset&&ctx.dataset.data||[]).reduce(function(a,b){return a+(+b||0)},0);
												var v=ctx.parsed||0;
												var pct = total? ((v/total)*100).toFixed(1):0;
												return (ctx.label||'')+': '+v+' ('+pct+'%)';
											}catch(e){
												return (ctx.label||'')+': '+(ctx.parsed||0);
											}
										}
									}
								}
							}
						}
					});
				}
				else { window.osPie.data.labels = labels; window.osPie.data.datasets[0].data = data; window.osPie.update(); }
			}

				function updateCountries(items){
					const el = document.getElementById('countries-chart');
					if(!el || typeof Chart==='undefined') return;
					const labels = (items||[]).map(i=> (i.country_name || i.country || 'Unknown'));
					const data = (items||[]).map(i=> (i.count || 0));
					if(!labels.length) return;
					if(!window.countriesBar){
						window.countriesBar = new Chart(el, {
							type: 'bar',
							data: { labels, datasets: [{ label: 'Countries', data, backgroundColor: ['#06B6D4','#84CC16','#8B5CF6','#F472B6','#F59E0B','#10B981','#3B82F6','#F43F5E','#22C55E','#A78BFA'] }] },
							plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
							options: {
								indexAxis: 'y',
								responsive: true,
								maintainAspectRatio: false,
								layout: { padding: { top: 8, right: 64, bottom: 8, left: 12 } },
								plugins: { legend: { display:false } },
								elements: { bar: { borderRadius: 6, borderSkipped: false } },
								scales: {
									x: { display:false, grid: { display:false, drawBorder:false } },
									y: { grid: { display:false }, ticks: { autoSkip:false, color:'#6b7280', font:{ size:12 } } }
								}
							}
						});
					} else {
						window.countriesBar.data.labels = labels;
						window.countriesBar.data.datasets[0].data = data;
						window.countriesBar.update();
					}
				}


			function updateReferrers(items){
				const el = document.getElementById('referrers-chart');
				if(!el || typeof Chart==='undefined') return;
				const labels = (items||[]).map(i=>i.referrer||'Direct / None');
				const data = labels.map((_,i)=> (items[i].count||0));
				if(!window.referrersBar){ window.referrersBar = new Chart(el,{
					type:'bar',
					data:{ labels, datasets:[{ label:'Referrers', data, backgroundColor:['#0ea5e9','#22c55e','#a78bfa','#e879f9','#fb923c','#10b981'] }] }, plugins: (window.optibehaviorValueLabelsPlugin ? [window.optibehaviorValueLabelsPlugin] : []),
					options:{ indexAxis:'y',
						responsive:true,
						maintainAspectRatio:false,
						layout:{ padding:{ top:8,right:64,bottom:8,left:12 } },
						plugins:{ legend:{ display:false } },
						elements:{ bar:{ borderRadius:6, borderSkipped:false } },
						scales:{ x:{ display:false, grid:{ display:false, drawBorder:false } }, y:{  ticks:{ color:'#6b7280', font:{ size:12 } }, grid:{ display:false } } }
					}
				}); }
				else { window.referrersBar.data.labels = labels; window.referrersBar.data.datasets[0].data = data; window.referrersBar.update(); }
			}

		function updateRealtimeVisitors(visitors) {
			function shortIP(ip){
				ip = (ip||'').toString().trim(); if(!ip) return '-';
				if (ip.indexOf(':') !== -1) { return ip.slice(0,7) + '…' + ip.slice(-7); }
				return ip;
			}

			const container = document.getElementById('realtime-visitors');
			if (!container) return;


				// Ensure the map initializes even when there are 0 visitors
				(function(){
					var el = document.getElementById('realtime-map'); if(!el) return;
					if (window.realtimeMap) return;
					function init(){ if(window.realtimeMap) return; window.realtimeMap = L.map(el, { worldCopyJump:true, attributionControl:false, minZoom:1 }); L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 5, attribution: '' }).addTo(window.realtimeMap); window.rtMapMarkers = {}; try{ window.realtimeMap.fitWorld({ animate:false }); }catch(e){} }
					if (window.L) { init(); }
					else { /* Leaflet not yet available; will be retried by ensureRealtimeMap */ }
				})();

			if (visitors.length === 0) {
				container.innerHTML = '<div class="optibehavior-empty-state is-visible"><svg viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M16 11a4 4 0 1 0-8 0"></path><path d="M3 21a7 7 0 0 1 18 0"></path></svg><div class="optibehavior-empty-title">No active visitors right now</div><div class="optibehavior-empty-sub">Traffic updates in real-time.</div></div>';
				if (typeof window.updateRealtimeMap === 'function') { window.updateRealtimeMap([]); }
				return;
			}

			let html = '';
			visitors.forEach(visitor => {
				html += `
					<div class="visitor-item grid">
						<span class="visitor-datetime">\${(visitor.visited_at || '') + (visitor.time_ago ? ' - <span class="ago">' + visitor.time_ago + '</span>' : '')}</span>
						<span class="visitor-flag-country"><span class="visitor-flag">\${visitor.flag}</span> <span class="visitor-location">\${visitor.country}</span></span>
						<span class="visitor-pageblock"><span class="visitor-title">\${visitor.page_title || ''}</span><a class="visitor-url" href="\${visitor.current_url || '#'}" target="_blank" rel="noopener">\${visitor.current_url || ''}</a></span>
						<span class="visitor-ip-col"><span class="visitor-ip-pill">\${shortIP(visitor.ip)}<\/span></span>
					</div>
				`;
			});
			container.innerHTML = html;

			// Update visitor count
			const countElement = document.querySelector('.visitor-count');
			if (countElement) {
				countElement.textContent = visitors.length;
			}

			// ---- Real-time Map (Leaflet) ----
			// Leaflet is now enqueued via wp_enqueue_script
			(function(){
				function loadLeaflet(cb){
					if(window.L){
						cb();
						return;
					}
					// Wait for Leaflet to load (it's enqueued in the page)
					var attempts = 0;
					var checkLeaflet = setInterval(function(){
						if(window.L || attempts++ > 50){
							clearInterval(checkLeaflet);
							if(window.L){
								cb();
							} else {
								var el=document.getElementById('realtime-map');
								if(el && !el.querySelector('.map-fallback')){
									el.innerHTML='<div class="map-fallback">Map unavailable</div>';
								}
							}
						}
					}, 100);
				}

				const COUNTRY_CENTROIDS = {
					'US':[37.8,-96], 'CA':[56,-106], 'MX':[23,-102], 'BR':[-10,-55], 'AR':[-34,-64], 'CL':[-30,-71], 'CO':[4,-74], 'PE':[-9,-75], 'VE':[8,-66],
					'GB':[54,-2], 'IE':[53,-8], 'FR':[46,2], 'DE':[51,10], 'ES':[40,-4], 'PT':[39,-8], 'IT':[42,12], 'NL':[52,5], 'BE':[50.5,4.5], 'CH':[47,8], 'AT':[47.5,14],
					'PL':[52,19], 'CZ':[49.8,15.5], 'SK':[48.7,19.7], 'HU':[47,19], 'RO':[45.9,25], 'BG':[42.7,25.5], 'GR':[39,22], 'SE':[62,15], 'NO':[62,10], 'FI':[64,26], 'DK':[56,10], 'IS':[65,-19], 'EE':[59,26], 'LV':[57,25], 'LT':[55,24],
					'RU':[61,99], 'UA':[49,32], 'BY':[53,28], 'TR':[39,35], 'IL':[31.5,35], 'SA':[24,45], 'AE':[24.5,54.5], 'IR':[32,53], 'IQ':[33,44], 'JO':[31,36], 'LB':[33.9,35.8], 'SY':[35,38], 'QA':[25.3,51.2], 'KW':[29.3,47.5], 'OM':[21,57],
					'IN':[22,79], 'PK':[30,70], 'BD':[24,90], 'LK':[7,81], 'NP':[28,84],
					'CN':[35,103], 'HK':[22.3,114.2], 'TW':[23.7,121], 'JP':[36,138], 'KR':[36,128], 'VN':[16,106], 'TH':[15,101], 'MY':[4,102], 'SG':[1.35,103.8], 'ID':[-2,118], 'PH':[12.7,122],
					'AU':[-25,133], 'NZ':[-41,174],
					'EG':[27,30], 'MA':[31,-7], 'DZ':[28,2.6], 'TN':[34,9], 'KE':[-1,37], 'NG':[9,8], 'GH':[7.9,-1], 'ET':[8,39], 'TZ':[-6,35], 'UG':[1,32], 'ZA':[-30,25]
				};
						// Normalize a country to ISO alpha-2
						function flagEmojiToCode(flag){ try{ if(!flag) return ''; const cps=[...flag]; if(cps.length<2) return ''; const base=0x1F1E6; const a=cps[0].codePointAt(0)-base; const b=cps[1].codePointAt(0)-base; if(a<0||a>25||b<0||b>25) return ''; return String.fromCharCode(65+a,65+b); }catch(e){ return ''; } }
						const NAME_TO_CODE = { 'FRANCE':'FR','UNITED STATES':'US','USA':'US','UNITED KINGDOM':'GB','UK':'GB','GREAT BRITAIN':'GB','CANADA':'CA','MOROCCO':'MA','ALGERIA':'DZ','TUNISIA':'TN','SPAIN':'ES','PORTUGAL':'PT','GERMANY':'DE','ITALY':'IT','NETHERLANDS':'NL','BELGIUM':'BE','SWITZERLAND':'CH','AUSTRALIA':'AU','NEW ZEALAND':'NZ','INDIA':'IN','PAKISTAN':'PK','BANGLADESH':'BD','SRI LANKA':'LK','NEPAL':'NP','CHINA':'CN','HONG KONG':'HK','TAIWAN':'TW','JAPAN':'JP','SOUTH KOREA':'KR','VIETNAM':'VN','THAILAND':'TH','MALAYSIA':'MY','SINGAPORE':'SG','INDONESIA':'ID','PHILIPPINES':'PH','RUSSIA':'RU','UKRAINE':'UA','BELARUS':'BY','TURKEY':'TR','ISRAEL':'IL','SAUDI ARABIA':'SA','UAE':'AE','IRAN':'IR','IRAQ':'IQ','JORDAN':'JO','LEBANON':'LB','SYRIA':'SY','QATAR':'QA','KUWAIT':'KW','OMAN':'OM','EGYPT':'EG','KENYA':'KE','NIGERIA':'NG','GHANA':'GH','ETHIOPIA':'ET','TANZANIA':'TZ','UGANDA':'UG','SOUTH AFRICA':'ZA','POLAND':'PL','CZECHIA':'CZ','CZECH REPUBLIC':'CZ','SLOVAKIA':'SK','HUNGARY':'HU','ROMANIA':'RO','BULGARIA':'BG','GREECE':'GR','SWEDEN':'SE','NORWAY':'NO','FINLAND':'FI','DENMARK':'DK','ICELAND':'IS','ESTONIA':'EE','LATVIA':'LV','LITHUANIA':'LT','IRELAND':'IE','MEXICO':'MX','BRAZIL':'BR','ARGENTINA':'AR','CHILE':'CL','COLOMBIA':'CO','PERU':'PE','VENEZUELA':'VE' };
						function normalizeCountryCode(v){ let code=((v&& (v.country_code||v.countryCode||v.cc||''))+'').trim().toUpperCase(); if(/^[A-Z]{2}$/.test(code)) return code; const fromFlag=flagEmojiToCode(v&&v.flag); if(fromFlag) return fromFlag; const name=(((v&&v.country)||'')+'').trim().toUpperCase(); if(NAME_TO_CODE[name]) return NAME_TO_CODE[name]; return ''; }


				function countryToLatLng(code){ code=(code||'').toUpperCase(); return COUNTRY_CENTROIDS[code] || null; }

				function ensureRealtimeMap(){
					return new Promise(function(resolve){
						var el=document.getElementById('realtime-map'); if(!el){ resolve(null); return; }
						function init(){ if(!window.realtimeMap){ window.realtimeMap = L.map(el, { worldCopyJump:false, attributionControl:false, minZoom:1, zoomAnimation:false, markerZoomAnimation:false, zoomSnap:1, maxBounds:[[-85,-180],[85,180]], maxBoundsViscosity:0.0 }); L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 5, attribution: '', noWrap:true, continuousWorld:false }).addTo(window.realtimeMap); window.rtMapMarkers = {}; try{ window.realtimeMap.setView([20,0], 2); setTimeout(function(){ try{ window.realtimeMap.invalidateSize(true); }catch(e){} }, 0); setTimeout(function(){ try{ window.realtimeMap.invalidateSize(true); }catch(e){} }, 300); }catch(e){} } resolve(window.realtimeMap); }
						if (window.L) { init(); }
						else { var n=0; (function wait(){ if(window.L){ init(); } else if(n++<50){ setTimeout(wait,100); } else { resolve(null); } })(); }
					});
				}

				window.updateRealtimeMap = function(visitors){
					var data = Array.isArray(visitors) ? visitors.slice() : [];
					ensureRealtimeMap().then(function(map){
						if(!map) return;
						try{ map.invalidateSize(true); }catch(e){}
						var markers = window.rtMapMarkers || (window.rtMapMarkers = {});
						var active = {};
						// Group visitors by normalized country code so we place ONE marker per country
						var groups = {};
						data.forEach(function(v){
							var code = normalizeCountryCode(v);
							if(!code) return;
							var latlng = countryToLatLng(code);
							if(!(Array.isArray(latlng) && latlng.length === 2)) return;
							var lat = parseFloat(latlng[0]), lng = parseFloat(latlng[1]);
							if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
							var key = 'country:' + code;
							if(!groups[key]) groups[key] = { code: code, latlng: [lat, lng], visitors: [] };
							groups[key].visitors.push(v);
						});
						Object.keys(groups).forEach(function(key){
							var g = groups[key];
							active[key] = true;
							var latlng = g.latlng;
							var count = g.visitors.length;
							var title = g.code + ' — ' + count + ' live';
							if(!markers[key]){
								try {
									markers[key] = L.marker(latlng)
										.addTo(map)
										.bindTooltip(title);
									markers[key].setIcon(L.divIcon({ className: 'realtime-pulse-icon', iconSize: [50,50], iconAnchor: [25,25] }));
								} catch(e){}
							} else {
								try { markers[key].setLatLng(latlng); markers[key].setTooltipContent(title); } catch(e){}
							}
						});
						// Remove markers for countries no longer active
						Object.keys(markers).forEach(function(id){
							if(!active[id]){ try { map.removeLayer(markers[id]); } catch(e){} delete markers[id]; }
						});
						var ids = Object.keys(markers);
						try { map.invalidateSize(false); } catch(e){}
						if(ids.length){
							try {
								var bounds = L.latLngBounds(ids.map(function(id){ return markers[id].getLatLng(); }));
								if(bounds.isValid()){
									if(!window.rtMapDidAutoFit){ map.fitBounds(bounds, { padding:[20,20], animate:false }); window.rtMapDidAutoFit = true; }
								}
							} catch(e){}
						}
					});
				};
					// Fallback message if Leaflet fails to load within 5s (e.g., offline)
					setTimeout(function(){ if(!window.L){ var el=document.getElementById('realtime-map'); if(el && !el.querySelector('.map-fallback')){ el.innerHTML='<div class="map-fallback">Map unavailable (offline)</div>'; } } }, 5000);

			})();
				if (typeof window.updateRealtimeMap === 'function') { window.updateRealtimeMap(visitors); }

		}

		// Initialize the realtime map immediately on page load (even with 0 visitors)
		(function initRealtimeMapOnLoad(){
			function tryInit(){
				var mapEl = document.getElementById('realtime-map');
				if(mapEl && window.L && typeof window.realtimeMap === 'undefined'){
					try {
						window.realtimeMap = L.map(mapEl, { worldCopyJump:false, attributionControl:false, minZoom:1, zoomAnimation:false, markerZoomAnimation:false, zoomSnap:1, maxBounds:[[-85,-180],[85,180]], maxBoundsViscosity:0.0 });
						L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 5, attribution: '', noWrap:true, continuousWorld:false }).addTo(window.realtimeMap);
						window.rtMapMarkers = {};
						window.realtimeMap.setView([20,0], 2);
						setTimeout(function(){ try{ window.realtimeMap.invalidateSize(true); }catch(e){} }, 0);
						setTimeout(function(){ try{ window.realtimeMap.invalidateSize(true); }catch(e){} }, 300);
					} catch(e) {
						// console.error('Failed to initialize realtime map:', e);
					}
				} else if(!window.L) {
					// Leaflet not loaded yet, try again
					setTimeout(tryInit, 100);
				}
			}
			if(document.readyState === 'loading'){
				document.addEventListener('DOMContentLoaded', tryInit);
			} else {
				tryInit();
			}
		})();

	// ---- Top Users Widget ----
	(function(){
		function fmt(t){ t=parseInt(t||0,10); if(t<60) return t+'s'; var h=Math.floor(t/3600), m=Math.floor((t%3600)/60), s=t%60; return (h?(h+':'):'')+('0'+m).slice(-2)+':'+('0'+s).slice(-2); }
		function esc(s){ return (s||'').toString().replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }
		function loadTU(){
			var fd = new FormData();
			fd.append('action','optibehavior_top_users');
			var nonce = 'nonce';
			fd.append('nonce', nonce);
			var periodEl = document.getElementById('dashboard-period');
			var sEl = document.getElementById('start-date');
			var eEl = document.getElementById('end-date');
			var per = periodEl ? (periodEl.value || 'last30days') : 'last30days';
			fd.append('period', per);
			if ((per === 'custom') || (sEl && eEl && sEl.value && eEl.value)) {
				fd.append('start_date', sEl && sEl.value ? sEl.value : '');
				fd.append('end_date', eEl && eEl.value ? eEl.value : '');
			}
			// Function to get flag image HTML for a country code
			function getFlagHTML(cc, countryName) {
				try {
					var code = (cc||'').toString().trim().toUpperCase();
					if(/^[A-Z]{2}$/.test(code)) {
						// Use flagcdn.com for high-quality flag images
						return '<img src="https://flagcdn.com/w20/' + code.toLowerCase() + '.png" ' +
							'srcset="https://flagcdn.com/w40/' + code.toLowerCase() + '.png 2x" ' +
							'alt="' + (countryName || code) + '" ' +
							'class="tu-flag-img" ' +
							'style="width:20px;height:15px;margin-right:6px;vertical-align:middle;border-radius:2px;box-shadow:0 1px 2px rgba(0,0,0,0.1);" />';
					}
				} catch(e) {}
				// Fallback to globe emoji for unknown countries
				return '<span style="margin-right:6px;">🌐</span>';
			}

			fetch('ajaxUrl', {method:'POST', credentials:'same-origin', body: fd})
			.then(r=>r.json()).then(function(resp){
				var body = document.getElementById('optibehavior-tu2-body'); if(!body) return;
				if(!resp || !resp.success || !resp.data || !resp.data.items || !resp.data.items.length){
					var wrap = body && body.closest ? body.closest('.optibehavior-table-wrap') : null;
					var content = wrap ? wrap.parentElement : null;
					if (wrap) wrap.style.display = 'none';
					if (content) {
						var empty = content.querySelector('.optibehavior-empty-state');
						if (!empty) {
							empty = document.createElement('div');
							empty.className = 'optibehavior-empty-state is-visible';
							empty.innerHTML = "<svg viewBox='0 0 24 24' fill='none' stroke='#9ca3af' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'><path d='M16 11a4 4 0 1 0-8 0'/><path d='M3 21a7 7 0 0 1 18 0'/></svg>"+
								"<div class='optibehavior-empty-title'>No engaged users for this period</div>"+
								"<div class='optibehavior-empty-sub'>As visitors engage more, you'll see them ranked here.</div>";
							content.appendChild(empty);
						}
					}
					return;
				}

				var rows = resp.data.items.slice(0,10).map(function(it,idx){
					return '<tr>'+
						'<td class="tu-rank">'+ (idx+1) +'</td>'+
						'<td><code class="tu-id">'+ esc(it.visitor_short||it.visitor_id) +'</code></td>'+
						'<td class="tu-num">'+ (it.daily_freq||0).toFixed(2) +'</td>'+
						'<td class="tu-num"><span class="tu-chip">'+ fmt(it.avg_session_time||0) +'</span></td>'+
						'<td class="tu-num">'+ fmt(it.total_time||0) +'</td>'+
						'<td class="tu-num"><span class="tu-badge">'+ (it.sessions||0) +'</span></td>'+
						'<td class="tu-num">'+ (it.pages_per_session||0).toFixed(2) +'</td>'+
						'<td>'+ getFlagHTML(it.country_code, it.country_name) +'<span class="tu-country-name">'+ esc(it.country_name||'') +'</span></td>'+
						'<td class="tu-last">'+ esc(it.last_seen_human||'') +'</td>'+
					'</tr>';
				}).join('');
				body.innerHTML = rows; (function(){try{ var wrap = body && body.closest ? body.closest('.optibehavior-table-wrap') : null; if (wrap) wrap.style.display = ''; var content = wrap ? wrap.parentElement : null; if (content) { var empty = content.querySelector('.optibehavior-empty-state'); if (empty) empty.remove(); } }catch(e){}})();
			}).catch(function(){ var body = document.getElementById('optibehavior-tu2-body'); if(body) body.innerHTML = '<tr><td colspan="9">Error loading data</td></tr>'; });
		}
		// Check if DOM is already loaded (inline scripts run after DOMContentLoaded)
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initTopUsers);
		} else {
			initTopUsers();
		}

		function initTopUsers() {
			var apply = document.getElementById('apply-range'); if(apply) apply.addEventListener('click', function(e){ e.preventDefault(); loadTU(); });
			var refresh = document.getElementById('refresh-dashboard'); if(refresh) refresh.addEventListener('click', function(e){ e.preventDefault(); loadTU(); });
			var periodEl = document.getElementById('dashboard-period'); if(periodEl) periodEl.addEventListener('change', loadTU);
			loadTU();
		}
	})();

	// Initialize realtime visitors with server-provided data
	(function(){
		if (typeof updateRealtimeVisitors === 'function') {
			var initialVisitors = " . wp_json_encode( $dashboard_data['realtime']['active_visitors'] ?? array() ) . ";
			if (Array.isArray(initialVisitors) && initialVisitors.length > 0) {
				updateRealtimeVisitors(initialVisitors);
			}
		}
	})();

		";
	}

	/**
	 * Get heatmaps page scripts
	 * Extracted from inline <script> tags for WordPress compliance
	 */