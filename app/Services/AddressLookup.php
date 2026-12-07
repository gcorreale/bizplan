<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Normalizza indirizzi italiani e interroga Nominatim con fallback progressivo.
 * Nessuna chiave a pagamento: usa solo nominatim.openstreetmap.org.
 */
final class AddressLookup
{
    public const USER_AGENT = 'BizPlan/1.0 (https://github.com/gcorreale/bizplan; rubrica geocode)';

    /** @var callable|null */
    private static $httpClient = null;

    /** @param callable(string):(?string)|null $client */
    public static function setHttpClient(?callable $client): void
    {
        self::$httpClient = $client;
    }

    /**
     * @return array{
     *   street:string,number:string,postal_code:string,city:string,province:string
     * }
     */
    public static function emptyParts(): array
    {
        return [
            'street' => '',
            'number' => '',
            'postal_code' => '',
            'city' => '',
            'province' => '',
        ];
    }

    /**
     * @param array{
     *   street?:string,number?:string,postal_code?:string,city?:string,province?:string,q?:string
     * } $input
     * @return array{
     *   street:string,number:string,postal_code:string,city:string,province:string
     * }
     */
    public static function partsFromInput(array $input): array
    {
        $parts = self::emptyParts();
        $parts['street'] = self::normalizeStreet(trim((string) ($input['street'] ?? '')));
        $parts['number'] = self::normalizeHouseNumber(trim((string) ($input['number'] ?? '')));
        $parts['postal_code'] = self::normalizePostalCode(trim((string) ($input['postal_code'] ?? '')));
        $parts['city'] = self::collapseSpaces(trim((string) ($input['city'] ?? '')));
        $parts['province'] = self::normalizeProvince(trim((string) ($input['province'] ?? '')));

        $q = trim((string) ($input['q'] ?? ''));
        if ($q !== '' && $parts['street'] === '' && $parts['city'] === '' && $parts['postal_code'] === '') {
            $parts = self::parseFreeText($q);
        } elseif ($q !== '' && $parts['street'] === '') {
            $fromQ = self::parseFreeText($q);
            foreach (['street', 'number', 'postal_code', 'city', 'province'] as $key) {
                if ($parts[$key] === '' && $fromQ[$key] !== '') {
                    $parts[$key] = $fromQ[$key];
                }
            }
        }

        if ($parts['street'] !== '' && $parts['number'] === '') {
            $split = self::splitStreetAndNumber($parts['street']);
            $parts['street'] = $split['street'];
            $parts['number'] = $split['number'];
        }

        return $parts;
    }

    /**
     * @return array{
     *   street:string,number:string,postal_code:string,city:string,province:string
     * }
     */
    public static function parseFreeText(string $raw): array
    {
        $parts = self::emptyParts();
        $text = self::collapseSpaces(trim($raw));
        if ($text === '') {
            return $parts;
        }

        $text = self::normalizeAbbreviations($text);
        $text = preg_replace('/\bn(?:umer[oa]|r\.?|°)?\s*[.:]?\s*(?=\d)/iu', '', $text) ?? $text;
        $text = self::collapseSpaces($text);

        if (preg_match('/\(([A-Za-z]{2})\)\s*$/u', $text, $m) === 1) {
            $parts['province'] = self::normalizeProvince($m[1]);
            $text = self::collapseSpaces(substr($text, 0, -strlen($m[0])));
        } elseif (preg_match('/\b([A-Z]{2})\s*$/u', $text, $m) === 1) {
            $before = self::collapseSpaces(substr($text, 0, -strlen($m[0])));
            if (preg_match('/\b\d{5}\b/u', $before) === 1 || str_contains($before, ',')) {
                $parts['province'] = self::normalizeProvince($m[1]);
                $text = $before;
            }
        }

        if (preg_match('/\b(\d{5})\b/u', $text, $m) === 1) {
            $parts['postal_code'] = $m[1];
            $text = self::collapseSpaces(str_replace($m[1], ',', $text));
        }

        $chunks = array_values(array_filter(array_map(
            static fn (string $c): string => self::collapseSpaces($c),
            preg_split('/[,;]+/u', $text) ?: [$text]
        ), static fn (string $c): bool => $c !== ''));

        if ($chunks === []) {
            return $parts;
        }

        if (count($chunks) === 1) {
            // "Via Roma 12/A Roma" dopo aver tolto CAP/provincia.
            $single = $chunks[0];
            if (preg_match('/^(.*?)[, ]+(\d+[\/A-Za-z]*)\s+([A-Za-zÀ-ÖØ-öø-ÿ\'’.\- ]{2,})$/u', $single, $m) === 1) {
                $parts['street'] = self::normalizeStreet($m[1]);
                $parts['number'] = self::normalizeHouseNumber($m[2]);
                $parts['city'] = self::collapseSpaces($m[3]);
            } else {
                $split = self::splitStreetAndNumber($single);
                $parts['street'] = self::normalizeStreet($split['street']);
                $parts['number'] = self::normalizeHouseNumber($split['number']);
            }

            return $parts;
        }

        $streetChunk = array_shift($chunks) ?? '';
        $cityChunk = array_pop($chunks) ?? '';
        $split = self::splitStreetAndNumber($streetChunk);
        $parts['street'] = self::normalizeStreet($split['street']);
        $parts['number'] = self::normalizeHouseNumber($split['number']);
        $parts['city'] = self::collapseSpaces(preg_replace('/\b\d{5}\b/u', '', $cityChunk) ?? $cityChunk);

        // Se la "città" è in realtà solo una sigla già gestita, lascia vuoto.
        if ($parts['city'] !== '' && self::normalizeProvince($parts['city']) === $parts['city'] && mb_strlen($parts['city']) === 2 && $parts['province'] === $parts['city']) {
            $parts['city'] = '';
        }

        return $parts;
    }

    /**
     * @param array{
     *   street?:string,number?:string,postal_code?:string,city?:string,province?:string
     * } $parts
     * @return list<array{q?:string,street?:string,city?:string,postalcode?:string,county?:string,country?:string}>
     */
    public static function buildQueryFallbacks(array $parts): array
    {
        $street = self::normalizeStreet(trim((string) ($parts['street'] ?? '')));
        $number = self::normalizeHouseNumber(trim((string) ($parts['number'] ?? '')));
        $cap = self::normalizePostalCode(trim((string) ($parts['postal_code'] ?? '')));
        $city = self::collapseSpaces(trim((string) ($parts['city'] ?? '')));
        $province = self::normalizeProvince(trim((string) ($parts['province'] ?? '')));

        $streetWithNumber = self::collapseSpaces($street . ($number !== '' ? ' ' . $number : ''));
        $numberAlt = $number !== '' ? self::alternateHouseNumber($number) : '';
        $streetWithNumberAlt = ($numberAlt !== '' && $numberAlt !== $number)
            ? self::collapseSpaces($street . ' ' . $numberAlt)
            : '';

        $queries = [];
        $push = static function (array $query) use (&$queries): void {
            $normalized = [];
            foreach ($query as $key => $value) {
                $value = self::collapseSpaces((string) $value);
                if ($value !== '') {
                    $normalized[$key] = $value;
                }
            }
            if ($normalized === []) {
                return;
            }
            $normalized['country'] = 'Italia';
            foreach ($queries as $existing) {
                if ($existing === $normalized) {
                    return;
                }
            }
            $queries[] = $normalized;
        };

        // 1) Completa (street strutturato + CAP + città + provincia)
        if ($streetWithNumber !== '' && ($city !== '' || $cap !== '')) {
            $push([
                'street' => $streetWithNumber,
                'city' => $city,
                'postalcode' => $cap,
                'county' => $province,
            ]);
        }
        if ($streetWithNumberAlt !== '' && ($city !== '' || $cap !== '')) {
            $push([
                'street' => $streetWithNumberAlt,
                'city' => $city,
                'postalcode' => $cap,
                'county' => $province,
            ]);
        }

        // 2) Senza civico
        if ($street !== '' && ($city !== '' || $cap !== '')) {
            $push([
                'street' => $street,
                'city' => $city,
                'postalcode' => $cap,
                'county' => $province,
            ]);
        }

        // 3) Solo via + città (+ provincia)
        if ($streetWithNumber !== '' && $city !== '') {
            $push([
                'street' => $streetWithNumber,
                'city' => $city,
                'county' => $province,
            ]);
        }
        if ($street !== '' && $city !== '') {
            $push([
                'street' => $street,
                'city' => $city,
                'county' => $province,
            ]);
        }

        // 4) Via + CAP
        if ($street !== '' && $cap !== '') {
            $push([
                'street' => $street,
                'postalcode' => $cap,
                'city' => $city,
            ]);
        }

        // 5) Query libera progressiva
        $freeBits = [];
        if ($streetWithNumber !== '') {
            $freeBits[] = $streetWithNumber;
        } elseif ($street !== '') {
            $freeBits[] = $street;
        }
        if ($cap !== '') {
            $freeBits[] = $cap;
        }
        if ($city !== '') {
            $freeBits[] = $city;
        }
        if ($province !== '') {
            $freeBits[] = $province;
        }
        if ($freeBits !== []) {
            $push(['q' => implode(', ', $freeBits)]);
        }
        if ($street !== '' && $city !== '') {
            $push(['q' => $street . ', ' . $city]);
        }
        if ($streetWithNumber !== '' && $city !== '') {
            $push(['q' => $streetWithNumber . ', ' . $city . ', Italia']);
        }
        if ($cap !== '' && $city !== '') {
            $push(['q' => $cap . ' ' . $city . ', Italia']);
        }

        return $queries;
    }

    /**
     * @param array{
     *   street?:string,number?:string,postal_code?:string,city?:string,province?:string,q?:string
     * } $input
     * @return array{
     *   ok:bool,
     *   message:string,
     *   lat:?float,
     *   lon:?float,
     *   display_name:string,
     *   query_used:string,
     *   parts:array{street:string,number:string,postal_code:string,city:string,province:string},
     *   address:string
     * }
     */
    public static function search(array $input, bool $throttle = true): array
    {
        $parts = self::partsFromInput($input);
        $hasSignal = $parts['street'] !== '' || $parts['city'] !== '' || $parts['postal_code'] !== ''
            || trim((string) ($input['q'] ?? '')) !== '';
        if (!$hasSignal) {
            return self::result(false, 'Inserisci almeno via e città, oppure un indirizzo completo.', $parts);
        }

        $queries = self::buildQueryFallbacks($parts);
        if ($queries === [] && trim((string) ($input['q'] ?? '')) !== '') {
            $queries[] = [
                'q' => self::normalizeAbbreviations(trim((string) $input['q'])),
                'country' => 'Italia',
            ];
        }
        if ($queries === []) {
            return self::result(false, 'Indirizzo troppo incompleto per la ricerca.', $parts);
        }

        $lastError = '';
        $tried = 0;
        foreach ($queries as $query) {
            if ($throttle && $tried > 0) {
                usleep(1_100_000);
            }
            $tried++;
            $rows = self::nominatimSearch($query);
            if ($rows === null) {
                $lastError = 'Servizio di geocoding non raggiungibile o temporaneamente limitato.';
                continue;
            }
            if ($rows === []) {
                continue;
            }
            $best = self::pickBest($rows, $parts);
            if ($best === null) {
                continue;
            }
            $mapped = self::mapNominatimAddress(is_array($best['address'] ?? null) ? $best['address'] : []);
            $filled = self::mergeParts($parts, $mapped);
            if ($filled['number'] === '' && $parts['number'] !== '') {
                $filled['number'] = $parts['number'];
            }
            $lat = isset($best['lat']) && is_numeric($best['lat']) ? (float) $best['lat'] : null;
            $lon = isset($best['lon']) && is_numeric($best['lon']) ? (float) $best['lon'] : null;
            if ($lat === null || $lon === null) {
                continue;
            }

            return [
                'ok' => true,
                'message' => 'Indirizzo trovato.',
                'lat' => $lat,
                'lon' => $lon,
                'display_name' => (string) ($best['display_name'] ?? ''),
                'query_used' => self::describeQuery($query),
                'parts' => $filled,
                'address' => self::formatAddress($filled),
            ];
        }

        if ($lastError !== '') {
            return self::result(false, $lastError . ' Puoi fissare il punto sulla mappa manualmente.', $parts);
        }

        return self::result(
            false,
            'Nessun risultato. Prova a semplificare (via e città), controlla abbreviazioni oppure tocca la mappa per inserire il punto a mano.',
            $parts
        );
    }

    /**
     * @param array{street:string,number:string,postal_code:string,city:string,province:string} $parts
     */
    public static function formatAddress(array $parts): string
    {
        $line = self::collapseSpaces(trim($parts['street'] ?? '') . (trim((string) ($parts['number'] ?? '')) !== '' ? ' ' . trim((string) $parts['number']) : ''));
        $capCity = self::collapseSpaces(trim((string) ($parts['postal_code'] ?? '')) . ' ' . trim((string) ($parts['city'] ?? '')));
        $province = self::normalizeProvince(trim((string) ($parts['province'] ?? '')));
        $bits = [];
        if ($line !== '') {
            $bits[] = $line;
        }
        if ($capCity !== '') {
            $bits[] = $capCity;
        }
        if ($province !== '') {
            $bits[] = '(' . $province . ')';
        }

        return implode(', ', $bits);
    }

    public static function normalizeAbbreviations(string $text): string
    {
        $text = self::collapseSpaces($text);
        $replacements = [
            '/\bP\.?\s*zza\b/iu' => 'Piazza',
            '/\bP\.?\s*za\b/iu' => 'Piazza',
            '/\bP\.?\s*zz\.?\b/iu' => 'Piazza',
            '/\bC\.?\s*so\b/iu' => 'Corso',
            '/\bV\.?\s*le\b/iu' => 'Viale',
            '/\bV\.?\s*lo\b/iu' => 'Vicolo',
            '/\bL\.?\s*go\b/iu' => 'Largo',
            '/\bP\.?\s*zza\.?\b/iu' => 'Piazza',
            '/\bStr\.?\b/iu' => 'Strada',
            '/\bLoc\.?\b/iu' => 'Località',
            '/\bContr\.?\b/iu' => 'Contrada',
            '/\bTrav\.?\b/iu' => 'Traversa',
            // "V." solo se seguito da nome via (evita di toccare iniziali isolate a fine stringa)
            '/\bV\.\s+(?=[A-Za-zÀ-ÖØ-öø-ÿ])/u' => 'Via ',
        ];
        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return self::collapseSpaces($text);
    }

    public static function normalizeStreet(string $street): string
    {
        return self::normalizeAbbreviations(self::collapseSpaces($street));
    }

    public static function normalizeHouseNumber(string $number): string
    {
        $number = self::collapseSpaces($number);
        $number = preg_replace('/^(?:n\.?|n°|nr\.?|num\.?)\s*/iu', '', $number) ?? $number;
        $number = str_replace([' ', '.'], '', $number);

        return $number;
    }

    public static function alternateHouseNumber(string $number): string
    {
        $number = self::normalizeHouseNumber($number);
        if (str_contains($number, '/')) {
            return str_replace('/', '', $number);
        }
        if (preg_match('/^(\d+)([A-Za-z]+)$/u', $number, $m) === 1) {
            return $m[1] . '/' . strtoupper($m[2]);
        }

        return $number;
    }

    public static function normalizePostalCode(string $cap): string
    {
        $cap = preg_replace('/\D+/', '', $cap) ?? '';

        return strlen($cap) === 5 ? $cap : (strlen($cap) > 5 ? substr($cap, 0, 5) : $cap);
    }

    public static function normalizeProvince(string $province): string
    {
        $province = strtoupper(self::collapseSpaces($province));
        $province = preg_replace('/[^A-Z]/', '', $province) ?? '';

        return strlen($province) === 2 ? $province : (strlen($province) > 2 ? substr($province, 0, 2) : $province);
    }

    /**
     * @return array{street:string,number:string}
     */
    public static function splitStreetAndNumber(string $chunk): array
    {
        $chunk = self::normalizeAbbreviations(self::collapseSpaces($chunk));
        $chunk = preg_replace('/\bn(?:umer[oa]|r\.?|°)?\s*[.:]?\s*(?=\d)/iu', '', $chunk) ?? $chunk;
        $chunk = self::collapseSpaces($chunk);
        if (preg_match('/^(.*?)[, ]+(\d+[\/A-Za-z]*)$/u', $chunk, $m) === 1) {
            return [
                'street' => self::collapseSpaces($m[1]),
                'number' => self::normalizeHouseNumber($m[2]),
            ];
        }
        if (preg_match('/^(.*\D)\s+(\d+[\/A-Za-z]*)$/u', $chunk, $m) === 1) {
            return [
                'street' => self::collapseSpaces($m[1]),
                'number' => self::normalizeHouseNumber($m[2]),
            ];
        }

        return ['street' => $chunk, 'number' => ''];
    }

    /**
     * @param array<string, mixed> $address
     * @return array{street:string,number:string,postal_code:string,city:string,province:string}
     */
    public static function mapNominatimAddress(array $address): array
    {
        $parts = self::emptyParts();
        $parts['street'] = self::normalizeStreet((string) ($address['road'] ?? $address['pedestrian'] ?? $address['square'] ?? $address['footway'] ?? ''));
        $parts['number'] = self::normalizeHouseNumber((string) ($address['house_number'] ?? ''));
        $parts['postal_code'] = self::normalizePostalCode((string) ($address['postcode'] ?? ''));
        $city = (string) ($address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? $address['hamlet'] ?? '');
        $parts['city'] = self::collapseSpaces($city);
        $iso = (string) ($address['ISO3166-2-lvl6'] ?? '');
        if (preg_match('/^IT-([A-Z]{2})$/', $iso, $m) === 1) {
            $parts['province'] = $m[1];
        } else {
            $parts['province'] = self::normalizeProvince((string) ($address['county'] ?? ''));
            if (strlen($parts['province']) !== 2) {
                $parts['province'] = '';
            }
        }

        return $parts;
    }

    /**
     * @param array{street:string,number:string,postal_code:string,city:string,province:string} $base
     * @param array{street:string,number:string,postal_code:string,city:string,province:string} $mapped
     * @return array{street:string,number:string,postal_code:string,city:string,province:string}
     */
    public static function mergeParts(array $base, array $mapped): array
    {
        $out = $base;
        foreach (['street', 'number', 'postal_code', 'city', 'province'] as $key) {
            if ($mapped[$key] !== '') {
                $out[$key] = $mapped[$key];
            }
        }

        return $out;
    }

    /**
     * Reverse geocode: da coordinate a indirizzo strutturato (Nominatim).
     *
     * @return array{
     *   ok:bool,
     *   message:string,
     *   lat:?float,
     *   lon:?float,
     *   display_name:string,
     *   query_used:string,
     *   parts:array{street:string,number:string,postal_code:string,city:string,province:string},
     *   address:string
     * }
     */
    public static function reverse(float $lat, float $lon): array
    {
        $parts = self::emptyParts();
        if ($lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
            return self::result(false, 'Coordinate non valide.', $parts);
        }

        $params = [
            'format' => 'jsonv2',
            'lat' => sprintf('%.7F', $lat),
            'lon' => sprintf('%.7F', $lon),
            'addressdetails' => '1',
            'zoom' => '18',
        ];
        $url = 'https://nominatim.openstreetmap.org/reverse?' . http_build_query($params);
        $raw = self::httpGet($url);
        if ($raw === null) {
            return self::result(false, 'Servizio di reverse geocoding non raggiungibile. La posizione resta sulle coordinate.', $parts);
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || isset($decoded['error'])) {
            $msg = is_array($decoded) && isset($decoded['error'])
                ? (string) $decoded['error']
                : 'Nessun indirizzo trovato per queste coordinate.';

            return self::result(false, $msg, $parts);
        }

        $mapped = self::mapNominatimAddress(is_array($decoded['address'] ?? null) ? $decoded['address'] : []);
        $display = (string) ($decoded['display_name'] ?? '');

        return [
            'ok' => true,
            'message' => 'Indirizzo ricavato dalle coordinate.',
            'lat' => $lat,
            'lon' => $lon,
            'display_name' => $display,
            'query_used' => $lat . ',' . $lon,
            'parts' => $mapped,
            'address' => self::formatAddress($mapped) !== '' ? self::formatAddress($mapped) : $display,
        ];
    }

    /**
     * @param array<string, string> $query
     * @return list<array<string, mixed>>|null null = transport/HTTP error
     */
    public static function nominatimSearch(array $query): ?array
    {
        $params = [
            'format' => 'jsonv2',
            'addressdetails' => '1',
            'limit' => '5',
            'countrycodes' => 'it',
        ];
        foreach (['q', 'street', 'city', 'postalcode', 'county', 'country', 'state'] as $key) {
            if (!empty($query[$key])) {
                $params[$key] = (string) $query[$key];
            }
        }
        $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query($params);
        $raw = self::httpGet($url);
        if ($raw === null) {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }

        /** @var list<array<string, mixed>> $decoded */
        return array_values(array_filter($decoded, static fn ($row): bool => is_array($row)));
    }

    private static function httpGet(string $url): ?string
    {
        if (self::$httpClient !== null) {
            $result = (self::$httpClient)($url);

            return is_string($result) ? $result : null;
        }

        if (!function_exists('curl_init')) {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'GET',
                    'header' => "Accept: application/json\r\nUser-Agent: " . self::USER_AGENT . "\r\nAccept-Language: it\r\n",
                    'timeout' => 8,
                ],
            ]);
            $raw = @file_get_contents($url, false, $ctx);

            return is_string($raw) ? $raw : null;
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Accept-Language: it',
                'User-Agent: ' . self::USER_AGENT,
            ],
        ]);
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($raw) || $raw === '' || $code >= 400) {
            return null;
        }

        return $raw;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array{street:string,number:string,postal_code:string,city:string,province:string} $parts
     * @return array<string, mixed>|null
     */
    private static function pickBest(array $rows, array $parts): ?array
    {
        $best = null;
        $bestScore = -1;
        foreach ($rows as $row) {
            $score = 0;
            $address = is_array($row['address'] ?? null) ? $row['address'] : [];
            $mapped = self::mapNominatimAddress($address);
            $display = mb_strtolower((string) ($row['display_name'] ?? ''));
            if ($parts['city'] !== '' && (mb_stripos($mapped['city'], $parts['city']) !== false || mb_stripos($display, mb_strtolower($parts['city'])) !== false)) {
                $score += 5;
            }
            if ($parts['postal_code'] !== '' && $mapped['postal_code'] === $parts['postal_code']) {
                $score += 4;
            }
            if ($parts['street'] !== '' && mb_stripos($mapped['street'], $parts['street']) !== false) {
                $score += 3;
            }
            if ($parts['number'] !== '' && mb_strtolower($mapped['number']) === mb_strtolower($parts['number'])) {
                $score += 2;
            }
            if (($row['addresstype'] ?? '') === 'building' || ($row['class'] ?? '') === 'building') {
                $score += 1;
            }
            if (($row['country_code'] ?? ($address['country_code'] ?? '')) === 'it') {
                $score += 1;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $row;
            }
        }

        return $best;
    }

    /**
     * @param array{street:string,number:string,postal_code:string,city:string,province:string} $parts
     * @return array{
     *   ok:bool,message:string,lat:?float,lon:?float,display_name:string,query_used:string,
     *   parts:array{street:string,number:string,postal_code:string,city:string,province:string},
     *   address:string
     * }
     */
    private static function result(bool $ok, string $message, array $parts): array
    {
        return [
            'ok' => $ok,
            'message' => $message,
            'lat' => null,
            'lon' => null,
            'display_name' => '',
            'query_used' => '',
            'parts' => $parts,
            'address' => self::formatAddress($parts),
        ];
    }

    /** @param array<string, string> $query */
    private static function describeQuery(array $query): string
    {
        if (!empty($query['q'])) {
            return (string) $query['q'];
        }
        $bits = [];
        foreach (['street', 'postalcode', 'city', 'county'] as $key) {
            if (!empty($query[$key])) {
                $bits[] = (string) $query[$key];
            }
        }

        return implode(', ', $bits);
    }

    private static function collapseSpaces(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}
