jQuery(function ($) {
	"use strict";

	var wrap = $(".tjwt-portal-wrap[data-job-id]");
	if (!wrap.length) {
		return;
	}
	var jobId = wrap.data("job-id");

	function syncCompletionState(p) {
		var completeBtn = $("#tjwt-complete-job-btn");
		var hint = $("#tjwt-complete-hint");
		if (p.can_complete) {
			completeBtn.prop("disabled", false);
			hint.hide();
		} else {
			completeBtn.prop("disabled", true);
			var reasons = [];
			if (!p.steps_ready) {
				reasons.push("complete all required checklist steps");
			}
			if (!p.photos_ready) {
				reasons.push("upload at least " + p.min_photos + " service photo(s)");
			}
			hint.text("To finish this job: " + reasons.join(" and ") + ".").show();
		}
	}

	$(".tjwt-step-checkbox").on("change", function () {
		var cb = $(this);
		var item = cb.closest(".tjwt-step-item");
		var stepId = cb.data("step-id");
		var isChecked = cb.is(":checked");
		item.toggleClass("is-completed", isChecked);

		$.post(tjwtPortalData.ajaxUrl, {
			action: "tjwt_toggle_job_step",
			nonce: tjwtPortalData.nonce,
			job_id: jobId,
			step_id: stepId,
			checked: isChecked ? 1 : 0
		}, function (res) {
			if (!res.success) {
				cb.prop("checked", !isChecked);
				item.toggleClass("is-completed", !isChecked);
				alert(res.data && res.data.message ? res.data.message : "Error updating step.");
				return;
			}
			var p = res.data.progress;
			$("#tjwt-progress-text").text(p.done + "/" + p.total + " (" + p.percent + "%)");
			$("#tjwt-progress-bar-fill").css("width", p.percent + "%");
			$("#tjwt-job-status-pill").attr("class", "tjwt-status-pill tjwt-status-" + res.data.status).text(res.data.status_label);
			syncCompletionState(p);
		});
	});

	$("#tjwt-add-note-btn").on("click", function () {
		var btn = $(this);
		var textarea = $("#tjwt-new-note-text");
		var note = $.trim(textarea.val());
		if (!note) {
			return;
		}
		btn.prop("disabled", true).text(tjwtPortalData.i18n.savingNote);
		$.post(tjwtPortalData.ajaxUrl, {
			action: "tjwt_add_job_note",
			nonce: tjwtPortalData.nonce,
			job_id: jobId,
			note: note
		}, function (res) {
			btn.prop("disabled", false).text("Add Note");
			if (!res.success) {
				alert(res.data && res.data.message ? res.data.message : "Error adding note.");
				return;
			}
			textarea.val("");
			var e = res.data.entry;
			var li = $("<li>")
				.append($("<small>").text(e.timestamp + " • " + e.user_name))
				.append($("<strong>").text(e.action))
				.append($("<p>").text(e.details));
			$("#tjwt-portal-history-list").prepend(li);
		});
	});

	$("#tjwt-photo-upload-form").on("submit", function (e) {
		e.preventDefault();
		var fileInput = $("#tjwt-photo-input")[0];
		if (!fileInput.files || !fileInput.files.length) {
			return;
		}
		var btn = $("#tjwt-upload-photo-btn");
		btn.prop("disabled", true).text(tjwtPortalData.i18n.uploading);
		var formData = new FormData();
		formData.append("action", "tjwt_upload_job_photo");
		formData.append("nonce", tjwtPortalData.nonce);
		formData.append("job_id", jobId);
		formData.append("tjwt_photo", fileInput.files[0]);

		$.ajax({
			url: tjwtPortalData.ajaxUrl,
			type: "POST",
			data: formData,
			processData: false,
			contentType: false,
			success: function (res) {
				btn.prop("disabled", false).text("Upload Photo");
				if (!res.success) {
					alert(res.data && res.data.message ? res.data.message : "Photo upload failed.");
					return;
				}
				$("#tjwt-photo-input").val("");
				var thumb = $("<a>", { href: res.data.url, target: "_blank", rel: "noopener noreferrer" })
					.append($("<img>", { src: res.data.url, alt: "" }));
				$("#tjwt-portal-photo-grid").append(thumb);

				if (res.data.progress) {
					var p = res.data.progress;
					$("#tjwt-photo-req-banner")
						.toggleClass("is-satisfied", p.photos_ready)
						.text("Uploaded: " + p.photo_count + " / " + p.min_photos + " mandatory photo(s)");
					syncCompletionState(p);
				}
			},
			error: function () {
				btn.prop("disabled", false).text("Upload Photo");
				alert("Upload error occurred.");
			}
		});
	});

	$("#tjwt-complete-job-btn").on("click", function () {
		if (!window.confirm(tjwtPortalData.i18n.confirmComplete)) {
			return;
		}
		var btn = $(this);
		btn.prop("disabled", true);
		$.post(tjwtPortalData.ajaxUrl, {
			action: "tjwt_complete_job",
			nonce: tjwtPortalData.nonce,
			job_id: jobId
		}, function (res) {
			if (!res.success) {
				btn.prop("disabled", false);
				alert(res.data && res.data.message ? res.data.message : "Could not complete job.");
				return;
			}
			window.location.reload();
		});
	});
});
