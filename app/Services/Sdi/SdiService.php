<?php

declare(strict_types=1);

namespace App\Services\Sdi;

use App\Core\Database;
use App\Core\Mailer;
use App\Core\Settings;
use App\Models\CommercialDoc;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\User;
use App\Services\FatturaPaValidator;
use App\Services\InvoiceIssuer;
use App\Services\InvoiceXmlExporter;
use App\Services\ItalianFiscalId;
use App\Services\SecretBox;

final class SdiService
{
    public static function globallyReady(): bool
    {
        return SdiConfig::enabled()
            && SdiConfig::verified()
            && SdiConfig::token() !== '';
    }

    public static function companyReady(int $householdId): bool
    {
        if (!self::globallyReady()) {
            return false;
        }
        $row = self::company($householdId);

        return $row !== null
            && (int) ($row['enabled'] ?? 0) === 1
            && (string) ($row['vat_status'] ?? '') === 'approved'
            && (int) ($row[self::registeredColumn()] ?? 0) === 1;
    }

    public static function userFeaturesVisible(int $userId): bool
    {
        if (!SdiConfig::enabled()) {
            return false;
        }
        $hid = Household::ensure($userId);
        $row = self::company($hid);

        return $row !== null && (int) ($row['enabled'] ?? 0) === 1;
    }

    /** @return array<string, mixed>|null */
    public static function company(int $householdId): ?array
    {
        if (!Database::tableExists('sdi_companies')) {
            return null;
        }

        return Database::fetch('SELECT * FROM sdi_companies WHERE household_id = ? LIMIT 1', [$householdId]);
    }

    public static function pendingCount(): int
    {
        if (!Database::tableExists('sdi_transmissions')) {
            return 0;
        }
        $row = Database::fetch(
            "SELECT COUNT(*) AS n FROM sdi_transmissions WHERE status IN ('sending','sent','timeout','pending')"
        );

        return (int) ($row['n'] ?? 0);
    }

    /**
     * @param array<string, mixed> $doc
     * @return array{ok:bool,message:string}
     */
    public static function sendIssuedInvoice(array $doc, string $xml, int $userId): array
    {
        if (!SdiConfig::enabled()) {
            return ['ok' => false, 'message' => 'Il servizio SDI è spento. Scarica l’XML e caricalo sul portale Fatture e Corrispettivi.'];
        }
        if (!self::globallyReady()) {
            return ['ok' => false, 'message' => 'Il servizio SDI non è pronto: verifica la connessione in amministrazione.'];
        }
        $hid = (int) ($doc['household_id'] ?? 0);
        if ($hid < 1 || (int) ($doc['id'] ?? 0) < 1) {
            return ['ok' => false, 'message' => 'Fattura non valida.'];
        }
        if (!self::companyReady($hid)) {
            return ['ok' => false, 'message' => 'Questa azienda non è abilitata all’invio SDI.'];
        }
        if (!CommercialDoc::isIssued($doc) || !CommercialDoc::isFiscal($doc)) {
            return ['ok' => false, 'message' => 'Si inviano solo fatture e note di credito fiscali già emesse.'];
        }
        $valid = FatturaPaValidator::validate($xml);
        if (!$valid['ok']) {
            return ['ok' => false, 'message' => 'XML non conforme allo schema: ' . implode(' ', $valid['errors'])];
        }

        $quota = self::quotaState($hid);
        if (!$quota['ok']) {
            return ['ok' => false, 'message' => $quota['message']];
        }

        $environment = SdiConfig::environment();
        $options = self::optionsFor($hid);
        $endpoint = SdiConfig::invoiceEndpoint($options['signature'], $options['legal_storage']);
        $generation = self::nextGeneration($hid, (int) $doc['id'], $environment);
        $existing = self::activeTransmission($hid, (int) $doc['id'], $environment);
        if ($existing !== null) {
            $status = (string) ($existing['status'] ?? '');
            if (in_array($status, ['sending', 'sent', 'pending', 'timeout', 'delivered'], true)) {
                if ($status === 'timeout' || $status === 'sending') {
                    $recovered = self::recoverTransmission($existing);
                    if ($recovered !== null) {
                        return $recovered;
                    }
                }

                return ['ok' => false, 'message' => 'Questa fattura è già stata inviata allo SDI in questo ambiente.'];
            }
        }

        $now = date('Y-m-d H:i:s');
        try {
            $txId = Database::insert(
                'INSERT INTO sdi_transmissions (household_id, commercial_doc_id, environment, generation, endpoint, uuid, status, reject_reason, last_error, xml_sha256, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $hid,
                    (int) $doc['id'],
                    $environment,
                    $generation,
                    $endpoint,
                    '',
                    'sending',
                    '',
                    '',
                    hash('sha256', $xml),
                    $userId,
                    $now,
                    $now,
                ]
            );
        } catch (\Throwable) {
            return ['ok' => false, 'message' => 'Invio già in corso o già registrato per questa fattura.'];
        }

        $result = SdiOpenApiClient::sendInvoiceXml($xml, $endpoint, $environment);
        if ($result['timeout']) {
            Database::execute(
                'UPDATE sdi_transmissions SET status = ?, last_error = ?, updated_at = ? WHERE id = ?',
                ['timeout', 'Timeout in attesa della risposta OpenAPI', date('Y-m-d H:i:s'), $txId]
            );
            InvoiceIssuer::log($hid, (int) $doc['id'], $userId, 'sdi_timeout', 'Timeout invio SDI, in attesa di recupero');
            $fresh = Database::fetch('SELECT * FROM sdi_transmissions WHERE id = ?', [$txId]);
            $recovered = $fresh ? self::recoverTransmission($fresh) : null;

            return $recovered ?? ['ok' => false, 'message' => 'Timeout: l’invio resta in attesa. Un nuovo tentativo non ripete la chiamata finché non è chiaro l’esito.'];
        }
        if (!$result['ok'] || $result['uuid'] === '') {
            Database::execute(
                'UPDATE sdi_transmissions SET status = ?, last_error = ?, updated_at = ? WHERE id = ?',
                ['failed', mb_substr($result['message'], 0, 500), date('Y-m-d H:i:s'), $txId]
            );
            InvoiceIssuer::log($hid, (int) $doc['id'], $userId, 'sdi_errore', $result['message']);

            return ['ok' => false, 'message' => $result['message'] !== '' ? $result['message'] : 'Invio SDI non riuscito.'];
        }

        Database::execute(
            'UPDATE sdi_transmissions SET status = ?, uuid = ?, updated_at = ? WHERE id = ?',
            ['sent', $result['uuid'], date('Y-m-d H:i:s'), $txId]
        );
        Database::execute(
            'UPDATE commercial_docs SET sdi_status = ?, updated_at = ? WHERE id = ? AND household_id = ?',
            ['inviata', date('Y-m-d H:i:s'), (int) $doc['id'], $hid]
        );
        self::incrementUsage($hid, $environment, 'send');
        InvoiceIssuer::log($hid, (int) $doc['id'], $userId, 'sdi_inviata', 'UUID ' . $result['uuid'] . ' · ' . $environment);

        return ['ok' => true, 'message' => 'Fattura inviata allo SDI. Identificativo: ' . $result['uuid']];
    }

    /**
     * @param array<string, mixed> $tx
     * @return array{ok:bool,message:string}|null
     */
    public static function recoverTransmission(array $tx): ?array
    {
        $uuid = trim((string) ($tx['uuid'] ?? ''));
        $environment = (string) ($tx['environment'] ?? SdiConfig::environment());
        if ($uuid === '') {
            $found = self::findRemoteInvoice($tx, $environment);
            if ($found === null) {
                return null;
            }
            $uuid = $found;
            Database::execute(
                'UPDATE sdi_transmissions SET uuid = ?, status = ?, updated_at = ? WHERE id = ?',
                [$uuid, 'sent', date('Y-m-d H:i:s'), (int) $tx['id']]
            );
        }
        self::refreshTransmissionByUuid($uuid, $environment);

        return ['ok' => true, 'message' => 'Invio già presente su OpenAPI. Identificativo: ' . $uuid];
    }

    public static function refreshTransmissionByUuid(string $uuid, string $environment): void
    {
        $tx = Database::fetch(
            'SELECT * FROM sdi_transmissions WHERE uuid = ? AND environment = ? LIMIT 1',
            [$uuid, $environment]
        );
        if ($tx === null) {
            return;
        }
        $remote = SdiOpenApiClient::getInvoice($uuid, $environment);
        if (!$remote['ok'] || !is_array($remote['data'])) {
            return;
        }
        $marking = strtoupper((string) ($remote['data']['marking'] ?? ''));
        $notice = (string) ($remote['data']['notice'] ?? '');
        self::applyMarking($tx, $marking, $notice);
        $notes = SdiOpenApiClient::invoiceNotifications($uuid, $environment);
        if ($notes['ok'] && is_array($notes['data'])) {
            foreach ($notes['data'] as $note) {
                if (!is_array($note)) {
                    continue;
                }
                $type = strtoupper((string) ($note['type'] ?? ''));
                $reason = self::notificationReason($note);
                if ($type === 'NS') {
                    self::applyMarking($tx, 'REJECTED', $reason !== '' ? $reason : $notice);
                } elseif (in_array($type, ['RC', 'MC', 'NE', 'DT', 'AT'], true) && $marking === '') {
                    self::applyMarking($tx, $type === 'RC' ? 'DELIVERED' : $type, $reason);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok:bool,status:int,message:string}
     */
    public static function handleCallback(string $authorization, array $payload): array
    {
        if (!SdiConfig::enabled()) {
            return ['ok' => false, 'status' => 404, 'message' => 'Servizio spento'];
        }
        $secret = SdiConfig::callbackSecret();
        $expected = 'Bearer ' . $secret;
        $got = trim($authorization);
        if ($got === '' || !(hash_equals($expected, $got) || hash_equals($secret, $got))) {
            return ['ok' => false, 'status' => 401, 'message' => 'Callback non autentica'];
        }

        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? $payload;
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            $data = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($data)) {
            $data = [];
        }
        if ($event === '' && isset($payload['marking'])) {
            $event = 'invoice-status';
        }
        $fingerprint = hash('sha256', $event . '|' . json_encode($payload, JSON_UNESCAPED_UNICODE));
        if (self::callbackSeen($fingerprint)) {
            return ['ok' => true, 'status' => 200, 'message' => 'già elaborato'];
        }
        self::rememberCallback($fingerprint, $event);

        if ($event === 'supplier-invoice') {
            self::importSupplierInvoice($data, SdiConfig::environment());
        } elseif (in_array($event, ['customer-notification', 'customer-invoice', 'invoice-status', 'invoice-status-quarantena', 'invoice-status-invoice-error', 'legal-storage-receipt', 'legal-storage-missing-vat'], true)) {
            self::applyCustomerEvent($event, $data, $payload);
        }

        return ['ok' => true, 'status' => 200, 'message' => 'ok'];
    }

    public static function syncPending(): array
    {
        $out = ['checked' => 0, 'imported' => 0, 'warnings' => []];
        if (!SdiConfig::enabled() || !self::globallyReady()) {
            return $out;
        }
        foreach (['sandbox', 'production'] as $environment) {
            if (SdiConfig::token($environment) === '') {
                continue;
            }
            $warn = SdiConfig::tokenExpiryWarning($environment);
            if ($warn !== '') {
                $out['warnings'][] = $environment . ': ' . $warn;
            }
        }
        $rows = Database::fetchAll(
            "SELECT * FROM sdi_transmissions WHERE status IN ('sending','sent','timeout','pending') ORDER BY id ASC"
        );
        foreach ($rows as $row) {
            $out['checked']++;
            $uuid = trim((string) ($row['uuid'] ?? ''));
            $environment = (string) $row['environment'];
            if ($uuid === '') {
                self::recoverTransmission($row);
                continue;
            }
            self::refreshTransmissionByUuid($uuid, $environment);
        }
        if (SdiConfig::receivePassive()) {
            $out['imported'] = self::pollReceivedInvoices();
        }
        self::maybeQuotaAlerts();

        return $out;
    }

    /**
     * @return array{ok:bool,message:string,used:int,quota:int,global_used:int,global_cap:int}
     */
    public static function quotaState(int $householdId): array
    {
        $month = date('Y-m');
        $environment = SdiConfig::environment();
        $used = self::usageCount($householdId, $environment, $month);
        $quota = self::companyQuota($householdId);
        $globalUsed = self::globalUsage($environment, $month);
        $cap = SdiConfig::globalCap();
        if ($quota > 0 && $used >= $quota) {
            return [
                'ok' => false,
                'message' => 'Quota mensile SDI raggiunta. Resta disponibile il download dell’XML.',
                'used' => $used,
                'quota' => $quota,
                'global_used' => $globalUsed,
                'global_cap' => $cap,
            ];
        }
        if ($cap > 0 && $globalUsed >= $cap) {
            return [
                'ok' => false,
                'message' => 'Tetto mensile globale SDI raggiunto. Resta disponibile il download dell’XML.',
                'used' => $used,
                'quota' => $quota,
                'global_used' => $globalUsed,
                'global_cap' => $cap,
            ];
        }

        return [
            'ok' => true,
            'message' => '',
            'used' => $used,
            'quota' => $quota,
            'global_used' => $globalUsed,
            'global_cap' => $cap,
        ];
    }

    public static function requestVat(int $userId, string $vat, string $email): void
    {
        if (!Household::isOwner($userId)) {
            throw new \RuntimeException('Solo il referente può chiedere l’abilitazione SDI.');
        }
        $hid = Household::ensure($userId);
        $vat = ItalianFiscalId::normalizeVat($vat);
        if ($vat === '' || ItalianFiscalId::vatError($vat) !== '') {
            throw new \RuntimeException('Partita IVA non valida.');
        }
        $other = Database::fetch(
            'SELECT household_id FROM sdi_companies WHERE vat_number = ? AND household_id != ? LIMIT 1',
            [$vat, $hid]
        );
        if ($other !== null) {
            throw new \RuntimeException('Questa partita IVA è già collegata a un’altra azienda.');
        }
        $now = date('Y-m-d H:i:s');
        $existing = self::company($hid);
        if ($existing === null) {
            Database::insert(
                'INSERT INTO sdi_companies (household_id, enabled, vat_number, vat_status, notify_email, monthly_quota, apply_signature, apply_legal_storage, receive_passive, registered_sandbox, registered_production, created_at, updated_at)
                 VALUES (?, 0, ?, ?, ?, NULL, NULL, NULL, NULL, 0, 0, ?, ?)',
                [$hid, $vat, 'pending', mb_substr($email, 0, 190), $now, $now]
            );
        } else {
            Database::execute(
                'UPDATE sdi_companies SET vat_number = ?, vat_status = ?, notify_email = ?, updated_at = ? WHERE household_id = ?',
                [$vat, 'pending', mb_substr($email, 0, 190), $now, $hid]
            );
        }
    }

    public static function approveVat(int $householdId, int $adminId): void
    {
        $row = self::company($householdId);
        if ($row === null || trim((string) ($row['vat_number'] ?? '')) === '') {
            throw new \RuntimeException('Nessuna richiesta di partita IVA.');
        }
        Database::execute(
            'UPDATE sdi_companies SET vat_status = ?, updated_at = ? WHERE household_id = ?',
            ['approved', date('Y-m-d H:i:s'), $householdId]
        );
        SdiConfig::audit($adminId, 'approve_vat', 'household ' . $householdId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function saveCompany(int $householdId, array $input, int $adminId): void
    {
        $now = date('Y-m-d H:i:s');
        $existing = self::company($householdId);
        $enabled = !empty($input['enabled']) ? 1 : 0;
        $quota = array_key_exists('monthly_quota', $input) && $input['monthly_quota'] !== '' && $input['monthly_quota'] !== null
            ? max(0, (int) $input['monthly_quota'])
            : null;
        $sig = array_key_exists('apply_signature', $input) ? (!empty($input['apply_signature']) ? 1 : 0) : null;
        $leg = array_key_exists('apply_legal_storage', $input) ? (!empty($input['apply_legal_storage']) ? 1 : 0) : null;
        $pas = array_key_exists('receive_passive', $input) ? (!empty($input['receive_passive']) ? 1 : 0) : null;
        if ($existing === null) {
            Database::insert(
                'INSERT INTO sdi_companies (household_id, enabled, vat_number, vat_status, notify_email, monthly_quota, apply_signature, apply_legal_storage, receive_passive, registered_sandbox, registered_production, created_at, updated_at)
                 VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?)',
                [$householdId, $enabled, '', '', $quota, $sig, $leg, $pas, $now, $now]
            );
        } else {
            Database::execute(
                'UPDATE sdi_companies SET enabled = ?, monthly_quota = ?, apply_signature = ?, apply_legal_storage = ?, receive_passive = ?, updated_at = ? WHERE household_id = ?',
                [$enabled, $quota, $sig, $leg, $pas, $now, $householdId]
            );
        }
        SdiConfig::audit($adminId, 'company', 'household ' . $householdId . ' enabled=' . $enabled);
    }

    public static function savePlan(int $profileId, bool $enabled, ?int $quota, int $adminId): void
    {
        $now = date('Y-m-d H:i:s');
        $row = Database::fetch('SELECT id FROM sdi_plans WHERE account_profile_id = ?', [$profileId]);
        if ($row === null) {
            Database::insert(
                'INSERT INTO sdi_plans (account_profile_id, enabled, monthly_quota, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
                [$profileId, $enabled ? 1 : 0, $quota, $now, $now]
            );
        } else {
            Database::execute(
                'UPDATE sdi_plans SET enabled = ?, monthly_quota = ?, updated_at = ? WHERE account_profile_id = ?',
                [$enabled ? 1 : 0, $quota, $now, $profileId]
            );
        }
        SdiConfig::audit($adminId, 'plan', 'profile ' . $profileId);
    }

    public static function planEnablesHousehold(int $householdId): bool
    {
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$householdId, 'owner']
        );
        $user = $owner ? User::find((int) $owner['user_id']) : null;
        $profileId = (int) ($user['account_profile_id'] ?? 0);
        if ($profileId < 1 || !Database::tableExists('sdi_plans')) {
            return false;
        }
        $plan = Database::fetch('SELECT enabled FROM sdi_plans WHERE account_profile_id = ?', [$profileId]);

        return $plan !== null && (int) ($plan['enabled'] ?? 0) === 1;
    }

    public static function registerCompany(int $householdId): array
    {
        if (!self::globallyReady()) {
            return ['ok' => false, 'message' => 'Servizio SDI non pronto.'];
        }
        $row = self::company($householdId);
        if ($row === null || (string) ($row['vat_status'] ?? '') !== 'approved') {
            return ['ok' => false, 'message' => 'La partita IVA deve essere approvata dall’amministratore.'];
        }
        $enabled = (int) ($row['enabled'] ?? 0) === 1 || self::planEnablesHousehold($householdId);
        if (!$enabled) {
            return ['ok' => false, 'message' => 'L’azienda non è abilitata al servizio SDI.'];
        }
        $fiscalId = ItalianFiscalId::normalizeVat((string) $row['vat_number']);
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$householdId, 'owner']
        );
        $ownerId = (int) ($owner['user_id'] ?? 0);
        $profile = Household::fiscalProfile($ownerId);
        $name = trim((string) ($profile['fiscal_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($profile['fiscal_last_name'] ?? '') . ' ' . (string) ($profile['fiscal_first_name'] ?? ''));
        }
        $email = trim((string) ($row['notify_email'] ?? ''));
        if ($email === '') {
            $user = User::find($ownerId);
            $email = (string) ($user['email'] ?? '');
        }
        $options = self::optionsFor($householdId);
        $created = SdiOpenApiClient::createBusinessRegistry([
            'fiscal_id' => $fiscalId,
            'name' => $name !== '' ? $name : ('Azienda ' . $fiscalId),
            'email' => $email,
            'apply_signature' => $options['signature'],
            'apply_legal_storage' => $options['legal_storage'],
        ]);
        if (!$created['ok'] && $created['status'] !== 409) {
            $existing = SdiOpenApiClient::getBusinessRegistry($fiscalId);
            if (!$existing['ok']) {
                return ['ok' => false, 'message' => $created['message'] !== '' ? $created['message'] : 'Registrazione azienda non riuscita.'];
            }
        }
        $secret = SdiConfig::callbackSecret();
        $callbacks = [];
        $events = ['customer-invoice', 'customer-notification', 'invoice-status-quarantena', 'invoice-status-invoice-error', 'legal-storage-missing-vat', 'legal-storage-receipt'];
        if ($options['receive_passive']) {
            $events[] = 'supplier-invoice';
        }
        foreach ($events as $event) {
            $callbacks[] = [
                'event' => $event,
                'url' => SdiConfig::callbackUrl(),
                'auth_header' => 'Bearer ' . $secret,
                'field' => 'data',
            ];
        }
        $api = SdiOpenApiClient::createApiConfiguration([
            'fiscal_id' => $fiscalId,
            'callbacks' => $callbacks,
        ]);
        if (!$api['ok']) {
            return ['ok' => false, 'message' => $api['message'] !== '' ? $api['message'] : 'Configurazione callback non riuscita.'];
        }
        $col = self::registeredColumn();
        Database::execute(
            'UPDATE sdi_companies SET enabled = 1, ' . $col . ' = 1, updated_at = ? WHERE household_id = ?',
            [date('Y-m-d H:i:s'), $householdId]
        );

        return ['ok' => true, 'message' => 'Azienda registrata su OpenAPI. Codice destinatario: ' . SdiConfig::recipientCode()];
    }

    /** @return array{signature:bool,legal_storage:bool,receive_passive:bool} */
    public static function optionsFor(int $householdId): array
    {
        $row = self::company($householdId) ?? [];

        return [
            'signature' => $row['apply_signature'] !== null && $row['apply_signature'] !== ''
                ? (int) $row['apply_signature'] === 1
                : SdiConfig::applySignature(),
            'legal_storage' => $row['apply_legal_storage'] !== null && $row['apply_legal_storage'] !== ''
                ? (int) $row['apply_legal_storage'] === 1
                : SdiConfig::applyLegalStorage(),
            'receive_passive' => $row['receive_passive'] !== null && $row['receive_passive'] !== ''
                ? (int) $row['receive_passive'] === 1
                : SdiConfig::receivePassive(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function transmissionsForDoc(int $docId, int $householdId): array
    {
        if (!Database::tableExists('sdi_transmissions')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM sdi_transmissions WHERE commercial_doc_id = ? AND household_id = ? ORDER BY id DESC',
            [$docId, $householdId]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function receivedForHousehold(int $householdId): array
    {
        if (!Database::tableExists('sdi_received_invoices')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT * FROM sdi_received_invoices WHERE household_id = ? ORDER BY invoice_date DESC, id DESC',
            [$householdId]
        );
    }

    /** @return array<string, mixed>|null */
    public static function receivedOwned(int $id, int $householdId): ?array
    {
        return Database::fetch(
            'SELECT * FROM sdi_received_invoices WHERE id = ? AND household_id = ? LIMIT 1',
            [$id, $householdId]
        );
    }

    /**
     * @return array{companies:list<array<string,mixed>>,total_count:int,total_cost:string}
     */
    public static function usageReport(?string $month = null): array
    {
        $month ??= date('Y-m');
        $environment = SdiConfig::environment();
        $rows = Database::tableExists('sdi_usage')
            ? Database::fetchAll(
                'SELECT household_id, SUM(send_count + receive_count) AS qty FROM sdi_usage WHERE environment = ? AND month = ? GROUP BY household_id',
                [$environment, $month]
            )
            : [];
        $cost = (float) SdiConfig::unitCost();
        $companies = [];
        $total = 0;
        foreach ($rows as $row) {
            $qty = (int) ($row['qty'] ?? 0);
            $total += $qty;
            $companies[] = [
                'household_id' => (int) $row['household_id'],
                'qty' => $qty,
                'cost' => number_format($qty * $cost, 2, '.', ''),
            ];
        }

        return [
            'companies' => $companies,
            'total_count' => $total,
            'total_cost' => number_format($total * $cost, 2, '.', ''),
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function companiesAdmin(): array
    {
        if (!Database::tableExists('sdi_companies')) {
            return [];
        }

        return Database::fetchAll(
            'SELECT c.*, h.name AS household_name FROM sdi_companies c LEFT JOIN households h ON h.id = c.household_id ORDER BY c.id DESC'
        );
    }

    private static function registeredColumn(): string
    {
        return SdiConfig::environment() === SdiConfig::ENV_PRODUCTION ? 'registered_production' : 'registered_sandbox';
    }

    private static function nextGeneration(int $hid, int $docId, string $environment): int
    {
        $row = Database::fetch(
            'SELECT MAX(generation) AS g FROM sdi_transmissions WHERE household_id = ? AND commercial_doc_id = ? AND environment = ?',
            [$hid, $docId, $environment]
        );

        return ((int) ($row['g'] ?? 0)) + 1;
    }

    /** @return array<string, mixed>|null */
    private static function activeTransmission(int $hid, int $docId, string $environment): ?array
    {
        return Database::fetch(
            "SELECT * FROM sdi_transmissions WHERE household_id = ? AND commercial_doc_id = ? AND environment = ? AND status IN ('sending','sent','timeout','pending','delivered') ORDER BY id DESC LIMIT 1",
            [$hid, $docId, $environment]
        );
    }

    /** @param array<string, mixed> $tx */
    private static function findRemoteInvoice(array $tx, string $environment): ?string
    {
        $doc = CommercialDoc::find((int) $tx['commercial_doc_id']);
        if ($doc === null) {
            return null;
        }
        $company = self::company((int) $tx['household_id']);
        $sender = ItalianFiscalId::normalizeVat((string) ($company['vat_number'] ?? ''));
        $list = SdiOpenApiClient::listInvoices([
            'type' => 0,
            'sender' => $sender,
            'invoiceNumber' => (string) ($doc['number'] ?? ''),
        ], $environment);
        if (!$list['ok'] || !is_array($list['data'])) {
            return null;
        }
        foreach ($list['data'] as $item) {
            if (is_array($item) && !empty($item['uuid'])) {
                return (string) $item['uuid'];
            }
        }

        return null;
    }

    /** @param array<string, mixed> $tx */
    private static function applyMarking(array $tx, string $marking, string $reason): void
    {
        $marking = strtoupper(trim($marking));
        $status = (string) ($tx['status'] ?? '');
        $docStatus = null;
        $sdiStatus = null;
        if (in_array($marking, ['REJECTED', 'NS', 'INVOICE-ERROR', 'QUARANTENA'], true)) {
            $status = 'rejected';
            $docStatus = 'sdi_scartata';
            $sdiStatus = 'scartata';
        } elseif (in_array($marking, ['DELIVERED', 'DELIVERED-PA', 'DELIVERED-PA'], true) || str_starts_with($marking, 'DELIVERED')) {
            $status = 'delivered';
            $sdiStatus = 'consegnata';
        } elseif ($marking !== '') {
            $status = 'sent';
            $sdiStatus = strtolower($marking);
        }
        Database::execute(
            'UPDATE sdi_transmissions SET status = ?, reject_reason = ?, updated_at = ? WHERE id = ?',
            [$status, mb_substr($reason, 0, 1000), date('Y-m-d H:i:s'), (int) $tx['id']]
        );
        if ($sdiStatus !== null) {
            $sql = 'UPDATE commercial_docs SET sdi_status = ?, updated_at = ?';
            $params = [$sdiStatus, date('Y-m-d H:i:s')];
            if ($docStatus !== null) {
                $sql .= ', status = ?';
                $params[] = $docStatus;
            }
            $sql .= ' WHERE id = ? AND household_id = ?';
            $params[] = (int) $tx['commercial_doc_id'];
            $params[] = (int) $tx['household_id'];
            Database::execute($sql, $params);
        }
        if ($status === 'rejected') {
            InvoiceIssuer::log((int) $tx['household_id'], (int) $tx['commercial_doc_id'], (int) $tx['created_by'], 'sdi_scarto', $reason);
        }
    }

    /** @param array<string, mixed> $note */
    private static function notificationReason(array $note): string
    {
        $message = $note['message'] ?? [];
        if (is_string($message)) {
            return $message;
        }
        if (!is_array($message)) {
            return (string) ($note['notice'] ?? '');
        }
        $lista = $message['lista_errori']['errore'] ?? $message['lista_errori'] ?? null;
        if (is_array($lista)) {
            $parts = [];
            $items = isset($lista['codice']) ? [$lista] : $lista;
            foreach ($items as $err) {
                if (is_array($err)) {
                    $parts[] = trim((string) ($err['codice'] ?? '') . ' ' . (string) ($err['descrizione'] ?? ''));
                }
            }
            if ($parts !== []) {
                return implode('; ', $parts);
            }
        }

        return (string) ($message['note'] ?? $note['notice'] ?? '');
    }

    /** @param array<string, mixed> $data */
    private static function applyCustomerEvent(string $event, array $data, array $payload): void
    {
        $invoice = is_array($data['invoice'] ?? null) ? $data['invoice'] : $data;
        $uuid = (string) ($invoice['uuid'] ?? $payload['uuid'] ?? $data['uuid'] ?? '');
        if ($uuid === '') {
            $notification = is_array($data['notification'] ?? null) ? $data['notification'] : [];
            $uuid = (string) ($notification['invoice_uuid'] ?? '');
        }
        if ($uuid === '') {
            return;
        }
        $environment = SdiConfig::environment();
        $tx = Database::fetch(
            'SELECT * FROM sdi_transmissions WHERE uuid = ? AND environment = ? LIMIT 1',
            [$uuid, $environment]
        );
        if ($tx === null) {
            return;
        }
        $marking = strtoupper((string) ($payload['marking'] ?? $invoice['marking'] ?? $data['marking'] ?? ''));
        $reason = (string) ($payload['notice'] ?? $data['notice'] ?? '');
        $notification = is_array($data['notification'] ?? null) ? $data['notification'] : [];
        if ($reason === '' && $notification !== []) {
            $reason = self::notificationReason($notification);
            if (strtoupper((string) ($notification['type'] ?? '')) === 'NS') {
                $marking = 'REJECTED';
            }
        }
        if ($event === 'invoice-status-invoice-error') {
            $marking = 'INVOICE-ERROR';
        }
        self::applyMarking($tx, $marking !== '' ? $marking : 'SENT', $reason);
    }

    /** @param array<string, mixed> $data */
    public static function importSupplierInvoice(array $data, string $environment): void
    {
        $invoice = is_array($data['invoice'] ?? null) ? $data['invoice'] : $data;
        $uuid = (string) ($invoice['uuid'] ?? '');
        if ($uuid === '') {
            return;
        }
        $recipient = $invoice['recipient'] ?? [];
        $fiscal = '';
        if (is_array($recipient)) {
            $fiscal = ItalianFiscalId::normalizeVat((string) ($recipient['businessVatNumberCode'] ?? $recipient['fiscal_id'] ?? ''));
        }
        $payload = $invoice['payload'] ?? null;
        if ($fiscal === '' && is_array($payload)) {
            $fiscal = ItalianFiscalId::normalizeVat((string) ($payload['fattura_elettronica_header']['cessionario_committente']['dati_anagrafici']['id_fiscale_iva']['id_codice'] ?? ''));
        }
        $company = $fiscal !== ''
            ? Database::fetch('SELECT * FROM sdi_companies WHERE vat_number = ? LIMIT 1', [$fiscal])
            : null;
        if ($company === null) {
            return;
        }
        $hid = (int) $company['household_id'];
        $dup = Database::fetch(
            'SELECT id FROM sdi_received_invoices WHERE household_id = ? AND environment = ? AND uuid = ? LIMIT 1',
            [$hid, $environment, $uuid]
        );
        if ($dup !== null) {
            return;
        }
        $xml = '';
        $download = SdiOpenApiClient::downloadInvoiceXml($uuid, $environment);
        if ($download['ok']) {
            $xml = $download['body'];
        }
        $parsed = self::parseInvoiceXml($xml, is_array($payload) ? $payload : []);
        $dupBiz = Database::fetch(
            'SELECT id FROM sdi_received_invoices WHERE household_id = ? AND supplier_vat = ? AND invoice_number = ? AND invoice_date = ? LIMIT 1',
            [$hid, $parsed['supplier_vat'], $parsed['number'], $parsed['date']]
        );
        if ($dupBiz !== null) {
            return;
        }
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$hid, 'owner']
        );
        $ownerId = (int) ($owner['user_id'] ?? 0);
        $contactId = self::matchOrCreateSupplier($ownerId, $parsed);
        $deadlineId = self::createPaymentDeadline($ownerId, $parsed, $contactId);
        Database::insert(
            'INSERT INTO sdi_received_invoices (household_id, environment, uuid, supplier_name, supplier_vat, invoice_number, invoice_date, total_amount, xml_body, payload_json, contact_id, deadline_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $hid,
                $environment,
                $uuid,
                $parsed['supplier_name'],
                $parsed['supplier_vat'],
                $parsed['number'],
                $parsed['date'],
                $parsed['total'],
                $xml,
                json_encode($invoice, JSON_UNESCAPED_UNICODE) ?: '',
                $contactId,
                $deadlineId,
                date('Y-m-d H:i:s'),
            ]
        );
        self::incrementUsage($hid, $environment, 'receive');
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{supplier_name:string,supplier_vat:string,number:string,date:string,total:string,due:string}
     */
    public static function parseInvoiceXml(string $xml, array $payload = []): array
    {
        $out = [
            'supplier_name' => '',
            'supplier_vat' => '',
            'number' => '',
            'date' => date('Y-m-d'),
            'total' => '0.00',
            'due' => '',
        ];
        if ($xml !== '') {
            $prev = libxml_use_internal_errors(true);
            $sx = simplexml_load_string($xml);
            libxml_use_internal_errors($prev);
            if ($sx !== false) {
                $sx->registerXPathNamespace('p', 'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2');
                $denom = $sx->xpath('//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Denominazione"]');
                $nome = $sx->xpath('//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Nome"]');
                $cognome = $sx->xpath('//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Cognome"]');
                $vat = $sx->xpath('//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="IdFiscaleIVA"]/*[local-name()="IdCodice"]');
                $num = $sx->xpath('//*[local-name()="DatiGeneraliDocumento"]/*[local-name()="Numero"]');
                $date = $sx->xpath('//*[local-name()="DatiGeneraliDocumento"]/*[local-name()="Data"]');
                $tot = $sx->xpath('//*[local-name()="DatiGeneraliDocumento"]/*[local-name()="ImportoTotaleDocumento"]');
                $due = $sx->xpath('//*[local-name()="DataScadenzaPagamento"]');
                $out['supplier_name'] = trim((string) ($denom[0] ?? ''));
                if ($out['supplier_name'] === '') {
                    $out['supplier_name'] = trim((string) ($cognome[0] ?? '') . ' ' . (string) ($nome[0] ?? ''));
                }
                $out['supplier_vat'] = ItalianFiscalId::normalizeVat((string) ($vat[0] ?? ''));
                $out['number'] = trim((string) ($num[0] ?? ''));
                $out['date'] = trim((string) ($date[0] ?? $out['date']));
                $out['total'] = trim((string) ($tot[0] ?? '0.00'));
                $out['due'] = trim((string) ($due[0] ?? ''));
            }
        }
        if ($out['supplier_name'] === '' && $payload !== []) {
            $header = $payload['fattura_elettronica_header'] ?? [];
            $ced = is_array($header) ? ($header['cedente_prestatore'] ?? []) : [];
            $anag = is_array($ced) ? ($ced['dati_anagrafici']['anagrafica'] ?? []) : [];
            $out['supplier_name'] = (string) ($anag['denominazione'] ?? '');
            $out['supplier_vat'] = ItalianFiscalId::normalizeVat((string) ($ced['dati_anagrafici']['id_fiscale_iva']['id_codice'] ?? ''));
            $body = $payload['fattura_elettronica_body'][0] ?? [];
            $doc = is_array($body) ? ($body['dati_generali']['dati_generali_documento'] ?? []) : [];
            $out['number'] = (string) ($doc['numero'] ?? $out['number']);
            $out['date'] = (string) ($doc['data'] ?? $out['date']);
        }
        if ($out['due'] === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $out['due'])) {
            $out['due'] = $out['date'];
        }
        if ($out['supplier_name'] === '') {
            $out['supplier_name'] = 'Fornitore ' . ($out['supplier_vat'] !== '' ? $out['supplier_vat'] : 'SDI');
        }

        return $out;
    }

    /** @param array{supplier_name:string,supplier_vat:string,number:string,date:string,total:string,due:string} $parsed */
    private static function matchOrCreateSupplier(int $ownerId, array $parsed): int
    {
        if ($ownerId < 1) {
            return 0;
        }
        if ($parsed['supplier_vat'] !== '') {
            $row = Database::fetch(
                'SELECT id FROM contacts WHERE user_id = ? AND vat_number = ? LIMIT 1',
                [$ownerId, $parsed['supplier_vat']]
            );
            if ($row !== null) {
                return (int) $row['id'];
            }
        }
        $row = Database::fetch(
            'SELECT id FROM contacts WHERE user_id = ? AND company = ? LIMIT 1',
            [$ownerId, $parsed['supplier_name']]
        );
        if ($row !== null) {
            return (int) $row['id'];
        }

        return Contact::create([
            'user_id' => $ownerId,
            'company' => $parsed['supplier_name'],
            'display_as' => $parsed['supplier_name'],
            'subject_type' => 'company',
            'vat_number' => $parsed['supplier_vat'],
            'shared_with_family' => 1,
        ]);
    }

    /** @param array{supplier_name:string,supplier_vat:string,number:string,date:string,total:string,due:string} $parsed */
    private static function createPaymentDeadline(int $ownerId, array $parsed, int $contactId): int
    {
        if ($ownerId < 1) {
            return 0;
        }
        $amount = is_numeric($parsed['total']) ? (float) $parsed['total'] : 0.0;

        return Deadline::create([
            'user_id' => $ownerId,
            'title' => 'Pagamento fattura ' . ($parsed['number'] !== '' ? $parsed['number'] : 'fornitore'),
            'description' => $parsed['supplier_name'] . ($contactId > 0 ? '' : ''),
            'due_on' => $parsed['due'],
            'amount' => $amount,
            'recipient' => $parsed['supplier_name'],
            'recipient_type' => 'fornitore',
            'shared_with_family' => 1,
            'is_active' => 1,
        ]);
    }

    private static function pollReceivedInvoices(): int
    {
        $imported = 0;
        $companies = Database::fetchAll("SELECT * FROM sdi_companies WHERE enabled = 1 AND vat_status = 'approved'");
        foreach ($companies as $company) {
            $opts = self::optionsFor((int) $company['household_id']);
            if (!$opts['receive_passive']) {
                continue;
            }
            $vat = ItalianFiscalId::normalizeVat((string) $company['vat_number']);
            $list = SdiOpenApiClient::listInvoices(['type' => 1, 'recipient' => $vat, 'itemsPerPage' => 30]);
            if (!$list['ok'] || !is_array($list['data'])) {
                continue;
            }
            foreach ($list['data'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $before = Database::fetch(
                    'SELECT id FROM sdi_received_invoices WHERE uuid = ? AND household_id = ?',
                    [(string) ($item['uuid'] ?? ''), (int) $company['household_id']]
                );
                self::importSupplierInvoice(['invoice' => $item], SdiConfig::environment());
                $after = Database::fetch(
                    'SELECT id FROM sdi_received_invoices WHERE uuid = ? AND household_id = ?',
                    [(string) ($item['uuid'] ?? ''), (int) $company['household_id']]
                );
                if ($before === null && $after !== null) {
                    $imported++;
                }
            }
        }

        return $imported;
    }

    private static function callbackSeen(string $fingerprint): bool
    {
        $row = Database::fetch('SELECT id FROM sdi_callback_events WHERE fingerprint = ? LIMIT 1', [$fingerprint]);

        return $row !== null;
    }

    private static function rememberCallback(string $fingerprint, string $event): void
    {
        try {
            Database::insert(
                'INSERT INTO sdi_callback_events (fingerprint, event_name, created_at) VALUES (?, ?, ?)',
                [$fingerprint, mb_substr($event, 0, 80), date('Y-m-d H:i:s')]
            );
        } catch (\Throwable) {
            // unique race: already stored
        }
    }

    private static function incrementUsage(int $householdId, string $environment, string $kind): void
    {
        $month = date('Y-m');
        $row = Database::fetch(
            'SELECT id, send_count, receive_count FROM sdi_usage WHERE household_id = ? AND environment = ? AND month = ?',
            [$householdId, $environment, $month]
        );
        if ($row === null) {
            Database::insert(
                'INSERT INTO sdi_usage (household_id, environment, month, send_count, receive_count) VALUES (?, ?, ?, ?, ?)',
                [$householdId, $environment, $month, $kind === 'send' ? 1 : 0, $kind === 'receive' ? 1 : 0]
            );
        } elseif ($kind === 'send') {
            Database::execute('UPDATE sdi_usage SET send_count = send_count + 1 WHERE id = ?', [(int) $row['id']]);
        } else {
            Database::execute('UPDATE sdi_usage SET receive_count = receive_count + 1 WHERE id = ?', [(int) $row['id']]);
        }
        self::maybeQuotaAlerts($householdId);
    }

    private static function usageCount(int $householdId, string $environment, string $month): int
    {
        $row = Database::fetch(
            'SELECT send_count, receive_count FROM sdi_usage WHERE household_id = ? AND environment = ? AND month = ?',
            [$householdId, $environment, $month]
        );

        return (int) ($row['send_count'] ?? 0) + (int) ($row['receive_count'] ?? 0);
    }

    private static function globalUsage(string $environment, string $month): int
    {
        $row = Database::fetch(
            'SELECT SUM(send_count + receive_count) AS n FROM sdi_usage WHERE environment = ? AND month = ?',
            [$environment, $month]
        );

        return (int) ($row['n'] ?? 0);
    }

    private static function companyQuota(int $householdId): int
    {
        $row = self::company($householdId);
        if ($row !== null && $row['monthly_quota'] !== null && $row['monthly_quota'] !== '') {
            return max(0, (int) $row['monthly_quota']);
        }
        $owner = Database::fetch(
            'SELECT user_id FROM household_users WHERE household_id = ? AND role = ? LIMIT 1',
            [$householdId, 'owner']
        );
        $user = $owner ? User::find((int) $owner['user_id']) : null;
        $profileId = (int) ($user['account_profile_id'] ?? 0);
        if ($profileId > 0 && Database::tableExists('sdi_plans')) {
            $plan = Database::fetch('SELECT monthly_quota FROM sdi_plans WHERE account_profile_id = ?', [$profileId]);
            if ($plan !== null && $plan['monthly_quota'] !== null && $plan['monthly_quota'] !== '') {
                return max(0, (int) $plan['monthly_quota']);
            }
        }

        return SdiConfig::defaultQuota();
    }

    private static function maybeQuotaAlerts(?int $householdId = null): void
    {
        $month = date('Y-m');
        $environment = SdiConfig::environment();
        $targets = $householdId !== null
            ? [$householdId]
            : array_map(static fn (array $r): int => (int) $r['household_id'], Database::fetchAll('SELECT household_id FROM sdi_companies WHERE enabled = 1'));
        foreach ($targets as $hid) {
            $quota = self::companyQuota($hid);
            if ($quota < 1) {
                continue;
            }
            $used = self::usageCount($hid, $environment, $month);
            if ($used < (int) ceil($quota * 0.8)) {
                continue;
            }
            $flag = 'sdi_quota_alert_' . $hid . '_' . $month;
            if (Settings::get($flag, '') === '1') {
                continue;
            }
            Settings::put($flag, '1');
            $to = Settings::get('contact_email', '');
            if ($to !== '') {
                Mailer::send(
                    $to,
                    'BizPlan: quota SDI all’80%',
                    '<p>L’azienda #' . $hid . ' ha usato ' . $used . ' invii/ricezioni SDI su una quota di ' . $quota . ' nel mese ' . $month . '.</p>'
                );
            }
        }
    }
}
