<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Core\View;
use App\Models\Page;
use App\Services\PageRenderer;

final class HomeController
{
    public function index(Request $request): void
    {
        $page = PageRenderer::home();
        if ($page === null) {
            View::render('public.home', [
                'title' => Settings::get('site_name', 'FamilyPlan'),
                'bodyHtml' => '',
            ]);
        }
        View::render('public.page', [
            'title' => $page['meta_title'] ?: $page['title'],
            'metaDescription' => $page['meta_description'] ?: Settings::get('seo_default_description'),
            'metaKeywords' => $page['meta_keywords'] ?: Settings::get('seo_default_keywords'),
            'bodyHtml' => PageRenderer::render($page),
            'page' => $page,
        ]);
    }

    public function show(Request $request): void
    {
        $slug = (string) $request->param('slug');
        if (in_array($slug, ['login', 'register', 'app', 'admin', 'robots.txt', 'sitemap.xml'], true)) {
            Response::abort(404);
        }
        $page = Page::publishedBySlug($slug);
        if ($page === null) {
            Response::abort(404);
        }
        View::render('public.page', [
            'title' => $page['meta_title'] ?: $page['title'],
            'metaDescription' => $page['meta_description'] ?: Settings::get('seo_default_description'),
            'metaKeywords' => $page['meta_keywords'] ?: Settings::get('seo_default_keywords'),
            'bodyHtml' => PageRenderer::render($page),
            'page' => $page,
        ]);
    }

    public function robots(Request $request): void
    {
        $robots = Settings::get('seo_robots', 'index,follow');
        $allow = str_contains(strtolower($robots), 'noindex') ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nAllow: /\nDisallow: /app\nDisallow: /admin\n\nSitemap: " . \App\Core\App::url('/sitemap.xml') . "\n";
        Response::text($allow, 'text/plain; charset=UTF-8');
    }

    public function sitemap(Request $request): void
    {
        $pages = Page::published();
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($pages as $page) {
            $loc = !empty($page['is_home']) ? \App\Core\App::url('/') : \App\Core\App::url('/' . $page['slug']);
            $xml .= '<url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc><changefreq>weekly</changefreq></url>';
        }
        $xml .= '</urlset>';
        Response::text($xml, 'application/xml; charset=UTF-8');
    }
}
