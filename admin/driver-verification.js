const getEl = (selector) => document.querySelector(selector);

function escapeHtml(text) {
  return String(text).replace(/[&<>"]/g, (char) => {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" };
    return map[char];
  });
}

function showToast(message) {
  const toastEl = getEl("#toast");
  if (!toastEl) return;
  toastEl.textContent = message;
  toastEl.style.display = "block";
  clearTimeout(showToast._timer);
  showToast._timer = setTimeout(() => {
    toastEl.style.display = "none";
  }, 2200);
}

function toggleTheme() {
  const root = document.documentElement;
  const isDark = root.dataset.theme
    ? root.dataset.theme === "dark"
    : matchMedia("(prefers-color-scheme:dark)").matches;
  root.dataset.theme = isDark ? "light" : "dark";
}

function closeModal() {
  const modal = getEl("#modal");
  if (modal) modal.style.display = "none";
}

function openDocModal(title, imagePath) {
  const modal = getEl("#modal");
  const modalContent = getEl("#mc");
  if (!modal || !modalContent) return;

  if (!imagePath) {
    showToast("No image uploaded for this item.");
    return;
  }

  modalContent.innerHTML = `
    <b style="font-size:18px">${escapeHtml(title)}</b>
    <div style="margin-top:10px">
      <img src="${escapeHtml(imagePath)}" alt="${escapeHtml(title)}" style="max-width:100%;max-height:70vh;display:block;border-radius:8px;">
    </div>
    <p style="margin-top:14px">
      <button type="button" class="b gh" onclick="closeModal()">Close</button>
    </p>
  `;
  modal.style.display = "flex";
}

document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll(".dv-verify-form").forEach((form) => {
    form.addEventListener("submit", (event) => {
      const clickedBtn = event.submitter;
      const action = clickedBtn ? clickedBtn.value : "";
      const card = form.closest(".dv-card");

      if (action === "approve_driver" && card) {
        const chkPlate = card.querySelector(".dv-chk-plate");
        const chkLic = card.querySelector(".dv-chk-lic");
        if ((chkPlate && !chkPlate.checked) || (chkLic && !chkLic.checked)) {
          event.preventDefault();
          showToast("Please tick both verification checkboxes before approving.");
        }
      }

      if (action === "reject_driver") {
        const reasonInput = form.querySelector('textarea[name="verify_reason"]');
        const errEl = form.querySelector(".dv-hint-err");
        if (reasonInput && reasonInput.value.trim() === "") {
          event.preventDefault();
          if (errEl) errEl.textContent = "Please enter a reason before rejecting";
          reasonInput.focus();
          return;
        }
        if (errEl) errEl.textContent = "";
      }
    });

    const reasonTa = form.querySelector('textarea[name="verify_reason"]');
    if (reasonTa) {
      reasonTa.addEventListener("input", () => {
        const errEl = form.querySelector(".dv-hint-err");
        if (errEl && reasonTa.value.trim() !== "") errEl.textContent = "";
      });
    }
  });
});