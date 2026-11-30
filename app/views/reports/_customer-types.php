<section class="panel activity-panel">
    <h2 data-i18n>New vs returning</h2>
    <p class="subtext" data-i18n>New: first-ever purchase in this period. Returning: purchased before this period.</p>
    <div class="activity-mix"><div class="activity-donut"><canvas id="customer-types-chart" role="img" aria-label="New versus returning customers; values in the table below" data-i18n-aria-label="New versus returning customers; values in the table below"></canvas></div>
    <div class="activity-type-summary"><table><caption class="subtext" data-i18n>Distinct member customers · Guests excluded</caption><thead><tr><th scope="col" data-i18n>Date range</th><th scope="col" data-i18n>Total</th><th scope="col" data-i18n>New</th><th scope="col" data-i18n>Returning</th></tr></thead><tbody><tr><th scope="row"><?= $e($period) ?></th><td><?= number_format($report['customers']) ?></td><td><?= number_format($report['new_customers']) ?></td><td><?= number_format($report['returning_customers']) ?></td></tr></tbody></table></div></div>
    <?php if ($report['customers'] === 0): ?><p class="subtext" data-i18n>No member purchases in this period. Guest purchases are shown separately.</p><?php endif; ?>
</section>
