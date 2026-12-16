(function () {
  function setText(id, val) {
    var el = document.getElementById(id);
    if (el) {
      el.textContent = val;
    }
  }

  document.addEventListener("click", function (event) {
    if (!event.target || typeof event.target.closest !== "function") return;

    var btn = event.target.closest(".js-select-report");
    if (!btn) return;

    var ratingID = btn.getAttribute("data-ratingid") || "";
    var bookingID = btn.getAttribute("data-bookingid") || "";
    var rideID = btn.getAttribute("data-rideid") || "";
    var driverID = btn.getAttribute("data-driverid") || "";
    var driverName = btn.getAttribute("data-drivername") || "–";
    var reporterID = btn.getAttribute("data-reporterid") || "";
    var reporterName = btn.getAttribute("data-reportername") || reporterID;
    var raterRole = btn.getAttribute("data-raterrole") || "";
    var reportedID = btn.getAttribute("data-reportedid") || "";
    var reportedName = btn.getAttribute("data-reportedname") || reportedID;
    var reportedRole = btn.getAttribute("data-reportedrole") || "";
    var stars = btn.getAttribute("data-stars") || "–";
    var description = btn.getAttribute("data-description") || "–";
    var status = btn.getAttribute("data-status") || "Pending";
    var rawStatus = btn.getAttribute("data-rawstatus") || "";
    var rideMeta = btn.getAttribute("data-ridemeta") || "–";

    setText("detRatingID", ratingID);
    setText("detRideID", rideID);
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

    var allBtns = document.querySelectorAll(".js-select-report");
    for (var i = 0; i < allBtns.length; i++) {
      var tr = allBtns[i].closest("tr");
      if (tr) {
        tr.classList.remove("rep-row-active");
      }
    }

    var activeTr = btn.closest("tr");
    if (activeTr) {
      activeTr.classList.add("rep-row-active");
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