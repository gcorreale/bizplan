<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\PageTemplate;

final class TemplateController
{
    public function index(Request $request): void
    {
        View::render('admin.templates', [
            'title' => 'Template pagine',
            'templates' => PageTemplate::all(),
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.template-form', [
            'title' => 'Nuovo template',
            'template' => [
                'id' => 0,
                'name' => '',
                'slug' => '',
                'html' => '',
                'css' => '',
                'is_default' => 0,
            ],
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:80',
            'slug' => 'required|max:80',
            'html' => 'required',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $isDefault = $request->bool('is_default');
        if ($isDefault) {
            \App\Core\Database::execute('UPDATE page_templates SET is_default = 0');
        }
        $id = PageTemplate::create([
            'name' => $request->string('name'),
            'slug' => strtolower($request->string('slug')),
            'html' => (string) $request->input('html', ''),
            'css' => (string) $request->input('css', ''),
            'is_default' => $isDefault ? 1 : 0,
        ]);
        Session::flash('success', 'Template creato.');
        Response::redirect('/admin/template/' . $id);
    }

    public function edit(Request $request): void
    {
        $template = PageTemplate::find((int) $request->param('id'));
        if ($template === null) {
            Response::abort(404);
        }
        View::render('admin.template-form', [
            'title' => 'Modifica template',
            'template' => $template,
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $isDefault = $request->bool('is_default');
        if ($isDefault) {
            \App\Core\Database::execute('UPDATE page_templates SET is_default = 0');
        }
        PageTemplate::updateById($id, [
            'name' => $request->string('name'),
            'slug' => strtolower($request->string('slug')),
            'html' => (string) $request->input('html', ''),
            'css' => (string) $request->input('css', ''),
            'is_default' => $isDefault ? 1 : 0,
        ]);
        Session::flash('success', 'Template aggiornato.');
        Response::redirect('/admin/template/' . $id);
    }

    public function destroy(Request $request): void
    {
        PageTemplate::deleteById((int) $request->param('id'));
        Session::flash('success', 'Template eliminato.');
        Response::redirect('/admin/template');
    }
}
