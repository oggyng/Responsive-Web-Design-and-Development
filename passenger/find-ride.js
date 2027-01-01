(() => {
    const filters = document.querySelector('.ride-filters');
    const resetFilters = document.querySelector('[data-reset-time]');
    if (filters && resetFilters) {
        resetFilters.addEventListener('click', async () => {
            const station = filters.querySelector('[name="station"]');
            const day = filters.querySelector('[name="day"]');
            const direction = filters.querySelector('[name="direction"]');
            const time = filters.querySelector('[name="time"]');
            const results = document.querySelector('.ride-results');

            if (station) station.value = station.dataset.defaultStation || station.options[0]?.value || '';
            if (day) day.selectedIndex = 0;
            if (direction) direction.selectedIndex = 0;
            if (time) time.value = '';

            if (!results) return;

            const params = new URLSearchParams(new FormData(filters));
            const url = new URL(filters.action || window.location.href, window.location.href);
            url.search = params.toString();
            resetFilters.disabled = true;
            results.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (!response.ok) throw new Error('Could not refresh ride results');
                const responseHtml = await response.text();
                const updatedResults = new DOMParser()
                    .parseFromString(responseHtml, 'text/html')
                    .querySelector('.ride-results');
                if (!updatedResults) throw new Error('Ride results were not found');

                results.replaceWith(updatedResults);
                window.history.replaceState({}, '', url);
            } catch (error) {
                results.removeAttribute('aria-busy');
                console.error(error);
            } finally {
                resetFilters.disabled = false;
            }
        });
    }

    const dialog = document.getElementById('loyalDialog');
    if (!dialog) return;

    const driverId = document.getElementById('loyalDriverID');
    const driverName = document.getElementById('loyalDriverName');

    document.addEventListener('click', (event) => {
        const openButton = event.target.closest('[data-open-loyal]');
        if (openButton) {
            driverId.value = openButton.dataset.driverId || '';
            driverName.textContent = openButton.dataset.driverName || 'this driver';
            dialog.showModal();
            return;
        }

        if (event.target.closest('[data-close-dialog]')) {
            dialog.close();
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
})();
