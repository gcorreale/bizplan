<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Csrf;
use App\Core\Totp;
use App\Core\View;

function e(mixed $value): string
{
    return View::e($value);
}

/** HTML ricco limitato (grassetto, corsivo, sottolineato, elenchi, link). */
function sanitize_rich_text(string $html): string
{
    $html = trim($html);
    if ($html === '') {
        return '';
    }
    $html = preg_replace('#<(script|style|iframe|object|embed)[^>]*>.*?</\1>#is', '', $html) ?? '';
    $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><a>';
    $clean = strip_tags($html, $allowed);
    $clean = preg_replace_callback(
        '#<a\s+[^>]*href\s*=\s*([\'"])(.*?)\1[^>]*>#i',
        static function (array $m): string {
            $href = trim(html_entity_decode((string) ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!preg_match('#^(https?://|/|mailto:)#i', $href)) {
                return '<a href="#">';
            }

            return '<a href="' . e($href) . '" target="_blank" rel="noopener noreferrer">';
        },
        $clean
    ) ?? $clean;
    $clean = preg_replace('/\son\w+\s*=\s*([\'"]).*?\1/i', '', $clean) ?? $clean;

    return trim($clean);
}

function rich_text(string $html): string
{
    $clean = sanitize_rich_text($html);
    if ($clean === '') {
        return '';
    }
    // Se è testo piano senza tag, preserva le interruzioni.
    if ($clean === strip_tags($clean)) {
        return nl2br(e($clean));
    }

    return $clean;
}

/** Permesso sul contenuto condiviso in azienda (ruolo componente). Il referente ha tutto. */
function company_can(string $section, string $action = 'view'): bool
{
    return \App\Models\HouseholdAccess::canCurrent($section, $action);
}

/**
 * UI/server: l'attore può modificare/cancellare il record (proprio, referente, o condiviso+edit).
 *
 * @param array<string, mixed> $row
 */
function company_can_manage(array $row, ?string $section, ?int $actorId = null): bool
{
    $actorId = $actorId ?? \App\Core\Auth::userId();
    $ownerId = (int) ($row['user_id'] ?? 0);
    $shared = \App\Models\HouseholdAccess::rowIsShared($row);

    return \App\Models\HouseholdAccess::canEditRecord($actorId, $ownerId, $section, $shared);
}

/** @return list<int> 0 = Tutti */
function per_page_choices(): array
{
    return [10, 25, 50, 100, 200, 0];
}

function per_page_label(int $n): string
{
    return $n === 0 ? 'Tutti' : (string) $n;
}

function normalize_per_page(mixed $raw, int $default = 25): int
{
    if (is_string($raw) && strtolower(trim($raw)) === 'tutti') {
        return 0;
    }
    $n = (int) $raw;
    if ($n === 0 || in_array($n, [10, 25, 50, 100, 200], true)) {
        return $n;
    }

    return $default;
}

/** Accetta solo date YYYY-MM-DD. */
function parse_date_ymd(mixed $raw): string
{
    $value = trim((string) $raw);

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
}

/**
 * @param list<mixed> $items
 * @return array{0:list<mixed>,1:int,2:int,3:int} [slice, page, totalPages, totalRows]
 */
function paginate_slice(array $items, int $page, int $perPage): array
{
    $totalRows = count($items);
    if ($perPage <= 0) {
        return [$items, 1, 1, $totalRows];
    }
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = max(1, min($page, $totalPages));

    return [array_slice($items, ($page - 1) * $perPage, $perPage), $page, $totalPages, $totalRows];
}

/** @return array<string, string> moduli attivabili dal profilo */
function app_modules(): array
{
    return [
        'events' => 'Calendario',
        'work_reports' => 'Rapportini',
        'deadlines' => 'Scadenze',
        'transactions' => 'Prima nota',
        'ledgers' => 'Schede contabili',
        'warehouse' => 'Magazzino',
        'quotes' => 'Preventivi',
        'orders' => 'Ordini clienti',
        'invoices' => 'Fatture',
        'ddt' => 'DDT',
        'jobs' => 'Commesse',
    ];
}

/** @return array<string, bool> */
function user_modules(?array $user): array
{
    $defaults = [];
    foreach (array_keys(app_modules()) as $key) {
        $defaults[$key] = true;
    }
    $raw = (string) ($user['modules_json'] ?? '');
    if ($raw === '') {
        return $defaults;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    foreach ($defaults as $key => $_) {
        if (array_key_exists($key, $decoded)) {
            $defaults[$key] = !empty($decoded[$key]);
        }
    }

    return $defaults;
}

function module_enabled(?array $user, string $module): bool
{
    if (!\App\Services\Subscription::moduleAllowed($user, $module)) {
        return false;
    }
    $mods = user_modules($user);

    return !empty($mods[$module]);
}

/** Moduli ammessi dal piano commerciale (referente). */
function plan_modules(?array $user): array
{
    return \App\Services\Subscription::planModules($user);
}

/** Mappa path menu → chiave modulo profilo (null = sempre visibile). */
function module_for_path(string $path): ?string
{
    return match ($path) {
        '/app/avvenimenti' => 'events',
        '/app/rapportini' => 'work_reports',
        '/app/scadenze' => 'deadlines',
        '/app/movimenti', '/app/salvadanaio' => 'transactions',
        '/app/schede-contabili' => 'ledgers',
        '/app/magazzino' => 'warehouse',
        '/app/preventivi' => 'quotes',
        '/app/ordini' => 'orders',
        '/app/fatture' => 'invoices',
        '/app/fatture-fornitori' => 'invoices',
        '/app/ddt' => 'ddt',
        '/app/commesse' => 'jobs',
        default => null,
    };
}

function csrf_field(): string
{
    return Csrf::field();
}

function url(string $path = '/'): string
{
    return App::url($path);
}

/**
 * URL facoltativo di eventi e scadenze.
 * Vuoto è valido. Se compilato deve essere http(s); senza schema si aggiunge https://.
 * Restituisce null se il valore non è un URL.
 */
function normalize_optional_http_url(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (mb_strlen($raw) > 500) {
        return null;
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $raw) !== 1) {
        $raw = 'https://' . $raw;
    }
    if (preg_match('#^https?://#i', $raw) !== 1) {
        return null;
    }
    if (!filter_var($raw, FILTER_VALIDATE_URL)) {
        return null;
    }
    $host = parse_url($raw, PHP_URL_HOST);

    return is_string($host) && $host !== '' ? $raw : null;
}

/** Href sicuro per mostrare l’URL salvato; stringa vuota se assente o non valido. */
function record_url_href(string $raw): string
{
    $normalized = normalize_optional_http_url($raw);

    return is_string($normalized) ? $normalized : '';
}

/** Nome visualizzato di un utente, per i popup di dettaglio. */
function record_user_name(int $userId): string
{
    if ($userId < 1) {
        return '';
    }
    $user = \App\Models\User::find($userId);

    return trim((string) ($user['name'] ?? ''));
}

/** Coda del messaggio delle azioni massive: voci saltate perché già aperte o senza permesso. */
function bulk_skipped_note(int $alreadyOpen, int $noPermission): string
{
    $note = '';
    if ($alreadyOpen > 0) {
        $note .= ' ' . ($alreadyOpen === 1 ? '1 saltata (già aperta).' : $alreadyOpen . ' saltate (già aperte).');
    }
    if ($noPermission > 0) {
        $note .= ' ' . ($noPermission === 1 ? '1 saltata (senza permesso).' : $noPermission . ' saltate (senza permesso).');
    }

    return $note;
}

/**
 * Accetta solo path interni sotto /app (con query string opzionale).
 * Rifiuta URL assoluti, protocol-relative e path fuori da /app → niente open redirect.
 */
function safe_app_path(string $path, string $fallback = '/app'): string
{
    $path = trim($path);
    if ($path === '' || str_contains($path, "\r") || str_contains($path, "\n")) {
        return $fallback;
    }
    if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $path) === 1 || str_starts_with($path, '//')) {
        return $fallback;
    }
    if (!str_starts_with($path, '/')) {
        return $fallback;
    }
    $parts = parse_url($path);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return $fallback;
    }
    $cleanPath = (string) ($parts['path'] ?? '');
    if ($cleanPath !== '/app' && !str_starts_with($cleanPath, '/app/')) {
        return $fallback;
    }
    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';

    return $cleanPath . $query;
}

function money(float $amount, string $currency = 'EUR'): string
{
    $formatted = number_format($amount, 2, ',', '.');
    return $currency === 'EUR' ? $formatted . ' €' : $formatted . ' ' . $currency;
}

/** Href tel: sicuro a partire da un numero scritto liberamente. */
function phone_href(string $phone): string
{
    $digits = preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
    if ($digits === '' || $digits === '+') {
        return '';
    }
    if (str_starts_with($digits, '00')) {
        $digits = '+' . substr($digits, 2);
    }

    return 'tel:' . $digits;
}

/** Formatta un importo per i campi input (migliaia `.`, decimali `,`). */
function format_amount_it(float|int|string|null $amount, bool $forceDecimals = true): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    if (!is_numeric($amount)) {
        return '';
    }
    $n = (float) $amount;
    if (!$forceDecimals && abs($n - round($n)) < 0.0000001) {
        return number_format($n, 0, ',', '.');
    }

    return number_format($n, 2, ',', '.');
}

/**
 * Interpreta un importo in formato italiano o numerico semplice.
 * Accetta es. 100000 | 100.000 | 100.000,50 | 100000,5 | 1000.5
 */
function parse_amount_it(mixed $raw): ?float
{
    if ($raw === null) {
        return null;
    }
    $value = trim((string) $raw);
    if ($value === '') {
        return null;
    }
    $value = str_replace(["\u{00A0}", ' '], '', $value);
    $value = str_replace('€', '', $value);
    $value = trim($value);
    if ($value === '' || $value === '-' || $value === ',') {
        return null;
    }
    if (preg_match('/^-?\d+$/', $value) === 1) {
        return abs((float) $value);
    }
    if (str_contains($value, ',')) {
        $normalized = str_replace('.', '', $value);
        $normalized = str_replace(',', '.', $normalized);
        if (!is_numeric($normalized)) {
            return null;
        }

        return abs((float) $normalized);
    }
    if (preg_match('/^-?\d{1,3}(\.\d{3})+$/', $value) === 1) {
        return abs((float) str_replace('.', '', $value));
    }
    if (is_numeric($value)) {
        return abs((float) $value);
    }

    return null;
}

/**
 * Come parse_amount_it ma conserva il segno: -1.000,50 → -1000.5 (note di credito).
 * Accetta anche il segno meno tipografico (−).
 */
function parse_signed_amount_it(mixed $raw): ?float
{
    if ($raw === null) {
        return null;
    }
    $value = str_replace(["\u{00A0}", ' ', '€', "\u{2212}"], ['', '', '', '-'], trim((string) $raw));
    $negative = false;
    if (str_starts_with($value, '-')) {
        $negative = true;
        $value = substr($value, 1);
    } elseif (str_starts_with($value, '+')) {
        $value = substr($value, 1);
    }
    if ($value === '' || str_contains($value, '-') || str_contains($value, '+')) {
        return null;
    }
    $parsed = parse_amount_it($value);
    if ($parsed === null) {
        return null;
    }

    return $negative && $parsed != 0.0 ? -$parsed : $parsed;
}

/** @return array{0:string,1:string} Lunedì e domenica della settimana che contiene il giorno. */
function week_containing(string $day): array
{
    $date = new DateTimeImmutable($day);
    $weekday = (int) $date->format('N');

    return [
        $date->modify('-' . ($weekday - 1) . ' days')->format('Y-m-d'),
        $date->modify('+' . (7 - $weekday) . ' days')->format('Y-m-d'),
    ];
}

/** Lunedì (Y-m-d) della settimana che contiene $day. */
function week_monday(string $day): string
{
    return week_containing($day)[0];
}

/**
 * Minuti da mezzanotte per un datetime Y-m-d H:i[:s].
 */
function calendar_minutes_of_day(string $datetime): int
{
    $stamp = strtotime($datetime);
    if ($stamp === false) {
        return 0;
    }

    return ((int) date('G', $stamp)) * 60 + (int) date('i', $stamp);
}

/**
 * Dispone eventi a orario in colonne affiancate in caso di sovrapposizione.
 * Ogni voce in ingresso richiede start_min/end_min (minuti da mezzanotte, end esclusivo o escluso).
 * Aggiunge col (0-based) e cols (larghezza cluster) a ciascuna voce.
 *
 * @param list<array<string, mixed>> $items
 * @return list<array<string, mixed>>
 */
function calendar_pack_columns(array $items): array
{
    if ($items === []) {
        return [];
    }

    $indexed = [];
    foreach ($items as $i => $item) {
        $start = max(0, min(24 * 60, (int) ($item['start_min'] ?? 0)));
        $end = max($start + 1, min(24 * 60, (int) ($item['end_min'] ?? ($start + 60))));
        $indexed[] = [
            'i' => $i,
            'start' => $start,
            'end' => $end,
            'item' => $item,
        ];
    }

    usort($indexed, static function (array $a, array $b): int {
        if ($a['start'] !== $b['start']) {
            return $a['start'] <=> $b['start'];
        }
        if ($a['end'] !== $b['end']) {
            return $b['end'] <=> $a['end'];
        }

        return $a['i'] <=> $b['i'];
    });

    $colEnds = [];
    $assigned = [];
    foreach ($indexed as $row) {
        $col = 0;
        while (isset($colEnds[$col]) && $colEnds[$col] > $row['start']) {
            $col++;
        }
        $colEnds[$col] = $row['end'];
        $assigned[] = $row + ['col' => $col];
    }

    $n = count($assigned);
    $parent = range(0, max(0, $n - 1));
    $find = static function (int $i) use (&$parent, &$find): int {
        if ($parent[$i] !== $i) {
            $parent[$i] = $find($parent[$i]);
        }

        return $parent[$i];
    };
    $union = static function (int $a, int $b) use (&$parent, $find): void {
        $ra = $find($a);
        $rb = $find($b);
        if ($ra !== $rb) {
            $parent[$rb] = $ra;
        }
    };
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            if ($assigned[$j]['start'] >= $assigned[$i]['end']) {
                continue;
            }
            if ($assigned[$i]['start'] < $assigned[$j]['end'] && $assigned[$j]['start'] < $assigned[$i]['end']) {
                $union($i, $j);
            }
        }
    }
    $clusterCols = [];
    for ($i = 0; $i < $n; $i++) {
        $root = $find($i);
        $clusterCols[$root] = max($clusterCols[$root] ?? 1, $assigned[$i]['col'] + 1);
    }

    $out = $items;
    foreach ($assigned as $idx => $row) {
        $item = $row['item'];
        $item['start_min'] = $row['start'];
        $item['end_min'] = $row['end'];
        $item['col'] = $row['col'];
        $item['cols'] = max(1, (int) ($clusterCols[$find($idx)] ?? 1));
        $out[$row['i']] = $item;
    }

    return array_values($out);
}

function setting(string $key, string $default = ''): string
{
    return \App\Core\Settings::get($key, $default);
}

function head_icons(): void
{
    $icon = setting('favicon_path', '/assets/img/logo.svg');
    if ($icon === '') {
        $icon = '/assets/img/logo.svg';
    }
    $name = setting('site_name', 'BizPlan');
    echo '<link rel="icon" href="' . e($icon) . '">';
    echo '<link rel="apple-touch-icon" sizes="180x180" href="' . e(\App\Core\AppIcon::url('180')) . '">';
    echo '<link rel="manifest" href="/manifest.webmanifest?v=' . e(\App\Core\AppIcon::version()) . '">';
    echo '<meta name="apple-mobile-web-app-title" content="' . e($name) . '">';
    echo '<meta name="mobile-web-app-capable" content="yes">';
}

function brand_html(string $href, ?string $label = null): string
{
    $name = $label ?? setting('site_name', 'FamilyPlan');
    $logo = setting('logo_path');
    $letter = 'F';
    if (preg_match('/\p{L}/u', $name, $match)) {
        $letter = $match[0];
    }
    $showTitle = setting('show_brand_title', '1') !== '0';
    $mark = $logo !== ''
        ? '<img class="brand-logo" src="' . e($logo) . '" alt="' . e($showTitle ? '' : $name) . '">'
        : '<span class="brand-mark">' . e($letter) . '</span>';
    $label = $showTitle ? '<span class="brand-name">' . e($name) . '</span>' : '';
    $class = 'brand' . ($showTitle ? '' : ' brand-logo-only');
    $named = $showTitle ? '' : ' aria-label="' . e($name) . '"';
    return '<a class="' . $class . '" href="' . e($href) . '"' . $named . '>' . $mark . $label . '</a>';
}

function otpauth_uri(string $secret, string $account): string
{
    return Totp::uri($secret, $account, setting('site_name', 'FamilyPlan'));
}

function movement_label(string $type): string
{
    return match ($type) {
        'income' => 'Entrata',
        'expense' => 'Uscita',
        'transfer' => 'Trasferimento',
        'savings' => 'Inserisci in salvadanaio',
        'withdrawal' => 'Prelievo da salvadanaio',
        default => $type,
    };
}

function movement_amount_class(string $type, bool $toCash = false): string
{
    return match ($type) {
        'income' => 'amt-in',
        'withdrawal' => $toCash ? '' : 'amt-in',
        'expense' => 'amt-out',
        default => '',
    };
}

function movement_amount_prefix(string $type, bool $toCash = false): string
{
    return match ($type) {
        'income' => '+',
        'withdrawal' => $toCash ? '' : '+',
        'expense', 'savings' => '−',
        default => '',
    };
}

/** Conto collegato al movimento, oppure Contanti se il prelievo non torna su un conto. */
function movement_place(array $tx): string
{
    if ((string) ($tx['type'] ?? '') === 'withdrawal' && (int) ($tx['to_cash'] ?? 0) === 1) {
        return 'Contanti';
    }

    return (string) ($tx['account_name'] ?? '');
}

/** @return array<string, string> */
function payment_methods(?int $householdId = null): array
{
    return \App\Models\HouseholdParam::options(
        \App\Models\HouseholdParam::CATALOG_PAYMENT_METHODS,
        $householdId
    );
}

/** @return array<string, string> */
function deadline_recipient_types(?int $householdId = null): array
{
    return \App\Models\HouseholdParam::options(
        \App\Models\HouseholdParam::CATALOG_RECIPIENT_TYPES,
        $householdId
    );
}

function deadline_recipient_type_label(?string $type, ?int $householdId = null): string
{
    return \App\Models\HouseholdParam::label(
        \App\Models\HouseholdParam::CATALOG_RECIPIENT_TYPES,
        $type,
        $householdId
    );
}

/** @return array<string, string> */
function file_types(?int $householdId = null): array
{
    return \App\Models\HouseholdParam::options(
        \App\Models\HouseholdParam::CATALOG_FILE_TYPES,
        $householdId
    );
}

function file_type_label(?string $type, ?int $householdId = null): string
{
    return \App\Models\HouseholdParam::label(
        \App\Models\HouseholdParam::CATALOG_FILE_TYPES,
        $type,
        $householdId
    );
}

/** @return array<string, string> */
function document_currencies(): array
{
    return [
        'EUR' => '€ Euro',
        'USD' => '$ Dollaro USA',
        'GBP' => '£ Sterlina',
        'CHF' => 'Franco svizzero',
    ];
}

function payment_method_label(string $value, ?int $householdId = null): string
{
    return payment_methods($householdId)[$value] ?? '';
}

/** Etichetta modalità + eventuale “Rata n/tot” per le scadenze. */
function deadline_payment_label(array $row): string
{
    $method = (string) ($row['payment_method'] ?? '');
    $label = payment_method_label($method);
    if ($method !== 'installments') {
        return $label;
    }
    $num = (int) ($row['installment_number'] ?? 0);
    $tot = (int) ($row['installment_total'] ?? 0);
    if ($num > 0 && $tot > 0) {
        return 'Rata ' . $num . '/' . $tot;
    }
    if ($num > 0) {
        return 'Rata ' . $num;
    }

    return $label !== '' ? $label : 'Rate';
}

/** Avanzamento della serie rateale: “2 pagate · 10 da pagare”. */
function deadline_installment_progress(array $row): string
{
    $method = (string) ($row['payment_method'] ?? '');
    if ($method !== 'installments') {
        return '';
    }
    $total = (int) ($row['_series_total'] ?? $row['installment_total'] ?? 0);
    if ($total < 1) {
        return '';
    }
    if (isset($row['_series_paid'])) {
        $paid = (int) $row['_series_paid'];
        $open = (int) ($row['_series_open'] ?? max(0, $total - $paid));
    } else {
        return '';
    }
    $paidWord = $paid === 1 ? 'pagata' : 'pagate';

    return $paid . ' ' . $paidWord . ' · ' . $open . ' da pagare';
}

/** @return array<string, string> */
function installment_cadences(): array
{
    return [
        'monthly' => 'Mensile',
        'bimonthly' => 'Bimestrale',
        'quarterly' => 'Trimestrale',
        'semiannual' => 'Semestrale',
        'annual' => 'Annuale',
    ];
}

function installment_cadence_months(string $cadence): int
{
    return match ($cadence) {
        'monthly' => 1,
        'bimonthly' => 2,
        'quarterly' => 3,
        'semiannual' => 6,
        'annual' => 12,
        default => 0,
    };
}

/** Data della rata successiva (step 1 = prima dopo la base). */
function installment_due_on(string $baseDueOn, string $cadence, int $step): string
{
    $months = installment_cadence_months($cadence) * max(0, $step);
    if ($months === 0) {
        return $baseDueOn;
    }
    $base = \DateTimeImmutable::createFromFormat('Y-m-d', $baseDueOn)
        ?: new \DateTimeImmutable($baseDueOn);

    return $base->modify('+' . $months . ' months')->format('Y-m-d');
}

/**
 * Importi per ciascuna rata: ripeti lo stesso oppure dividi il totale.
 *
 * @return list<float|null>
 */
function installment_amounts(?float $totalAmount, int $count, string $mode = 'repeat'): array
{
    $count = max(0, $count);
    if ($count === 0) {
        return [];
    }
    if ($totalAmount === null || $mode !== 'divide') {
        return array_fill(0, $count, $totalAmount);
    }
    $cents = (int) round(abs($totalAmount) * 100);
    $base = intdiv($cents, $count);
    $remainder = $cents % $count;
    $out = [];
    for ($i = 0; $i < $count; $i++) {
        $out[] = ($base + ($i < $remainder ? 1 : 0)) / 100;
    }

    return $out;
}

/**
 * Chi paga la scadenza.
 *
 * @param array<string, mixed> $row
 * @param list<array<string, mixed>> $people
 */
function deadline_payer_label(array $row, int $viewerId = 0, array $people = []): string
{
    $mode = (string) ($row['payer_mode'] ?? 'self');
    if ($mode === 'other') {
        $other = trim((string) ($row['payer_other'] ?? ''));

        return $other !== '' ? $other : 'Altro';
    }
    if ($mode === 'member') {
        $pid = (int) ($row['payer_user_id'] ?? 0);
        foreach ($people as $person) {
            if ((int) ($person['id'] ?? 0) === $pid) {
                return (string) $person['name'];
            }
        }
        if ($pid > 0 && $pid === $viewerId) {
            return 'Io';
        }

        return $pid > 0 ? 'Familiare' : '';
    }

    return 'Io';
}

/** Giorni dalla data di oggi alla scadenza (negativi = già scaduta). */
function deadline_days_left(string $dueOn, ?string $today = null): int
{
    $today = $today ?? date('Y-m-d');
    $due = strtotime($dueOn . ' 00:00:00') ?: 0;
    $base = strtotime($today . ' 00:00:00') ?: 0;

    return (int) round(($due - $base) / 86400);
}

function deadline_days_label(int $days): string
{
    if ($days === 0) {
        return 'oggi';
    }
    if ($days === 1) {
        return 'tra 1 giorno';
    }
    if ($days > 1) {
        return 'tra ' . $days . ' giorni';
    }
    if ($days === -1) {
        return 'scaduta ieri';
    }

    return 'scaduta da ' . abs($days) . ' giorni';
}

/** @return array<int, string> */
function month_names_it(): array
{
    return [
        1 => 'gennaio', 2 => 'febbraio', 3 => 'marzo', 4 => 'aprile',
        5 => 'maggio', 6 => 'giugno', 7 => 'luglio', 8 => 'agosto',
        9 => 'settembre', 10 => 'ottobre', 11 => 'novembre', 12 => 'dicembre',
    ];
}

/** Valore sentinella per l’opzione Ricorda «Dal .. al». */
function remind_before_range_minutes(): int
{
    return -1;
}

/** @return array<int, string> */
function remind_before_options(): array
{
    return [
        0 => '0 min prima',
        5 => '5 min prima',
        60 => '1h prima',
        120 => '2h prima',
        360 => '6h prima',
        720 => '12h prima',
        1440 => '24h prima',
        remind_before_range_minutes() => 'Dal .. al',
    ];
}

function remind_before_normalize(mixed $value): int
{
    $minutes = is_numeric($value) ? (int) $value : 0;

    return array_key_exists($minutes, remind_before_options()) ? $minutes : 0;
}

function remind_before_label(mixed $value, ?array $row = null): string
{
    $minutes = remind_before_normalize($value);
    if ($minutes === remind_before_range_minutes()) {
        $from = trim((string) ($row['remind_from'] ?? ''));
        $to = trim((string) ($row['remind_to'] ?? ''));
        if ($from !== '' && $to !== '') {
            return 'Dal ' . remind_datetime_label($from) . ' al ' . remind_datetime_label($to);
        }

        return 'Dal .. al';
    }

    return remind_before_options()[$minutes] ?? '0 min prima';
}

/** Formatta data/ora reminder per UI (gg/mm/aaaa[ HH:MM]). */
function remind_datetime_label(string $value): string
{
    $value = trim($value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1) {
        return $m[3] . '/' . $m[2] . '/' . $m[1];
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::\d{2})?$/', $value, $m) === 1) {
        return $m[3] . '/' . $m[2] . '/' . $m[1] . ' ' . $m[4] . ':' . $m[5];
    }

    return $value;
}

/**
 * Normalizza input data/ora reminder in Y-m-d o Y-m-d H:i:s.
 * Con tutto il giorno: solo data. Altrimenti richiede data+ora.
 */
function remind_datetime_normalize(mixed $value, bool $allDay, bool $endOfDay = false): ?string
{
    $raw = trim((string) ($value ?? ''));
    if ($raw === '') {
        return null;
    }
    $raw = str_replace('T', ' ', $raw);
    if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $raw, $m) === 1) {
        if ($allDay) {
            return $m[1];
        }

        return $m[1] . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
    }
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[ ](\d{2}):(\d{2})(?::(\d{2}))?$/', $raw, $m) === 1) {
        if ($allDay) {
            return $m[1];
        }
        $sec = isset($m[4]) && $m[4] !== '' ? $m[4] : ($endOfDay ? '59' : '00');

        return $m[1] . ' ' . $m[2] . ':' . $m[3] . ':' . $sec;
    }

    return null;
}

function remind_datetime_to_ts(?string $value, bool $endOfDay = false): ?int
{
    if ($value === null || trim($value) === '') {
        return null;
    }
    $value = trim($value);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
        return strtotime($value . ($endOfDay ? ' 23:59:59' : ' 00:00:00')) ?: null;
    }
    $ts = strtotime(str_replace('T', ' ', $value));

    return $ts !== false ? $ts : null;
}

/**
 * Giorni in cui una scadenza deve comparire in calendario: due_on più, se Ricorda «Dal..al»,
 * ogni giorno del range (senza duplicare il giorno di scadenza se già incluso).
 *
 * @param array<string, mixed> $row
 * @return list<string> Y-m-d ordinati
 */
function deadline_calendar_dates(array $row): array
{
    $dates = [];
    $due = trim((string) ($row['due_on'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1) {
        $dates[$due] = $due;
    }
    if (remind_before_normalize($row['remind_before_minutes'] ?? 0) !== remind_before_range_minutes()) {
        return array_values($dates);
    }
    $from = substr(trim((string) ($row['remind_from'] ?? '')), 0, 10);
    $to = substr(trim((string) ($row['remind_to'] ?? '')), 0, 10);
    if (
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1
        || preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1
        || $from > $to
    ) {
        return array_values($dates);
    }
    try {
        $cursor = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
    } catch (\Exception) {
        return array_values($dates);
    }
    $guard = 0;
    while ($cursor <= $end && $guard < 400) {
        $iso = $cursor->format('Y-m-d');
        $dates[$iso] = $iso;
        $cursor = $cursor->modify('+1 day');
        $guard++;
    }
    $list = array_values($dates);
    sort($list);

    return $list;
}

/** Giorno di visualizzazione di un'occorrenza scadenza in calendario. */
function deadline_occurrence_day(array $row): string
{
    $on = trim((string) ($row['_calendar_on'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) === 1) {
        return $on;
    }
    $due = trim((string) ($row['due_on'] ?? ''));

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1 ? $due : '';
}

/**
 * Giorni in cui un avvenimento deve comparire in calendario: giorno di inizio più,
 * se Ricorda «Dal..al», ogni giorno del range (senza duplicare il giorno di inizio).
 *
 * @param array<string, mixed> $row
 * @return list<string> Y-m-d ordinati
 */
function event_calendar_dates(array $row): array
{
    $dates = [];
    $start = substr(trim((string) ($row['start_at'] ?? '')), 0, 10);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1) {
        $dates[$start] = $start;
    }
    if (remind_before_normalize($row['remind_before_minutes'] ?? 0) !== remind_before_range_minutes()) {
        return array_values($dates);
    }
    $from = substr(trim((string) ($row['remind_from'] ?? '')), 0, 10);
    $to = substr(trim((string) ($row['remind_to'] ?? '')), 0, 10);
    if (
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1
        || preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1
        || $from > $to
    ) {
        return array_values($dates);
    }
    try {
        $cursor = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
    } catch (\Exception) {
        return array_values($dates);
    }
    $guard = 0;
    while ($cursor <= $end && $guard < 400) {
        $iso = $cursor->format('Y-m-d');
        $dates[$iso] = $iso;
        $cursor = $cursor->modify('+1 day');
        $guard++;
    }
    $list = array_values($dates);
    sort($list);

    return $list;
}

/** Giorno di visualizzazione di un'occorrenza avvenimento in calendario. */
function event_occurrence_day(array $row): string
{
    $on = trim((string) ($row['_calendar_on'] ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) === 1) {
        return $on;
    }
    $start = substr(trim((string) ($row['start_at'] ?? '')), 0, 10);

    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) === 1 ? $start : '';
}

/**
 * Espande gli avvenimenti in occorrenze giornaliere per il calendario (range Ricorda + inizio).
 *
 * @param list<array<string, mixed>> $rows
 * @return list<array<string, mixed>>
 */
function event_expand_calendar_occurrences(array $rows, string $from = '', string $to = ''): array
{
    $out = [];
    foreach ($rows as $row) {
        foreach (event_calendar_dates($row) as $day) {
            if ($from !== '' && $day < $from) {
                continue;
            }
            if ($to !== '' && $day > $to) {
                continue;
            }
            $copy = $row;
            $copy['_calendar_on'] = $day;
            $out[] = $copy;
        }
    }
    usort($out, static function (array $a, array $b): int {
        $cmp = strcmp(event_occurrence_day($a), event_occurrence_day($b));
        if ($cmp !== 0) {
            return $cmp;
        }

        return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
    });

    return $out;
}

/**
 * Stato del campo Ricorda per i form avvenimento (crea / modifica / duplica).
 *
 * @param array<string, mixed> $old
 * @param array<string, mixed>|null $event
 * @return array{remindValue:mixed,remindFrom:string,remindTo:string,remindAllDay:bool}
 */
function event_remind_form_state(array $old, ?array $event, bool $hasOld): array
{
    $remindValue = $hasOld ? ($old['remind_before_minutes'] ?? 0) : (($event ?? [])['remind_before_minutes'] ?? 0);
    $remindAllDay = $hasOld
        ? (!array_key_exists('remind_all_day_present', $old) || !empty($old['remind_all_day']))
        : ((int) ((($event ?? [])['remind_all_day'] ?? 1)) === 1);
    $remindFrom = '';
    $remindTo = '';
    if ($hasOld) {
        $fromDate = trim((string) ($old['remind_from_date'] ?? ''));
        $toDate = trim((string) ($old['remind_to_date'] ?? ''));
        $fromTime = trim((string) ($old['remind_from_time'] ?? ''));
        $toTime = trim((string) ($old['remind_to_time'] ?? ''));
        if ($fromDate !== '') {
            $remindFrom = $fromDate . ($fromTime !== '' && !$remindAllDay ? (' ' . $fromTime) : '');
        } else {
            $remindFrom = (string) ($old['remind_from'] ?? (($event ?? [])['remind_from'] ?? ''));
        }
        if ($toDate !== '') {
            $remindTo = $toDate . ($toTime !== '' && !$remindAllDay ? (' ' . $toTime) : '');
        } else {
            $remindTo = (string) ($old['remind_to'] ?? (($event ?? [])['remind_to'] ?? ''));
        }
    } else {
        $remindFrom = (string) (($event ?? [])['remind_from'] ?? '');
        $remindTo = (string) (($event ?? [])['remind_to'] ?? '');
    }

    return [
        'remindValue' => $remindValue,
        'remindFrom' => $remindFrom,
        'remindTo' => $remindTo,
        'remindAllDay' => $remindAllDay,
    ];
}

/**
 * Espande le scadenze in occorrenze giornaliere per il calendario (range Ricorda + due_on).
 *
 * @param list<array<string, mixed>> $rows
 * @return list<array<string, mixed>>
 */
function deadline_expand_calendar_occurrences(array $rows, string $from = '', string $to = ''): array
{
    $out = [];
    foreach ($rows as $row) {
        foreach (deadline_calendar_dates($row) as $day) {
            if ($from !== '' && $day < $from) {
                continue;
            }
            if ($to !== '' && $day > $to) {
                continue;
            }
            $copy = $row;
            $copy['_calendar_on'] = $day;
            $out[] = $copy;
        }
    }
    usort($out, static function (array $a, array $b): int {
        $cmp = strcmp(deadline_occurrence_day($a), deadline_occurrence_day($b));
        if ($cmp !== 0) {
            return $cmp;
        }

        return ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0));
    });

    return $out;
}

function icon(string $name, string $class = 'nav-icon'): string
{
    $paths = [
        'home' => '<path d="M4 11.5 12 4l8 7.5"/><path d="M6 10.5V20h12v-9.5"/><path d="M10 20v-6h4v6"/>',
        'calendar' => '<rect x="4" y="6" width="16" height="14" rx="2"/><path d="M8 4v4M16 4v4M4 11h16"/>',
        'week' => '<rect x="3.5" y="5" width="5" height="14" rx="1"/><rect x="9.5" y="5" width="5" height="14" rx="1"/><rect x="15.5" y="5" width="5" height="14" rx="1"/>',
        'wallet' => '<rect x="3.5" y="7" width="17" height="12" rx="2"/><path d="M3.5 10h17"/><circle cx="16.2" cy="15.2" r="1.2"/><path d="M8 7V5.8A1.8 1.8 0 0 1 9.8 4h6.4"/>',
        'budget' => '<circle cx="12" cy="12" r="8"/><path d="M12 12V7"/><path d="M12 12l4.5 2.6"/>',
        'bank' => '<path d="M4 10 12 4l8 6"/><path d="M6 10v7M10 10v7M14 10v7M18 10v7"/><path d="M4 17h16M5 20h14"/>',
        'tags' => '<path d="M4 12.5V6a2 2 0 0 1 2-2h6.5L20 11.5 12.5 19 4 12.5z"/><circle cx="9" cy="9" r="1.2"/>',
        'family' => '<circle cx="9" cy="8" r="2.4"/><circle cx="16" cy="8.5" r="2"/><path d="M4.2 18c.4-3 2.4-4.6 4.8-4.6s4.4 1.6 4.8 4.6"/><path d="M13.5 13.8c1.6-.4 3.5.4 4.3 2.7"/>',
        'user' => '<circle cx="12" cy="8" r="3"/><path d="M5 19c.7-3.4 3.1-5.2 7-5.2s6.3 1.8 7 5.2"/>',
        'shield' => '<path d="M12 3.5 5 6.2v6.1c0 4.1 2.9 6.6 7 8.2 4.1-1.6 7-4.1 7-8.2V6.2L12 3.5z"/><path d="m9 12 2.1 2.1L15.5 10"/>',
        'logout' => '<path d="M10 5H7a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h3"/><path d="M13 12h8"/><path d="m18 8 4 4-4 4"/>',
        'grid' => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
        'list' => '<path d="M8 7h12M8 12h12M8 17h12"/><path d="M5 7h.01M5 12h.01M5 17h.01"/>',
        'sliders' => '<path d="M5 7h14M5 12h14M5 17h14"/><circle cx="9" cy="7" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="11" cy="17" r="1.6"/>',
        'palette' => '<circle cx="12" cy="12" r="8"/><circle cx="9" cy="9.5" r="1"/><circle cx="14.5" cy="9" r="1"/><circle cx="15.2" cy="13.5" r="1"/><circle cx="10.2" cy="14.8" r="1"/>',
        'mail' => '<rect x="3.5" y="6" width="17" height="12" rx="2"/><path d="m4 8 8 6 8-6"/>',
        'page' => '<path d="M7 4.5h7l5 5V19a1.5 1.5 0 0 1-1.5 1.5H7A1.5 1.5 0 0 1 5.5 19V6A1.5 1.5 0 0 1 7 4.5z"/><path d="M14 4.5V10h5.5M8.5 14h7M8.5 17h5"/>',
        'print' => '<path d="M7 9V4.5h10V9"/><rect x="6" y="13" width="12" height="6.5" rx="1.2"/><path d="M6 15H4.5A1.5 1.5 0 0 1 3 13.5v-3A2 2 0 0 1 5 8.5h14a2 2 0 0 1 2 2v3a1.5 1.5 0 0 1-1.5 1.5H18"/><path d="M9 16.5h6"/>',
        'layout' => '<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M4 10h16M10 10v9"/>',
        'search' => '<circle cx="11" cy="11" r="5.5"/><path d="m15.5 15.5 4 4"/>',
        'visits' => '<path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6z"/><circle cx="12" cy="12" r="2.2"/>',
        'users' => '<circle cx="9" cy="8" r="2.5"/><circle cx="16.5" cy="9" r="2"/><path d="M4 18.5c.5-3 2.4-4.7 5-4.7s4.5 1.7 5 4.7"/><path d="M14 14.2c1.7-.5 3.6.3 4.4 2.8"/>',
        'badge' => '<circle cx="12" cy="8" r="3"/><path d="M7 20.5 8.2 13h7.6L17 20.5 12 18z"/>',
        'menu' => '<path d="M5 7h14M5 12h14M5 17h10"/>',
        'close' => '<path d="m7 7 10 10M17 7 7 17"/>',
        'more' => '<circle cx="6" cy="12" r="1.15"/><circle cx="12" cy="12" r="1.15"/><circle cx="18" cy="12" r="1.15"/>',
        'login' => '<circle cx="12" cy="8" r="3"/><path d="M5 19c.7-3.4 3.1-5.2 7-5.2"/><path d="M15 14h6M18 11v6"/>',
        'spark' => '<path d="M12 3v4M12 17v4M4.2 6.2l2.8 2.8M17 15l2.8 2.8M3 12h4M17 12h4M4.2 17.8 7 15M17 9l2.8-2.8"/>',
        'eye' => '<path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6z"/><circle cx="12" cy="12" r="2.4"/>',
        'eye-off' => '<path d="M3 12s3.5-6 9-6c2.2 0 4.1.8 5.7 1.9"/><path d="M21 12s-3.5 6-9 6c-2.2 0-4.1-.8-5.7-1.9"/><path d="M10.1 10.2a2.4 2.4 0 0 0 3.7 3.6"/><path d="m4 4 16 16"/>',
        'pencil' => '<path d="M4 20h4L18.5 9.5a2.1 2.1 0 0 0-3-3L5 17v3z"/><path d="m13.2 6.8 3 3"/>',
        'trash' => '<path d="M5 8h14"/><path d="M9 8V6.2A1.2 1.2 0 0 1 10.2 5h3.6A1.2 1.2 0 0 1 15 6.2V8"/><path d="M7.2 8 8 19h8l.8-11"/><path d="M10 11.5v5M14 11.5v5"/>',
        'banner' => '<path d="M4 10v4l2 1 4 5V4L6 9H4z"/><path d="M14 8.5a4 4 0 0 1 0 7"/><path d="M16.5 6a7 7 0 0 1 0 12"/>',
        'sun' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 3.5v2.2M12 18.3v2.2M3.5 12h2.2M18.3 12h2.2M6 6l1.6 1.6M16.4 16.4 18 18M18 6l-1.6 1.6M7.6 16.4 6 18"/>',
        'moon' => '<path d="M16.5 14.2A6.2 6.2 0 0 1 9.8 7.5 6.4 6.4 0 1 0 16.5 14.2z"/>',
        'cloud' => '<path d="M7.5 17.5h10.2a3.3 3.3 0 0 0 .4-6.6 5 5 0 0 0-9.5-1.4A3.6 3.6 0 0 0 7.5 17.5z"/>',
        'cloud-sun' => '<circle cx="8.2" cy="8.2" r="2.2"/><path d="M8.2 3.8v1.4M8.2 11.2v1.4M3.8 8.2h1.4M11.2 8.2h1.4M5 5l1 1M10.4 10.4l1 1M11.4 5l-1 1M5 11.4l1-1"/><path d="M9.2 17.5h8.6a2.9 2.9 0 0 0 .35-5.75 4.2 4.2 0 0 0-7.9-1.1A3.1 3.1 0 0 0 9.2 17.5z"/>',
        'cloud-rain' => '<path d="M7.5 14.5h10.2a3.3 3.3 0 0 0 .4-6.6 5 5 0 0 0-9.5-1.4A3.6 3.6 0 0 0 7.5 14.5z"/><path d="M9.2 17.2 8.2 20M12.2 17.2 11.2 20M15.2 17.2 14.2 20"/>',
        'cloud-snow' => '<path d="M7.5 14.2h10.2a3.3 3.3 0 0 0 .4-6.6 5 5 0 0 0-9.5-1.4A3.6 3.6 0 0 0 7.5 14.2z"/><path d="M9.5 17h0M12.2 18.2h0M14.9 17h0M11 20h0M13.5 20.2h0" stroke-linecap="round"/>',
        'cloud-fog' => '<path d="M7.5 13.2h10.2a3.3 3.3 0 0 0 .4-6.6 5 5 0 0 0-9.5-1.4A3.6 3.6 0 0 0 7.5 13.2z"/><path d="M6.5 16.2h11M8 18.8h8"/>',
        'cloud-bolt' => '<path d="M7.5 14h10.2a3.3 3.3 0 0 0 .4-6.6 5 5 0 0 0-9.5-1.4A3.6 3.6 0 0 0 7.5 14z"/><path d="m12.2 13.2-2.2 4.6h2.6L11.2 21"/>',
        'clipboard' => '<rect x="6" y="5" width="12" height="15" rx="2"/><path d="M9 5.5h6V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1zM8.5 11h7M8.5 15h4"/>',
        'cart' => '<path d="M5 7h15l-1.6 8.2a2 2 0 0 1-2 1.6H9.2a2 2 0 0 1-2-1.5L5 7z"/><path d="M5 7 4 4H2"/><circle cx="9" cy="19.5" r="1.2"/><circle cx="17" cy="19.5" r="1.2"/>',
        'piggy' => '<path d="M8 14.2c0-3 2.2-5.2 5.2-5.2 1.8 0 3.2.7 4.1 1.8l2.4-.7v2.8l-2.1.7c-.2 2.2-2 3.9-4.4 3.9-2.9 0-5.2-1.5-5.2-3.3z"/><path d="M10.2 8.4 11 6h3.4"/><circle cx="14.6" cy="13" r=".7"/><path d="M16.4 14.2h2"/><path d="M9.2 17.6 8.4 20M14.6 17.8l.8 2.2"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'copy' => '<rect x="9" y="9" width="10" height="10" rx="1.5"/><path d="M7 15V7a2 2 0 0 1 2-2h8"/>',
        'check' => '<path d="m5 12 5 5L20 7"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>',
        'undo' => '<path d="M8 8H4v4"/><path d="M4.5 12a8 8 0 1 0 2-5.5L4 8"/>',
        'bell' => '<path d="M6.5 16.5h11"/><path d="M7 16.5V11a5 5 0 0 1 10 0v5.5"/><path d="M10.2 19a1.8 1.8 0 0 0 3.6 0"/><path d="M12 3.5V5"/>',
        'bell-off' => '<path d="M6.5 16.5h11"/><path d="M7 16.5V11a5 5 0 0 1 8.2-3.8"/><path d="M17 12.2V16.5"/><path d="M10.2 19a1.8 1.8 0 0 0 3.6 0"/><path d="m4 4 16 16"/>',
        'download' => '<path d="M12 4v11"/><path d="m8 11 4 4 4-4"/><path d="M5 19h14"/>',
        'book' => '<path d="M5 5.5A2.5 2.5 0 0 1 7.5 3H19v16H7.5A2.5 2.5 0 0 0 5 21.5z"/><path d="M5 5.5V21.5"/><path d="M9 7h6M9 11h6"/>',
        'phone' => '<path d="M7.5 4.5h3L12 8l-2 1.5a10 10 0 0 0 4.5 4.5L16 12l3.5 1.5v3A2 2 0 0 1 17.5 19 13.5 13.5 0 0 1 5 6.5 2 2 0 0 1 7.5 4.5z"/>',
        'mic' => '<path d="M12 3.5a3 3 0 0 1 3 3V12a3 3 0 0 1-6 0V6.5a3 3 0 0 1 3-3z"/><path d="M7 11.5a5 5 0 0 0 10 0M12 16.5v3.5M9.5 20h5"/>',
        'map-pin' => '<path d="M12 21s6-5.2 6-11a6 6 0 1 0-12 0c0 5.8 6 11 6 11z"/><circle cx="12" cy="10" r="2.2"/>',
        'folder' => '<path d="M4 7.5A1.5 1.5 0 0 1 5.5 6H10l2 2h6.5A1.5 1.5 0 0 1 20 9.5v8A1.5 1.5 0 0 1 18.5 19h-13A1.5 1.5 0 0 1 4 17.5z"/>',
        'move' => '<path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M10 6H6.5A2.5 2.5 0 0 0 4 8.5v9A2.5 2.5 0 0 0 6.5 20h9a2.5 2.5 0 0 0 2.5-2.5V14"/>',
        'boxes' => '<path d="M3.5 8 12 4.5 20.5 8 12 11.5 3.5 8z"/><path d="M3.5 8v7.5L12 19l8.5-3.5V8"/><path d="M12 11.5V19"/>',
        'robot' => '<rect x="6" y="8" width="12" height="10" rx="2"/><path d="M12 4.5v3.5"/><circle cx="9.5" cy="12.5" r="1"/><circle cx="14.5" cy="12.5" r="1"/><path d="M9.5 16h5"/>',
        'invoice' => '<path d="M7 3.5h10A1.5 1.5 0 0 1 18.5 5v15l-2.2-1.4L14 20l-2-1.4L10 20l-2.3-1.4L5.5 20V5A1.5 1.5 0 0 1 7 3.5z"/><path d="M9 8h6M9 11.5h6M9 15h3.5"/>',
        'shifts' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4M8 14h3M13 14h3M8 17h8"/>',
        'sticky' => '<path d="M7 4.5h8.5L19 8v11.5A1.5 1.5 0 0 1 17.5 21h-10A1.5 1.5 0 0 1 6 19.5v-13A2 2 0 0 1 7 4.5z"/><path d="M15 4.5V8h3.5M9 12h6M9 15.5h4"/>',
        'cake' => '<path d="M6 11h12v8H6z"/><path d="M6 14h12"/><path d="M9 11V8.5M12 11V7.5M15 11V8.5"/><path d="M4.5 19h15"/>',
        'share' => '<circle cx="18" cy="6" r="2.2"/><circle cx="6" cy="12" r="2.2"/><circle cx="18" cy="18" r="2.2"/><path d="m8.2 10.8 7.6-3.6M8.2 13.2l7.6 3.6"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'chevron-up' => '<path d="m18 15-6-6-6 6"/>',
        'whatsapp' => '<path d="M12 4.5a7.5 7.5 0 0 0-6.5 11.2L4.5 19.5l3.9-.9A7.5 7.5 0 1 0 12 4.5z"/><path d="M9.2 9.8c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .5.4l.7 1.7c.1.2 0 .4-.1.6l-.4.5c-.1.1-.1.3 0 .4.3.5.9 1.1 1.5 1.4.2.1.4.1.5 0l.6-.5c.2-.1.4-.1.6 0l1.5.8c.3.1.4.3.3.6-.2.7-1.1 1.2-1.8 1.1-1.7-.2-3.6-1.7-4.7-3.2-1-1.3-1.6-2.8-1.5-3.6.1-.5.5-1 1.1-1.2z"/>',
    ];
    $body = $paths[$name] ?? $paths['spark'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

function theme_choice(): string
{
    $value = $_COOKIE['fp_theme'] ?? '';
    return $value === 'dark' || $value === 'light' ? $value : '';
}

function banner_slot(string $position): void
{
    $banner = \App\Models\Banner::pick($position);
    if ($banner === null) {
        return;
    }
    \App\Models\Banner::track((int) $banner['id'], 'impression');
    $class = $position === 'auth_side' ? 'ad-slot ad-slot-side' : 'ad-slot';
    echo '<aside class="' . e($class) . '">';
    echo '<span class="ad-label">Pubblicità</span>';
    echo '<a href="/b/' . (int) $banner['id'] . '" target="_blank" rel="sponsored noopener">';
    echo '<img src="' . e((string) $banner['image_path']) . '" alt="' . e((string) $banner['alt_text']) . '">';
    echo '</a></aside>';
}
