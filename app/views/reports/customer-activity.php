<?php
$title = 'Customer activity';
$section = 'customer-activity';
require __DIR__ . '/../products/_start.php';
$period = $report === null ? '' : ($from == $to ? $from->format('M j, Y') : $from->format('M j, Y') . ' – ' . $to->format('M j, Y'));
?>
<link rel="stylesheet" href="/assets/css/customer-activity.css">
<header class="page-heading"><div><h1 data-i18n>Customer activity</h1><p data-i18n>Understand who shops with you and when your store is busiest.</p></div>
<?php if ($report !== null): ?><a class="button" id="activity-export" href="/reports/customers/export?<?= $e(http_build_query($filters)) ?>" data-i18n>Export CSV</a><?php endif; ?></header>
<?php $filterAction = '/reports/customers'; require __DIR__ . '/_date-filter.php'; ?>
<p class="activity-filter-note" id="activity-filter-note" role="status" hidden data-i18n>Filters changed. Select Show report to update the report and CSV.</p>
<?php if ($error !== null): ?>
<section class="panel activity-panel activity-error" role="alert" id="activity-error"><h2 data-i18n>Unable to show this report</h2><p data-i18n><?= $e($error) ?></p><?php if ($filterError): ?><p data-i18n>Check the dates above and try again.</p><a class="button" href="/reports/customers" data-i18n>Reset filters</a><?php else: ?><p data-i18n>Your selected dates are saved. Retry when the connection is available.</p><a class="button primary" href="/reports/customers?<?= $e(http_build_query($filters)) ?>" data-i18n>Try again</a><?php endif; ?></section>
<?php else: ?>
<p class="subtext activity-period"><?= $e($period) ?> <span data-i18n>· Montréal time</span></p>
<dl class="stats activity-stats"><?php foreach (['customers' => 'Customers', 'new_customers' => 'New customers', 'returning_customers' => 'Returning customers', 'guest_purchases' => 'Guest purchases', 'purchases' => 'Total purchases'] as $key => $label): ?><div><dt data-i18n><?= $label ?></dt><dd><?= number_format($report[$key]) ?></dd></div><?php endforeach; ?></dl>
<p class="subtext activity-note" data-i18n>Customers are distinct members who purchased in this period. Repeat purchases count once. Guests cannot be identified and are counted as purchases separately. Deleted accounts appear as guests.</p>
<?php if ($report['purchases'] === 0): ?><section class="panel activity-panel"><h2 data-i18n>No purchases in this period</h2><p class="subtext" data-i18n>Try another day or a wider date range. Zero-purchase days are still included below.</p></section><?php endif; ?>
<?php require __DIR__ . '/_customer-types.php'; require __DIR__ . '/_customer-crowding.php'; ?>
<section class="panel activity-panel"><h2 data-i18n>Daily activity</h2><p class="subtext" data-i18n>Daily customer counts may include the same member on different days. The period total counts each member once.</p>
<div class="table-scroll" tabindex="0" role="region" aria-label="Daily customer activity" data-i18n-aria-label="Daily customer activity"><table><thead><tr><th scope="col" data-i18n>Date</th><th scope="col" class="numeric" data-i18n>Purchases</th><th scope="col" class="numeric" data-i18n>Customers</th><th scope="col" class="numeric" data-i18n>Guest purchases</th></tr></thead><tbody>
<?php foreach ($report['daily'] as $day): ?><tr><th scope="row"><time datetime="<?= $day['date'] ?>"><?= $e((new DateTimeImmutable($day['date']))->format('D, M j, Y')) ?></time></th><td class="numeric"><?= number_format($day['purchases']) ?></td><td class="numeric"><?= number_format($day['customers']) ?></td><td class="numeric"><?= number_format($day['guest_purchases']) ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<script id="customer-activity-data" type="application/json"><?= json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<script src="/assets/js/customer-activity.js" defer></script>
<?php require __DIR__ . '/../products/_end.php'; ?>
