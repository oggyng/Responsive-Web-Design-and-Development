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

function updateFeePreview() {
  const petrolInput = getEl("#f1");
  const fuelInput = getEl("#f2");
  const co2Input = getEl("#f3");
  const previewEl = getEl("#fee-preview");
  if (!petrolInput || !fuelInput || !co2Input || !previewEl) return;

  const petrol = parseFloat(petrolInput.value) || 0;
  const fuel100 = parseFloat(fuelInput.value) || 0;
  const co2Km = parseFloat(co2Input.value) || 0;

  const costPerKm = ((petrol * fuel100) / 100).toFixed(3);
  const co2Saved10Km = (co2Km * 10).toFixed(2);

  previewEl.textContent = `Fuel cost works out to RM ${costPerKm} per km, and a shared 10 km ride saves about ${co2Saved10Km} kg of CO₂.`;
}

function openEditStationModal(stationId, stationName, distance) {
  const modal = getEl("#modal");
  const modalContent = getEl("#mc");
  if (!modal || !modalContent) return;

  modalContent.innerHTML = `
    <b style="font-size:18px">Edit station</b>
    <form method="POST" style="margin-top:8px">
      <input type="hidden" name="action" value="edit_station">
      <input type="hidden" name="station_id" value="${escapeHtml(stationId)}">
      <label>Station ID</label>
      <input value="${escapeHtml(stationId)}" disabled>
      <label>Station name</label>
      <input type="text" name="station_name" value="${escapeHtml(stationName)}" required>
      <label>Distance to APU (km)</label>
      <input type="number" name="distance" step="0.1" min="0" value="${escapeHtml(distance)}" required>
      <p style="margin-top:16px">
        <button type="submit" class="b">Save</button>
        <button type="button" class="b gh" onclick="closeModal()">Cancel</button>
      </p>
    </form>
  `;
  modal.style.display = "flex";
}

document.addEventListener("DOMContentLoaded", () => {
  updateFeePreview();

  const flashEl = getEl("#flash-msg");
  if (flashEl && flashEl.textContent.trim()) {
    showToast(flashEl.textContent.trim());
  }

  ["#f1", "#f2", "#f3"].forEach((selector) => {
    const input = getEl(selector);
    if (input) input.addEventListener("input", updateFeePreview);
  });
});