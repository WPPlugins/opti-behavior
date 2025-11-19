/**
 * Opti-Behavior Simple Heatmap Tracker
 * A lightweight replacement for the broken minified heatmap script
 * 
 * This script tracks click events and sends them to the server for heatmap visualization
 */

(function() {
    'use strict';
    
    // Wait for DOM and config to be ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
    function init() {
        // Check if we have the required configuration
        if (typeof window.opti_behavior_heatmap === 'undefined') {
            // console.error('[Heatmap] Configuration not found');
            return;
        }
        
        const config = window.opti_behavior_heatmap;
        
        // Only initialize in reporter mode
        if (config._mode !== 'reporter') {
            return;
        }
        
        // Check if click tracking is enabled
        const reports = Array.isArray(config.reports) ? config.reports : config.reports.split(',');
        const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        const clickEvent = isMobile ? 'click_mobile' : 'click_pc';
        
        if (!reports.includes(clickEvent)) {
            // if (config.debug) {
            //     console.log('[Heatmap] Click tracking not enabled for this device type');
            // }
            return;
        }
        
        // Initialize click tracking
        const tracker = new HeatmapTracker(config);
        tracker.start();

        // if (config.debug) {
        //     console.log('[Heatmap] Tracker initialized', config);
        // }
    }
    
    /**
     * Heatmap Tracker Class
     */
    function HeatmapTracker(config) {
        this.config = config;
        this.eventQueue = [];
        this.isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        this.lastSendTime = Date.now();
        this.sendTimer = null;
    }
    
    HeatmapTracker.prototype.start = function() {
        // Attach click event listener
        document.addEventListener('click', this.handleClick.bind(this), true);
        
        // Start periodic send timer
        this.startSendTimer();
        
        // Send data before page unload
        window.addEventListener('beforeunload', this.sendData.bind(this, true));

        // if (this.config.debug) {
        //     console.log('[Heatmap] Click tracking started');
        // }
    };
    
    HeatmapTracker.prototype.handleClick = function(event) {
        // Get click coordinates
        const x = event.pageX || (event.clientX + (document.documentElement.scrollLeft || document.body.scrollLeft));
        const y = event.pageY || (event.clientY + (document.documentElement.scrollTop || document.body.scrollTop));
        
        // Get page dimensions
        const width = Math.max(
            document.documentElement.scrollWidth,
            document.body.scrollWidth,
            document.documentElement.clientWidth
        );
        const height = Math.max(
            document.documentElement.scrollHeight,
            document.body.scrollHeight,
            document.documentElement.clientHeight
        );
        
        // Create event data
        const eventData = {
            event: 'click', // Send just 'click', PHP will add device suffix
            device: this.isMobile ? 'mobile' : 'pc',
            x: Math.floor(x),
            y: Math.floor(y),
            width: Math.floor(width),
            height: Math.floor(height),
            time: 0 // Will be calculated relative to send time
        };
        
        // Add to queue
        this.eventQueue.push(eventData);

        // if (this.config.debug) {
        //     console.log('[Heatmap] Click recorded:', eventData);
        // }

        // Check if we should send immediately
        const timeSinceLastSend = Date.now() - this.lastSendTime;
        const shouldSendNow = this.eventQueue.length >= this.config.ajax_bulk || 
                             timeSinceLastSend >= this.config.ajax_interval;
        
        if (shouldSendNow) {
            this.sendData(false);
        }
    };
    
    HeatmapTracker.prototype.startSendTimer = function() {
        // Clear existing timer
        if (this.sendTimer) {
            clearInterval(this.sendTimer);
        }
        
        // Start new timer
        this.sendTimer = setInterval(function() {
            if (this.eventQueue.length > 0) {
                this.sendData(false);
            }
        }.bind(this), this.config.ajax_interval);
    };
    
    HeatmapTracker.prototype.sendData = function(isUnload) {
        if (this.eventQueue.length === 0) {
            return;
        }

        // Get events to send
        const eventsToSend = this.eventQueue.splice(0);

        // Update last send time
        this.lastSendTime = Date.now();

        // Prepare form data
        const formData = new FormData();
        formData.append('action', this.config.action);
        formData.append('nonce', this.config.nonce);
        formData.append('url', window.location.href);
        formData.append('title', document.title);

        // Add screen resolution data for visitor tracking
        formData.append('screen_width', window.screen.width);
        formData.append('screen_height', window.screen.height);

        // Add referrer information from config or document.referrer
        // Use optiBehaviorHeatmapConfig if available, otherwise use config
        const trackingConfig = window.optiBehaviorHeatmapConfig || this.config;

        // Send referrer - use document.referrer as primary source for current page referrer
        const referrer = document.referrer || trackingConfig.referrer || '';

        // Debug logging
        // if (this.config.debug) {
        //     console.log('[Heatmap] Referrer:', referrer);
        //     console.log('[Heatmap] document.referrer:', document.referrer);
        //     console.log('[Heatmap] trackingConfig.referrer:', trackingConfig.referrer);
        // }

        if (referrer) {
            formData.append('referrer', referrer);
        }

        // Send UTM parameters if available
        if (trackingConfig.utm_source) {
            formData.append('utm_source', trackingConfig.utm_source);
        }
        if (trackingConfig.utm_medium) {
            formData.append('utm_medium', trackingConfig.utm_medium);
        }
        if (trackingConfig.utm_campaign) {
            formData.append('utm_campaign', trackingConfig.utm_campaign);
        }
        if (trackingConfig.utm_term) {
            formData.append('utm_term', trackingConfig.utm_term);
        }
        if (trackingConfig.utm_content) {
            formData.append('utm_content', trackingConfig.utm_content);
        }

        // Add event data
        eventsToSend.forEach(function(event, index) {
            formData.append('data[' + index + '][event]', event.event);
            formData.append('data[' + index + '][device]', event.device); // FIX: Add device field
            formData.append('data[' + index + '][x]', event.x);
            formData.append('data[' + index + '][y]', event.y);
            formData.append('data[' + index + '][width]', event.width);
            formData.append('data[' + index + '][height]', event.height);
            formData.append('data[' + index + '][time]', event.time);
        });

        // if (this.config.debug) {
        //     console.log('[Heatmap] Sending ' + eventsToSend.length + ' events to server');
        //     console.log('[Heatmap] Referrer:', referrer);
        // }

        // Send data
        if (isUnload && navigator.sendBeacon) {
            // Use sendBeacon for unload events
            navigator.sendBeacon(this.config.ajax_url, formData);
        } else {
            // Use fetch for normal sends
            fetch(this.config.ajax_url, {
                method: 'POST',
                body: formData,
                mode: 'same-origin',
                cache: 'no-cache',
                keepalive: isUnload
            }).then(function(response) {
                // if (this.config.debug) {
                //     console.log('[Heatmap] Server response:', response.status);
                // }
                return response.json();
            }.bind(this)).then(function(data) {
                // if (this.config.debug) {
                //     console.log('[Heatmap] Server data:', data);
                // }
            }.bind(this)).catch(function(error) {
                // console.error('[Heatmap] Send error:', error);
            });
        }
    };
    
})();

