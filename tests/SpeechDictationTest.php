<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SpeechDictationTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__);
    }

    public function testAssistantMicUsesWebSpeechApiWithItalianAndGuards(): void
    {
        $js = (string) file_get_contents($this->root() . '/public/assets/js/app.js');

        $this->assertStringContainsString('window.SpeechRecognition || window.webkitSpeechRecognition', $js);
        $this->assertStringContainsString("recognition.lang = 'it-IT'", $js);
        $this->assertStringContainsString('recognition.interimResults = true', $js);
        $this->assertStringContainsString('recognition.continuous = true', $js);
        $this->assertStringContainsString('getUserMedia({ audio: true })', $js);
        $this->assertStringContainsString('isSecureContext', $js);

        foreach ([
            'not-allowed',
            'service-not-allowed',
            'no-speech',
            'audio-capture',
            'network',
            'language-not-supported',
        ] as $code) {
            $this->assertStringContainsString("'" . $code . "'", $js);
        }

        $this->assertStringContainsString('Firefox non supporta', $js);
        $this->assertStringContainsString('pagehide', $js);
        $this->assertStringContainsString('wantListen', $js);
        $this->assertStringContainsString('emptyRestarts', $js);
        $this->assertStringContainsString('InvalidStateError', $js);
        $this->assertStringNotContainsString('/app/assistente/trascrivi', $js);
        $this->assertStringNotContainsString('new MediaRecorder', $js);
    }

    public function testPermissionsPolicyAllowsMicrophoneSelf(): void
    {
        $headers = (string) file_get_contents($this->root() . '/app/Middleware/SecurityHeaders.php');
        $this->assertStringContainsString('microphone=(self)', $headers);
        $this->assertStringNotContainsString('microphone=()', $headers);
        $this->assertStringContainsString("script-src 'self'", $headers);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $headers);
    }

    public function testMicUiStatesAndWelcomeCopy(): void
    {
        $css = (string) file_get_contents($this->root() . '/public/assets/css/app.css');
        $this->assertStringContainsString('.ai-mic.is-listening', $css);
        $this->assertStringContainsString('.ai-mic.is-error', $css);
        $this->assertStringContainsString('.ai-mic.is-unsupported', $css);

        $partial = (string) file_get_contents($this->root() . '/views/partials/ai-assistant.php');
        $this->assertStringContainsString('data-ai-mic', $partial);
        $this->assertStringContainsString('Chrome/Edge/Safari', $partial);
        $this->assertStringNotContainsString('onclick=', $partial);
    }

    public function testAppAssetsCacheBustedForDictation(): void
    {
        $layout = (string) file_get_contents($this->root() . '/views/layouts/app.php');
        $this->assertGreaterThanOrEqual(132, (int) (preg_match('/app\.css\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
        $this->assertGreaterThanOrEqual(82, (int) (preg_match('/app\.js\?v=(\d+)/', $layout, $m) ? $m[1] : 0));
    }
}
