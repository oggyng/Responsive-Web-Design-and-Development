/**
 * Shared utility helpers for admin page scripts.
 */
const getEl = (selector) => document.querySelector(selector);

function escapeHtml(text) {
  return String(text ?? "").replace(/[&<>"]/g, (char) => {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" };
    return map[char];
  });
}

function getInitials(name) {
  const parts = String(name || "?").trim().split(/\s+/).filter(Boolean);
  const initials = parts
    .slice(0, 2)
    .map((word) => word[0])
    .join("")
    .toUpperCase();
  return initials || "?";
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

function closeModal() {
  const modal = getEl("#modal");
  if (modal) modal.style.display = "none";
}
