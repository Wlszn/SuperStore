<section class="panel activity-panel">
    <h2 data-i18n>When is the store busiest?</h2>
    <p class="subtext" data-i18n>Activity means purchases per day, including guests. This measures checkouts, not foot traffic. Every day is included, even with zero purchases.</p>
    <div class="activity-extremes">
    <?php foreach (['busiest' => 'Most crowded', 'quietest' => 'Least crowded'] as $key => $label): ?>
        <div class="activity-extreme <?= $key ?>"><h3 data-i18n><?= $label ?></h3><strong><?= number_format($report[$key][0]['purchases']) ?> <span data-i18n>purchases</span></strong>
        <details><summary><span data-i18n>All matching dates</span> (<?= count($report[$key]) ?>)</summary><ul><?php foreach ($report[$key] as $day): ?><li><time datetime="<?= $day['date'] ?>"><?= $e((new DateTimeImmutable($day['date']))->format('D, M j, Y')) ?></time></li><?php endforeach; ?></ul></details>
        <p class="subtext"><?php if (count($report[$key]) === 1): ?><?= $e((new DateTimeImmutable($report[$key][0]['date']))->format('D, M j, Y')) ?><?php else: ?><span data-i18n>All tied days are listed above.</span><?php endif; ?></p></div>
    <?php endforeach; ?>
    </div>
    <p class="subtext" data-i18n>Blue: busiest · Amber: quietest · Teal: both · Grey: other days</p>
    <div class="activity-bar"><canvas id="customer-daily-chart" role="img" aria-label="Purchases per day; values in the daily activity table" data-i18n-aria-label="Purchases per day; values in the daily activity table"></canvas></div>
</section>
