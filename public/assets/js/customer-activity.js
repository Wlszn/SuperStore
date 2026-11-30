(() => {
    const error = document.querySelector('#activity-error p');
    if (error) window.showNotification(error.textContent, true);
    const source = document.getElementById('customer-activity-data');
    const exportButton = document.getElementById('activity-export');
    if (exportButton) exportButton.addEventListener('click', async event => {
        event.preventDefault();
        if (exportButton.getAttribute('aria-disabled') === 'true') return;
        exportButton.setAttribute('aria-disabled', 'true');
        let url;
        try {
            const response = await fetch(exportButton.href, { signal: AbortSignal.timeout(20000) });
            if (!response.ok || !response.headers.get('content-type')?.includes('text/csv')) throw new Error('export');
            url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = response.headers.get('content-disposition')?.match(/filename="([^"]+)"/)?.[1] || 'customer-activity.csv';
            link.click();
            window.showNotification('Customer activity CSV downloaded.');
        } catch {
            window.showNotification('Could not export customer activity. Please try again.', true);
        } finally {
            exportButton.removeAttribute('aria-disabled');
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
    new MutationObserver(draw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme', 'lang'] });
})();
