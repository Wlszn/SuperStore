(() => {
    const error = document.querySelector('#activity-error p');
    if (error) window.showNotification(error.textContent, true);
    const source = document.getElementById('customer-activity-data');
    const exportButton = document.getElementById('activity-export');
    const form = document.getElementById('report-period-form');
    const filterNote = document.getElementById('activity-filter-note');
    let exporting = false;
    const selection = () => {
        const fields = form.elements;
        return JSON.stringify(fields.mode.value === 'day'
            ? [fields.mode.value, fields.day.value]
            : [fields.mode.value, fields.from.value, fields.to.value]);
    };
    const appliedSelection = form ? selection() : '';
    function updateExport() {
        const changed = form && selection() !== appliedSelection;
        if (filterNote) filterNote.hidden = !changed;
        if (!exportButton) return;
        if (changed || exporting) exportButton.setAttribute('aria-disabled', 'true');
        else exportButton.removeAttribute('aria-disabled');
        exportButton.setAttribute('aria-busy', String(exporting));
        window.setLocalizedText(exportButton, exporting ? 'Preparing CSV…' : 'Export CSV');
    }
    form?.addEventListener('input', updateExport);
    form?.addEventListener('change', updateExport);
    updateExport();
    if (exportButton) exportButton.addEventListener('click', async event => {
        event.preventDefault();
        if (exportButton.getAttribute('aria-disabled') === 'true') return;
        exporting = true;
        updateExport();
        let url;
        try {
            const response = await fetch(exportButton.href, { signal: AbortSignal.timeout(20000) });
            if (response.status === 403 || response.redirected) throw new Error('Please sign in with an administrator account to export this report.');
            if (!response.ok || !response.headers.get('content-type')?.includes('text/csv')) throw new Error('Could not export customer activity. Please try again.');
            url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = response.headers.get('content-disposition')?.match(/filename="([^"]+)"/)?.[1] || 'customer-activity.csv';
            link.click();
            window.showNotification('Customer activity CSV downloaded.');
        } catch (error) {
            const message = error.message === 'Please sign in with an administrator account to export this report.' ? error.message : 'Could not export customer activity. Please try again.';
            window.showNotification(message, true);
        } finally {
            exporting = false;
            updateExport();
            if (url) setTimeout(() => URL.revokeObjectURL(url), 1000);
        }
    });
    if (!source) return;
    if (!window.Chart) { window.showNotification('Charts could not load. All values are available in the tables.', true); return; }
    const data = JSON.parse(source.textContent);
    let charts = [];
    function draw() {
        charts.forEach(chart => chart.destroy());
        const color = getComputedStyle(document.documentElement).getPropertyValue('--text').trim();
        const grid = getComputedStyle(document.documentElement).getPropertyValue('--line').trim();
        const t = text => window.translate?.(text) || text;
        const options = { responsive: true, maintainAspectRatio: false, animation: !matchMedia('(prefers-reduced-motion: reduce)').matches,
            plugins: { legend: { labels: { color } } } };
        charts = [new Chart(document.getElementById('customer-types-chart'), {
            type: 'doughnut', data: { labels: [t('New customers'), t('Returning customers')], datasets: [{ data: [data.new_customers, data.returning_customers], backgroundColor: ['#477ac2', '#36a597'], borderWidth: 0 }] },
            options: { ...options, cutout: '72%' }
        })];
        const counts = data.daily.map(day => day.purchases);
        const max = Math.max(...counts), min = Math.min(...counts);
        charts.push(new Chart(document.getElementById('customer-daily-chart'), {
            type: 'bar', data: { labels: data.daily.map(day => day.date), datasets: [{ label: t('Purchases'), data: counts,
                backgroundColor: counts.map(n => n === max && n === min ? '#36a597' : n === max ? '#477ac2' : n === min ? '#b57c20' : '#8493a5'), borderRadius: 3, minBarLength: 2 }] },
            options: { ...options, plugins: { legend: { display: false } }, scales: { x: { ticks: { color, maxTicksLimit: 10 }, grid: { display: false } }, y: { beginAtZero: true, ticks: { color, precision: 0 }, grid: { color: grid } } } }
        }));
    }
    draw();
    new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });
})();
