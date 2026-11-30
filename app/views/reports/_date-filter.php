<?php /** @var array $filters @var string $filterAction */ ?>
<form class="panel toolbar report-filters" method="get" action="<?= $e($filterAction) ?>" id="report-period-form">
    <label><span data-i18n>Period</span><select name="mode" id="report-mode"><option value="range" <?= $filters['mode'] === 'range' ? 'selected' : '' ?> data-i18n>Date range</option><option value="day" <?= $filters['mode'] === 'day' ? 'selected' : '' ?> data-i18n>Single day</option></select></label>
    <?php foreach (['day' => 'Day', 'from' => 'From', 'to' => 'To'] as $key => $label): ?>
        <label data-period-mode="<?= $key === 'day' ? 'day' : 'range' ?>"><span data-i18n><?= $label ?></span><input type="date" name="<?= $key ?>" value="<?= $e($filters[$key]) ?>" required></label>
    <?php endforeach; ?>
    <?php if (isset($categories)): ?><label><span data-i18n>Category</span><select name="category"><option value="" data-i18n>All categories</option><?php foreach ($categories as $category): ?><option value="<?= $e($category) ?>" <?= ($filters['category'] ?? '') === $category ? 'selected' : '' ?>><?= $e($category) ?></option><?php endforeach; ?></select></label><?php endif; ?>
    <button class="button primary" type="submit" data-i18n>Show report</button><a class="button" href="<?= $e($filterAction) ?>" data-i18n>Reset</a>
    <span class="subtext" data-i18n>Montréal time · Both dates included</span>
</form>
<script src="/assets/js/report-period.js" defer></script>
