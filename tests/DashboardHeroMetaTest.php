<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class DashboardHeroMetaTest extends TestCase
{
    public function testDashboardHeroExposesMetaHooks(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__) . '/views/app/dashboard.php');
        $this->assertStringContainsString('data-biz-hero-meta', $view);
        $this->assertStringContainsString('data-biz-clock', $view);
        $this->assertStringContainsString('data-biz-date', $view);
        $this->assertStringContainsString('data-biz-place', $view);
        $this->assertStringContainsString('data-biz-weather', $view);
        $this->assertStringContainsString('data-biz-weather-toggle', $view);
        $this->assertStringContainsString('data-biz-weather-panel', $view);
        $this->assertStringContainsString('aria-controls="biz-weather-forecast"', $view);
        $this->assertStringContainsString('aria-haspopup="dialog"', $view);
        $this->assertStringContainsString('Mostra previsioni meteo', $view);
        $this->assertStringContainsString('biz-hero-main', $view);
        $this->assertStringContainsString('Posizione…', $view);
        $localePos = strpos($view, 'data-biz-locale');
        $timePos = strpos($view, 'biz-hero-meta-time');
        $this->assertNotFalse($localePos);
        $this->assertNotFalse($timePos);
        $this->assertLessThan($timePos, $localePos);
        $this->assertStringContainsString('is-empty', $view);
        $this->assertMatchesRegularExpression('/<button[^>]*data-biz-weather-toggle/', $view);
    }

    public function testAppJsDefinesHeroMetaLogicAndCache(): void
    {
        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('initBizHeroMeta', $appJs);
        $this->assertStringContainsString('bizplan.hero.local.v1', $appJs);
        $this->assertStringContainsString('api.open-meteo.com', $appJs);
        $this->assertStringContainsString('api.bigdatacloud.net', $appJs);
        $this->assertStringContainsString('Posizione non disponibile', $appJs);
        $this->assertStringContainsString('navigator.geolocation', $appJs);
        $this->assertStringContainsString('biz-weather-icon', $appJs);
        $this->assertStringContainsString('fill="#ffc44d"', $appJs);
        $this->assertStringContainsString('fill="#ffe9a8"', $appJs);
        $this->assertStringContainsString('stroke="#2f7fd4"', $appJs);
        $this->assertStringContainsString('fill="#b9cce3"', $appJs);
        $this->assertStringContainsString('fill="#ffd24a"', $appJs);
        $this->assertStringContainsString('cloud-moon', $appJs);
        $this->assertStringContainsString("classList.add('is-empty')", $appJs);
        $this->assertStringContainsString("classList.remove('is-empty')", $appJs);
        $this->assertStringContainsString('daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max', $appJs);
        $this->assertStringContainsString('hourly=temperature_2m,weather_code,precipitation_probability,is_day', $appJs);
        $this->assertStringContainsString("WEEKDAY_IT = ['Dom', 'Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab']", $appJs);
        $this->assertStringContainsString('Previsioni non disponibili', $appJs);
        $this->assertStringContainsString("event.key === 'Escape'", $appJs);
        $this->assertStringContainsString('openForecastPanel', $appJs);
        $this->assertStringContainsString('normalizeDaily', $appJs);
        $this->assertStringContainsString('normalizeHourly', $appJs);
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('font-variant-numeric', $css);
        $this->assertStringContainsString('flex-direction: column', $css);
        $this->assertStringContainsString('.biz-hero-meta-weather.is-empty', $css);
        $this->assertStringContainsString('.biz-weather-panel', $css);
        $this->assertStringContainsString('.biz-weather-daily', $css);
        $this->assertStringContainsString('.biz-weather-hourly', $css);
        $this->assertStringContainsString('.biz-hero-meta-weather-btn', $css);
    }

    public function testCspAllowsWeatherAndCityEndpointsWithoutInlineScripts(): void
    {
        $headers = (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString('https://api.open-meteo.com', $headers);
        $this->assertStringContainsString('https://api.bigdatacloud.net', $headers);
        $this->assertStringContainsString('https://nominatim.openstreetmap.org', $headers);
        $this->assertStringContainsString("script-src 'self'", $headers);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $headers);
        $this->assertStringContainsString('geolocation=(self)', $headers);
        $this->assertStringContainsString('microphone=(self)', $headers);
    }

    public function testAppLayoutCacheBustsHeroAssets(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertMatchesRegularExpression('/app\.css\?v=\d+/', $layout);
        $this->assertMatchesRegularExpression('/app\.js\?v=\d+/', $layout);
        $this->assertGreaterThanOrEqual(133, (int) (preg_match('/app\.css\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('drop-shadow', $css);
        $this->assertStringContainsString('.biz-weather-icon', $css);
        $this->assertStringContainsString('width: 34px', $css);
        $this->assertStringContainsString('.biz-hero-meta-place', $css);
        $this->assertStringContainsString('font-size: 1rem', $css);
        $this->assertStringContainsString('.biz-weather-panel', $css);
        $this->assertStringContainsString('.cal-week', $css);
        $this->assertStringContainsString('.biz-everything-panel', $css);
        $this->assertStringContainsString('button.biz-hero-cta', $css);
        $this->assertStringNotContainsString(
            ".biz-everything {\n  position: relative;\n  min-width: 0;\n  /* Prima riga intera",
            $css
        );
        $this->assertDoesNotMatchRegularExpression(
            '/\.biz-everything\s*\{[^}]*grid-column:\s*1\s*\/\s*-1/',
            $css
        );
        $this->assertGreaterThanOrEqual(82, (int) (preg_match('/app\.js\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
    }

    public function testWeatherForecastPanelIsCspSafeAndLocalized(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__) . '/views/app/dashboard.php');
        $this->assertStringNotContainsString('onclick=', $view);
        $this->assertStringContainsString('id="biz-weather-forecast"', $view);
        $this->assertStringContainsString('role="dialog"', $view);

        $appJs = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('forecast_days=', $appJs);
        $this->assertStringContainsString('DAILY_LIMIT = 7', $appJs);
        $this->assertStringContainsString('HOURLY_LIMIT = 12', $appJs);
        $this->assertStringContainsString("dayName = index === 0 ? 'Oggi'", $appJs);
        $this->assertStringContainsString('navigator.onLine', $appJs);
        $this->assertStringContainsString('pointerdown', $appJs);
        $this->assertStringContainsString('daily:', $appJs);
        $this->assertStringContainsString('hourly:', $appJs);
        $this->assertStringContainsString('lat:', $appJs);
        $this->assertStringContainsString('lon:', $appJs);

        $headers = (string) file_get_contents(dirname(__DIR__) . '/app/Middleware/SecurityHeaders.php');
        $this->assertMatchesRegularExpression("/connect-src[^;]*https:\\/\\/api\\.open-meteo\\.com/", $headers);
    }

    public function testWeatherIconsExistInHelperSet(): void
    {
        $helpers = (string) file_get_contents(dirname(__DIR__) . '/app/helpers.php');
        foreach (['cloud', 'cloud-sun', 'cloud-rain', 'cloud-snow', 'cloud-fog', 'cloud-bolt', 'sun', 'moon'] as $name) {
            $this->assertStringContainsString("'" . $name . "' =>", $helpers);
        }
    }
}
