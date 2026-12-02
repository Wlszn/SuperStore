<?php
/**
 * BLE sensor page (managers only, rendered by BleApiController::page).
 *
 * @var string|null $mac  the sensor set in BLE_SENSOR_MAC (.env), lowercase hex, or null if it is not set
 *
 * The page is drawn once; public/assets/js/ble-page.js then asks /api/ble-readings/latest
 * every 2 seconds for the live panel, and /api/ble-readings/history every minute (or when
 * the period changes) for the summary and the charts.
 */
require __DIR__ . '/products/_start.php';
?>
<header class="page-heading">
    <div>
        <h1 data-i18n>BLE sensor</h1>
        <p data-i18n>Live readings and history from the Minew MSP01 sensor.</p>
    </div>
    <p class="live" id="live" role="status">
        <span class="live-dot" aria-hidden="true"></span>
        <span id="live-text" data-i18n>Connecting...</span>
    </p>
</header>

<?php if ($mac === null): ?>
    <p class="panel empty" data-i18n>Set BLE_SENSOR_MAC in the .env file (all 6 pairs, e.g. C3:00:00:45:5D:A5) to show the sensor.</p>
<?php else: ?>
<div id="ble-page" data-mac="<?= $e($mac) ?>">
    <section class="ble-live panel" id="ble-live" data-state="waiting" aria-labelledby="ble-live-heading">
        <header class="ble-live-head">
            <h2 id="ble-live-heading" data-i18n>Right now</h2>
            <code><?= $e(strtoupper(implode(':', str_split($mac, 2)))) ?></code>
            <span class="ble-sensor-state" id="ble-state" data-i18n>Waiting</span>
        </header>
        <dl class="ble-live-metrics">
            <div class="ble-big">
                <dt data-i18n>Temperature</dt>
                <dd><span id="ble-temperature">—</span><span class="ble-unit">°C</span></dd>
            </div>
            <div class="ble-big">
                <dt data-i18n>Humidity</dt>
                <dd><span id="ble-humidity">—</span><span class="ble-unit">%</span></dd>
            </div>
            <div>
                <dt data-i18n>Light</dt>
                <dd><span id="ble-illuminance">—</span><span class="ble-unit">lux</span></dd>
            </div>
            <div>
                <dt data-i18n>Motion</dt>
                <dd><span class="ble-motion" id="ble-motion" data-motion="unknown" data-i18n>Unknown</span></dd>
            </div>
            <div>
                <dt data-i18n>Battery</dt>
                <dd class="ble-battery" id="ble-battery-box"><span id="ble-battery">—</span><span class="ble-unit">%</span></dd>
            </div>
        </dl>
        <p class="ble-live-foot">
            <span id="ble-updated" data-i18n>Waiting for the first BLE sensor reading.</span>
            <span id="ble-last-motion"></span>
        </p>
    </section>

    <section class="ble-history" aria-labelledby="ble-history-heading">
        <header class="ble-history-head">
            <h2 id="ble-history-heading" data-i18n>History</h2>
            <div class="range-switch" role="group" aria-label="Period" data-i18n-aria-label="Period">
                <button type="button" class="button" data-range="1h" aria-pressed="false" data-i18n>Last hour</button>
                <button type="button" class="button" data-range="24h" aria-pressed="true" data-i18n>Last 24 hours</button>
                <button type="button" class="button" data-range="7d" aria-pressed="false" data-i18n>Last 7 days</button>
                <a class="button" id="ble-export" href="/ble/export?range=24h" download data-i18n>Export CSV</a>
            </div>
        </header>

        <dl class="stats four">
            <div><dt data-i18n>Average temperature</dt><dd id="ble-avg-temp">—</dd></div>
            <div><dt data-i18n>Lowest / highest</dt><dd id="ble-range-temp">—</dd></div>
            <div><dt data-i18n>Average humidity</dt><dd id="ble-avg-hum">—</dd></div>
            <div><dt data-i18n>Time with motion</dt><dd id="ble-motion-time">—</dd></div>
        </dl>

        <p class="hint ble-history-status" id="ble-history-status" role="status" data-i18n>Loading the history...</p>

        <div class="ble-charts">
            <figure class="panel ble-chart">
                <figcaption data-i18n>Temperature and humidity</figcaption>
                <div class="ble-chart-box"><canvas id="ble-climate-chart" role="img" aria-label="Temperature and humidity over the selected period" data-i18n-aria-label="Temperature and humidity over the selected period"></canvas></div>
            </figure>
            <figure class="panel ble-chart">
                <figcaption data-i18n>Light and motion</figcaption>
                <div class="ble-chart-box"><canvas id="ble-activity-chart" role="img" aria-label="Light level and motion over the selected period" data-i18n-aria-label="Light level and motion over the selected period"></canvas></div>
            </figure>
        </div>
    </section>

    <section class="ble-table panel" aria-labelledby="ble-table-heading">
        <header class="ble-table-head">
            <h2 id="ble-table-heading" data-i18n>Latest readings</h2>
            <span class="hint" data-i18n>Newest first. Export CSV has every reading of the chosen period.</span>
        </header>
        <div class="table-scroll compact">
            <table>
                <thead>
                    <tr>
                        <th scope="col" data-i18n>Time</th>
                        <th scope="col" data-i18n>Temperature</th>
                        <th scope="col" data-i18n>Humidity</th>
                        <th scope="col" data-i18n>Light</th>
                        <th scope="col" data-i18n>Motion</th>
                        <th scope="col" data-i18n>Battery</th>
                    </tr>
                </thead>
                <tbody id="ble-rows"></tbody>
            </table>
        </div>
        <p class="empty" id="ble-rows-empty" data-i18n>No BLE readings yet.</p>
    </section>
</div>
<script src="/assets/js/ble-page.js" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/products/_end.php'; ?>
