<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Models\Banner;

final class BannerController
{
    public function index(Request $request): void
    {
        $position = $request->string('posizione');
        if (!isset(Banner::positions()[$position])) {
            $position = '';
        }
        View::render('admin.banners', [
            'title' => 'Banner',
            'banners' => Banner::withStats($position !== '' ? $position : null),
            'positions' => Banner::positionStats(),
            'filter' => $position,
        ], 'admin');
    }

    public function create(Request $request): void
    {
        View::render('admin.banner-form', [
            'title' => 'Nuovo banner',
            'banner' => [
                'id' => 0,
                'name' => '',
                'position' => 'public_top',
                'image_path' => '',
                'target_url' => '',
                'alt_text' => '',
                'is_active' => 1,
                'starts_at' => '',
                'ends_at' => '',
            ],
            'positions' => Banner::positions(),
            'daily' => [],
        ], 'admin');
    }

    public function store(Request $request): void
    {
        $data = $this->payload($request);
        if ($data === null) {
            Response::redirect('/admin/banner/nuovo');
        }
        $file = $request->file('image');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Carica l\'immagine del banner.');
            Response::redirect('/admin/banner/nuovo');
        }
        try {
            $data['image_path'] = Uploader::image($file, 'banners');
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/admin/banner/nuovo');
        }
        $id = Banner::create($data);
        Session::flash('success', 'Banner creato.');
        Response::redirect('/admin/banner/' . $id);
    }

    public function edit(Request $request): void
    {
        $banner = Banner::find((int) $request->param('id'));
        if ($banner === null) {
            Response::abort(404);
        }
        $stats = Banner::withStats();
        $row = null;
        foreach ($stats as $item) {
            if ((int) $item['id'] === (int) $banner['id']) {
                $row = $item;
                break;
            }
        }
        View::render('admin.banner-form', [
            'title' => 'Modifica banner',
            'banner' => $row ?? $banner,
            'positions' => Banner::positions(),
            'daily' => Banner::daily((int) $banner['id']),
        ], 'admin');
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $banner = Banner::find($id);
        if ($banner === null) {
            Response::abort(404);
        }
        $data = $this->payload($request);
        if ($data === null) {
            Response::redirect('/admin/banner/' . $id);
        }
        $file = $request->file('image');
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            try {
                $data['image_path'] = Uploader::image($file, 'banners');
            } catch (\RuntimeException $exception) {
                Session::flash('error', $exception->getMessage());
                Response::redirect('/admin/banner/' . $id);
            }
        }
        Banner::updateById($id, $data);
        Session::flash('success', 'Banner aggiornato.');
        Response::redirect('/admin/banner/' . $id);
    }

    public function destroy(Request $request): void
    {
        Banner::deleteById((int) $request->param('id'));
        Session::flash('success', 'Banner eliminato.');
        Response::redirect('/admin/banner');
    }

    /** @return array<string, mixed>|null */
    private function payload(Request $request): ?array
    {
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:120',
            'target_url' => 'required|max:500',
            'alt_text' => 'max:180',
        ]);
        $position = $request->string('position');
        if (!isset(Banner::positions()[$position])) {
            $errors['position'] = 'Scegli una posizione.';
        }
        $url = trim($request->string('target_url'));
        if ($url !== '' && !Banner::urlAllowed($url)) {
            $errors['target_url'] = 'Usa un indirizzo http(s) oppure un percorso interno che inizia con /.';
        }
        $start = $this->day($request->string('starts_at'));
        $end = $this->day($request->string('ends_at'));
        if ($request->string('starts_at') !== '' && $start === null) {
            $errors['starts_at'] = 'Data non valida.';
        }
        if ($request->string('ends_at') !== '' && $end === null) {
            $errors['ends_at'] = 'Data non valida.';
        }
        if ($start !== null && $end !== null && $end < $start) {
            $errors['ends_at'] = 'La fine è prima dell\'inizio.';
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        return [
            'name' => $request->string('name'),
            'position' => $position,
            'target_url' => $url,
            'alt_text' => $request->string('alt_text'),
            'is_active' => $request->bool('is_active') ? 1 : 0,
            'starts_at' => $start,
            'ends_at' => $end,
        ];
    }

    private function day(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }
        return $value;
    }
}
