<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class DeadlineNotifyTest extends TestCase
{
    public function testLayoutAndScriptSupportBrowserAlerts(): void
    {
        $layout = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $this->assertStringContainsString('id="fp-deadline-alerts"', $layout);
        $this->assertStringContainsString('data-deadline-notify', $layout);
        $this->assertStringContainsString('data-deadline-notify-enable', $layout);
        $this->assertStringContainsString('data-deadline-sound-toggle', $layout);
        $this->assertStringContainsString('ogni 5 minuti', $layout);

        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('fp-deadline-alerts', $js);
        $this->assertStringContainsString('5 * 60 * 1000', $js);
        $this->assertStringContainsString('new Notification', $js);
        $this->assertStringContainsString('AudioContext', $js);
        $this->assertStringContainsString('bizplan-deadlines', $js);
        $this->assertStringContainsString('/icon/192.png', $js);
    }
}
