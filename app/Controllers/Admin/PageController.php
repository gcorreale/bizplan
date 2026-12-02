<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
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
            'pages' => Page::listedForAdmin(),
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.page-form', [
            'title' => 'Nuova pagina',
            'page' => [
                'id' => 0,
                'title' => '',
                'slug' => '',
                'template_id' => 0,
                'excerpt' => '',
                'content' => '',
                'meta_title' => '',
                'meta_description' => '',
                'meta_keywords' => '',
                'is_published' => 1,
                'is_home' => 0,
                'menu_order' => Page::nextMenuOrder(),
            ],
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
        if ($this->slugTaken($slug)) {
            Session::flash('error', 'Slug già usato.');
            Response::redirect('/admin/pagine/nuovo');
        }
        $isHome = $request->bool('is_home');
        if ($isHome) {
            Database::execute('UPDATE pages SET is_home = 0');
        }
        $menuOrder = (int) $request->input('menu_order', Page::nextMenuOrder());
        $id = Page::create([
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
            'menu_order' => $menuOrder,
        ]);
        Session::flash('success', 'Pagina creata.');
        Response::redirect('/admin/pagine/' . $id);
    }

    public function edit(Request $request): void
    {
        $page = Page::find((int) $request->param('id'));
        if ($page === null) {
            Response::abort(404);
        }
        View::render('admin.page-form', [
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
        $slug = $this->slug($request->string('slug'));
        if ($this->slugTaken($slug, $id)) {
            Session::flash('error', 'Slug già usato.');
            Response::redirect('/admin/pagine/' . $id);
        }
        $isHome = $request->bool('is_home');
        if ($isHome) {
            Database::execute('UPDATE pages SET is_home = 0');
        }
        $menuOrder = (int) $request->input('menu_order', (int) ($page['menu_order'] ?? 0));
        Page::updateById($id, [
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
            'menu_order' => $menuOrder,
        ]);
        Session::flash('success', 'Pagina aggiornata.');
        Response::redirect('/admin/pagine/' . $id);
    }

    public function moveUp(Request $request): void
    {
        $this->move($request, 'up');
    }

    public function moveDown(Request $request): void
    {
        $this->move($request, 'down');
    }

    public function destroy(Request $request): void
    {
        Page::deleteById((int) $request->param('id'));
        Session::flash('success', 'Pagina eliminata.');
        Response::redirect('/admin/pagine');
    }

    private function move(Request $request, string $direction): void
    {
        $id = (int) $request->param('id');
        if (Page::find($id) === null) {
            Response::abort(404);
        }
        Page::move($id, $direction);
        Session::flash('success', 'Ordine menu aggiornato.');
        Response::redirect('/admin/pagine');
    }

    private function slug(string $value): string
    {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9\-]+/', '-', $value) ?? '';
        return trim($value, '-') ?: 'pagina';
    }

    public function upload(Request $request): void
    {
        $file = $request->file('file');
        $kind = $request->string('kind');
        try {
            if ($kind === 'image') {
                $url = Uploader::image($file ?? [], 'pages', 4194304);
            } elseif ($kind === 'video') {
                $url = Uploader::video($file ?? [], 'pages');
            } else {
                Response::json(['error' => 'Tipo di file non valido.'], 422);
            }
        } catch (\RuntimeException $exception) {
            Response::json(['error' => $exception->getMessage()], 422);
        }
        Response::json(['url' => $url]);
    }

    private function slugTaken(string $slug, int $exceptId = 0): bool
    {
        $row = Database::fetch('SELECT id FROM pages WHERE slug = ? AND id != ?', [$slug, $exceptId]);
        return $row !== null;
    }
}
