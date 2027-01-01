(() => {
    const tabs = [...document.querySelectorAll('[data-booking-tab]')];
    const panels = [...document.querySelectorAll('[data-booking-panel]')];

    const selectTab = (selectedTab, moveFocus = false) => {
        const activeName = selectedTab.dataset.bookingTab;
        tabs.forEach((tab) => {
            const active = tab === selectedTab;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (active && moveFocus) tab.focus();
        });
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.bookingPanel !== activeName;
        });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', (event) => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            let nextIndex = index;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            if (event.key === 'Home') nextIndex = 0;
            if (event.key === 'End') nextIndex = tabs.length - 1;
            selectTab(tabs[nextIndex], true);
        });
    });

    document.querySelectorAll('[data-confirm-cancel]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const isLoyal = form.dataset.confirmCancel === 'loyal';
            const message = isLoyal
                ? 'End this weekly ride arrangement?'
                : 'Cancel this booking? The seat will be released back to the driver.';
            if (!window.confirm(message)) event.preventDefault();
        });
    });

    const dialog = document.getElementById('feedbackDialog');
    const feedbackForm = document.querySelector('[data-feedback-form]');
    if (!dialog || !feedbackForm) return;

    const bookingIDInput = document.getElementById('feedbackBookingID');
    const typeInputs = [...feedbackForm.querySelectorAll('[data-feedback-type]')];
    const starField = feedbackForm.querySelector('[data-star-field]');
    const starInputs = [...feedbackForm.querySelectorAll('input[name="stars"]')];
    const starOptions = [...feedbackForm.querySelectorAll('[data-star-option]')];
    const reportGuidance = feedbackForm.querySelector('[data-report-guidance]');
    const description = feedbackForm.querySelector('[data-description]');
    const descriptionLabel = feedbackForm.querySelector('[data-description-label]');
    const characterCount = feedbackForm.querySelector('[data-character-count]');

    const updateStars = () => {
        const selected = Number(feedbackForm.querySelector('input[name="stars"]:checked')?.value || 0);
        starOptions.forEach((option) => {
            const value = Number(option.querySelector('input').value);
            option.classList.toggle('is-active', value <= selected);
        });
    };

    const updateFeedbackType = () => {
        const isReport = feedbackForm.querySelector('[data-feedback-type]:checked')?.value === 'Report';
        starField.hidden = isReport;
        starInputs.forEach((input) => {
            input.disabled = isReport;
            input.required = !isReport;
            if (isReport) input.checked = false;
        });
        reportGuidance.hidden = !isReport;
        description.required = isReport;
        descriptionLabel.textContent = isReport ? 'Report details (required)' : 'Comment (optional)';
        description.placeholder = isReport
            ? 'Describe what happened so the campus team can review it...'
            : 'Share a little about the ride...';
        updateStars();
    };

    typeInputs.forEach((input) => input.addEventListener('change', updateFeedbackType));
    starInputs.forEach((input) => input.addEventListener('change', updateStars));
    description.addEventListener('input', () => {
        characterCount.textContent = String(description.value.length);
    });

    document.addEventListener('click', (event) => {
        const openButton = event.target.closest('[data-open-rating]');
        if (openButton) {
            feedbackForm.reset();
            bookingIDInput.value = openButton.dataset.bookingId || '';
            characterCount.textContent = '0';
            updateFeedbackType();
            dialog.showModal();
            return;
        }

        if (event.target.closest('[data-close-feedback]')) dialog.close();
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    updateFeedbackType();
})();
