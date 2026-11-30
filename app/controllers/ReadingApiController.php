<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Alert;
use App\Models\FanState;
use App\Models\Fridge;
use App\Models\Reading;
use App\Services\Mailer;
use InvalidArgumentException;
use RuntimeException;

class ReadingApiController
{
    /** At most one alert email per fridge in this many minutes. */
    private const ALERT_COOLDOWN_MINUTES = 2;

    private Fridge $fridges;
    private Reading $readings;
    private FanState $fan;
    private Alert $alerts;

    public function __construct()
    {
        $this->fridges = new Fridge();
        $this->readings = new Reading();
        $this->fan = new FanState();
        $this->alerts = new Alert();
    }

    /** POST /api/readings with a JSON body: {"fridge": "Frig1", "temp": 4.0, "hum": 55.0} */
    public function store(): void
    {
        $data = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($data)) {
            jsonResponse(400, [
                'status' => 'error',
                'message' => 'Send a JSON body like {"fridge":"Frig1","temp":4.0,"hum":55.0}.',
            ]);
            return;
        }

        // 1. Validate the input, one clear message per problem.
        $errors = [];

        if (!isset($data['fridge']) || !is_string($data['fridge']) || trim($data['fridge']) === '') {
            $errors['fridge'] = "'fridge' must be a fridge name such as Frig1.";
        }
        foreach (['temp', 'hum'] as $field) {
            if (!isset($data[$field]) || !is_numeric($data[$field])) {
                $errors[$field] = "'$field' must be a number.";
            }
        }

        if ($errors !== []) {
            jsonResponse(422, [
                'status' => 'error',
                'message' => 'The reading is incomplete.',
                'errors' => $errors,
            ]);
            return;
        }

        // 2. Save it.
        try {
            $fridge = $this->fridges->findByName(trim($data['fridge']));
            if ($fridge === null) {
                jsonResponse(404, ['status' => 'error', 'message' => 'That fridge does not exist.']);
                return;
            }

            $reading = $this->readings->record($fridge['id'], (float) $data['temp'], (float) $data['hum']);
        } catch (InvalidArgumentException $e) {
            jsonResponse(422, ['status' => 'error', 'message' => $e->getMessage()]);
            return;
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not save the reading.']);
            return;
        }

        $overThreshold = $reading['temperature'] > $fridge['max_temp'];

        jsonResponse(201, [
            'status' => 'success',
            'reading' => $reading,
            'max_temp' => $fridge['max_temp'],
            'over_threshold' => $overThreshold,
            // true = alert email sent, false = it failed, null = none was due (or email is not set up)
            'alert_emailed' => $overThreshold ? $this->emailAlert($fridge, $reading) : null,
        ]);
    }

    /**
     * Emails the "too warm" alert through Brevo, at most once per fridge every
     * ALERT_COOLDOWN_MINUTES (each alert is a row of `alerts`). A YES reply goes to
     * GMAIL_USER, whose inbox monitor.py reads to turn the fan on.
     */
    private function emailAlert(array $fridge, array $reading): ?bool
    {
        $to = ($_ENV['ALERT_TO'] ?? '') ?: (($_ENV['GMAIL_USER'] ?? '') ?: ($_ENV['MAIL_FROM_EMAIL'] ?? ''));
        if (!Mailer::configured() || $to === '') {
            return null;
        }
        try {
            if ($this->alerts->recentFor($fridge['id'], self::ALERT_COOLDOWN_MINUTES) !== null) {
                return null;
            }
            // Saved before sending, so a failing email is not retried on every reading.
            $this->alerts->create($fridge['id'], $reading['temperature']);
        } catch (RuntimeException $e) {
            return false;
        }

        return Mailer::send(
            $to,
            '',
            $fridge['name'] . ' is too warm / ' . $fridge['name'] . ' est trop chaud',
            Mailer::render('fridge-alert', ['fridge' => $fridge, 'reading' => $reading]),
            $_ENV['GMAIL_USER'] ?? null
        );
    }

    /**
     * GET /api/readings/latest: everything the dashboard needs in one call.
     * The dashboard polls this every 2 seconds, so it makes only 2 Supabase
     * requests (fridges with their newest reading, then the fan).
     */
    public function latest(): void
    {
        try {
            $fridges = array_map(fn(array $fridge): array => $fridge + [
                // 'reading' is null until the fridge has sent something
                'over_threshold' => $fridge['reading'] !== null && $fridge['reading']['temperature'] > $fridge['max_temp'],
            ], $this->fridges->allWithLatestReading());

            jsonResponse(200, [
                'status' => 'success',
                'fridges' => $fridges,
                'fan' => $this->fan->current(),
            ]);
        } catch (RuntimeException $e) {
            jsonResponse(500, ['status' => 'error', 'message' => 'Could not load the latest readings.']);
        }
    }
}