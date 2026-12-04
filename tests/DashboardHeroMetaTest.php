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
        $this->assertStringContainsString('biz-hero-main', $view);
        $this->assertStringContainsString('Posizione…', $view);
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
        $this->assertStringContainsString('font-variant-numeric', (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css'));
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
    }

    public function testAppLayoutCacheBustsHeroAssets(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertMatchesRegularExpression('/app\.css\?v=\d+/', $layout);
        $this->assertMatchesRegularExpression('/app\.js\?v=\d+/', $layout);
        $this->assertGreaterThanOrEqual(121, (int) (preg_match('/app\.css\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertMatchesRegularExpression('/\.biz-hero-meta-weather-ico \.btn-icon \{ width: 2[0-9]px/', $css);
        $this->assertGreaterThanOrEqual(72, (int) (preg_match('/app\.js\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
    }

    public function testWeatherIconsExistInHelperSet(): void
    {
        $helpers = (string) file_get_contents(dirname(__DIR__) . '/app/helpers.php');
        foreach (['cloud', 'cloud-sun', 'cloud-rain', 'cloud-snow', 'cloud-fog', 'cloud-bolt', 'sun', 'moon'] as $name) {
            $this->assertStringContainsString("'" . $name . "' =>", $helpers);
        }
    }
}
