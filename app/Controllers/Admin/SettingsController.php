<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Uploader;
use App\Core\View;

final class SettingsController
{
    public function general(Request $request): void
    {
        View::render('admin.settings', ['title' => 'Impostazioni generali'], 'admin');
    }

    public function saveGeneral(Request $request): void
    {
        Settings::putMany([
            'site_name' => $request->string('site_name', 'FamilyPlan'),
            'site_tagline' => $request->string('site_tagline'),
            'contact_email' => $request->string('contact_email'),
            'timezone' => $request->string('timezone', 'Europe/Rome'),
            'registration_open' => $request->bool('registration_open') ? '1' : '0',
            'force_2fa' => $request->bool('force_2fa') ? '1' : '0',
            'maintenance' => $request->bool('maintenance') ? '1' : '0',
            'analytics_enabled' => $request->bool('analytics_enabled') ? '1' : '0',
        ]);
        $logo = $request->file('logo');
        if ($logo && ($logo['error'] ?? 1) === UPLOAD_ERR_OK) {
            $path = Uploader::image($logo, 'logo');
            Settings::put('logo_path', $path);
        }
        $favicon = $request->file('favicon');
        if ($favicon && ($favicon['error'] ?? 1) === UPLOAD_ERR_OK) {
            $path = Uploader::image($favicon, 'logo');
            Settings::put('favicon_path', $path);
        }
        Session::flash('success', 'Impostazioni salvate.');
        Response::redirect('/admin/impostazioni');
    }

    public function appearance(Request $request): void
    {
        View::render('admin.appearance', ['title' => 'Aspetto e colori'], 'admin');
    }

    public function saveAppearance(Request $request): void
    {
        Settings::putMany([
            'color_primary' => $request->string('color_primary', '#1F5C45'),
            'color_accent' => $request->string('color_accent', '#D4784A'),
            'color_bg' => $request->string('color_bg', '#FBF8F3'),
            'color_ink' => $request->string('color_ink', '#14221C'),
            'color_muted' => $request->string('color_muted', '#5C6B63'),
            'font_heading' => $request->string('font_heading', 'Fraunces'),
            'font_body' => $request->string('font_body', 'Sora'),
        ]);
        Session::flash('success', 'Aspetto aggiornato.');
        Response::redirect('/admin/aspetto');
    }

    public function seo(Request $request): void
    {
        View::render('admin.seo', ['title' => 'SEO'], 'admin');
    }

    public function saveSeo(Request $request): void
    {
        Settings::putMany([
            'seo_title_suffix' => $request->string('seo_title_suffix'),
            'seo_default_description' => $request->string('seo_default_description'),
            'seo_default_keywords' => $request->string('seo_default_keywords'),
            'seo_robots' => $request->string('seo_robots', 'index,follow'),
            'seo_og_image' => $request->string('seo_og_image'),
        ]);
        Session::flash('success', 'SEO aggiornato.');
        Response::redirect('/admin/seo');
    }

    public function smtp(Request $request): void
    {
        View::render('admin.smtp', ['title' => 'SMTP'], 'admin');
    }

    public function saveSmtp(Request $request): void
    {
        $pass = $request->string('smtp_pass');
        $pairs = [
            'smtp_host' => $request->string('smtp_host'),
            'smtp_port' => $request->string('smtp_port', '587'),
            'smtp_user' => $request->string('smtp_user'),
            'smtp_encryption' => $request->string('smtp_encryption', 'tls'),
            'smtp_from_email' => $request->string('smtp_from_email'),
            'smtp_from_name' => $request->string('smtp_from_name'),
        ];
        if ($pass !== '') {
            $pairs['smtp_pass'] = $pass;
        }
        Settings::putMany($pairs);
        Session::flash('success', 'SMTP salvato.');
        Response::redirect('/admin/smtp');
    }

    public function testSmtp(Request $request): void
    {
        $to = $request->string('to', Settings::get('contact_email'));
        $ok = \App\Core\Mailer::send(
            $to,
            'Test SMTP FamilyPlan',
            '<p>Questo è un messaggio di prova da FamilyPlan.</p>'
        );
        Session::flash($ok ? 'success' : 'error', $ok ? 'Email di test inviata a ' . $to : 'Invio non riuscito. Controlla i parametri SMTP.');
        Response::redirect('/admin/smtp');
    }
}
