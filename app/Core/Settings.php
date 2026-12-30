<?php

declare(strict_types=1);

namespace App\Core;

final class Settings
{
    /** @var array<string, string> */
    private static array $cache = [];

    public static function hydrate(): void
    {
        try {
            $rows = Database::fetchAll('SELECT setting_key, setting_value FROM settings');
        } catch (\Throwable) {
            self::$cache = self::defaults();
            return;
        }
        self::$cache = self::defaults();
        foreach ($rows as $row) {
            self::$cache[(string) $row['setting_key']] = (string) $row['setting_value'];
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        return self::$cache[$key] ?? $default;
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return self::$cache;
    }

    public static function put(string $key, string $value): void
    {
        $existing = Database::fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
        if ($existing) {
            Database::execute('UPDATE settings SET setting_value = ?, updated_at = CURRENT_TIMESTAMP WHERE setting_key = ?', [$value, $key]);
        } else {
            Database::insert('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)', [$key, $value]);
        }
        self::$cache[$key] = $value;
    }

    /** @param array<string, string> $pairs */
    public static function putMany(array $pairs): void
    {
        foreach ($pairs as $key => $value) {
            self::put($key, $value);
        }
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'site_name' => 'BizPlan',
            'site_tagline' => 'Il gestionale semplice per artigiani e impiantisti',
            'contact_email' => 'hello@familyplan.local',
            'logo_path' => '',
            'logo_height' => '32',
            'show_brand_title' => '1',
            'favicon_path' => '',
            'color_primary' => '#1F5C45',
            'color_button_text' => '#FFFFFF',
            'color_accent' => '#D4784A',
            'color_bg' => '#FBF8F3',
            'color_ink' => '#14221C',
            'color_muted' => '#5C6B63',
            'font_heading' => 'Inter',
            'font_body' => 'Inter',
            'timezone' => 'Europe/Rome',
            'seo_title_suffix' => 'BizPlan',
            'seo_default_description' => 'Gestisci clienti, appuntamenti, rapportini e conti della tua azienda in un unico spazio sicuro.',
            'seo_default_keywords' => 'azienda, budget, clienti, calendario, rapportini',
            'seo_robots' => 'index,follow',
            'seo_og_image' => '',
            'smtp_host' => '',
            'smtp_port' => '587',
            'smtp_user' => '',
            'smtp_pass' => '',
            'smtp_encryption' => 'tls',
            'smtp_from_email' => 'noreply@familyplan.local',
            'smtp_from_name' => 'BizPlan',
            'maintenance' => '0',
            'registration_open' => '1',
            'force_2fa' => '0',
            'analytics_enabled' => '1',
            'cookie_title' => 'Cookie di BizPlan',
            'cookie_text' => 'Usiamo cookie tecnici per l\'accesso. Statistiche e profilazione partono solo se li accetti.',
            'cookie_analytics_text' => 'Conteggio delle pagine pubbliche. L’indirizzo IP è visibile solo in amministrazione.',
            'cookie_profiling_text' => 'Permette i sondaggi brevi nell\'area personale, per capire come usi BizPlan.',
            'app_version' => 'V. 1.0',
            'about_text' => '<p>BizPlan riunisce clienti, appuntamenti, rapportini, spese e budget dell\'azienda in un unico spazio.</p><p>Ogni persona ha il proprio account. Il referente invita gli altri: calendario, spese e budget si condividono solo dopo che l\'invito viene accettato. I conti restano di chi li ha creati.</p>',
            'auth_visual_from' => '',
            'auth_visual_to' => '#0e2b20',
            'auth_visual_image' => '',
            'auth_login_eyebrow' => 'BizPlan',
            'auth_login_title' => 'Bentornato nel tuo ufficio digitale.',
            'auth_login_text' => 'Ogni dato resta visibile solo a te. Attiva la 2FA per un livello in più.',
            'auth_register_eyebrow' => 'BizPlan',
            'auth_register_title' => 'Crea lo spazio della tua famiglia.',
            'auth_register_text' => 'Registrazione gratuita. Potrai attivare l\'autenticazione a due fattori dal primo accesso.',
            'auth_forgot_eyebrow' => 'BizPlan',
            'auth_forgot_title' => 'Recupera l\'accesso.',
            'auth_forgot_text' => 'Ti inviamo un link valido per un\'ora. Non indichiamo se l\'email è registrata.',
            'sdi_enabled' => '0',
            'sdi_environment' => 'sandbox',
            'sdi_token_sandbox_enc' => '',
            'sdi_token_production_enc' => '',
            'sdi_token_sandbox_expires' => '',
            'sdi_token_production_expires' => '',
            'sdi_recipient_code' => 'JKKZDGR',
            'sdi_apply_signature' => '0',
            'sdi_apply_legal_storage' => '0',
            'sdi_receive_passive' => '1',
            'sdi_monthly_quota' => '50',
            'sdi_monthly_cap' => '500',
            'sdi_unit_cost' => '0.10',
            'sdi_callback_secret_enc' => '',
            'sdi_verified_ok' => '0',
            'sdi_verified_at' => '',
            'sdi_verified_environment' => '',
        ];
    }
}
