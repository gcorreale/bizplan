<?php

declare(strict_types=1);

namespace App\Services\Sdi;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Settings;
use App\Services\SecretBox;

final class SdiConfig
{
    public const ENV_SANDBOX = 'sandbox';
    public const ENV_PRODUCTION = 'production';
    public const DEFAULT_RECIPIENT = 'JKKZDGR';

    public static function enabled(): bool
    {
        return Settings::get('sdi_enabled', '0') === '1';
    }

    public static function environment(): string
    {
        $env = Settings::get('sdi_environment', self::ENV_SANDBOX);

        return $env === self::ENV_PRODUCTION ? self::ENV_PRODUCTION : self::ENV_SANDBOX;
    }

    public static function baseUrl(?string $environment = null): string
    {
        $environment ??= self::environment();

        return $environment === self::ENV_PRODUCTION
            ? 'https://sdi.openapi.it'
            : 'https://test.sdi.openapi.it';
    }

    public static function recipientCode(): string
    {
        $code = strtoupper(trim(Settings::get('sdi_recipient_code', self::DEFAULT_RECIPIENT)));

        return $code !== '' ? $code : self::DEFAULT_RECIPIENT;
    }

    public static function applySignature(): bool
    {
        return Settings::get('sdi_apply_signature', '0') === '1';
    }

    public static function applyLegalStorage(): bool
    {
        return Settings::get('sdi_apply_legal_storage', '0') === '1';
    }

    public static function receivePassive(): bool
    {
        return Settings::get('sdi_receive_passive', '1') === '1';
    }

    public static function defaultQuota(): int
    {
        return max(0, (int) Settings::get('sdi_monthly_quota', '50'));
    }

    public static function globalCap(): int
    {
        return max(0, (int) Settings::get('sdi_monthly_cap', '500'));
    }

    public static function unitCost(): string
    {
        $raw = str_replace(',', '.', Settings::get('sdi_unit_cost', '0.10'));

        return is_numeric($raw) ? number_format((float) $raw, 4, '.', '') : '0.1000';
    }

    public static function token(?string $environment = null): string
    {
        $environment ??= self::environment();
        $key = $environment === self::ENV_PRODUCTION ? 'sdi_token_production_enc' : 'sdi_token_sandbox_enc';

        return SecretBox::decrypt(Settings::get($key, ''));
    }

    public static function tokenLast4(?string $environment = null): string
    {
        return SecretBox::last4(self::token($environment));
    }

    public static function tokenExpiresOn(?string $environment = null): string
    {
        $environment ??= self::environment();
        $key = $environment === self::ENV_PRODUCTION ? 'sdi_token_production_expires' : 'sdi_token_sandbox_expires';
        $value = Settings::get($key, '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    public static function tokenExpiryWarning(?string $environment = null): string
    {
        $expires = self::tokenExpiresOn($environment);
        if ($expires === '') {
            return '';
        }
        $days = (int) floor((strtotime($expires . ' 23:59:59') - time()) / 86400);
        if ($days < 0) {
            return 'Il token di questo ambiente è scaduto.';
        }
        if ($days <= 15) {
            return 'Il token scade tra ' . $days . ' giorni (' . date('d/m/Y', strtotime($expires)) . ').';
        }

        return '';
    }

    public static function callbackSecret(): string
    {
        $stored = Settings::get('sdi_callback_secret_enc', '');
        $secret = SecretBox::decrypt($stored);
        if ($secret !== '') {
            return $secret;
        }
        $secret = bin2hex(random_bytes(24));
        Settings::put('sdi_callback_secret_enc', SecretBox::encrypt($secret));

        return $secret;
    }

    public static function callbackSecretLast4(): string
    {
        return SecretBox::last4(self::callbackSecret());
    }

    public static function callbackUrl(): string
    {
        return App::url('/sdi/callback');
    }

    public static function verified(): bool
    {
        return Settings::get('sdi_verified_ok', '0') === '1'
            && Settings::get('sdi_verified_environment', '') === self::environment();
    }

    public static function verifiedAt(): string
    {
        return Settings::get('sdi_verified_at', '');
    }

    public static function invoiceEndpoint(bool $signature, bool $legalStorage): string
    {
        if ($signature && $legalStorage) {
            return '/invoices_signature_legal_storage';
        }
        if ($signature) {
            return '/invoices_signature';
        }
        if ($legalStorage) {
            return '/invoices_legal_storage';
        }

        return '/invoices';
    }

    /** @return list<string> */
    public static function scopesFor(string $environment): array
    {
        $host = $environment === self::ENV_PRODUCTION ? 'sdi.openapi.it' : 'test.sdi.openapi.it';
        $scopes = [
            'DELETE ' . $host . '/api_configurations',
            'DELETE ' . $host . '/business_registry_configurations',
            'GET ' . $host . '/api_configurations',
            'GET ' . $host . '/business_registry_configurations',
            'GET ' . $host . '/invoices',
            'GET ' . $host . '/invoices_download',
            'GET ' . $host . '/invoices_notifications',
            'GET ' . $host . '/invoices_stats',
            'PATCH ' . $host . '/business_registry_configurations',
            'POST ' . $host . '/api_configurations',
            'POST ' . $host . '/business_registry_configurations',
            'POST ' . $host . '/customer_invoice_imports',
            'POST ' . $host . '/customer_invoice_imports_legal_storage',
            'POST ' . $host . '/invoices',
            'POST ' . $host . '/invoices_legal_storage',
            'POST ' . $host . '/invoices_signature',
            'POST ' . $host . '/invoices_signature_legal_storage',
            'POST ' . $host . '/supplier_invoice_imports',
            'POST ' . $host . '/supplier_invoice_imports_legal_storage',
        ];
        if ($environment === self::ENV_PRODUCTION) {
            $scopes[] = 'DELETE ' . $host . '/business_registries';
            $scopes[] = 'POST ' . $host . '/simulate-supplier-invoice';
        } else {
            $scopes[] = 'POST ' . $host . '/simulate';
        }
        sort($scopes);

        return $scopes;
    }

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'sdi_enabled' => '0',
            'sdi_environment' => self::ENV_SANDBOX,
            'sdi_token_sandbox_enc' => '',
            'sdi_token_production_enc' => '',
            'sdi_token_sandbox_expires' => '',
            'sdi_token_production_expires' => '',
            'sdi_recipient_code' => self::DEFAULT_RECIPIENT,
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

    public static function ensureDefaults(): void
    {
        foreach (self::defaults() as $key => $value) {
            if (Settings::get($key, '') === '' && $value !== '') {
                $existing = Database::fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
                if ($existing === null) {
                    Settings::put($key, $value);
                }
            }
        }
        if (Settings::get('sdi_callback_secret_enc', '') === '') {
            self::callbackSecret();
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok:bool,message:string}
     */
    public static function save(array $input, int $adminId): array
    {
        self::ensureDefaults();
        $wasEnabled = self::enabled();
        $wantEnabled = !empty($input['enabled']);
        $environment = (($input['environment'] ?? '') === self::ENV_PRODUCTION)
            ? self::ENV_PRODUCTION
            : self::ENV_SANDBOX;
        $previousEnv = self::environment();

        if ($wantEnabled && !$wasEnabled && !self::verified() && Settings::get('sdi_verified_environment', '') !== $environment) {
            return ['ok' => false, 'message' => 'Attiva il servizio solo dopo una verifica di connessione riuscita.'];
        }
        if ($environment === self::ENV_PRODUCTION && $previousEnv !== self::ENV_PRODUCTION && empty($input['confirm_production'])) {
            return ['ok' => false, 'message' => 'Il passaggio in Produzione richiede una conferma esplicita.'];
        }

        $pairs = [
            'sdi_environment' => $environment,
            'sdi_recipient_code' => strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($input['recipient_code'] ?? self::DEFAULT_RECIPIENT)) ?: self::DEFAULT_RECIPIENT, 0, 7)),
            'sdi_apply_signature' => !empty($input['apply_signature']) ? '1' : '0',
            'sdi_apply_legal_storage' => !empty($input['apply_legal_storage']) ? '1' : '0',
            'sdi_receive_passive' => !empty($input['receive_passive']) ? '1' : '0',
            'sdi_monthly_quota' => (string) max(0, (int) ($input['monthly_quota'] ?? 50)),
            'sdi_monthly_cap' => (string) max(0, (int) ($input['monthly_cap'] ?? 500)),
            'sdi_unit_cost' => self::normalizeCost((string) ($input['unit_cost'] ?? '0.10')),
        ];

        foreach (['sandbox', 'production'] as $envName) {
            $token = trim((string) ($input['token_' . $envName] ?? ''));
            if ($token !== '') {
                $pairs['sdi_token_' . $envName . '_enc'] = SecretBox::encrypt($token);
                $pairs['sdi_verified_ok'] = '0';
            }
            $expires = trim((string) ($input['expires_' . $envName] ?? ''));
            $pairs['sdi_token_' . $envName . '_expires'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) ? $expires : '';
        }

        if ($environment !== $previousEnv) {
            $pairs['sdi_verified_ok'] = '0';
        }

        if ($wantEnabled) {
            $token = $pairs['sdi_token_' . $environment . '_enc'] ?? Settings::get('sdi_token_' . $environment . '_enc', '');
            if (SecretBox::decrypt((string) $token) === '' && self::token($environment) === '') {
                return ['ok' => false, 'message' => 'Inserisci il token Bearer dell’ambiente selezionato.'];
            }
            if (($pairs['sdi_verified_ok'] ?? Settings::get('sdi_verified_ok', '0')) !== '1' && !self::verified()) {
                return ['ok' => false, 'message' => 'Attiva il servizio solo dopo una verifica di connessione riuscita.'];
            }
            $pairs['sdi_enabled'] = '1';
        } else {
            $pairs['sdi_enabled'] = '0';
        }

        Settings::putMany($pairs);
        self::audit($adminId, 'save', 'enabled=' . ($wantEnabled ? '1' : '0') . ';env=' . $environment);

        $message = 'Impostazioni SDI salvate.';
        if ($wasEnabled && !$wantEnabled) {
            $pending = SdiService::pendingCount();
            $message = 'Servizio SDI disattivato. Storico e documenti restano salvati.';
            if ($pending > 0) {
                $message .= ' Ci sono ' . $pending . ' invii ancora in attesa di esito.';
            }
        }

        return ['ok' => true, 'message' => $message];
    }

    public static function regenerateCallbackSecret(int $adminId): void
    {
        $secret = bin2hex(random_bytes(24));
        Settings::put('sdi_callback_secret_enc', SecretBox::encrypt($secret));
        self::audit($adminId, 'rotate_callback_secret', 'secret ruotato');
    }

    public static function markVerified(bool $ok, string $environment): void
    {
        Settings::putMany([
            'sdi_verified_ok' => $ok ? '1' : '0',
            'sdi_verified_at' => date('Y-m-d H:i:s'),
            'sdi_verified_environment' => $environment,
        ]);
    }

    public static function audit(int $adminId, string $action, string $detail): void
    {
        if (!Database::tableExists('sdi_settings_audit')) {
            return;
        }
        $detail = SecretBox::redact($detail, self::token(self::ENV_SANDBOX), self::token(self::ENV_PRODUCTION), SecretBox::decrypt(Settings::get('sdi_callback_secret_enc', '')));
        Database::insert(
            'INSERT INTO sdi_settings_audit (admin_id, action, detail, created_at) VALUES (?, ?, ?, ?)',
            [$adminId, $action, mb_substr($detail, 0, 500), date('Y-m-d H:i:s')]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function auditLog(int $limit = 20): array
    {
        if (!Database::tableExists('sdi_settings_audit')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT a.*, ad.email AS admin_email FROM sdi_settings_audit a LEFT JOIN admins ad ON ad.id = a.admin_id ORDER BY a.id DESC LIMIT ' . max(1, min(100, $limit))
        );
    }

    public static function currentAdminId(): int
    {
        $admin = Auth::admin();

        return (int) ($admin['id'] ?? 0);
    }

    private static function normalizeCost(string $value): string
    {
        $raw = str_replace(',', '.', trim($value));
        if (!is_numeric($raw) || (float) $raw < 0) {
            return '0.10';
        }

        return number_format((float) $raw, 4, '.', '');
    }
}
