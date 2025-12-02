// Store IDs as fallback
HeatmapTracker.prototype.getSessionId = function() {
    return this.sessionId || this.getCookie('optibehavior_sid') || this.getCookie('opti_behavior_session_id');
};

HeatmapTracker.prototype.getVisitorId = function() {
    return this.visitorId || this.getCookie('optibehavior_vid') || this.getCookie('opti_behavior_visitor_id');
};
