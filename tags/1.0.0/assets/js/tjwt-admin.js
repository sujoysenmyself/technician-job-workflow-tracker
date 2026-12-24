jQuery(function ($) {
	"use strict";

	$(document).on("click", ".tjwt-delete-link", function (e) {
		if (!window.confirm(tjwtAdminData.i18n.confirmDelete)) {
			e.preventDefault();
		}
	});

	$(document).on("click", "#tjwt-import-demo-pack-btn", function (e) {
		if (!window.confirm(tjwtAdminData.i18n.confirmDemoPack)) {
			e.preventDefault();
		}
	});

	$(document).on("submit", "#tjwt-reset-plugin-form", function (e) {
		if (!window.confirm(tjwtAdminData.i18n.confirmReset)) {
			e.preventDefault();
		}
	});

	function reindexSteps() {
		$("#tjwt-steps-container .tjwt-step-row").each(function (idx) {
			$(this).find(".tjwt-step-num").text((idx + 1) + ".");
		});
	}

	$("#tjwt-add-step-btn").on("click", function () {
		var idx = Date.now() + "_" + Math.floor(Math.random() * 1000);
		var row = '<div class="tjwt-repeater-row tjwt-step-row">' +
			'<span class="tjwt-step-num"></span>' +
			'<input type="hidden" name="steps[' + idx + '][id]" value="step_' + idx + '">' +
			'<input type="text" name="steps[' + idx + '][label]" placeholder="' + tjwtAdminData.i18n.stepPlaceholder + '" class="regular-text" required>' +
			'<label class="tjwt-inline-check"><input type="checkbox" name="steps[' + idx + '][required]" value="1" checked> ' + tjwtAdminData.i18n.requiredLabel + '</label>' +
			'<button type="button" class="button button-small tjwt-move-up">&uarr;</button>' +
			'<button type="button" class="button button-small tjwt-move-down">&darr;</button>' +
			'<button type="button" class="button button-small tjwt-remove-row">&times;</button>' +
			'</div>';
		$("#tjwt-steps-container").append(row);
		reindexSteps();
	});

	$(document).on("click", ".tjwt-move-up", function () {
		var row = $(this).closest(".tjwt-step-row");
		row.prev(".tjwt-step-row").before(row);
		reindexSteps();
	});

	$(document).on("click", ".tjwt-move-down", function () {
		var row = $(this).closest(".tjwt-step-row");
		row.next(".tjwt-step-row").after(row);
		reindexSteps();
	});

	$("#tjwt-add-field-btn").on("click", function () {
		var idx = Date.now() + "_" + Math.floor(Math.random() * 1000);
		var row = '<div class="tjwt-repeater-row tjwt-field-row">' +
			'<input type="hidden" name="custom_fields[' + idx + '][key]" value="">' +
			'<input type="text" name="custom_fields[' + idx + '][label]" placeholder="Field Label" required>' +
			'<select name="custom_fields[' + idx + '][type]" class="tjwt-field-type-select">' +
				'<option value="text">Text</option>' +
				'<option value="textarea">Textarea</option>' +
				'<option value="number">Number</option>' +
				'<option value="date">Date</option>' +
				'<option value="email">Email</option>' +
				'<option value="select">Select Dropdown</option>' +
				'<option value="checkbox">Checkbox</option>' +
			'</select>' +
			'<input type="text" name="custom_fields[' + idx + '][options]" placeholder="Options (comma separated, for Select)" class="tjwt-field-options-input">' +
			'<label class="tjwt-inline-check"><input type="checkbox" name="custom_fields[' + idx + '][required]" value="1"> ' + tjwtAdminData.i18n.requiredLabel + '</label>' +
			'<button type="button" class="button button-small tjwt-remove-row">&times;</button>' +
			'</div>';
		$("#tjwt-fields-container").append(row);
	});

	$(document).on("click", ".tjwt-remove-row", function () {
		$(this).closest(".tjwt-repeater-row").remove();
		reindexSteps();
	});

	$("#tjwt_job_workflow_select").on("change", function () {
		var wfId = $(this).val();
		var container = $("#tjwt-dynamic-custom-fields");
		if (!wfId) {
			container.html("");
			return;
		}
		container.html("<p>Loading workflow fields...</p>");
		$.post(tjwtAdminData.ajaxUrl, {
			action: "tjwt_get_workflow_fields",
			nonce: tjwtAdminData.nonce,
			workflow_id: wfId
		}, function (res) {
			if (res.success && res.data.html) {
				container.html(res.data.html);
			}
		});
	});

	$(document).on("change", ".tjwt-admin-step-toggle", function () {
		var cb = $(this);
		var li = cb.closest("li");
		var jobId = cb.data("job-id");
		var stepId = cb.data("step-id");
		var isChecked = cb.is(":checked");
		li.toggleClass("is-done", isChecked);

		$.post(tjwtAdminData.ajaxUrl, {
			action: "tjwt_toggle_job_step",
			nonce: tjwtAdminData.portalNonce,
			job_id: jobId,
			step_id: stepId,
			checked: isChecked ? 1 : 0
		}, function (res) {
			if (!res.success) {
				cb.prop("checked", !isChecked);
				li.toggleClass("is-done", !isChecked);
				alert(res.data && res.data.message ? res.data.message : "Error updating step.");
				return;
			}
			var p = res.data.progress;
			$("#tjwt-admin-progress-heading").text("Workflow Progress (" + p.percent + "%)");
			$("#tjwt-admin-progress-fill").css("width", p.percent + "%");
		});
	});
});
