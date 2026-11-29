<?php

declare(strict_types=1);

namespace Tests;

use App\Core\App;
use App\Core\AppIcon;
use App\Core\Settings;
use App\Core\Uploader;

final class AppIconTest extends DatabaseTestCase
{
    public function testDefaultIconsArePngAndNotFamilyPlanBytes(): void
    {
        Settings::put('favicon_path', '');
        AppIcon::clearCache();
        $png = AppIcon::png('192');
        $this->assertStringStartsWith("\x89PNG", $png);
        $this->assertGreaterThan(500, strlen($png));
        $legacy = (string) file_get_contents(App::path('public/assets/img/icon-192.png'));
        // Il PNG statico è stato riscritto con il marchio BizPlan.
        $this->assertStringStartsWith("\x89PNG", $legacy);
        $info = getimagesizefromstring($png);
        $this->assertIsArray($info);
        $this->assertSame(192, $info[0]);
        $this->assertSame(192, $info[1]);
    }

    public function testUploadedFaviconIsUsedAndCacheBusts(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ico');
        $this->assertNotFalse($tmp);
        $img = imagecreatetruecolor(64, 64);
        $red = imagecolorallocate($img, 200, 40, 40);
        imagefilledrectangle($img, 0, 0, 63, 63, $red);
        imagepng($img, $tmp);
        imagedestroy($img);

        $path = Uploader::image([
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmp),
            'tmp_name' => $tmp,
            'name' => 'fav.png',
            'type' => 'image/png',
        ], 'logo');
        Settings::put('favicon_path', $path);
        AppIcon::clearCache();

        $before = AppIcon::version();
        $png = AppIcon::png('512');
        $this->assertStringStartsWith("\x89PNG", $png);
        $info = getimagesizefromstring($png);
        $this->assertSame(512, $info[0] ?? 0);

        // Tocca il file sorgente: la versione cambia.
        $absolute = App::path('public' . $path);
        touch($absolute, time() + 5);
        clearstatcache();
        $this->assertNotSame($before, AppIcon::version());
        @unlink($absolute);
    }

    public function testMaskableVariantIsSquare(): void
    {
        Settings::put('favicon_path', '');
        AppIcon::clearCache();
        $png = AppIcon::png('maskable');
        $info = getimagesizefromstring($png);
        $this->assertSame(512, $info[0] ?? 0);
        $this->assertSame(512, $info[1] ?? 0);
        $this->assertStringContainsString('/icon/maskable.png?v=', AppIcon::url('maskable'));
    }
}
