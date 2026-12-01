<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class NewsletterEditorTest extends TestCase
{
    public function testNewsletterFormHasCodeViewToggle(): void
    {
        $html = (string) file_get_contents(dirname(__DIR__) . '/views/admin/newsletter.php');
        $this->assertStringContainsString('data-editor-modes', $html);
        $this->assertStringContainsString('data-editor-mode="code"', $html);
        $this->assertStringContainsString('data-page-code', $html);
        $this->assertStringContainsString('Codice', $html);
        $this->assertStringContainsString('Blocchi', $html);
        $this->assertStringContainsString('Anteprima', $html);
        $this->assertStringContainsString('tab=invio', $html);
        $this->assertStringContainsString('Elenco iscritti', $html);
        $this->assertStringContainsString('Storico invii', $html);

        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('data-page-code', $js);
        $this->assertStringContainsString("mode === 'code'", $js);
        $this->assertStringContainsString('Incolla HTML per vedere', $js);
    }
}
