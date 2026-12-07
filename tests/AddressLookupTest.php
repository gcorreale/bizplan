<?php

declare(strict_types=1);

namespace Tests;

use App\Services\AddressLookup;
use PHPUnit\Framework\TestCase;

final class AddressLookupTest extends TestCase
{
    protected function tearDown(): void
    {
        AddressLookup::setHttpClient(null);
        parent::tearDown();
    }

    public function testNormalizesItalianAbbreviationsAndHouseNumbers(): void
    {
        $this->assertSame(
            'Via Dante, Piazza Duomo, Corso Italia, Viale Europa, Largo Augusto',
            AddressLookup::normalizeAbbreviations('V. Dante, P.zza Duomo, C.so Italia, V.le Europa, L.go Augusto')
        );
        $this->assertSame('12/A', AddressLookup::normalizeHouseNumber('n. 12/A'));
        $this->assertSame('12A', AddressLookup::alternateHouseNumber('12/A'));
        $this->assertSame('12/B', AddressLookup::alternateHouseNumber('12B'));
        $this->assertSame('00184', AddressLookup::normalizePostalCode('00184'));
        $this->assertSame('RM', AddressLookup::normalizeProvince('rm'));
    }

    public function testParsesRestrictiveFreeTextIntoParts(): void
    {
        $parts = AddressLookup::parseFreeText('Via Roma n. 12/A 00184 Roma (RM)');
        $this->assertSame('Via Roma', $parts['street']);
        $this->assertSame('12/A', $parts['number']);
        $this->assertSame('00184', $parts['postal_code']);
        $this->assertSame('Roma', $parts['city']);
        $this->assertSame('RM', $parts['province']);
        $this->assertSame('Via Roma 12/A, 00184 Roma, (RM)', AddressLookup::formatAddress($parts));
    }

    public function testParsesAbbreviatedCommaSeparatedAddress(): void
    {
        $parts = AddressLookup::parseFreeText('P.zza Navona 1, 00186 Roma');
        $this->assertSame('Piazza Navona', $parts['street']);
        $this->assertSame('1', $parts['number']);
        $this->assertSame('00186', $parts['postal_code']);
        $this->assertSame('Roma', $parts['city']);
    }

    public function testBuildQueryFallbacksAreProgressive(): void
    {
        $queries = AddressLookup::buildQueryFallbacks([
            'street' => 'Via Garibaldi',
            'number' => '12/A',
            'postal_code' => '20121',
            'city' => 'Milano',
            'province' => 'MI',
        ]);
        $this->assertNotEmpty($queries);
        $this->assertSame('Via Garibaldi 12/A', $queries[0]['street'] ?? null);
        $this->assertSame('20121', $queries[0]['postalcode'] ?? null);
        $this->assertSame('Milano', $queries[0]['city'] ?? null);
        $this->assertSame('Italia', $queries[0]['country'] ?? null);

        $encoded = array_map(static fn (array $q): string => json_encode($q, JSON_UNESCAPED_UNICODE) ?: '', $queries);
        $this->assertTrue((bool) preg_grep('/"street":"Via Garibaldi"/', $encoded), 'Deve esistere un fallback senza civico');
        $this->assertTrue((bool) preg_grep('/"q":"Via Garibaldi, Milano"/', $encoded), 'Deve esistere un fallback via+città');
    }

    public function testSearchUsesFallbacksUntilHit(): void
    {
        $calls = [];
        AddressLookup::setHttpClient(static function (string $url) use (&$calls): ?string {
            $calls[] = $url;
            if (str_contains($url, 'street=Via+Roma+12%2FA') && str_contains($url, 'postalcode=00184')) {
                return '[]';
            }
            if (str_contains($url, 'street=Via+Roma') && str_contains($url, 'city=Roma') && !str_contains($url, '12')) {
                return json_encode([[
                    'lat' => '41.9',
                    'lon' => '12.5',
                    'display_name' => 'Via Roma, Roma, Italia',
                    'address' => [
                        'road' => 'Via Roma',
                        'city' => 'Roma',
                        'postcode' => '00184',
                        'ISO3166-2-lvl6' => 'IT-RM',
                        'country_code' => 'it',
                    ],
                ]], JSON_THROW_ON_ERROR);
            }

            return '[]';
        });

        $result = AddressLookup::search([
            'street' => 'Via Roma',
            'number' => '12/A',
            'postal_code' => '00184',
            'city' => 'Roma',
            'province' => 'RM',
        ], false);

        $this->assertTrue($result['ok']);
        $this->assertSame(41.9, $result['lat']);
        $this->assertSame(12.5, $result['lon']);
        $this->assertSame('Via Roma', $result['parts']['street']);
        $this->assertSame('12/A', $result['parts']['number']);
        $this->assertSame('00184', $result['parts']['postal_code']);
        $this->assertSame('Roma', $result['parts']['city']);
        $this->assertSame('RM', $result['parts']['province']);
        $this->assertSame('Via Roma 12/A, 00184 Roma, (RM)', $result['address']);
        $this->assertGreaterThan(1, count($calls));
        $this->assertStringContainsString('countrycodes=it', $calls[0]);
    }

    public function testSearchReportsEmptyAndKeepsManualParts(): void
    {
        AddressLookup::setHttpClient(static fn (string $url): string => '[]');
        $result = AddressLookup::search([
            'q' => 'Via Inesistente 99999, Zzzville ZZ',
        ], false);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Nessun risultato', $result['message']);
        $this->assertStringContainsString('mappa', mb_strtolower($result['message']));
        $this->assertNull($result['lat']);
    }

    public function testSearchRequiresMinimumInput(): void
    {
        $result = AddressLookup::search([], false);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('almeno', mb_strtolower($result['message']));
    }

    public function testMapJsUsesServerGeocodeEndpoint(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('/app/rubrica/geocode', $js);
        $this->assertStringContainsString('data-contact-geocode-status', $js);
        $this->assertStringContainsString('data-contact-street', $js);
        $this->assertStringContainsString('data-contact-number', $js);
        $this->assertStringContainsString('data-contact-cap', $js);
        $this->assertStringContainsString('data-contact-city', $js);
        $this->assertStringContainsString('data-contact-province', $js);
        $this->assertStringContainsString('data-contact-locate-me', $js);
        $this->assertStringContainsString('data-contact-use-map-center', $js);
        $this->assertStringContainsString('data-contact-save-position', $js);
        $this->assertStringContainsString('data-contact-restore-map', $js);
        $this->assertStringContainsString('navigator.geolocation', $js);
        $this->assertStringContainsString('getCenter()', $js);
        $this->assertStringContainsString('draggable: true', $js);
        $this->assertStringContainsString('params.set(\'lat\'', $js);
        $this->assertStringContainsString('params.set(\'lon\'', $js);
        $this->assertStringNotContainsString(
            "nominatim.openstreetmap.org/search?format=json&limit=1&q=",
            $js
        );
    }

    public function testLeafletMarkerIconsUseExplicitSameOriginPaths(): void
    {
        $root = dirname(__DIR__);
        $images = $root . '/public/assets/vendor/leaflet/images';
        foreach (['marker-icon.png', 'marker-icon-2x.png', 'marker-shadow.png'] as $file) {
            $path = $images . '/' . $file;
            $this->assertFileExists($path);
            $this->assertGreaterThan(100, filesize($path));
        }

        $js = (string) file_get_contents($root . '/public/assets/js/app.js');
        $this->assertStringContainsString('L.Icon.Default.imagePath = LEAFLET_ICON_BASE', $js);
        $this->assertStringContainsString("LEAFLET_ICON_BASE = '/assets/vendor/leaflet/images/'", $js);
        $this->assertStringContainsString('window.L.icon({', $js);
        $this->assertStringContainsString("LEAFLET_ICON_BASE + 'marker-icon.png'", $js);
        $this->assertStringContainsString("LEAFLET_ICON_BASE + 'marker-icon-2x.png'", $js);
        $this->assertStringContainsString("LEAFLET_ICON_BASE + 'marker-shadow.png'", $js);
        $this->assertStringContainsString("draggable: true", $js);
        // Absolute iconUrl via Icon.Default.mergeOptions is doubled by Leaflet.
        $this->assertDoesNotMatchRegularExpression(
            '/Icon\.Default\.mergeOptions\(\s*\{\s*iconUrl:\s*base\s*\+\s*[\'"]marker-icon\.png[\'"]/',
            $js
        );

        $form = (string) file_get_contents($root . '/views/app/contact-form.php');
        $show = (string) file_get_contents($root . '/views/app/contact-show.php');
        foreach ([$form, $show] as $html) {
            $this->assertMatchesRegularExpression('#/assets/vendor/leaflet/leaflet\.css\?v=\d+#', $html);
            $this->assertMatchesRegularExpression('#/assets/vendor/leaflet/leaflet\.js\?v=\d+#', $html);
        }

        $csp = (string) file_get_contents($root . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString("img-src 'self'", $csp);
        $this->assertStringContainsString('tile.openstreetmap.org', $csp);
    }

    public function testContactFormExposesStructuredAddressFields(): void
    {
        $form = (string) file_get_contents(dirname(__DIR__) . '/views/app/contact-form.php');
        $this->assertStringContainsString('data-contact-geocode', $form);
        $this->assertStringContainsString('Cerca indirizzo', $form);
        $this->assertStringContainsString('name="address_street"', $form);
        $this->assertStringContainsString('name="address_number"', $form);
        $this->assertStringContainsString('name="postal_code"', $form);
        $this->assertStringContainsString('name="city"', $form);
        $this->assertStringContainsString('name="province"', $form);
        $this->assertStringContainsString('data-contact-geocode-status', $form);
        $this->assertStringContainsString('Usa la mia posizione', $form);
        $this->assertStringContainsString('Usa posizione corrente sulla mappa', $form);
        $this->assertStringContainsString('Salva posizione', $form);
        $this->assertStringContainsString('data-contact-locate-me', $form);
        $this->assertStringContainsString('data-contact-use-map-center', $form);
        $this->assertStringContainsString('data-contact-save-position', $form);
        $this->assertStringContainsString('data-contact-clear-map', $form);
        $this->assertStringContainsString('data-contact-restore-map', $form);
        $this->assertStringContainsString('data-contact-map-status', $form);
        $this->assertStringContainsString('data-contact-map-coords', $form);
    }

    public function testRouteRegistersGeocodeEndpoint(): void
    {
        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("/rubrica/geocode", $routes);
        $this->assertStringContainsString("'geocode'", $routes);
    }

    public function testReverseGeocodeMapsNominatimPayload(): void
    {
        AddressLookup::setHttpClient(static function (string $url): ?string {
            if (!str_contains($url, 'nominatim.openstreetmap.org/reverse')) {
                return '[]';
            }

            return json_encode([
                'lat' => '45.4642',
                'lon' => '9.1900',
                'display_name' => 'Piazza del Duomo, Milano, Lombardia, Italia',
                'address' => [
                    'road' => 'Piazza del Duomo',
                    'house_number' => '1',
                    'postcode' => '20121',
                    'city' => 'Milano',
                    'ISO3166-2-lvl6' => 'IT-MI',
                    'country_code' => 'it',
                ],
            ], JSON_THROW_ON_ERROR);
        });

        $result = AddressLookup::reverse(45.4642, 9.19);
        $this->assertTrue($result['ok']);
        $this->assertSame(45.4642, $result['lat']);
        $this->assertSame(9.19, $result['lon']);
        $this->assertSame('Piazza del Duomo', $result['parts']['street']);
        $this->assertSame('1', $result['parts']['number']);
        $this->assertSame('20121', $result['parts']['postal_code']);
        $this->assertSame('Milano', $result['parts']['city']);
        $this->assertSame('MI', $result['parts']['province']);
        $this->assertStringContainsString('Piazza del Duomo', $result['address']);
    }

    public function testReverseGeocodeRejectsInvalidCoordinates(): void
    {
        $result = AddressLookup::reverse(120.0, 9.0);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('non valide', mb_strtolower($result['message']));
        $this->assertNull($result['lat']);
    }
}
