<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Page;
use App\Models\PageTemplate;

final class PageController
{
    public function index(Request $request): void
    {
        View::render('admin.pages', [
            'title' => 'Pagine',
            'pages' => Page::all(),
            'templates' => PageTemplate::all(),
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:160',
            'slug' => 'required|max:80',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $slug = $this->slug($request->string('slug'));
        if (Page::publishedBySlug($slug) || \App\Core\Database::fetch('SELECT id FROM pages WHERE slug = ?', [$slug])) {
            Session::flash('error', 'Slug già usato.');
            Response::redirect('/admin/pagine');
        }
        $isHome = $request->bool('is_home');
        if ($isHome) {
            \App\Core\Database::execute('UPDATE pages SET is_home = 0');
        }
        Page::create([
            'title' => $request->string('title'),
            'slug' => $slug,
            'template_id' => $request->int('template_id') ?: null,
            'excerpt' => $request->string('excerpt'),
            'content' => (string) $request->input('content', ''),
            'meta_title' => $request->string('meta_title'),
            'meta_description' => $request->string('meta_description'),
            'meta_keywords' => $request->string('meta_keywords'),
            'is_published' => $request->bool('is_published') ? 1 : 0,
            'is_home' => $isHome ? 1 : 0,
        ]);
        Session::flash('success', 'Pagina creata.');
        Response::redirect('/admin/pagine');
    }

    public function edit(Request $request): void
    {
        $page = Page::find((int) $request->param('id'));
        if ($page === null) {
            Response::abort(404);
        }
        View::render('admin.page-edit', [
            'title' => 'Modifica pagina',
            'page' => $page,
            'templates' => PageTemplate::all(),
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $page = Page::find($id);
        if ($page === null) {
            Response::abort(404);
        }
        $isHome = $request->bool('is_home');
        if ($isHome) {
            \App\Core\Database::execute('UPDATE pages SET is_home = 0');
        }
        Page::updateById($id, [
            'title' => $request->string('title'),
            'slug' => $this->slug($request->string('slug')),
            'template_id' => $request->int('template_id') ?: null,
            'excerpt' => $request->string('excerpt'),
            'content' => (string) $request->input('content', ''),
            'meta_title' => $request->string('meta_title'),
            'meta_description' => $request->string('meta_description'),
            'meta_keywords' => $request->string('meta_keywords'),
            'is_published' => $request->bool('is_published') ? 1 : 0,
            'is_home' => $isHome ? 1 : 0,
        ]);
        Session::flash('success', 'Pagina aggiornata.');
        Response::redirect('/admin/pagine/' . $id);
    }

    public function destroy(Request $request): void
    {
        Page::deleteById((int) $request->param('id'));
        Session::flash('success', 'Pagina eliminata.');
        Response::redirect('/admin/pagine');
    }

    private function slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9\-]+/', '-', $value) ?? '';
        return trim($value, '-') ?: 'pagina';
    }
}
