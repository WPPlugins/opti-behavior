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
        window.OptiBehaviorDebug.debug('init() called', 'heatmap-simple');

        // Check if we have the required configuration
        if (typeof window.opti_behavior_heatmap === 'undefined') {
            window.OptiBehaviorDebug.error('Configuration not found', 'heatmap-simple');
            return;
        }

        window.OptiBehaviorDebug.debug('Config found:', 'heatmap-simple', window.opti_behavior_heatmap);

        const config = window.opti_behavior_heatmap;

        // Only initialize in reporter mode
        if (config._mode !== 'reporter') {
            window.OptiBehaviorDebug.debug('Not in reporter mode, mode is:', 'heatmap-simple', config._mode);
            return;
        }

        window.OptiBehaviorDebug.debug('Reporter mode confirmed', 'heatmap-simple');

        // Check if click tracking is enabled
        const reports = Array.isArray(config.reports) ? config.reports : config.reports.split(',');
        const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        const clickEvent = isMobile ? 'click_mobile' : 'click_pc';

        window.OptiBehaviorDebug.debug('Reports:', 'heatmap-simple', reports);
        window.OptiBehaviorDebug.debug('isMobile:', 'heatmap-simple', isMobile);
        window.OptiBehaviorDebug.debug('Looking for event:', 'heatmap-simple', clickEvent);
        window.OptiBehaviorDebug.debug('Event included?', 'heatmap-simple', reports.includes(clickEvent));

        if (!reports.includes(clickEvent)) {
            window.OptiBehaviorDebug.debug('Click tracking not enabled for this device type', 'heatmap-simple');
            return;
        }

        window.OptiBehaviorDebug.debug('Initializing tracker...', 'heatmap-simple');

        // Initialize click tracking
        const tracker = new HeatmapTracker(config);
        tracker.start();

        window.OptiBehaviorDebug.debug('Tracker initialized', 'heatmap-simple', config);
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
        this.sessionStartTime = Date.now();
        this.maxScrollDepth = 0;
        this.heartbeatTimer = null;
        this.lastScrollUpdate = 0;
        // Store session and visitor IDs in memory for reliable access
        this.sessionId = null;
        this.visitorId = null;
        // Track last activity time for inactivity timeout (30 minutes like Pro version)
        this.lastActivityTime = Date.now();
        this.inactivityTimeout = 30 * 60 * 1000; // 30 minutes in milliseconds
        this.maxSessionDuration = 60 * 60 * 1000; // Cap session at 1 hour max
        // Mouse move tracking state
        this.lastMoveTime = 0;
        this.lastMoveX = 0;
        this.lastMoveY = 0;
        this.moveThrottleMs = 300; // Throttle: record at most every 300ms
        this.moveMinDistance = 30;  // Minimum 30px movement to record
    }
    
    /**
     * Get cookie value by name
     */
    HeatmapTracker.prototype.getCookie = function(name) {
        const value = `; ${document.cookie}`;
        const parts = value.split(`; ${name}=`);
        if (parts.length === 2) {
            return parts.pop().split(';').shift();
        }
        return null;
    };

    HeatmapTracker.prototype.start = function() {
        window.OptiBehaviorDebug.debug('start() called', 'heatmap-simple');

        // Send initial page view event immediately to create session
        this.sendPageView();

        // Attach click event listener
        document.addEventListener('click', this.handleClick.bind(this), true);

        // Attach outbound link click tracker
        document.addEventListener('click', this.handleOutboundClick.bind(this), true);

        // Attach mouse move event listener for move/attention heatmap data
        document.addEventListener('mousemove', this.handleMouseMove.bind(this), { passive: true });

        // Attach scroll event listener for scroll depth tracking
        window.addEventListener('scroll', this.handleScroll.bind(this), { passive: true });

        // Calculate initial scroll depth
        this.updateScrollDepth();

        // Record initial viewport position as first breakaway event
        // This captures the above-the-fold area even if user never scrolls
        var initialWindowHeight = window.innerHeight;
        var initialWidth = Math.max(
            document.documentElement.scrollWidth,
            document.body.scrollWidth,
            document.documentElement.clientWidth
        );
        var initialHeight = Math.max(
            document.documentElement.scrollHeight,
            document.body.scrollHeight,
            document.documentElement.clientHeight
        );
        this.eventQueue.push({
            event: 'breakaway',
            device: this.isMobile ? 'mobile' : 'pc',
            x: 0,
            y: Math.floor(initialWindowHeight),
            width: Math.floor(initialWidth),
            height: Math.floor(initialHeight),
            time: 0
        });
        window.OptiBehaviorDebug.debug('Initial breakaway event recorded at y=' + initialWindowHeight, 'heatmap-simple');

        // Start periodic send timer
        this.startSendTimer();

        // Start heartbeat timer to update session duration and scroll depth
        this.startHeartbeat();

        // Send data before page unload
        window.addEventListener('beforeunload', this.sendSessionEnd.bind(this));

        window.OptiBehaviorDebug.debug('Tracking started (clicks, moves, scroll, duration)', 'heatmap-simple');
    };
    
    /**
     * Handle mouse move events for move/attention heatmap data.
     * Throttled to avoid excessive data: records at most every 300ms and only
     * when the mouse has moved at least 30px from the last recorded position.
     */
    HeatmapTracker.prototype.handleMouseMove = function(event) {
        var now = Date.now();

        // Throttle by time
        if (now - this.lastMoveTime < this.moveThrottleMs) {
            return;
        }

        // Get coordinates
        var x = event.pageX || (event.clientX + (document.documentElement.scrollLeft || document.body.scrollLeft));
        var y = event.pageY || (event.clientY + (document.documentElement.scrollTop || document.body.scrollTop));

        // Throttle by distance (minimum movement threshold)
        var dx = x - this.lastMoveX;
        var dy = y - this.lastMoveY;
        if (Math.sqrt(dx * dx + dy * dy) < this.moveMinDistance) {
            return;
        }

        // Update tracking state
        this.lastMoveTime = now;
        this.lastMoveX = x;
        this.lastMoveY = y;
        this.lastActivityTime = now;
        try {
            localStorage.setItem('optibehavior_last_activity', now.toString());
        } catch (e) {}

        // Get page dimensions
        var width = Math.max(
            document.documentElement.scrollWidth,
            document.body.scrollWidth,
            document.documentElement.clientWidth
        );
        var height = Math.max(
            document.documentElement.scrollHeight,
            document.body.scrollHeight,
            document.documentElement.clientHeight
        );

        // Create event data - sent as 'attention' type which maps to 'moves' folder
        var eventData = {
            event: 'attention',
            device: this.isMobile ? 'mobile' : 'pc',
            x: Math.floor(x),
            y: Math.floor(y),
            width: Math.floor(width),
            height: Math.floor(height),
            time: 0
        };

        // Add to queue
        this.eventQueue.push(eventData);
    };

    HeatmapTracker.prototype.handleClick = function(event) {
        window.OptiBehaviorDebug.debug('Click detected!', 'heatmap-simple', event);

        // Update activity timestamp (both in memory and localStorage for persistence)
        this.lastActivityTime = Date.now();
        try {
            localStorage.setItem('optibehavior_last_activity', this.lastActivityTime.toString());
        } catch (e) {}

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

        window.OptiBehaviorDebug.debug('Click recorded:', 'heatmap-simple', eventData);
        window.OptiBehaviorDebug.debug('Queue length:', 'heatmap-simple', this.eventQueue.length);

        // Check if we should send immediately
        const timeSinceLastSend = Date.now() - this.lastSendTime;
        const shouldSendNow = this.eventQueue.length >= this.config.ajax_bulk || 
                             timeSinceLastSend >= this.config.ajax_interval;
        
        if (shouldSendNow) {
            this.sendData(false);
        }
    };

    HeatmapTracker.prototype.handleOutboundClick = function(event) {
        // Check if click was on a link or within a link
        let target = event.target;
        let link = null;

        // Traverse up the DOM tree to find a link element
        while (target && target !== document) {
            if (target.tagName === 'A' && target.href) {
                link = target;
                break;
            }
            target = target.parentElement;
        }

        // If no link found, return
        if (!link) {
            return;
        }

        // Get the target URL
        const targetUrl = link.href;
        const sourceUrl = window.location.href;

        // Get click coordinates
        const x = event.pageX || (event.clientX + (document.documentElement.scrollLeft || document.body.scrollLeft));
        const y = event.pageY || (event.clientY + (document.documentElement.scrollTop || document.body.scrollTop));

        // Get element details
        const elementTag = link.tagName.toLowerCase();
        const elementId = link.id || null;
        const elementClass = link.className || null;
        const elementText = link.textContent ? link.textContent.trim().substring(0, 500) : null;

        // Prepare outbound click data
        const outboundData = {
            type: 'outbound_click',
            sourceUrl: sourceUrl,
            targetUrl: targetUrl,
            elementTag: elementTag,
            elementId: elementId,
            elementClass: elementClass,
            elementText: elementText,
            x: Math.floor(x),
            y: Math.floor(y)
        };

        window.OptiBehaviorDebug.debug('Outbound click detected:', 'heatmap-simple', outboundData);

        // Send outbound click data immediately
        this.sendOutboundClick(outboundData);
    };

    HeatmapTracker.prototype.sendOutboundClick = function(data) {
        window.OptiBehaviorDebug.debug('Sending outbound click:', 'heatmap-simple', data);

        // Get session and visitor IDs from cookies
        const sessionId = this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id') || '';
        const visitorId = this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id') || '';

        // Prepare JSON data for session recording endpoint
        const payload = {
            action: 'outbound_click',
            session_id: sessionId,
            visitor_id: visitorId,
            sourceUrl: data.sourceUrl,
            targetUrl: data.targetUrl,
            elementTag: data.elementTag,
            elementId: data.elementId || null,
            elementClass: data.elementClass || null,
            elementText: data.elementText || null,
            x: data.x,
            y: data.y
        };

        // Prepare form data for session recording endpoint
        const formData = new FormData();
        formData.append('action', 'opti_behavior_heatmap_record');
        formData.append('nonce', this.config.nonce);
        formData.append('data', JSON.stringify(payload));

        window.OptiBehaviorDebug.debug('Outbound click payload:', 'heatmap-simple', payload);

        // Use sendBeacon for outbound clicks (more reliable when navigating away)
        // Fallback to fetch if sendBeacon is not supported
        if (navigator.sendBeacon) {
            try {
                const sent = navigator.sendBeacon(this.config.ajax_url, formData);
                window.OptiBehaviorDebug.debug('Outbound click sent via sendBeacon:', 'heatmap-simple', sent);
            } catch(e) {
                window.OptiBehaviorDebug.error('sendBeacon error, falling back to fetch:', 'heatmap-simple', e);
                // Fallback to fetch
                fetch(this.config.ajax_url, {
                    method: 'POST',
                    body: formData,
                    mode: 'same-origin',
                    cache: 'no-cache',
                    keepalive: true
                }).catch(function(error) {
                    window.OptiBehaviorDebug.error('Outbound click fetch error:', 'heatmap-simple', error);
                });
            }
        } else {
            // Fallback to fetch with keepalive
            fetch(this.config.ajax_url, {
                method: 'POST',
                body: formData,
                mode: 'same-origin',
                cache: 'no-cache',
                keepalive: true
            }).then(function(response) {
                window.OptiBehaviorDebug.debug('Outbound click sent via fetch, status:', 'heatmap-simple', response.status);
                return response.json();
            }).then(function(responseData) {
                window.OptiBehaviorDebug.debug('Outbound click response:', 'heatmap-simple', responseData);
            }).catch(function(error) {
                window.OptiBehaviorDebug.error('Outbound click error:', 'heatmap-simple', error);
            });
        }
    };

    HeatmapTracker.prototype.handleScroll = function() {
        // Update activity timestamp on scroll (both in memory and localStorage for persistence)
        this.lastActivityTime = Date.now();
        try {
            localStorage.setItem('optibehavior_last_activity', this.lastActivityTime.toString());
        } catch (e) {}
        this.updateScrollDepth();

        // Queue a breakaway (scroll) event for scroll heatmap data
        // Debounce: only record once every 2 seconds to avoid flooding
        var now = Date.now();
        if (now - this.lastScrollUpdate < 2000) {
            return;
        }
        this.lastScrollUpdate = now;

        var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        var windowHeight = window.innerHeight;
        var width = Math.max(
            document.documentElement.scrollWidth,
            document.body.scrollWidth,
            document.documentElement.clientWidth
        );
        var height = Math.max(
            document.documentElement.scrollHeight,
            document.body.scrollHeight,
            document.documentElement.clientHeight
        );

        // Record the bottom of the visible viewport as the scroll position
        // This represents how far down the user has seen
        var scrollY = Math.floor(scrollTop + windowHeight);

        var eventData = {
            event: 'breakaway',
            device: this.isMobile ? 'mobile' : 'pc',
            x: 0,
            y: scrollY,
            width: Math.floor(width),
            height: Math.floor(height),
            time: 0
        };

        this.eventQueue.push(eventData);
        window.OptiBehaviorDebug.debug('Scroll breakaway event recorded at y=' + scrollY, 'heatmap-simple');
    };

    HeatmapTracker.prototype.updateScrollDepth = function() {
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const windowHeight = window.innerHeight;
        const documentHeight = Math.max(
            document.documentElement.scrollHeight,
            document.body.scrollHeight
        );

        const currentScrollDepth = Math.min(100, Math.round(
            ((scrollTop + windowHeight) / documentHeight) * 100
        ));

        if (currentScrollDepth > this.maxScrollDepth) {
            this.maxScrollDepth = currentScrollDepth;
            window.OptiBehaviorDebug.debug('Max scroll depth updated:', 'heatmap-simple', this.maxScrollDepth + '%');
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

    HeatmapTracker.prototype.startHeartbeat = function() {
        // Clear existing timer
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
        }

        // Send heartbeat every 5 seconds to update session duration and scroll depth
        this.heartbeatTimer = setInterval(function() {
            this.sendHeartbeat();
        }.bind(this), 5000); // 5 seconds
    };

    HeatmapTracker.prototype.sendHeartbeat = function() {
        const now = Date.now();
        const timeSinceLastActivity = now - this.lastActivityTime;
        const totalSessionTime = now - this.sessionStartTime;

        // Stop heartbeat if user has been inactive for 30 minutes
        if (timeSinceLastActivity > this.inactivityTimeout) {
            window.OptiBehaviorDebug.debug('Session inactive for 30+ minutes, stopping heartbeat', 'heatmap-simple');
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
            return;
        }

        // Stop heartbeat if session exceeds 1 hour (prevents inflated durations)
        if (totalSessionTime > this.maxSessionDuration) {
            window.OptiBehaviorDebug.debug('Session exceeded 1 hour max, stopping heartbeat', 'heatmap-simple');
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
            return;
        }

        const sessionDuration = Math.round(totalSessionTime / 1000);

        // Use stored IDs instead of reading cookies
        if (!this.sessionId || !this.visitorId) {
            window.OptiBehaviorDebug.debug('Heartbeat skipped - no session/visitor ID', 'heatmap-simple');
            return;
        }

        const sessionId = this.sessionId;
        const visitorId = this.visitorId;

        const formData = new FormData();
        formData.append('action', 'opti_behavior_heatmap_heartbeat');
        formData.append('nonce', this.config.nonce);
        formData.append('session_id', sessionId);
        formData.append('visitor_id', visitorId);
        formData.append('url', window.location.href);
        formData.append('title', document.title);
        formData.append('duration', sessionDuration);
        formData.append('scroll_depth', this.maxScrollDepth);

        window.OptiBehaviorDebug.debug('Sending heartbeat - Duration:', 'heatmap-simple', sessionDuration + 's', 'Scroll:', this.maxScrollDepth + '%');

        fetch(this.config.ajax_url, {
            method: 'POST',
            body: formData,
            mode: 'same-origin',
            cache: 'no-cache',
            keepalive: true
        }).then(function(response) {
            return response.json();
        }).then(function(data) {
            window.OptiBehaviorDebug.debug('Heartbeat response:', 'heatmap-simple', data);
        }).catch(function(error) {
            window.OptiBehaviorDebug.error('Heartbeat error:', 'heatmap-simple', error);
        });
    };

    HeatmapTracker.prototype.sendSessionEnd = function() {
        const sessionDuration = Math.round((Date.now() - this.sessionStartTime) / 1000);

        // Use stored IDs instead of reading cookies
        if (!this.sessionId || !this.visitorId) {
            return;
        }

        const sessionId = this.sessionId;
        const visitorId = this.visitorId;

        const formData = new FormData();
        formData.append('action', 'opti_behavior_heatmap_heartbeat');
        formData.append('nonce', this.config.nonce);
        formData.append('session_id', sessionId);
        formData.append('visitor_id', visitorId);
        formData.append('url', window.location.href);
        formData.append('title', document.title);
        formData.append('duration', sessionDuration);
        formData.append('scroll_depth', this.maxScrollDepth);

        window.OptiBehaviorDebug.debug('Session end - Duration:', 'heatmap-simple', sessionDuration + 's', 'Scroll:', this.maxScrollDepth + '%');

        // Use sendBeacon for reliable delivery on page unload
        if (navigator.sendBeacon) {
            navigator.sendBeacon(this.config.ajax_url, formData);
        }
    };
    
    HeatmapTracker.prototype.sendData = function(isUnload) {
        window.OptiBehaviorDebug.debug('sendData() called, isUnload:', 'heatmap-simple', isUnload);
        window.OptiBehaviorDebug.debug('Queue length:', 'heatmap-simple', this.eventQueue.length);

        if (this.eventQueue.length === 0) {
            window.OptiBehaviorDebug.debug('No events to send', 'heatmap-simple');
            return;
        }

        // Get events to send
        const eventsToSend = this.eventQueue.splice(0);

        window.OptiBehaviorDebug.debug('Sending events:', 'heatmap-simple', eventsToSend);

        // Update last send time
        this.lastSendTime = Date.now();

        // Get session and visitor IDs from cookies
        const sessionId = this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id');
        const visitorId = this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id');

        window.OptiBehaviorDebug.debug('Session ID:', 'heatmap-simple', sessionId);
        window.OptiBehaviorDebug.debug('Visitor ID:', 'heatmap-simple', visitorId);

        // Prepare form data
        const formData = new FormData();
        formData.append('action', this.config.action);
        formData.append('nonce', this.config.nonce);
        formData.append('url', window.location.href);
        formData.append('title', document.title);

        // Add session and visitor IDs if available
        if (sessionId) {
            formData.append('session_id', sessionId);
        }
        if (visitorId) {
            formData.append('visitor_id', visitorId);
        }

        window.OptiBehaviorDebug.debug('AJAX config:', 'heatmap-simple', {
            action: this.config.action,
            nonce: this.config.nonce,
            ajax_url: this.config.ajax_url,
            url: window.location.href,
            title: document.title
        });

        // Add screen resolution data for visitor tracking
        formData.append('screen_width', window.screen.width);
        formData.append('screen_height', window.screen.height);

        // Add referrer information from config or document.referrer
        // Use optiBehaviorHeatmapConfig if available, otherwise use config
        const trackingConfig = window.optiBehaviorHeatmapConfig || this.config;

        // Send referrer - filter out internal referrers (same domain = not an external referral)
        let referrer = document.referrer || trackingConfig.referrer || '';
        if (referrer) {
            try {
                var referrerHost = new URL(referrer).hostname;
                var currentHost = window.location.hostname;
                // Strip www. prefix for robust comparison
                if (referrerHost.replace(/^www\./i, '') === currentHost.replace(/^www\./i, '')) {
                    referrer = ''; // Internal referrer, treat as Direct
                }
            } catch (e) {
                // Invalid URL, keep as-is
            }
        }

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
        //     window.OptiBehaviorDebug.debug('Sending ', 'heatmap-simple'+ eventsToSend.length + ' events to server');
        //     window.OptiBehaviorDebug.debug('Referrer:', 'heatmap-simple', referrer);
        // }

        // Send data
        if (isUnload && navigator.sendBeacon) {
            // Use sendBeacon for unload events
            window.OptiBehaviorDebug.debug('Using sendBeacon', 'heatmap-simple');
            navigator.sendBeacon(this.config.ajax_url, formData);
        } else {
            // Use fetch for normal sends
            window.OptiBehaviorDebug.debug('Using fetch to send data', 'heatmap-simple');
            fetch(this.config.ajax_url, {
                method: 'POST',
                body: formData,
                mode: 'same-origin',
                cache: 'no-cache',
                keepalive: isUnload
            }).then(function(response) {
                window.OptiBehaviorDebug.debug('Server response status:', 'heatmap-simple', response.status);
                return response.json();
            }.bind(this)).then(function(data) {
                window.OptiBehaviorDebug.debug('Server response data:', 'heatmap-simple', data);
            }.bind(this)).catch(function(error) {
                window.OptiBehaviorDebug.error('Send error:', 'heatmap-simple', error);
            });
        }
    };

    /**
     * Send initial page view to create session immediately on page load
     * This ensures sessions are tracked even if user doesn't click anything
     */
    /**
     * Detect browser from user agent
     * Order matters! Check specific browsers before generic ones
     * Chromium-based browsers must be checked before Chrome since they include "Chrome" in UA
     */
    HeatmapTracker.prototype.detectBrowser = function(userAgent) {
        if (!userAgent) return 'Other';

        if (userAgent.indexOf('Edg') > -1) return 'Edge';
        if (userAgent.indexOf('OPR') > -1 || userAgent.indexOf('Opera') > -1) return 'Opera';
        if (userAgent.indexOf('Brave') > -1) return 'Brave';
        if (userAgent.indexOf('Vivaldi') > -1) return 'Vivaldi';
        if (userAgent.indexOf('YaBrowser') > -1) return 'Yandex';
        if (userAgent.indexOf('SamsungBrowser') > -1) return 'Samsung Internet';
        if (userAgent.indexOf('UCBrowser') > -1) return 'UC Browser';
        if (userAgent.indexOf('Chrome') > -1) return 'Chrome';
        if (userAgent.indexOf('Firefox') > -1) return 'Firefox';
        if (userAgent.indexOf('MSIE') > -1 || userAgent.indexOf('Trident') > -1) return 'Internet Explorer';
        if (userAgent.indexOf('Safari') > -1) return 'Safari';

        return 'Other';
    };

    /**
     * Detect operating system from user agent
     * Order matters - check specific patterns before generic ones
     */
    HeatmapTracker.prototype.detectOS = function(userAgent) {
        if (!userAgent) return 'Other';

        // Check iOS first (iPhone/iPad contain "Mac" in some cases)
        if (userAgent.indexOf('iPhone') > -1 || userAgent.indexOf('iPad') > -1 || userAgent.indexOf('iPod') > -1) return 'iOS';
        // Android before Linux (Android contains "Linux")
        if (userAgent.indexOf('Android') > -1) return 'Android';
        // Windows
        if (userAgent.indexOf('Windows NT') > -1 || userAgent.indexOf('Windows Phone') > -1) return 'Windows';
        // macOS (after iOS check)
        if (userAgent.indexOf('Mac OS X') > -1 || userAgent.indexOf('Macintosh') > -1) return 'macOS';
        // Chrome OS
        if (userAgent.indexOf('CrOS') > -1) return 'Chrome OS';
        // HarmonyOS (Huawei)
        if (userAgent.indexOf('HarmonyOS') > -1) return 'HarmonyOS';
        // Linux (generic, after Android)
        if (userAgent.indexOf('Linux') > -1) return 'Linux';
        // Detect bots
        if (/bot|crawl|spider|slurp|googlebot|bingbot|yandex|baidu/i.test(userAgent)) return 'Bot';

        return 'Other';
    };

    /**
     * Detect device type from user agent and screen width
     */
    HeatmapTracker.prototype.detectDeviceType = function(userAgent, screenWidth) {
        if (!userAgent) return 'desktop';

        // Check for mobile indicators in user agent
        const mobileKeywords = ['Mobile', 'Android', 'iPhone', 'iPad', 'iPod', 'BlackBerry', 'IEMobile', 'Opera Mini'];
        const isMobileUA = mobileKeywords.some(function(keyword) {
            return userAgent.indexOf(keyword) > -1;
        });

        // Check for tablet indicators
        const isTablet = userAgent.indexOf('iPad') > -1 ||
                        (userAgent.indexOf('Android') > -1 && userAgent.indexOf('Mobile') === -1);

        if (isTablet) return 'tablet';
        if (isMobileUA) return 'mobile';

        // Fallback to screen width detection
        if (screenWidth <= 768) return 'mobile';
        if (screenWidth <= 1024) return 'tablet';

        return 'desktop';
    };

    HeatmapTracker.prototype.sendPageView = function() {
        window.OptiBehaviorDebug.debug('sendPageView() called - creating session', 'heatmap-simple');

        const now = Date.now();
        const SESSION_TIMEOUT = 1800000; // 30 minutes in milliseconds

        // Get session ID from cookie (short-lived, per session)
        let sessionId = this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id');

        // CRITICAL FIX: Check session activity timeout from localStorage
        // Cookie max-age alone doesn't track inactivity - need to validate against last activity
        let lastActivityTime = null;
        try {
            lastActivityTime = parseInt(localStorage.getItem('optibehavior_last_activity') || '0');
        } catch (e) {
            lastActivityTime = 0;
        }

        // Also check Pro's session data for activity (unified activity tracking)
        let proLastActivity = 0;
        try {
            const proSessionData = localStorage.getItem('opti_behavior_pro_session_data');
            if (proSessionData) {
                const parsed = JSON.parse(proSessionData);
                proLastActivity = parsed.lastActivity || 0;
                // If Pro has a session, use the same session ID for consistency
                if (parsed.sessionId && !sessionId) {
                    sessionId = parsed.sessionId;
                    window.OptiBehaviorDebug.debug('Using Pro session ID:', 'heatmap-simple', sessionId);
                }
            }
        } catch (e) {}

        // Use the most recent activity time from either source
        lastActivityTime = Math.max(lastActivityTime, proLastActivity);

        // If session exists but last activity was more than 30 min ago, expire the session
        if (sessionId && lastActivityTime > 0) {
            const timeSinceLastActivity = now - lastActivityTime;
            if (timeSinceLastActivity >= SESSION_TIMEOUT) {
                window.OptiBehaviorDebug.debug('Session timed out after 30 min inactivity, creating new session', 'heatmap-simple');
                sessionId = null; // Force new session creation
                // Clear old session data
                try {
                    localStorage.removeItem('optibehavior_session_start');
                    // Also clear Pro session data for consistency
                    localStorage.removeItem('opti_behavior_pro_session_data');
                } catch (e) {}
            }
        }

        // Get visitor ID from localStorage (persistent, survives bounce tracker protection)
        // Fallback to cookie for backwards compatibility
        let visitorId = null;
        try {
            visitorId = localStorage.getItem('optibehavior_vid') || this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id');
        } catch (e) {
            // localStorage not available (privacy mode, old browsers), fallback to cookie
            visitorId = this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id');
        }

        const trackingConfig = window.optiBehaviorHeatmapConfig || this.config;

        // Generate IDs if they don't exist
        if (!sessionId) {
            sessionId = 'session_' + Date.now() + '_' + Math.random().toString(36).substring(7);
            document.cookie = 'optibehavior_sid=' + sessionId + '; path=/; max-age=1800; SameSite=Lax'; // 30 min
            // Store session start time for accurate duration calculation
            try {
                localStorage.setItem('optibehavior_session_start', now.toString());
            } catch (e) {}
        }

        // Update last activity timestamp (used by both Free and Pro trackers)
        try {
            localStorage.setItem('optibehavior_last_activity', now.toString());
        } catch (e) {}

        if (!visitorId) {
            visitorId = 'visitor_' + Date.now() + '_' + Math.random().toString(36).substring(7);
            // Store visitor ID in localStorage (immune to bounce tracker protection)
            try {
                localStorage.setItem('optibehavior_vid', visitorId);
            } catch (e) {
                // localStorage not available, fallback to cookie
                document.cookie = 'optibehavior_vid=' + visitorId + '; path=/; max-age=31536000; SameSite=Lax'; // 1 year
            }
        }

        // Store IDs in memory for reliable access throughout the session
        this.sessionId = sessionId;
        this.visitorId = visitorId;

        window.OptiBehaviorDebug.debug('Page view - Session ID:', 'heatmap-simple', sessionId);
        window.OptiBehaviorDebug.debug('Page view - Visitor ID:', 'heatmap-simple', visitorId);

        // Detect device information
        const userAgent = navigator.userAgent;
        const screenWidth = window.screen.width;
        const browser = this.detectBrowser(userAgent);
        const os = this.detectOS(userAgent);
        const deviceType = this.detectDeviceType(userAgent, screenWidth);

        window.OptiBehaviorDebug.debug('Device info - Browser:', 'heatmap-simple', browser, 'OS:', os, 'Type:', deviceType);

        // Build the data object matching server's expected format
        const data = {
            action: 'session_start',
            sessionId: sessionId,
            visitorId: visitorId,
            url: window.location.href,
            title: document.title,
            userAgent: userAgent,
            language: navigator.language || navigator.userLanguage || '',
            timezone: (typeof Intl !== 'undefined' && Intl.DateTimeFormat) ? (Intl.DateTimeFormat().resolvedOptions().timeZone || '') : '',
            screen_width: screenWidth,
            screen_height: window.screen.height,
            referrer: (function() {
                var ref = document.referrer || trackingConfig.referrer || '';
                if (ref) {
                    try {
                        var refHost = new URL(ref).hostname.replace(/^www\./i, '');
                        var curHost = window.location.hostname.replace(/^www\./i, '');
                        if (refHost === curHost) { return ''; } // Internal referrer, treat as Direct
                    } catch (e) {}
                }
                return ref;
            })(),
            utm_source: trackingConfig.utm_source || '',
            utm_medium: trackingConfig.utm_medium || '',
            utm_campaign: trackingConfig.utm_campaign || '',
            utm_term: trackingConfig.utm_term || '',
            utm_content: trackingConfig.utm_content || '',
            entry_page: window.location.href,
            device: {
                browser: browser,
                os: os,
                deviceType: deviceType
            }
        };

        // Prepare form data
        const formData = new FormData();
        formData.append('action', 'opti_behavior_heatmap_record');
        formData.append('nonce', this.config.nonce);
        formData.append('data', JSON.stringify(data));

        window.OptiBehaviorDebug.debug('Sending initial session start:', 'heatmap-simple', data);

        // Send page view data immediately
        fetch(this.config.ajax_url, {
            method: 'POST',
            body: formData,
            mode: 'same-origin',
            cache: 'no-cache'
        }).then(function(response) {
            window.OptiBehaviorDebug.debug('Session start response status:', 'heatmap-simple', response.status);
            return response.json();
        }).then(function(responseData) {
            window.OptiBehaviorDebug.debug('Session start response data:', 'heatmap-simple', responseData);
        }).catch(function(error) {
            window.OptiBehaviorDebug.error('Session start error:', 'heatmap-simple', error);
        });
    };

})();

