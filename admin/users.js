(function () {
  var pendingStatusForm = null;

  function escapeHtml(text) {
    return String(text ?? "").replace(/[&<>"]/g, function (char) {
      var map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" };
      return map[char];
    });
  }

  function getInitials(name) {
    var parts = String(name || "?").trim().split(/\s+/).filter(Boolean);
    var initials = parts
      .slice(0, 2)
      .map(function (word) {
        return word[0];
      })
      .join("")
      .toUpperCase();
    return initials || "?";
  }

  function openModal() {
    var modalEl = document.getElementById("modal");
    if (modalEl) {
      modalEl.style.display = "flex";
    }
  }

  function closeModal() {
    var modalEl = document.getElementById("modal");
    if (modalEl) {
      modalEl.style.display = "none";
    }
    pendingStatusForm = null;
  }

  function renderConfirmModal(actionLabel, formEl) {
    var mcEl = document.getElementById("mc");
    if (!mcEl) return;

    pendingStatusForm = formEl;

    // The previous request's success message is stale once another status action starts.
    var statusFlash = document.getElementById("statusFlash");
    if (statusFlash) {
      statusFlash.remove();
    }
    var cleanLabel = (actionLabel || "update").toLowerCase();

    mcEl.innerHTML =
      '<div><b style="font-size:18px">Confirm action</b></div>' +
      '<p class="sub" style="margin:8px 0 0">Are you sure you want to <b>' +
      escapeHtml(cleanLabel) +
      "</b> this user?</p>" +
      '<div style="display:flex;align-items:center;gap:8px;margin-top:16px">' +
      '<button type="button" class="b ' +
      (cleanLabel.indexOf("suspend") !== -1 ? "dg" : "") +
      '" id="confirmStatusBtn" style="margin:0">' +
      escapeHtml(actionLabel || "Confirm") +
      "</button>" +
      '<button type="button" class="b gh" id="cancelStatusBtn" style="margin:0">Cancel</button>' +
      "</div>";

    openModal();

    var confirmBtn = document.getElementById("confirmStatusBtn");
    var cancelBtn = document.getElementById("cancelStatusBtn");

    if (confirmBtn) {
      confirmBtn.addEventListener("click", function () {
        var targetForm = pendingStatusForm;
        closeModal();
        if (targetForm) {
          targetForm.dataset.confirmed = "1";
          targetForm.submit();
        }
      });
    }

    if (cancelBtn) {
      cancelBtn.addEventListener("click", closeModal);
    }
  }

  function renderModal(user, isEdit) {
    var mcEl = document.getElementById("mc");
    if (!mcEl) return;

    pendingStatusForm = null;
    var disabledAttr = isEdit ? "" : "disabled";

    mcEl.innerHTML =
      '<div><span class="av">' +
      escapeHtml(getInitials(user.name)) +
      '</span><b style="font-size:18px">' +
      (isEdit ? "Edit profile" : "Profile") +
      "</b></div>" +
      '<form method="POST" action="users.php?tab=manage" id="editUserForm">' +
      '<input type="hidden" name="action" value="edit_user" />' +
      '<input type="hidden" name="userID" value="' +
      escapeHtml(user.userID) +
      '" />' +
      "<label>Student ID</label>" +
      '<input value="' +
      escapeHtml(user.userID) +
      '" disabled />' +
      "<label>Role</label>" +
      '<input value="' +
      escapeHtml(user.userRole || "Passenger") +
      '" disabled />' +
      "<label>Average rating</label>" +
      '<input value="' +
      escapeHtml(user.rating || "–") +
      '" disabled />' +
      "<label>Name</label>" +
      '<input name="name" value="' +
      escapeHtml(user.name) +
      '" required ' +
      disabledAttr +
      " />" +
      "<label>Gender</label>" +
      '<input value="' +
      escapeHtml(user.gender || "–") +
      '" disabled />' +
      "<label>Contact number</label>" +
      '<input name="phoneNumber" value="' +
      escapeHtml(user.phoneNumber || "") +
      '" ' +
      disabledAttr +
      " />" +
      "<label>Station</label>" +
      '<input value="' +
      escapeHtml(user.stationName || "–") +
      '" disabled />' +
      '<p style="margin-top:16px">' +
      (isEdit
        ? '<button type="submit" class="b">Save changes</button>'
        : '<button type="button" class="b" id="switchToEditBtn">Edit</button>') +
      ' <button type="button" class="b gh" id="closeModalBtn">Close</button>' +
      "</p>" +
      "</form>";

    openModal();

    var closeBtn = document.getElementById("closeModalBtn");
    if (closeBtn) {
      closeBtn.addEventListener("click", closeModal);
    }

    var switchBtn = document.getElementById("switchToEditBtn");
    if (switchBtn) {
      switchBtn.addEventListener("click", function () {
        renderModal(user, true);
      });
    }
  }

  document.addEventListener("click", function (event) {
    var modalEl = document.getElementById("modal");
    if (modalEl && event.target === modalEl) {
      closeModal();
      return;
    }

    if (
      event.target.closest(".js-status-form") ||
      event.target.closest('button[type="submit"]')
    ) {
      return;
    }

    var trigger = event.target.closest(".js-user-modal");
    if (!trigger) return;

    var userData = {
      userID: trigger.getAttribute("data-userid") || "",
      name: trigger.getAttribute("data-name") || "",
      userRole: trigger.getAttribute("data-role") || "Passenger",
      gender: trigger.getAttribute("data-gender") || "–",
      phoneNumber: trigger.getAttribute("data-phone") || "",
      stationName: trigger.getAttribute("data-station") || "–",
      rating: trigger.getAttribute("data-rating") || "–"
    };

    renderModal(userData, trigger.getAttribute("data-edit") === "1");
  });

  document.addEventListener("submit", function (event) {
    var form = event.target;

    if (form.classList && form.classList.contains("js-status-form")) {
      if (form.dataset.confirmed === "1") {
        form.dataset.confirmed = "";
        return;
      }
      event.preventDefault();
      var btn = form.querySelector('button[type="submit"]');
      var label = btn ? btn.textContent.trim() : "Confirm";
      renderConfirmModal(label, form);
      return;
    }

    if (form.id === "createAnalyticForm") {
      var idInput = document.getElementById("ai");
      var nameInput = document.getElementById("an");
      var errBox = document.getElementById("createAnalyticErr");
      var tpVal = idInput ? idInput.value.trim().toUpperCase() : "";
      var nameVal = nameInput ? nameInput.value.trim() : "";

      if (!/^TP\d{5,6}$/.test(tpVal)) {
        event.preventDefault();
        if (errBox) errBox.textContent = "Student ID must be TP followed by 5 or 6 digits.";
        if (idInput) idInput.focus();
        return;
      }
      if (!nameVal) {
        event.preventDefault();
        if (errBox) errBox.textContent = "Name is required.";
        if (nameInput) nameInput.focus();
        return;
      }
      if (idInput) idInput.value = tpVal;
      if (errBox) errBox.textContent = "";
    }
  });
})();