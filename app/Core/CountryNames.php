<?php

declare(strict_types=1);

namespace App\Core;

final class CountryNames
{
    /** @var array<string, string>|null */
    private static ?array $names = null;

    public static function label(string $code): string
    {
        $code = strtolower($code);
        if ($code === '' || $code === 'xx') {
            return 'Non disponibile';
        }
        $names = self::all();

        return $names[$code] ?? strtoupper($code);
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$names !== null) {
            return self::$names;
        }
        $file = App::path('database/geo/countries-it.json');
        $decoded = json_decode((string) file_get_contents($file), true);
        $raw = is_array($decoded['countries'] ?? null) ? $decoded['countries'] : [];
        $names = [];
        foreach ($raw as $code => $name) {
            if (is_array($name)) {
                $name = (string) ($name[0] ?? '');
            }
            $names[strtolower((string) $code)] = (string) $name;
        }
        self::$names = $names;

        return $names;
    }
}
