<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Uploader;
use App\Core\View;
use App\Models\AiUsage;

final class SettingsController
{
    public function general(Request $request): void
    {
        $tab = self::settingsTab($request->string('tab', 'generale'));
        View::render('admin.settings', [
            'title' => 'Impostazioni generali',
            'tab' => $tab,
            'aiUsage' => AiUsage::adminStats(),
            'aiKeyConfigured' => trim(Settings::get('ai_api_key', '')) !== '',
        ], 'admin');
    }

    public function saveGeneral(Request $request): void
    {
        $tab = self::settingsTab($request->string('settings_tab', 'generale'));
        $pairs = match ($tab) {
            'about' => [
                'about_text' => self::aboutText($request->string('about_text')),
            ],
            'opzioni' => [
                'registration_open' => $request->bool('registration_open') ? '1' : '0',
                'force_2fa' => $request->bool('force_2fa') ? '1' : '0',
                'maintenance' => $request->bool('maintenance') ? '1' : '0',
                'analytics_enabled' => $request->bool('analytics_enabled') ? '1' : '0',
            ],
            'ai' => self::aiPairs($request),
            'smtp' => self::smtpPairs($request),
            default => [
                'site_name' => $request->string('site_name', 'FamilyPlan'),
                'site_tagline' => $request->string('site_tagline'),
                'contact_email' => $request->string('contact_email'),
                'timezone' => $request->string('timezone', 'Europe/Rome'),
                'app_version' => self::versionLabel($request->string('app_version')),
            ],
        };
        Settings::putMany($pairs);
        Session::flash('success', 'Impostazioni salvate.');
        Response::redirect('/admin/impostazioni?tab=' . rawurlencode($tab));
    }

    /** @return array<string, string> */
    private static function aiPairs(Request $request): array
    {
        $pairs = [
            'ai_enabled' => $request->bool('ai_enabled') ? '1' : '0',
            'ai_api_url' => mb_substr(trim($request->string('ai_api_url')), 0, 500),
            'ai_model' => mb_substr(trim($request->string('ai_model', 'gpt-4o-mini')), 0, 120),
            'ai_daily_limit' => (string) max(1, min(500, $request->int('ai_daily_limit', 40))),
        ];
        $aiKey = trim($request->string('ai_api_key'));
        if ($aiKey !== '') {
            $pairs['ai_api_key'] = mb_substr($aiKey, 0, 500);
        }
        if ($request->bool('clear_ai_api_key')) {
            $pairs['ai_api_key'] = '';
        }

        return $pairs;
    }

    /** @return array<string, string> */
    private static function smtpPairs(Request $request): array
    {
        $encryption = $request->string('smtp_encryption', 'tls');
        if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            $encryption = 'tls';
        }
        $pairs = [
            'smtp_host' => $request->string('smtp_host'),
            'smtp_port' => $request->string('smtp_port', '587'),
            'smtp_user' => $request->string('smtp_user'),
            'smtp_encryption' => $encryption,
            'smtp_from_email' => $request->string('smtp_from_email'),
            'smtp_from_name' => $request->string('smtp_from_name'),
        ];
        $pass = $request->string('smtp_pass');
        if ($pass !== '') {
            $pairs['smtp_pass'] = $pass;
        }

        return $pairs;
    }

    private static function settingsTab(string $value): string
    {
        return match ($value) {
            'about', 'opzioni', 'ai', 'smtp' => $value,
            default => 'generale',
        };
    }

    public function appearance(Request $request): void
    {
        $tab = self::appearanceTab($request->string('tab', 'marchio'));
        View::render('admin.appearance', [
            'title' => 'Aspetto e colori',
            'tab' => $tab,
        ], 'admin');
    }

    public function saveAppearance(Request $request): void
    {
        $tab = self::appearanceTab($request->string('appearance_tab', 'marchio'));
        try {
            if ($tab === 'auth') {
                Settings::putMany(self::authAppearancePairs($request));
                self::storeAuthVisual($request);
                Session::flash('success', 'Grafica login e registrati aggiornata.');
            } else {
                $heading = self::font($request->string('font_heading'), 'Plus Jakarta Sans');
                $body = self::font($request->string('font_body'), 'Plus Jakarta Sans');
                Settings::putMany([
                    'color_primary' => self::color($request->string('color_primary'), '#1F5C45'),
                    'color_button_text' => self::color($request->string('color_button_text'), '#FFFFFF'),
                    'color_accent' => self::color($request->string('color_accent'), '#D4784A'),
                    'color_bg' => self::color($request->string('color_bg'), '#F6F7F9'),
                    'color_ink' => self::color($request->string('color_ink'), '#14221C'),
                    'color_muted' => self::color($request->string('color_muted'), '#5C6B63'),
                    'font_heading' => $heading,
                    'font_body' => $body,
                    'logo_height' => (string) self::logoHeight($request->string('logo_height')),
                    'show_brand_title' => $request->bool('show_brand_title') ? '1' : '0',
                ]);
                self::storeBrand($request);
                Session::flash('success', 'Aspetto aggiornato per tutti gli utenti.');
            }
        } catch (\RuntimeException $exception) {
            Session::flash('error', $exception->getMessage());
            Response::redirect('/admin/aspetto?tab=' . rawurlencode($tab));
        }
        Response::redirect('/admin/aspetto?tab=' . rawurlencode($tab));
    }

    private static function appearanceTab(string $value): string
    {
        return $value === 'auth' ? 'auth' : 'marchio';
    }

    /** @return array<string, string> */
    private static function authAppearancePairs(Request $request): array
    {
        $clip = static function (string $value, int $max): string {
            $value = trim(preg_replace("/\r\n?/", "\n", $value) ?? $value);
            return mb_strlen($value) > $max ? mb_substr($value, 0, $max) : $value;
        };

        return [
            'auth_visual_from' => self::color($request->string('auth_visual_from'), Settings::get('color_primary', '#1F5C45')),
            'auth_visual_to' => self::color($request->string('auth_visual_to'), '#0e2b20'),
            'auth_login_eyebrow' => $clip($request->string('auth_login_eyebrow'), 80),
            'auth_login_title' => $clip($request->string('auth_login_title'), 160),
            'auth_login_text' => $clip($request->string('auth_login_text'), 500),
            'auth_register_eyebrow' => $clip($request->string('auth_register_eyebrow'), 80),
            'auth_register_title' => $clip($request->string('auth_register_title'), 160),
            'auth_register_text' => $clip($request->string('auth_register_text'), 500),
            'auth_forgot_eyebrow' => $clip($request->string('auth_forgot_eyebrow'), 80),
            'auth_forgot_title' => $clip($request->string('auth_forgot_title'), 160),
            'auth_forgot_text' => $clip($request->string('auth_forgot_text'), 500),
        ];
    }

    private static function storeBrand(Request $request): void
    {
        if ($request->bool('remove_logo')) {
            Settings::put('logo_path', '');
        }
        if ($request->bool('remove_favicon')) {
            Settings::put('favicon_path', '');
            \App\Core\AppIcon::clearCache();
        }
        $logo = $request->file('logo');
        if ($logo && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            Settings::put('logo_path', Uploader::image($logo, 'logo'));
        }
        $favicon = $request->file('favicon');
        if ($favicon && ($favicon['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            Settings::put('favicon_path', Uploader::image($favicon, 'logo'));
            \App\Core\AppIcon::clearCache();
        }
    }

    private static function storeAuthVisual(Request $request): void
    {
        if ($request->bool('remove_auth_visual_image')) {
            Settings::put('auth_visual_image', '');
        }
        $image = $request->file('auth_visual_image');
        if ($image && ($image['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            Settings::put('auth_visual_image', Uploader::image($image, 'auth', 4194304));
        }
    }

    private static function color(string $value, string $fallback): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : $fallback;
    }

    private static function logoHeight(string $value): int
    {
        $height = (int) $value;
        return $height >= 24 && $height <= 150 ? $height : 32;
    }

    private static function versionLabel(string $value): string
    {
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');
        if (mb_strlen($value) > 24) {
            $value = mb_substr($value, 0, 24);
        }

        return $value;
    }

    private static function aboutText(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $value) ?? $value;
        $value = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $value) ?? $value;
        $value = preg_replace('/javascript\s*:/i', '', $value) ?? $value;
        if (mb_strlen($value) > 20000) {
            $value = mb_substr($value, 0, 20000);
        }

        return $value;
    }

    private static function font(string $value, string $fallback): string
    {
        $value = trim($value);
        return preg_match('/^[A-Za-z0-9 ]{2,40}$/', $value) ? $value : $fallback;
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
        Response::redirect('/admin/impostazioni');
    }

    public function saveSmtp(Request $request): void
    {
        Settings::putMany(self::smtpPairs($request));
        Session::flash('success', 'Impostazioni salvate.');
        Response::redirect('/admin/impostazioni?tab=smtp');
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
        Response::redirect('/admin/impostazioni?tab=smtp');
    }
}
