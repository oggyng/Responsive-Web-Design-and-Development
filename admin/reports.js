(function () {
  function setText(id, val) {
    var el = document.getElementById(id);
    if (el) {
      el.textContent = val;
    }
  }

  document.addEventListener("click", function (event) {
    if (!event.target || typeof event.target.closest !== "function") return;

    // CHANGED: Clicking anywhere on a report row selects that report.
    var row = event.target.closest(".js-report-row");
    if (!row || (event.target.closest("button, a, input, select, textarea, label") && !event.target.closest(".js-select-report"))) return;

    var ratingID = row.getAttribute("data-ratingid") || "";
    var bookingID = row.getAttribute("data-bookingid") || "";
    var rideID = row.getAttribute("data-rideid") || "";
    var driverID = row.getAttribute("data-driverid") || "";
    var driverName = row.getAttribute("data-drivername") || "–";
    var reporterID = row.getAttribute("data-reporterid") || "";
    var reporterName = row.getAttribute("data-reportername") || reporterID;
    var raterRole = row.getAttribute("data-raterrole") || "";
    var reportedID = row.getAttribute("data-reportedid") || "";
    var reportedName = row.getAttribute("data-reportedname") || reportedID;
    var reportedRole = row.getAttribute("data-reportedrole") || "";
    var stars = row.getAttribute("data-stars") || "–";
    var description = row.getAttribute("data-description") || "–";
    var status = row.getAttribute("data-status") || "Pending";
    var rawStatus = row.getAttribute("data-rawstatus") || "";
    var rideMeta = row.getAttribute("data-ridemeta") || "–";

    setText("detRatingID", ratingID);
    if (bookingID && rideID) {
      setText("detBookingRide", bookingID + " · " + rideID);
    } else {
      setText("detBookingRide", rideID || bookingID);
    }
    setText("detDriver", driverID + " · " + driverName);
    setText("detReporter", reporterName + " · " + reporterID + " (" + raterRole + ")");
    setText("detReported", reportedName + " · " + reportedID + " (" + reportedRole + ")");
    setText("detRideMeta", rideMeta);
    setText("detStarsStatus", stars + " / 5 · " + status);
    setText("detDescription", description);

    var hiddenInput = document.getElementById("detFormRatingID");
    if (hiddenInput) {
      hiddenInput.value = ratingID;
    }

    var statusSelect = document.getElementById("detStatusSelect");
    if (statusSelect) {
      if (rawStatus === "Warn" || rawStatus === "Suspend" || rawStatus === "Reviewed") {
        statusSelect.value = rawStatus;
      } else {
        statusSelect.value = "Reviewed";
      }
    }

    var allRows = document.querySelectorAll(".js-report-row");
    for (var i = 0; i < allRows.length; i++) {
      allRows[i].classList.remove("rep-row-active");
    }

    row.classList.add("rep-row-active");
    row.focus({ preventScroll: true });

    // CHANGED: On mobile, open the selected report in a dismissible popup.
    if (window.matchMedia("(max-width: 800px)").matches) {
      var detailCard = document.getElementById("reportDetailCard");
      var backdrop = document.getElementById("reportDetailBackdrop");
      if (detailCard && backdrop) {
        detailCard.classList.add("is-open");
        detailCard.setAttribute("aria-modal", "true");
        backdrop.classList.add("is-open");
        document.body.classList.add("report-detail-open");
      }
    }
  });

  // CHANGED: Close the mobile detail popup with its button, backdrop, or Escape.
  function closeReportDetails() {
    var detailCard = document.getElementById("reportDetailCard");
    var backdrop = document.getElementById("reportDetailBackdrop");
    if (!detailCard || !backdrop) return;
    detailCard.classList.remove("is-open");
    detailCard.setAttribute("aria-modal", "false");
    backdrop.classList.remove("is-open");
    document.body.classList.remove("report-detail-open");
  }

  document.addEventListener("click", function (event) {
    if (event.target.closest("#closeReportDetails") || event.target.id === "reportDetailBackdrop") {
      closeReportDetails();
    }
  });

  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") closeReportDetails();
    if ((event.key === "Enter" || event.key === " ") && event.target.matches(".js-report-row")) {
      event.preventDefault();
      event.target.click();
    }
  });

  document.addEventListener("submit", function (event) {
    var form = event.target;
    if (form && form.classList && form.classList.contains("js-report-action-form")) {
      var sel = form.querySelector('select[name="status"]');
      var chosen = sel ? sel.value : "update";
      var msg = chosen === "Suspend"
        ? "Mark this report as Suspend and suspend the reported user?"
        : "Update this report status to " + chosen + "?";
      if (!window.confirm(msg)) {
        event.preventDefault();
      }
    }
  });
})();