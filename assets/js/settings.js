/**
 * Settings Page Scripts
 * Handles debug log viewer and cleanup button functionality
 *
 * @package OptiBehavior
 */

(function() {
	// Debug Log Viewer Function
	function viewDebugLog() {
		var modal = document.getElementById("opti-behavior-log-viewer");
		var content = document.getElementById("opti-behavior-log-content");

		if (!modal || !content) {
			// console.error("Debug log viewer elements not found");
			return;
		}

		// Show modal
		modal.style.display = "block";
		content.textContent = "Loading debug log...";

		// Setup close button handler (if not already set)
		var closeBtn = modal.querySelector('.opti-behavior-log-close-btn');
		if (closeBtn && !closeBtn.hasAttribute('data-handler-attached')) {
			closeBtn.addEventListener('click', function() {
				modal.style.display = 'none';
			});
			closeBtn.setAttribute('data-handler-attached', 'true');
		}

		// Fetch log content via AJAX
		jQuery.ajax({
			url: ajaxurl,
			type: "POST",
			data: {
				action: "opti_behavior_get_debug_log",
				nonce: opti_behaviorSettings.viewLogNonce
			},
			success: function(response) {
				if (response.success) {
					content.textContent = response.data.log_content || "Log file is empty";
				} else {
					content.textContent = "Error loading log: " + (response.data || "Unknown error");
				}
			},
			error: function(xhr, status, error) {
				content.textContent = "Error loading log: " + error;
			}
		});
	}

	// Attach event listener to view log button
	document.addEventListener('DOMContentLoaded', function() {
		var viewLogBtn = document.getElementById('opti-behavior-view-log-btn');
		if (viewLogBtn) {
			viewLogBtn.addEventListener('click', viewDebugLog);
		}
	});

	// Handle delete form confirmations
	document.addEventListener('submit', function(e){
		// e.target is the form element when submit event fires
		var form = e.target;
		if(form && form.classList && form.classList.contains('optibehavior-delete-form')){
			var msg = form.getAttribute('data-confirm');
			if(msg && !confirm(msg)){
				e.preventDefault();
			} else {
				// Show success message after form submission
				var successMsg = form.getAttribute('data-success');
				if(successMsg) {
					// Store success message in sessionStorage to show after page reload
					sessionStorage.setItem('opti_behavior_success_msg', successMsg);
				}
			}
		}
	});

	// Display success message if stored in sessionStorage
	document.addEventListener('DOMContentLoaded', function() {
		var successMsg = sessionStorage.getItem('opti_behavior_success_msg');
		if(successMsg) {
			// Remove from sessionStorage
			sessionStorage.removeItem('opti_behavior_success_msg');
			// Show alert
			alert(successMsg);
		}
	});

	// Cleanup Buttons Event Handlers
	jQuery(document).ready(function($) {
		// Delete Old Recordings by Date
		$("#cleanup_by_date_btn").on("click", function() {
			var date = $("#cleanup_before_date").val();
			if (!date) {
				alert("Please select a date");
				return;
			}
			if (!confirm("Are you sure you want to delete all recordings before " + date + "?")) {
				return;
			}
			$(this).prop("disabled", true).text("Deleting...");
			$.ajax({
				url: ajaxurl,
				type: "POST",
				data: {
					action: "opti_behavior_cleanup_by_date",
					date: date,
					nonce: opti_behaviorSettings.cleanupNonce
				},
				success: function(response) {
					if (response.success) {
						alert(response.data.message || "Recordings deleted successfully");
						location.reload();
					} else {
						alert("Error: " + (response.data || "Unknown error"));
						$("#cleanup_by_date_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Old Recordings");
						if (typeof lucide !== 'undefined') lucide.createIcons();
					}
				},
				error: function() {
					alert("Error deleting recordings");
					$("#cleanup_by_date_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Old Recordings");
					if (typeof lucide !== 'undefined') lucide.createIcons();
				}
			});
		});

		// Delete Short Recordings by Duration
		$("#cleanup_by_duration_btn").on("click", function() {
			var duration = $("#min_duration_seconds").val();
			if (!duration || duration < 1) {
				alert("Please enter a valid duration");
				return;
			}
			if (!confirm("Are you sure you want to delete all recordings shorter than " + duration + " seconds?")) {
				return;
			}
			$(this).prop("disabled", true).text("Deleting...");
			$.ajax({
				url: ajaxurl,
				type: "POST",
				data: {
					action: "opti_behavior_cleanup_by_duration",
					duration: duration,
					nonce: opti_behaviorSettings.cleanupNonce
				},
				success: function(response) {
					if (response.success) {
						alert(response.data.message || "Short recordings deleted successfully");
						location.reload();
					} else {
						alert("Error: " + (response.data || "Unknown error"));
						$("#cleanup_by_duration_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Short Recordings");
						if (typeof lucide !== 'undefined') lucide.createIcons();
					}
				},
				error: function() {
					alert("Error deleting recordings");
					$("#cleanup_by_duration_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Short Recordings");
					if (typeof lucide !== 'undefined') lucide.createIcons();
				}
			});
		});

		// Delete Orphaned Files
		$("#cleanup_orphaned_files_btn").on("click", function() {
			if (!confirm("Are you sure you want to delete all orphaned recording files? This cannot be undone.")) {
				return;
			}
			$(this).prop("disabled", true).text("Deleting...");
			$.ajax({
				url: ajaxurl,
				type: "POST",
				data: {
					action: "opti_behavior_cleanup_orphaned",
					nonce: opti_behaviorSettings.cleanupNonce
				},
				success: function(response) {
					if (response.success) {
						alert(response.data.message || "Orphaned files deleted successfully");
						location.reload();
					} else {
						alert("Error: " + (response.data || "Unknown error"));
						$("#cleanup_orphaned_files_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Orphaned Files");
						if (typeof lucide !== 'undefined') lucide.createIcons();
					}
				},
				error: function() {
					alert("Error deleting orphaned files");
					$("#cleanup_orphaned_files_btn").prop("disabled", false).html("<span class=\"btn-icon\"><i data-lucide=\"trash-2\"></i></span> Delete Orphaned Files");
					if (typeof lucide !== 'undefined') lucide.createIcons();
				}
			});
		});
	});
})();

