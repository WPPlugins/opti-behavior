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
        console.log('[Heatmap] init() called');

        // Check if we have the required configuration
        if (typeof window.opti_behavior_heatmap === 'undefined') {
            console.error('[Heatmap] Configuration not found');
            return;
        }

        console.log('[Heatmap] Config found:', window.opti_behavior_heatmap);

        const config = window.opti_behavior_heatmap;

        // Only initialize in reporter mode
        if (config._mode !== 'reporter') {
            console.log('[Heatmap] Not in reporter mode, mode is:', config._mode);
            return;
        }

        console.log('[Heatmap] Reporter mode confirmed');

        // Check if click tracking is enabled
        const reports = Array.isArray(config.reports) ? config.reports : config.reports.split(',');
        const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        const clickEvent = isMobile ? 'click_mobile' : 'click_pc';

        console.log('[Heatmap] Reports:', reports);
        console.log('[Heatmap] isMobile:', isMobile);
        console.log('[Heatmap] Looking for event:', clickEvent);
        console.log('[Heatmap] Event included?', reports.includes(clickEvent));

        if (!reports.includes(clickEvent)) {
            console.log('[Heatmap] Click tracking not enabled for this device type');
            return;
        }

        console.log('[Heatmap] Initializing tracker...');

        // Initialize click tracking
        const tracker = new HeatmapTracker(config);
        tracker.start();

        console.log('[Heatmap] Tracker initialized', config);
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
        console.log('[Heatmap] start() called');

        // Send initial page view event immediately to create session
        this.sendPageView();

        // Attach click event listener
        document.addEventListener('click', this.handleClick.bind(this), true);

        // Attach outbound link click tracker
        document.addEventListener('click', this.handleOutboundClick.bind(this), true);

        // Attach scroll event listener for scroll depth tracking
        window.addEventListener('scroll', this.handleScroll.bind(this), { passive: true });

        // Calculate initial scroll depth
        this.updateScrollDepth();

        // Start periodic send timer
        this.startSendTimer();

        // Start heartbeat timer to update session duration and scroll depth
        this.startHeartbeat();

        // Send data before page unload
        window.addEventListener('beforeunload', this.sendSessionEnd.bind(this));

        console.log('[Heatmap] Tracking started (clicks, scroll, duration)');
    };
    
    HeatmapTracker.prototype.handleClick = function(event) {
        console.log('[Heatmap] Click detected!', event);

        // Update activity timestamp
        this.lastActivityTime = Date.now();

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

        console.log('[Heatmap] Click recorded:', eventData);
        console.log('[Heatmap] Queue length:', this.eventQueue.length);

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

        console.log('[Heatmap] Outbound click detected:', outboundData);

        // Send outbound click data immediately
        this.sendOutboundClick(outboundData);
    };

    HeatmapTracker.prototype.sendOutboundClick = function(data) {
        console.log('[Heatmap] Sending outbound click:', data);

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

        console.log('[Heatmap] Outbound click payload:', payload);

        // Use sendBeacon for outbound clicks (more reliable when navigating away)
        // Fallback to fetch if sendBeacon is not supported
        if (navigator.sendBeacon) {
            try {
                const sent = navigator.sendBeacon(this.config.ajax_url, formData);
                console.log('[Heatmap] Outbound click sent via sendBeacon:', sent);
            } catch(e) {
                console.error('[Heatmap] sendBeacon error, falling back to fetch:', e);
                // Fallback to fetch
                fetch(this.config.ajax_url, {
                    method: 'POST',
                    body: formData,
                    mode: 'same-origin',
                    cache: 'no-cache',
                    keepalive: true
                }).catch(function(error) {
                    console.error('[Heatmap] Outbound click fetch error:', error);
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
                console.log('[Heatmap] Outbound click sent via fetch, status:', response.status);
                return response.json();
            }).then(function(responseData) {
                console.log('[Heatmap] Outbound click response:', responseData);
            }).catch(function(error) {
                console.error('[Heatmap] Outbound click error:', error);
            });
        }
    };

    HeatmapTracker.prototype.handleScroll = function() {
        // Update activity timestamp on scroll
        this.lastActivityTime = Date.now();
        this.updateScrollDepth();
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
            console.log('[Heatmap] Max scroll depth updated:', this.maxScrollDepth + '%');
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
            console.log('[Heatmap] Session inactive for 30+ minutes, stopping heartbeat');
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
            return;
        }

        // Stop heartbeat if session exceeds 1 hour (prevents inflated durations)
        if (totalSessionTime > this.maxSessionDuration) {
            console.log('[Heatmap] Session exceeded 1 hour max, stopping heartbeat');
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
            return;
        }

        const sessionDuration = Math.round(totalSessionTime / 1000);

        // Use stored IDs instead of reading cookies
        if (!this.sessionId || !this.visitorId) {
            console.log('[Heatmap] Heartbeat skipped - no session/visitor ID');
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

        console.log('[Heatmap] Sending heartbeat - Duration:', sessionDuration + 's', 'Scroll:', this.maxScrollDepth + '%');

        fetch(this.config.ajax_url, {
            method: 'POST',
            body: formData,
            mode: 'same-origin',
            cache: 'no-cache',
            keepalive: true
        }).then(function(response) {
            return response.json();
        }).then(function(data) {
            console.log('[Heatmap] Heartbeat response:', data);
        }).catch(function(error) {
            console.error('[Heatmap] Heartbeat error:', error);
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

        console.log('[Heatmap] Session end - Duration:', sessionDuration + 's', 'Scroll:', this.maxScrollDepth + '%');

        // Use sendBeacon for reliable delivery on page unload
        if (navigator.sendBeacon) {
            navigator.sendBeacon(this.config.ajax_url, formData);
        }
    };
    
    HeatmapTracker.prototype.sendData = function(isUnload) {
        console.log('[Heatmap] sendData() called, isUnload:', isUnload);
        console.log('[Heatmap] Queue length:', this.eventQueue.length);

        if (this.eventQueue.length === 0) {
            console.log('[Heatmap] No events to send');
            return;
        }

        // Get events to send
        const eventsToSend = this.eventQueue.splice(0);

        console.log('[Heatmap] Sending events:', eventsToSend);

        // Update last send time
        this.lastSendTime = Date.now();

        // Get session and visitor IDs from cookies
        const sessionId = this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id');
        const visitorId = this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id');

        console.log('[Heatmap] Session ID:', sessionId);
        console.log('[Heatmap] Visitor ID:', visitorId);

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

        console.log('[Heatmap] AJAX config:', {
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
            console.log('[Heatmap] Using sendBeacon');
            navigator.sendBeacon(this.config.ajax_url, formData);
        } else {
            // Use fetch for normal sends
            console.log('[Heatmap] Using fetch to send data');
            fetch(this.config.ajax_url, {
                method: 'POST',
                body: formData,
                mode: 'same-origin',
                cache: 'no-cache',
                keepalive: isUnload
            }).then(function(response) {
                console.log('[Heatmap] Server response status:', response.status);
                return response.json();
            }.bind(this)).then(function(data) {
                console.log('[Heatmap] Server response data:', data);
            }.bind(this)).catch(function(error) {
                console.error('[Heatmap] Send error:', error);
            });
        }
    };

    /**
     * Send initial page view to create session immediately on page load
     * This ensures sessions are tracked even if user doesn't click anything
     */
    /**
     * Detect browser from user agent
     */
    HeatmapTracker.prototype.detectBrowser = function(userAgent) {
        if (!userAgent) return 'unknown';

        if (userAgent.indexOf('Edg') > -1) return 'Edge';
        if (userAgent.indexOf('Chrome') > -1 && userAgent.indexOf('Edg') === -1) return 'Chrome';
        if (userAgent.indexOf('Safari') > -1 && userAgent.indexOf('Chrome') === -1) return 'Safari';
        if (userAgent.indexOf('Firefox') > -1) return 'Firefox';
        if (userAgent.indexOf('MSIE') > -1 || userAgent.indexOf('Trident') > -1) return 'Internet Explorer';
        if (userAgent.indexOf('Opera') > -1 || userAgent.indexOf('OPR') > -1) return 'Opera';

        return 'unknown';
    };

    /**
     * Detect operating system from user agent
     */
    HeatmapTracker.prototype.detectOS = function(userAgent) {
        if (!userAgent) return 'unknown';

        if (userAgent.indexOf('Win') > -1) return 'Windows';
        if (userAgent.indexOf('Mac') > -1 && userAgent.indexOf('iPhone') === -1 && userAgent.indexOf('iPad') === -1) return 'macOS';
        if (userAgent.indexOf('Linux') > -1 && userAgent.indexOf('Android') === -1) return 'Linux';
        if (userAgent.indexOf('Android') > -1) return 'Android';
        if (userAgent.indexOf('iPhone') > -1 || userAgent.indexOf('iPad') > -1) return 'iOS';

        return 'unknown';
    };

    /**
     * Detect device type from user agent and screen width
     */
    HeatmapTracker.prototype.detectDeviceType = function(userAgent, screenWidth) {
        if (!userAgent) return 'unknown';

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
        console.log('[Heatmap] sendPageView() called - creating session');

        // Get session ID from cookie (short-lived, per session)
        let sessionId = this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id');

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
        }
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

        console.log('[Heatmap] Page view - Session ID:', sessionId);
        console.log('[Heatmap] Page view - Visitor ID:', visitorId);

        // Detect device information
        const userAgent = navigator.userAgent;
        const screenWidth = window.screen.width;
        const browser = this.detectBrowser(userAgent);
        const os = this.detectOS(userAgent);
        const deviceType = this.detectDeviceType(userAgent, screenWidth);

        console.log('[Heatmap] Device info - Browser:', browser, 'OS:', os, 'Type:', deviceType);

        // Build the data object matching server's expected format
        const data = {
            action: 'session_start',
            sessionId: sessionId,
            visitorId: visitorId,
            url: window.location.href,
            title: document.title,
            userAgent: userAgent,
            language: navigator.language || navigator.userLanguage || '',
            screen_width: screenWidth,
            screen_height: window.screen.height,
            referrer: document.referrer || trackingConfig.referrer || '',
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

        console.log('[Heatmap] Sending initial session start:', data);

        // Send page view data immediately
        fetch(this.config.ajax_url, {
            method: 'POST',
            body: formData,
            mode: 'same-origin',
            cache: 'no-cache'
        }).then(function(response) {
            console.log('[Heatmap] Session start response status:', response.status);
            return response.json();
        }).then(function(responseData) {
            console.log('[Heatmap] Session start response data:', responseData);
        }).catch(function(error) {
            console.error('[Heatmap] Session start error:', error);
        });
    };

})();

