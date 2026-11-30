<?php
/**
 * Fridge alert email, sent by ReadingApiController when a reading is over the threshold.
 * Written in English, then in French. A reply that starts with YES (or OUI) turns the fan on:
 * monitor.py reads the replies in the GMAIL_USER inbox.
 * @var array  $fridge   name, max_temp
 * @var array  $reading  temperature, humidity, recorded_at
 * @var string $base     APP_URL
 */
$subject = $fridge['name'] . ' is too warm / ' . $fridge['name'] . ' est trop chaud';
$footer = 'You get this email because you receive the SuperStore fridge alerts. / Vous recevez ce courriel parce que vous recevez les alertes des réfrigérateurs SuperStore.';
$when = (new DateTimeImmutable($reading['recorded_at'] ?? 'now'))->setTimezone(new DateTimeZone(date_default_timezone_get()));
$temp = number_format((float) $reading['temperature'], 1);
$limit = number_format((float) $fridge['max_temp'], 1);
$hum = number_format((float) $reading['humidity'], 1);
$muted = 'color:#596371;';
$cell = 'padding:6px 0;border-bottom:1px solid #e2e6ec;font-size:14px;';
require __DIR__ . '/_top.php';
?>
<p style="margin:0 0 6px;font-size:20px;font-weight:700;color:#a62531;"><?= $e($fridge['name']) ?> is too warm</p>
<p style="margin:0 0 12px;<?= $muted ?>">The temperature is <strong style="color:#1d242d;"><?= $temp ?> °C</strong>, above the <?= $limit ?> °C limit. Would you like to turn on the fan? <strong style="color:#1d242d;">Reply YES to this email</strong> to turn it on.</p>
<p lang="fr" style="margin:0 0 6px;font-size:17px;font-weight:700;color:#a62531;"><?= $e($fridge['name']) ?> est trop chaud</p>
<p lang="fr" style="margin:0 0 20px;<?= $muted ?>font-style:italic;">La température est de <strong style="color:#1d242d;"><?= $temp ?> °C</strong>, au-dessus de la limite de <?= $limit ?> °C. Voulez-vous allumer le ventilateur? <strong style="color:#1d242d;">Répondez OUI à ce courriel</strong> pour l’allumer.</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:22px;">
    <tr><td style="<?= $cell ?><?= $muted ?>">Temperature / Température</td><td align="right" style="<?= $cell ?>font-weight:700;color:#a62531;"><?= $temp ?> °C</td></tr>
    <tr><td style="<?= $cell ?><?= $muted ?>">Limit / Limite</td><td align="right" style="<?= $cell ?>"><?= $limit ?> °C</td></tr>
    <tr><td style="<?= $cell ?><?= $muted ?>">Humidity / Humidité</td><td align="right" style="<?= $cell ?>"><?= $hum ?> %</td></tr>
    <tr><td style="<?= $cell ?><?= $muted ?>">Time / Heure</td><td align="right" style="<?= $cell ?>"><?= $e($when->format('Y-m-d H:i')) ?></td></tr>
</table>

<p style="margin:0;"><a href="<?= $e($base) ?>/dashboard" style="display:inline-block;padding:11px 18px;background:#234b78;color:#ffffff;border-radius:6px;text-decoration:none;font-weight:600;">Open the fridge dashboard / Ouvrir le tableau de bord</a></p>
<?php require __DIR__ . '/_bottom.php'; ?>
