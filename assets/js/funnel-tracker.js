/**
 * Opti-Behavior Funnel Tracker
 *
 * Tracks user progression through defined funnels on the frontend
 */

(function() {
    'use strict';

    // Wait for DOM to be ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    function init() {
        window.OptiBehaviorDebug.debug('Initializing...', 'funnel-tracker');

        // Check if we have the required configuration
        if (typeof window.optiBehaviorFunnelTracker === 'undefined') {
            // console.log('%c[Opti-Behavior Funnel] ❌ Tracker not loaded - No active funnels found', 'color: #ff6b6b; font-weight: bold;');
            window.OptiBehaviorDebug.error('Configuration not found', 'funnel-tracker');
            return;
        }

        const config = window.optiBehaviorFunnelTracker;
        window.OptiBehaviorDebug.debug('Config loaded:', 'funnel-tracker', config);

        // Get session ID from cookie
        const sessionId = getCookie('optibehavior_sid') || getCookie('opti_behavior_session_id');

        if (!sessionId) {
            // console.log('%c[Opti-Behavior Funnel] ⏳ Waiting for session to be created...', 'color: #ffa500; font-weight: bold;');
            window.OptiBehaviorDebug.debug('No session ID found, waiting for session to be created...', 'funnel-tracker');
            // Retry after 2 seconds (heatmap tracker should create session)
            setTimeout(init, 2000);
            return;
        }

        window.OptiBehaviorDebug.debug('Session ID:', 'funnel-tracker', sessionId);

        // Get current URL
        const currentUrl = window.location.href;
        // console.log('%c[Opti-Behavior Funnel] 🔍 Checking URL:', 'color: #4CAF50; font-weight: bold;', currentUrl);
        window.OptiBehaviorDebug.debug('Current URL:', 'funnel-tracker', currentUrl);

        // Check if current URL matches any funnel steps
        if (config.funnels && config.funnels.length > 0) {
            // console.log('%c[Opti-Behavior Funnel] 📊 Active funnels found:', 'color: #2196F3; font-weight: bold;', config.funnels.length);
            config.funnels.forEach(function(funnel) {
                checkFunnelMatch(funnel, sessionId, currentUrl, config.ajaxUrl, config.nonce);
            });
        } else {
            // console.log('%c[Opti-Behavior Funnel] ⚠️ No active funnels configured', 'color: #ffa500; font-weight: bold;');
            window.OptiBehaviorDebug.debug('No active funnels found', 'funnel-tracker');
        }

        // Track download button clicks (for redirecting download pages)
        trackDownloadClicks(config, sessionId);
    }

    /**
     * Check if current URL matches any step in the funnel
     */
    function checkFunnelMatch(funnel, sessionId, currentUrl, ajaxUrl, nonce) {
        // console.log('%c[Opti-Behavior Funnel] 🎯 Checking funnel:', 'color: #9C27B0; font-weight: bold;', funnel.name);
        window.OptiBehaviorDebug.debug('Checking funnel:', 'funnel-tracker', funnel.name);

        let matchedStep = null;
        let matchedStepName = null;

        // Check each step to see if URL matches
        funnel.steps.forEach(function(step, index) {
            const stepNumber = index + 1;
            // console.log('%c  Step ' + stepNumber + ':', 'color: #666;', step.name, '| Match Type:', step.match_type, '| Pattern:', step.url_pattern || 'N/A');

            if (urlMatchesPattern(currentUrl, step.url_pattern, step.match_type)) {
                matchedStep = stepNumber;
                matchedStepName = step.name;
                // console.log('%c  ✅ MATCH!', 'color: #4CAF50; font-weight: bold;', 'Step ' + stepNumber + ': ' + step.name);
                window.OptiBehaviorDebug.debug('URL matches step ' + stepNumber + ': ' + step.name, 'funnel-tracker');
            } else {
                // console.log('%c  ❌ No match', 'color: #999;');
            }
        });

        if (matchedStep) {
            // console.log('%c[Opti-Behavior Funnel] ✨ Tracking step ' + matchedStep + ' in funnel "' + funnel.name + '"', 'color: #4CAF50; font-weight: bold; font-size: 12px;');
            // Track this funnel step
            trackFunnelStep(funnel.id, sessionId, currentUrl, ajaxUrl, nonce);
        } else {
            // console.log('%c[Opti-Behavior Funnel] ⚪ No matching steps in "' + funnel.name + '"', 'color: #999;');
        }
    }

    /**
     * Check if URL matches the given pattern
     */
    function urlMatchesPattern(url, pattern, matchType) {
        switch (matchType) {
            case 'any':
                return true;
            case 'exact':
                return url === pattern;
            case 'contains':
                return url.toLowerCase().indexOf(pattern.toLowerCase()) !== -1;
            case 'starts_with':
                return url.toLowerCase().indexOf(pattern.toLowerCase()) === 0;
            case 'ends_with':
                const urlLower = url.toLowerCase();
                const patternLower = pattern.toLowerCase();
                return urlLower.substring(urlLower.length - patternLower.length) === patternLower;
            case 'regex':
                try {
                    const regex = new RegExp(pattern);
                    return regex.test(url);
                } catch(e) {
                    window.OptiBehaviorDebug.error('Invalid regex pattern:', 'funnel-tracker', pattern);
                    return false;
                }
            case 'pageview':
                return true; // Any page view counts
            default:
                return false;
        }
    }

    /**
     * Send tracking data to server
     */
    function trackFunnelStep(funnelId, sessionId, currentUrl, ajaxUrl, nonce) {
        // console.log('%c[Opti-Behavior Funnel] 📡 Sending tracking data to server...', 'color: #FF9800; font-weight: bold;');
        window.OptiBehaviorDebug.debug('Tracking funnel step - Funnel ID:', 'funnel-tracker', funnelId);

        const data = new FormData();
        data.append('action', 'optibehavior_track_funnel');
        data.append('funnel_id', funnelId);
        data.append('session_id', sessionId);
        data.append('current_url', currentUrl);
        data.append('nonce', nonce);

        fetch(ajaxUrl, {
            method: 'POST',
            body: data,
            credentials: 'same-origin'
        })
        .then(function(response) {
            return response.json();
        })
        .then(function(result) {
            if (result.success) {
                // console.log('%c[Opti-Behavior Funnel] ✅ Tracking successful!', 'color: #4CAF50; font-weight: bold; font-size: 13px;', result.data);
                window.OptiBehaviorDebug.debug('Tracking successful:', 'funnel-tracker', result.data);
            } else {
                // console.log('%c[Opti-Behavior Funnel] ❌ Tracking failed:', 'color: #f44336; font-weight: bold;', result.data);
                window.OptiBehaviorDebug.error('Tracking failed:', 'funnel-tracker', result.data);
            }
        })
        .catch(function(error) {
            // console.log('%c[Opti-Behavior Funnel] ⚠️ Network error:', 'color: #ff6b6b; font-weight: bold;', error);
            window.OptiBehaviorDebug.error('Network error:', 'funnel-tracker', error);
        });
    }

    /**
     * Track clicks on download links (for pages that redirect immediately)
     */
    function trackDownloadClicks(config, sessionId) {
        if (!config.funnels || config.funnels.length === 0) {
            return;
        }

        // Listen for clicks on all links
        document.addEventListener('click', function(e) {
            var link = e.target.closest('a, button');
            if (!link) return;

            // Get the URL this link points to
            var targetUrl = link.href || link.getAttribute('data-href') || '';
            if (!targetUrl) return;

            // console.log('%c[Opti-Behavior Funnel] 🖱️ Link clicked:', 'color: #9E9E9E;', targetUrl);

            // Check if this URL matches any funnel step
            config.funnels.forEach(function(funnel) {
                funnel.steps.forEach(function(step, index) {
                    if (urlMatchesPattern(targetUrl, step.url_pattern, step.match_type)) {
                        // console.log('%c[Opti-Behavior Funnel] 🎯 Download link matches step ' + (index + 1) + '!', 'color: #FF9800; font-weight: bold;');

                        // Track this funnel step immediately (before redirect)
                        trackFunnelStep(funnel.id, sessionId, targetUrl, config.ajaxUrl, config.nonce);
                    }
                });
            });
        }, true); // Use capture phase to catch click before navigation
    }

    /**
     * Get cookie value by name
     */
    function getCookie(name) {
        const value = '; ' + document.cookie;
        const parts = value.split('; ' + name + '=');
        if (parts.length === 2) {
            return parts.pop().split(';').shift();
        }
        return null;
    }
})();
