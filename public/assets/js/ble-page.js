// BLE sensor page (/ble): the live panel, the period summary and the two history charts.
// Live values: GET /api/ble-readings/latest every 2 s. History: GET /api/ble-readings/history
// every minute and when the period changes (the server averages it, about 60-100 points).
// Chart.js is the copy in assets/js/vendor/.
(() => {
    const page = document.getElementById('ble-page');
    if (!page) return;

    const MAC = page.dataset.mac;
    const LIVE_MS = 2000;
    const HISTORY_MS = 60000;
    const OFFLINE_AFTER_S = 30;
    const LOW_BATTERY = 20;
    const TABLE_ROWS = 20;
    const t = text => (window.translate ? window.translate(text) : text);
    const $ = id => document.getElementById(id);

    const live = $('live');
    const liveText = $('live-text');
    const panel = $('ble-live');
    const historyStatus = $('ble-history-status');
    const rangeButtons = [...document.querySelectorAll('.range-switch [data-range]')];

    let reading = null;          // newest reading
    let lastMotionAt = null;     // ISO time of the last reading with motion
    let liveFailed = false;
    let range = '24h';
    let points = [];             // chart points of the last history answer
    let rows = [];               // newest readings for the table, newest first
    let charts = null;
    let liveTimer, historyTimer;

    const secondsSince = time => Math.max(0, Math.round((Date.now() - Date.parse(time)) / 1000));
    const one = value => (value === null || value === undefined ? '—' : Number(value).toFixed(1));

    // ---- Live panel --------------------------------------------------------

    // English source text; setLocalizedText translates it and language.js re-translates it on a switch.
    function lastMotionText(time) {
        const s = secondsSince(time);
        if (s < 60) return 'Last motion {0} s ago'.replace('{0}', s);
        if (s < 3600) return 'Last motion {0} min ago'.replace('{0}', Math.floor(s / 60));
        return 'Last motion at {0}'.replace('{0}', new Date(time).toLocaleString([], { weekday: 'short', hour: '2-digit', minute: '2-digit' }));
    }

    function renderLive() {
        live.classList.toggle('on', !liveFailed && reading !== null);
        live.classList.toggle('off', liveFailed);
        if (liveFailed) {
            window.setLocalizedText(liveText, 'Reconnecting...');
        } else if (reading) {
            window.setLocalizedText(liveText, 'Live');
        }

        const lastMotion = $('ble-last-motion');
        if (lastMotionAt) window.setLocalizedText(lastMotion, lastMotionText(lastMotionAt));

        if (!reading) return;
        const offline = secondsSince(reading.recorded_at) > OFFLINE_AFTER_S;
        panel.dataset.state = offline ? 'offline' : 'online';
        window.setLocalizedText($('ble-state'), offline ? 'Sensor offline' : 'Online');

        $('ble-temperature').textContent = one(reading.temperature);
        $('ble-humidity').textContent = one(reading.humidity);
        $('ble-illuminance').textContent = reading.illuminance === null ? '—' : Math.round(reading.illuminance);
        const motion = $('ble-motion');
        motion.dataset.motion = reading.motion === null ? 'unknown' : reading.motion ? 'yes' : 'no';
        window.setLocalizedText(motion, reading.motion === null ? 'Unknown' : reading.motion ? 'Detected' : 'Clear');
        $('ble-battery').textContent = reading.battery === null ? '—' : reading.battery;
        $('ble-battery-box').classList.toggle('low', reading.battery !== null && reading.battery < LOW_BATTERY);

        const age = secondsSince(reading.recorded_at);
        window.setLocalizedText($('ble-updated'), age < 60
            ? 'Last reading {0} s ago'.replace('{0}', age)
            : 'Last reading at {0}'.replace('{0}', new Date(reading.recorded_at).toLocaleTimeString()));
    }

    // ---- Latest readings table ---------------------------------------------

    function renderRows() {
        const body = $('ble-rows');
        const today = new Date().toDateString();
        body.replaceChildren(...rows.map(r => {
            const tr = document.createElement('tr');
            const time = new Date(r.recorded_at);
            const cells = [
                time.toDateString() === today
                    ? time.toLocaleTimeString()
                    : time.toLocaleString([], { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' }),
                r.temperature === null ? '—' : one(r.temperature) + ' °C',
                r.humidity === null ? '—' : one(r.humidity) + ' %',
                r.illuminance === null ? '—' : Math.round(r.illuminance) + ' lux',
                null,   // motion: translated below
                r.battery === null ? '—' : r.battery + ' %',
            ];
            for (const text of cells) {
                const td = document.createElement('td');
                if (text === null) {
                    window.setLocalizedText(td, r.motion === null ? 'Unknown' : r.motion ? 'Detected' : 'Clear');
                } else {
                    td.textContent = text;
                }
                tr.append(td);
            }
            return tr;
        }));
        $('ble-rows-empty').hidden = rows.length > 0;
    }

    // A live reading the table doesn't have yet goes on top.
    function addRow(newReading) {
        if (!newReading || rows.some(r => r.id === newReading.id)) return;
        if (rows.length && newReading.id < rows[0].id) return;
        rows = [newReading, ...rows].slice(0, TABLE_ROWS);
        renderRows();
    }

    async function refreshLive() {
        clearTimeout(liveTimer);
        try {
            const response = await fetch('/api/ble-readings/latest?mac=' + encodeURIComponent(MAC), { cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error('HTTP ' + response.status);
            reading = data.reading;
            addRow(reading);
            if (reading && reading.motion && (!lastMotionAt || Date.parse(reading.recorded_at) > Date.parse(lastMotionAt))) {
                lastMotionAt = reading.recorded_at;
            }
            liveFailed = false;
        } catch {
            liveFailed = true;
        } finally {
            renderLive();
            if (!document.hidden) liveTimer = setTimeout(refreshLive, LIVE_MS);
        }
    }

    // ---- Summary and charts ------------------------------------------------

    function duration(minutes) {
        if (minutes < 60) return t('{0} min').replace('{0}', minutes);
        const h = Math.floor(minutes / 60);
        const m = minutes % 60;
        return m ? t('{0} h {1} min').replace('{0}', h).replace('{1}', m) : t('{0} h').replace('{0}', h);
    }

    function renderSummary(bucketMinutes) {
        const temps = points.map(p => p.temperature).filter(v => v !== null);
        const hums = points.map(p => p.humidity).filter(v => v !== null);
        const avg = list => list.reduce((sum, v) => sum + v, 0) / list.length;
        $('ble-avg-temp').textContent = temps.length ? avg(temps).toFixed(1) + ' °C' : '—';
        $('ble-range-temp').textContent = temps.length
            ? Math.min(...temps).toFixed(1) + ' / ' + Math.max(...temps).toFixed(1) + ' °C'
            : '—';
        $('ble-avg-hum').textContent = hums.length ? avg(hums).toFixed(1) + ' %' : '—';
        const motionPoints = points.filter(p => p.motion).length;
        $('ble-motion-time').textContent = points.length ? duration(motionPoints * bucketMinutes) : '—';
    }

    function label(time) {
        const date = new Date(time);
        return range === '7d'
            ? date.toLocaleString([], { weekday: 'short', hour: '2-digit', minute: '2-digit' })
            : date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    }

    function colours() {
        const theme = getComputedStyle(document.documentElement);
        return {
            ink: theme.getPropertyValue('--muted').trim() || '#5d6875',
            grid: theme.getPropertyValue('--line').trim() || '#e2e6ec',
            temp: theme.getPropertyValue('--red').trim() || '#a62531',
            hum: theme.getPropertyValue('--blue').trim() || '#234b78',
            light: '#c99a1c',
            motion: 'rgba(43, 122, 120, 0.35)',
        };
    }

    function axis(c, extra) {
        return Object.assign({ border: { display: false }, grid: { color: c.grid }, ticks: { color: c.ink, maxTicksLimit: 5 } }, extra);
    }

    function chartOptions(c, scales) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: { legend: { labels: { color: c.ink, boxWidth: 12, boxHeight: 12 } } },
            scales: Object.assign({ x: { grid: { display: false }, ticks: { color: c.ink, maxRotation: 0, autoSkipPadding: 14 } } }, scales),
        };
    }

    function renderCharts() {
        if (!window.Chart) {
            window.setLocalizedText(historyStatus, 'Charts could not load. The summary above is still up to date.');
            return;
        }
        const c = colours();
        const labels = points.map(p => label(p.time));
        // A line needs two values to be drawn: with only a few values, show each one as a dot too.
        const dots = values => (values.filter(v => v !== null).length <= 30 ? 3 : 0);
        const temps = points.map(p => p.temperature);
        const hums = points.map(p => p.humidity);
        const lux = points.map(p => p.illuminance);
        const climate = {
            labels,
            datasets: [
                { label: t('Temperature') + ' (°C)', data: temps, yAxisID: 'y',
                  borderColor: c.temp, backgroundColor: c.temp, borderWidth: 2, pointRadius: dots(temps), tension: 0.3, spanGaps: true },
                { label: t('Humidity') + ' (%)', data: hums, yAxisID: 'y1',
                  borderColor: c.hum, backgroundColor: c.hum, borderWidth: 2, pointRadius: dots(hums), tension: 0.3, spanGaps: true },
            ],
        };
        const activity = {
            labels,
            datasets: [
                { type: 'line', label: t('Light') + ' (lux)', data: lux, yAxisID: 'y',
                  borderColor: c.light, backgroundColor: c.light, borderWidth: 2, pointRadius: dots(lux), tension: 0.3, spanGaps: true, order: 0 },
                { type: 'bar', label: t('Motion'), data: points.map(p => (p.motion ? 1 : 0)), yAxisID: 'y1',
                  backgroundColor: c.motion, barPercentage: 1, categoryPercentage: 1, order: 1 },
            ],
        };

        if (!charts) {
            charts = {
                climate: new window.Chart($('ble-climate-chart'), { type: 'line', data: climate, options: chartOptions(c, {
                    y: axis(c, { grace: '10%', ticks: { color: c.ink, maxTicksLimit: 5, callback: v => v + ' °C' } }),
                    y1: axis(c, { position: 'right', grace: '10%', grid: { display: false }, ticks: { color: c.ink, maxTicksLimit: 5, callback: v => v + ' %' } }),
                }) }),
                activity: new window.Chart($('ble-activity-chart'), { type: 'line', data: activity, options: chartOptions(c, {
                    y: axis(c, { beginAtZero: true, ticks: { color: c.ink, maxTicksLimit: 5, callback: v => v + ' lux' } }),
                    y1: { display: false, min: 0, max: 1 },   // motion bars fill the height of their time slot
                }) }),
            };
            charts.activity.options.plugins.tooltip = {
                callbacks: { label: item => item.dataset.type === 'bar'
                    ? t('Motion') + ': ' + t(item.parsed.y ? 'Detected' : 'Clear')
                    : item.dataset.label + ': ' + Math.round(item.parsed.y) },
            };
            charts.activity.update();
            return;
        }
        // Same charts, new data. theme.js recolours the axes on a theme switch; the lines and legend are redone here.
        charts.climate.data = climate;
        charts.activity.data = activity;
        for (const chart of [charts.climate, charts.activity]) {
            chart.options.plugins.legend.labels.color = c.ink;
            chart.update();
        }
    }

    async function refreshHistory() {
        clearTimeout(historyTimer);
        const wanted = range;
        try {
            const response = await fetch('/api/ble-readings/history?range=' + wanted + '&mac=' + encodeURIComponent(MAC), { cache: 'no-store' });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'HTTP ' + response.status);
            if (wanted !== range) return;   // the period changed while this was loading
            if (data.last_motion_at && (!lastMotionAt || Date.parse(data.last_motion_at) > Date.parse(lastMotionAt))) {
                lastMotionAt = data.last_motion_at;
            }
            points = data.points;
            rows = data.recent;
            renderRows();
            renderSummary(data.bucket_minutes);
            renderCharts();
            window.setLocalizedText(historyStatus, data.points.length === 0
                ? 'No readings in this period.'
                : 'Each point is the average of {0} min.'.replace('{0}', data.bucket_minutes));
        } catch {
            window.setLocalizedText(historyStatus, 'Could not load the history. Retrying in a minute.');
        } finally {
            renderLive();
            if (!document.hidden) historyTimer = setTimeout(refreshHistory, HISTORY_MS);
        }
    }

    for (const button of rangeButtons) {
        button.addEventListener('click', () => {
            if (button.dataset.range === range) return;
            range = button.dataset.range;
            rangeButtons.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
            $('ble-export').href = '/ble/export?range=' + range;
            window.setLocalizedText(historyStatus, 'Loading the history...');
            refreshHistory();
        });
    }

    // Language or theme switched: redraw the chart labels and colours (language.js and theme.js run first).
    document.addEventListener('click', event => {
        if (event.target instanceof Element && event.target.closest('#language-switch, .theme-switch') && charts) renderCharts();
    });

    // Stop polling in a hidden tab; catch up as soon as it is visible again.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) return;
        refreshLive();
        refreshHistory();
    });

    refreshLive();
    refreshHistory();
})();
