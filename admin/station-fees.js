// Shared helpers (getEl, showToast) live in admin.js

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