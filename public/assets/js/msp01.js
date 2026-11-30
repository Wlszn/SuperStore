(() => {
    const panel = document.querySelector('.msp-panel');
    if (!panel) return;
    const status = document.getElementById('msp-status');
    const statusText = document.getElementById('msp-status-text');
    const retry = document.getElementById('msp-retry');
    const offlineMessage = 'MSP01 sensor offline. Check the sensor and Pi connection.';
    const errorMessage = 'Could not refresh the MSP01 sensor. Retrying automatically.';
    let reading = null, lastMotion = null, failed = false, busy = false, timer, online = null, lowBattery = false;
    const text = (id, message) => window.setLocalizedText(document.getElementById(id), message);
    function render() {
        const stamp = reading ? Date.parse(reading.recorded_at) : NaN;
        const fresh = !failed && Number.isFinite(stamp) && Date.now() - stamp <= 120000 && stamp <= Date.now() + 30000;
        panel.dataset.offline = String(!fresh);
        status.classList.toggle('on', fresh);
        status.classList.toggle('off', !fresh);
        window.setLocalizedText(statusText, failed ? 'Reconnecting...' : fresh ? 'Live' : 'Sensor offline');
        for (const key of ['temperature', 'humidity', 'illuminance']) {
            const value = reading?.[key];
            document.getElementById('msp-' + key).textContent = typeof value === 'number' && Number.isFinite(value) ? value.toLocaleString(document.documentElement.lang, { maximumFractionDigits: key === 'illuminance' ? 0 : 1 }) : '—';
            text('msp-' + key + '-hint', value == null ? 'Waiting for data' : fresh ? 'Current reading' : 'Last received · Sensor offline');
        }
        text('msp-motion', !fresh || reading?.motion == null ? 'Unknown' : reading.motion ? 'Detected' : 'Not detected');
        text('msp-motion-hint', fresh && reading?.motion != null ? 'Current reading' : 'Waiting for live data');
        const locale = document.documentElement.lang === 'fr' ? 'fr-CA' : 'en-CA';
        const format = value => new Date(value).toLocaleString(locale, { timeZone: 'America/Toronto', dateStyle: 'medium', timeStyle: 'medium' });
        const updated = document.getElementById('msp-updated');
        if (Number.isFinite(stamp)) updated.textContent = format(stamp) + ' · Montréal'; else window.setLocalizedText(updated, 'No readings yet.');
        const motion = document.getElementById('msp-last-motion');
        if (lastMotion && Number.isFinite(Date.parse(lastMotion))) { motion.textContent = format(lastMotion); motion.dateTime = lastMotion; }
        else { motion.removeAttribute('datetime'); window.setLocalizedText(motion, 'Not recorded'); }
        document.getElementById('msp-battery').textContent = typeof reading?.battery === 'number' ? reading.battery + '%' : '—';
        if (online !== fresh) {
            if (fresh) {
                window.clearNotification(offlineMessage); window.clearNotification(errorMessage);
                if (online === false) window.showNotification('MSP01 sensor is back online.');
            } else if (online === true) window.showNotification(failed ? errorMessage : offlineMessage, true);
            online = fresh;
        }
        const low = fresh && typeof reading?.battery === 'number' && reading.battery <= 20;
        if (low && !lowBattery) window.showNotification('MSP01 battery is low. Replace or recharge it soon.', true);
        lowBattery = low;
    }
    async function refresh() {
        if (busy) return;
        clearTimeout(timer);
        if (document.hidden) return;
        busy = true; retry.disabled = true;
        try {
            const response = await fetch('/api/ble-readings/latest', { cache: 'no-store', signal: AbortSignal.timeout(8000) });
            const data = await response.json();
            if (!response.ok || data.status !== 'success' || !Object.hasOwn(data, 'reading') || (data.reading !== null && typeof data.reading !== 'object')) throw new Error('sensor');
            reading = data.reading; lastMotion = data.last_motion_at; failed = false;
        } catch { failed = true; }
        finally { busy = false; retry.disabled = false; render(); timer = setTimeout(refresh, 5000); }
    }
    retry.addEventListener('click', refresh);
    document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else refresh(); });
    new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });
    setInterval(() => { if (!document.hidden && !busy) render(); }, 1000);
    refresh();
})();
