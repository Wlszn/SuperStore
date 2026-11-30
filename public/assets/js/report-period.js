(() => {
    const form = document.getElementById('report-period-form');
    if (!form) return;
    const mode = form.elements.mode;
    function sync() {
        for (const label of form.querySelectorAll('[data-period-mode]')) {
            const active = label.dataset.periodMode === mode.value;
            label.hidden = !active;
            label.querySelector('input').disabled = !active;
        }
    }
    mode.addEventListener('change', sync);
    sync();
    form.addEventListener('submit', event => {
        if (mode.value === 'range' && form.elements.from.value > form.elements.to.value) {
            event.preventDefault();
            window.showNotification('The start date must be on or before the end date.', true);
            form.elements.from.focus();
        }
    });
})();
