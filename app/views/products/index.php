<?php
/**
 * @var array $products every product with in_stock, low_stock (bool) and low_stock_limit
 * @var array $limits   each category's low-stock limit: ['Snacks' => 5, ...]
 * @var string $csrfToken
 */
$title = 'Products';
$section = 'products';
require __DIR__ . '/_start.php';

$units = array_sum(array_column($products, 'in_stock'));
$availableProducts = count(array_filter($products, static fn ($product) => !$product['low_stock']));
$lowStockProducts = count(array_filter($products, static fn ($product) => $product['in_stock'] > 0 && $product['low_stock']));
$outOfStockProducts = count(array_filter($products, static fn ($product) => $product['in_stock'] === 0));
$maxProductStock = $products === [] ? 1 : max(1, max(array_column($products, 'in_stock')));
$chartProducts = $products;
usort($chartProducts, static fn ($a, $b) => $b['in_stock'] <=> $a['in_stock'] ?: strcasecmp($a['name'], $b['name']));

?>
<header class="page-heading">
    <div><h1><span data-i18n>Products</span></h1><p><span data-i18n>Manage your catalog and track what’s in stock.</span></p></div>
    <div class="row-actions">
        <a class="button" href="/products/export"><span data-i18n>Export CSV</span></a>
        <button class="button" type="button" data-download-pdf><span data-i18n>Download PDF</span></button>
        <a class="button primary" href="/products/create"><span data-i18n>＋ Add product</span></a>
    </div>
</header>

<section class="panel inventory-report" aria-labelledby="inventory-report-title">
    <div class="print-report-meta">
        <strong>SuperStore</strong>
        <span><span data-i18n>Generated on</span> <?= $e(date('M j, Y g:i A')) ?></span>
    </div>
    <div class="section-heading"><h2 id="inventory-report-title"><span data-i18n>Inventory report</span></h2></div>
    <dl class="stats four">
        <div><dt><span data-i18n>Total products</span></dt><dd id="report-product-count"><?= number_format(count($products)) ?></dd></div>
        <div><dt><span data-i18n>Total units in stock</span></dt><dd id="report-units-in-stock"><?= number_format($units) ?></dd></div>
        <div><dt><span data-i18n>Low-stock products</span></dt><dd id="report-low-stock"><?= number_format($lowStockProducts) ?></dd></div>
        <div><dt><span data-i18n>Out-of-stock products</span></dt><dd id="report-out-of-stock"><?= number_format($outOfStockProducts) ?></dd></div>
    </dl>
    <div class="ranking inventory-charts">
        <section class="panel ranking-list" aria-label="Products by stock status" data-i18n-aria-label="Products by stock status">
            <h2><span data-i18n>Products by stock status</span></h2>
            <div class="inventory-pie-layout">
                <svg id="product-stock-pie" class="product-stock-pie" viewBox="0 0 100 100" role="img" aria-label="Products by stock status" data-i18n-aria-label="Products by stock status"
                    data-available="<?= $availableProducts ?>" data-low="<?= $lowStockProducts ?>" data-out="<?= $outOfStockProducts ?>">
                    <title data-i18n>Products by stock status</title>
                    <path data-pie-slice="available" class="pie-available"></path>
                    <path data-pie-slice="low" class="pie-low"></path>
                    <path data-pie-slice="out" class="pie-out"></path>
                </svg>
                <ul class="product-stock-legend">
                    <li><span><i class="legend-dot available"></i><span data-i18n>In stock</span></span><strong id="report-available-count"><?= number_format($availableProducts) ?></strong></li>
                    <li><span><i class="legend-dot low"></i><span data-i18n>Low stock</span></span><strong id="report-low-count"><?= number_format($lowStockProducts) ?></strong></li>
                    <li><span><i class="legend-dot out"></i><span data-i18n>Out of stock</span></span><strong id="report-out-count"><?= number_format($outOfStockProducts) ?></strong></li>
                </ul>
            </div>
        </section>
        <section class="panel ranking-list" aria-label="Units in stock by product" data-i18n-aria-label="Units in stock by product">
            <h2><span data-i18n>Units in stock by product</span></h2>
            <?php if ($chartProducts === []): ?>
                <p class="empty"><span data-i18n>No products yet.</span></p>
            <?php else: ?>
                <ol class="product-stock-chart">
                    <?php foreach ($chartProducts as $product): ?>
                        <?php $stock = $product['in_stock']; ?>
                        <li data-chart-product-id="<?= $product['id'] ?>">
                            <span class="chart-product-name"><?= $e($product['name']) ?></span>
                            <span class="product-stock-track"><span data-product-stock-bar class="product-stock-bar" style="width: <?= number_format($stock / $maxProductStock * 100, 2, '.', '') ?>%"></span></span>
                            <strong data-product-stock-value><?= number_format($stock) ?></strong>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>
</section>

<section class="panel" aria-label="Product catalog" data-i18n-aria-label="Product catalog"
    data-inventory-url="/api/products/stock">
    <div class="toolbar">
        <input id="search" class="search" type="search" placeholder="Search name, category or barcode" data-i18n-placeholder="Search name, category or barcode" aria-label="Search name, category or barcode" data-i18n-aria-label="Search name, category or barcode">
        <label class="filter"><input type="checkbox" id="stock-filter"> <span data-i18n>Needs restocking</span></label>
        <button class="button scan-toggle" type="button" aria-expanded="false" aria-controls="scan-product"><span data-i18n>Scan barcode</span></button>
    </div>
    <form id="scan-product" class="scan-line" data-barcode-form hidden>
        <label for="catalog-upc"><span data-i18n>Barcode</span></label>
        <input id="catalog-upc" type="text" inputmode="text" autocomplete="off" placeholder="Scan or enter a UPC" data-i18n-placeholder="Scan or enter a UPC" required>
        <button type="submit" class="button"><span data-i18n>Find product</span></button>
        <span class="scan-status" role="status"></span>
        <a class="scan-add" hidden><span data-i18n>Add this product</span></a>
    </form>
    <div class="table-scroll" tabindex="0" role="region" aria-label="Product inventory" data-i18n-aria-label="Product inventory">
        <table>
            <thead><tr><th scope="col"><span data-i18n>Product</span></th><th scope="col"><span data-i18n>Category</span></th><th scope="col"><span data-i18n>Barcode</span></th><th scope="col" class="numeric"><span data-i18n>Price</span></th><th scope="col" class="numeric"><span data-i18n>In stock</span></th><th scope="col"><span data-i18n>Status</span></th><th scope="col"><span data-i18n>Last restocked</span></th><th scope="col"><span data-i18n>Actions</span></th></tr></thead>
            <tbody>
            <?php foreach ($products as $product): ?>
                <?php $stock = $product['in_stock']; $id = $product['id']; ?>
                <tr data-product data-product-id="<?= $id ?>" data-upc="<?= $e($product['upc'] ?? '') ?>" data-search="<?= $e(implode(' ', [$product['name'], $product['category'], $product['upc'], $product['producer']])) ?>" data-low="<?= $product['low_stock'] ? 'true' : 'false' ?>">
                    <th scope="row">
                        <a class="product-name" href="/products/show?id=<?= $id ?>"><?= $e($product['name']) ?></a>
                        <span class="subtext"><?= $e($product['producer']) ?></span>
                    </th>
                    <td><?= $e($product['category']) ?><span class="subtext" data-i18n>Alert at <?= (int) $product['low_stock_limit'] ?> or fewer</span></td>
                    <td class="code"><?= $e($product['upc'] ?? '—') ?></td>
                    <td class="numeric"><?= $money($product['price']) ?></td>
                    <td class="numeric" data-stock-count><?= number_format($stock) ?></td>
                    <td><span data-stock-status data-i18n class="stock <?= $stock <= 0 ? 'out' : ($product['low_stock'] ? 'low' : 'available') ?>"><?= $stock <= 0 ? 'Out of stock' : ($product['low_stock'] ? 'Low stock' : 'In stock') ?></span></td>
                    <td><time data-restocked<?= empty($product['last_restocked']) ? '' : ' datetime="' . $e($product['last_restocked']) . '"' ?>><?= empty($product['last_restocked']) ? '—' : $e(date('M j, Y', strtotime($product['last_restocked']))) ?></time></td>
                    <td><div class="row-actions"><a href="/products/edit?id=<?= $id ?>"><span data-i18n>Edit</span></a><a href="/products/receive?id=<?= $id ?>"><span data-i18n>Receive</span></a></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($products === []): ?>
        <p class="empty"><span data-i18n>No products yet.</span> <a href="/products/create"><span data-i18n>Add your first product</span></a>.</p>
    <?php else: ?>
        <p id="no-results" class="empty" hidden><span data-i18n>No products match your filters.</span></p>
    <?php endif; ?>
    <div class="table-footer" id="inventory-live-status" role="status" aria-live="polite" data-i18n>Live inventory updates every 5 seconds.</div>
    <div class="table-footer" id="product-count" aria-live="polite" data-i18n><?= count($products) ?> <?= count($products) === 1 ? 'product' : 'products' ?></div>
</section>

<form class="panel section-gap low-stock-settings" method="post" action="/products/low-stock" data-action-form data-next="/products">
    <input type="hidden" name="csrf_token" value="<?= $e($csrfToken) ?>">
    <div class="editor-body">
        <h2><span data-i18n>Low-stock alerts by category</span></h2>
        <p class="hint"><span data-i18n>A product is flagged as low stock when its units in stock are at or below its category's limit.</span></p>
        <p class="notice" role="status" tabindex="-1" hidden></p>
        <div class="fields">
            <?php foreach ($limits as $category => $limit): ?>
                <label><?= $e($category) ?>
                    <input name="low_stock[<?= $e($category) ?>]" type="number" min="0" max="9999" step="1" required value="<?= (int) $limit ?>">
                    <span data-error="low_stock[<?= $e($category) ?>]" class="field-error"></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="editor-footer">
        <button type="submit" class="button primary"><span data-i18n>Save limits</span></button>
    </div>
</form>

<?php require __DIR__ . '/_end.php'; ?>
