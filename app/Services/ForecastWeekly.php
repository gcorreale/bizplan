<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Mailer;
use App\Models\User;

/**
 * Riepilogo settimanale facoltativo. Non modifica i dati reali.
 */
final class ForecastWeekly
{
    /**
     * @return array{sent:int,skipped:int,failed:int}
     */
    public static function dispatch(bool $force = false, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $monday = (int) date('N', strtotime($today) ?: time()) === 1;
        $sent = 0;
        $skipped = 0;
        $failed = 0;
        if (!$force && !$monday) {
            return ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        }
        foreach (ForecastStore::weeklySubscribers() as $row) {
            $userId = (int) ($row['user_id'] ?? 0);
            $user = User::find($userId);
            if ($user === null || !CashForecast::canSeeFinances($userId, $user)) {
                $skipped++;
                continue;
            }
            $email = trim((string) ($row['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skipped++;
                continue;
            }
            $digest = CashForecast::weeklyDigest($userId, $today);
            $token = (string) ($row['weekly_token'] ?? '');
            $link = App::url('/previsioni/disattiva?token=' . rawurlencode($token));
            $html = self::html($digest, $link);
            $text = self::text($digest, $link);
            $ok = Mailer::sendForUser($userId, $email, 'Riepilogo settimanale previsioni', $html, $text);
            if ($ok) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** @param array<string, mixed> $digest */
    private static function html(array $digest, string $link): string
    {
        $late = '';
        foreach ($digest['late_customers'] as $row) {
            $late .= '<li>' . htmlspecialchars((string) $row['customer'] . ' · fattura ' . $row['number'] . ' · residuo ' . $row['remaining'], ENT_QUOTES, 'UTF-8') . '</li>';
        }
        if ($late === '') {
            $late = '<li>Nessun cliente in ritardo tra le fatture aperte.</li>';
        }
        $jobs = '';
        foreach ($digest['low_margin_jobs'] as $job) {
            $jobs .= '<li>' . htmlspecialchars((string) $job['label'] . ' · margine attuale ' . $job['actual_margin'], ENT_QUOTES, 'UTF-8') . '</li>';
        }
        if ($jobs === '') {
            $jobs = '<li>Nessuna commessa sotto la soglia di margine.</li>';
        }
        $alert = !empty($digest['alert'])
            ? '<p>Allarme: il saldo minimo previsto è ' . htmlspecialchars((string) $digest['min_balance'], ENT_QUOTES, 'UTF-8')
                . ' il ' . htmlspecialchars((string) $digest['min_date'], ENT_QUOTES, 'UTF-8') . '.</p>'
            : '<p>Nessun allarme di soglia sul saldo previsto.</p>';

        return '<p>Saldo previsto a 30 giorni: <strong>' . htmlspecialchars((string) $digest['balance_30'], ENT_QUOTES, 'UTF-8') . '</strong></p>'
            . '<p>Incassi attesi nel periodo: <strong>' . htmlspecialchars((string) $digest['expected_collections'], ENT_QUOTES, 'UTF-8') . '</strong></p>'
            . $alert
            . '<p>Clienti in ritardo</p><ul>' . $late . '</ul>'
            . '<p>Commesse sotto margine</p><ul>' . $jobs . '</ul>'
            . '<p>Le cifre sono una stima. <a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Disattiva questo riepilogo</a>.</p>';
    }

    /** @param array<string, mixed> $digest */
    private static function text(array $digest, string $link): string
    {
        return "Saldo previsto a 30 giorni: {$digest['balance_30']}\n"
            . "Incassi attesi: {$digest['expected_collections']}\n"
            . "Saldo minimo: {$digest['min_balance']} il {$digest['min_date']}\n"
            . "Disattiva: {$link}\n";
    }
}
