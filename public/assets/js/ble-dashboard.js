// Supplement the fridge gauges with the additional readings from each BLE sensor.
(() => {
    const POLL_MS = 2000;
    const OFFLINE_AFTER_S = 30;
    const container = document.getElementById('ble-sensors');
    const empty = document.getElementById('ble-empty');
    const status = document.getElementById('ble-status');
    const sensors = new Map();
    let timer;
    let busy = false;

    const secondsSince = time => Math.max(0, Math.round((Date.now() - Date.parse(time)) / 1000));

    function createMetric(label, role, unit) {
        const wrapper = document.createElement('div');
        const name = document.createElement('dt');
        name.dataset.i18n = '';
        window.setLocalizedText(name, label);
        const value = document.createElement('dd');
        const output = document.createElement('span');
        output.dataset.role = role;
        value.append(output);
        if (unit) {
            const suffix = document.createElement('span');
            suffix.className = 'ble-unit';
            suffix.textContent = unit;
            value.append(suffix);
        }
        wrapper.append(name, value);
        return wrapper;
    }

    function createSensor(mac) {
        const card = document.createElement('article');
        card.className = 'ble-sensor';
        card.dataset.state = 'waiting';

        const header = document.createElement('header');
        header.className = 'ble-sensor-head';
        const title = document.createElement('h3');
        title.dataset.i18n = '';
        window.setLocalizedText(title, 'BLE sensor');
        const address = document.createElement('code');
        address.textContent = mac.match(/.{1,2}/g).join(':').toUpperCase();
        const state = document.createElement('span');
        state.className = 'ble-sensor-state';
        state.dataset.role = 'state';
        header.append(title, address, state);

        const metrics = document.createElement('dl');
        metrics.className = 'ble-metrics';
        metrics.append(
            createMetric('Temperature', 'temperature', '°C'),
            createMetric('Humidity', 'humidity', '%'),
            createMetric('Light', 'illuminance', 'lux'),
            createMetric('Motion', 'motion', ''),
            createMetric('Battery', 'battery', '%'),
        );

        const updated = document.createElement('p');
        updated.className = 'ble-sensor-updated';
        updated.dataset.role = 'updated';
        card.append(header, metrics, updated);
        container.append(card);

        return {
            card,
            updated,
            state,
            values: Object.fromEntries([...metrics.querySelectorAll('[data-role]')].map(value => [value.dataset.role, value])),
            reading: null,
        };
    }

    function renderSensor(sensor) {
        const reading = sensor.reading;
        if (!reading) return;
        const age = secondsSince(reading.recorded_at);
        const state = age > OFFLINE_AFTER_S ? 'offline' : 'online';
        sensor.card.dataset.state = state;
        window.setLocalizedText(sensor.state, state === 'online' ? 'Online' : 'Sensor offline');
        sensor.values.temperature.textContent = reading.temperature === null
            ? '—'
            : Number(reading.temperature).toFixed(1);
        sensor.values.humidity.textContent = reading.humidity === null
            ? '—'
            : Number(reading.humidity).toFixed(1);
        sensor.values.illuminance.textContent = reading.illuminance === null
            ? '—'
            : Number(reading.illuminance).toFixed(1);
        window.setLocalizedText(sensor.values.motion, reading.motion === null
            ? 'Unknown'
            : reading.motion ? 'Detected' : 'Clear');
        sensor.values.battery.textContent = reading.battery === null
            ? '—'
            : String(reading.battery);
        window.setLocalizedText(sensor.updated, age < 60
            ? 'Last reading {0} s ago'.replace('{0}', age)
            : 'Last reading at {0}'.replace('{0}', new Date(reading.recorded_at).toLocaleTimeString()));
    }

    function render() {
        const active = [...sensors.values()];
        active.forEach(renderSensor);
        empty.hidden = active.length > 0;
    }

    async function refresh() {
        if (busy) return;
        busy = true;
        clearTimeout(timer);
        try {
            const response = await fetch('/api/ble-readings/sensors', { cache: 'no-store' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (data.status !== 'success' || !Array.isArray(data.readings)) {
                throw new Error('Invalid sensor response');
            }

            const seen = new Set();
            for (const reading of data.readings) {
                if (typeof reading.mac !== 'string') continue;
                let sensor = sensors.get(reading.mac);
                if (!sensor) {
                    sensor = createSensor(reading.mac);
                    sensors.set(reading.mac, sensor);
                }
                sensor.reading = reading;
                seen.add(reading.mac);
            }
            for (const [mac, sensor] of sensors) {
                if (!seen.has(mac)) {
                    sensor.card.remove();
                    sensors.delete(mac);
                }
            }

            const count = seen.size;
            window.setLocalizedText(status, count === 0
                ? 'No BLE readings yet.'
                : count === 1
                    ? '1 BLE sensor reporting.'
                    : '{0} BLE sensors reporting.'.replace('{0}', count));
        } catch {
            window.setLocalizedText(status, 'Could not load BLE readings.');
        } finally {
            busy = false;
            render();
            if (!document.hidden) timer = setTimeout(refresh, POLL_MS);
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
    refresh();
})();
