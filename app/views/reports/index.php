<?php
$title = 'Reports';
$section = 'reports';
require __DIR__ . '/../products/_start.php';
?>
<header class="page-heading"><div><h1 data-i18n>Reports</h1><p data-i18n>A clearer picture of your store, one period at a time.</p></div></header>
<div class="report-hub">
<?php foreach ([['inventory', 'Inventory report', 'Stock levels, category alerts and inventory trends.'], ['sales', 'Sales report', 'Revenue, best sellers and sales over time.'], ['customers', 'Customer activity', 'New and returning customers, purchases and busy days.']] as [$path, $label, $description]): ?>
    <a class="panel report-hub-card" href="/reports/<?= $path ?>"><h2 data-i18n><?= $e($label) ?></h2><p data-i18n><?= $e($description) ?></p><span data-i18n>Open report →</span></a>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../products/_end.php'; ?>
