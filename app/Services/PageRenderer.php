<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Settings;
use App\Core\View;
use App\Models\Page;
use App\Models\PageTemplate;

final class PageRenderer
{
    public static function render(array $page): string
    {
        $template = null;
        if (!empty($page['template_id'])) {
            $template = PageTemplate::find((int) $page['template_id']);
        }
        $html = $template['html'] ?? '<section class="page-simple"><div class="wrap prose"><h1>{{title}}</h1><div>{{content}}</div></div></section>';
        $css = $template['css'] ?? '';
        $map = [
            '{{title}}' => View::e($page['title'] ?? ''),
            '{{excerpt}}' => View::e($page['excerpt'] ?? ''),
            '{{content}}' => (string) ($page['content'] ?? ''),
            '{{site_name}}' => View::e(Settings::get('site_name', 'FamilyPlan')),
            '{{site_tagline}}' => View::e(Settings::get('site_tagline', '')),
        ];
        $body = strtr($html, $map);
        if (trim($css) !== '') {
            $body = '<style>' . $css . '</style>' . $body;
        }
        return $body;
    }

    public static function home(): ?array
    {
        return Page::home();
    }
}
