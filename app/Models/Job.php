<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Response;
use App\Services\InvoiceCollections;

final class Job extends UserScopedModel
{
    protected static string $table = 'jobs';
    protected static array $fillable = [
        'user_id', 'household_id', 'contact_id', 'customer_name', 'site_address',
        'status', 'starts_on', 'ends_on', 'responsible_user_id', 'notes', 'shared_with_family',
    ];

    public const STATUSES = [
        'aperta' => 'Aperta',
        'in_corso' => 'In corso',
        'sospesa' => 'Sospesa',
        'chiusa' => 'Chiusa',
    ];

    /** @return list<array<string, mixed>> */
    public static function listed(int $householdId, int $viewerId, array $filters = []): array
    {
        [$visSql, $visParams] = HouseholdAccess::ownOrSharedSql('j.user_id', 'j.shared_with_family', $viewerId);
        $sql = 'SELECT j.*, u.name AS owner_name, r.name AS responsible_name
             FROM jobs j
             LEFT JOIN users u ON u.id = j.user_id
             LEFT JOIN users r ON r.id = j.responsible_user_id
             WHERE j.household_id = ?' . $visSql;
        $params = [$householdId, ...$visParams];
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (LOWER(j.customer_name) LIKE ? OR LOWER(j.site_address) LIKE ? OR LOWER(COALESCE(j.notes, \'\')) LIKE ?)';
            $like = '%' . mb_strtolower($q) . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && isset(self::STATUSES[$status])) {
            $sql .= ' AND j.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY j.id DESC';

        return Database::fetchAll($sql, $params);
    }

    /** @return list<array{id:int,label:string}> */
    public static function options(int $userId): array
    {
        if (!Database::tableExists('jobs') || !module_enabled(\App\Models\User::find($userId), 'jobs')) {
            return [];
        }
        $hid = Household::ensure($userId);
        $rows = self::listed($hid, $userId);
        $out = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['customer_name'] ?? ''));
            $site = trim((string) ($row['site_address'] ?? ''));
            if ($site !== '') {
                $label .= ($label !== '' ? ' · ' : '') . $site;
            }
            $out[] = ['id' => (int) $row['id'], 'label' => $label !== '' ? $label : ('Commessa #' . (int) $row['id'])];
        }

        return $out;
    }

    public static function idForHousehold(int $jobId, int $userId): ?int
    {
        if ($jobId < 1 || !Database::tableExists('jobs')) {
            return null;
        }
        $row = Database::fetch(
            'SELECT id FROM jobs WHERE id = ? AND household_id = ? LIMIT 1',
            [$jobId, Household::ensure($userId)]
        );

        return $row !== null ? (int) $row['id'] : null;
    }

    /** @return array<string, mixed> */
    public static function findAccessible(int $id, int $userId, string $action = HouseholdAccess::ACTION_VIEW): array
    {
        $row = Database::fetch('SELECT * FROM jobs WHERE id = ? LIMIT 1', [$id]);
        if ($row === null || (int) ($row['household_id'] ?? 0) !== Household::ensure($userId)) {
            Response::abort(404, 'Commessa non trovata.');
        }
        $ownerId = (int) ($row['user_id'] ?? 0);
        $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
        $ok = $action === HouseholdAccess::ACTION_EDIT
            ? HouseholdAccess::canEditRecord($userId, $ownerId, 'jobs', $shared)
            : HouseholdAccess::canViewRecord($userId, $ownerId, 'jobs', $shared);
        if ($ok) {
            return $row;
        }
        if (HouseholdAccess::canViewRecord($userId, $ownerId, 'jobs', $shared)) {
            Response::abort(403, 'Non hai il permesso su questa commessa.');
        }
        Response::abort(404, 'Commessa non trovata.');
    }

    /**
     * @return array{quoted:float,invoiced:float,collected:float,costs:float,quotes:list<array<string,mixed>>,orders:list<array<string,mixed>>,ddts:list<array<string,mixed>>,invoices:list<array<string,mixed>>,reports:list<array<string,mixed>>,events:list<array<string,mixed>>,expenses:list<array<string,mixed>>,documents:list<array<string,mixed>>}
     */
    public static function card(int $jobId, int $householdId): array
    {
        $docs = Database::fetchAll(
            'SELECT * FROM commercial_docs WHERE household_id = ? AND job_id = ? ORDER BY doc_date DESC, id DESC',
            [$householdId, $jobId]
        );
        $quotes = $orders = $ddts = $invoices = [];
        $quoted = 0.0;
        $invoiced = 0.0;
        $collected = 0.0;
        foreach ($docs as $doc) {
            $kind = (string) ($doc['kind'] ?? '');
            if ($kind === 'quote') {
                $quotes[] = $doc;
                $quoted += (float) ($doc['total_amount'] ?? 0);
            } elseif ($kind === 'order') {
                $orders[] = $doc;
            } elseif ($kind === 'ddt') {
                $ddts[] = $doc;
            } elseif ($kind === 'invoice') {
                $invoices[] = $doc;
                if (CommercialDoc::isIssued($doc) || (string) ($doc['status'] ?? '') !== 'bozza') {
                    $invoiced += (float) ($doc['total_amount'] ?? 0);
                }
                $collected += (float) InvoiceCollections::collectedAmount((int) $doc['id']);
            }
        }
        $reports = Database::tableExists('work_reports') && Database::columnExists('work_reports', 'job_id')
            ? Database::fetchAll('SELECT * FROM work_reports WHERE job_id = ? ORDER BY report_date DESC, id DESC', [$jobId])
            : [];
        $events = Database::columnExists('events', 'job_id')
            ? Database::fetchAll('SELECT * FROM events WHERE job_id = ? ORDER BY start_at DESC, id DESC', [$jobId])
            : [];
        $expenses = Database::columnExists('transactions', 'job_id')
            ? Database::fetchAll('SELECT * FROM transactions WHERE job_id = ? ORDER BY occurred_on DESC, id DESC', [$jobId])
            : [];
        $costs = 0.0;
        foreach ($expenses as $tx) {
            if ((string) ($tx['type'] ?? '') === 'expense') {
                $costs += (float) ($tx['amount'] ?? 0);
            }
        }
        $documents = Database::columnExists('company_assets', 'job_id')
            ? Database::fetchAll(
                'SELECT * FROM company_assets WHERE household_id = ? AND job_id = ? ORDER BY id DESC',
                [$householdId, $jobId]
            )
            : [];

        return [
            'quoted' => round($quoted, 2),
            'invoiced' => round($invoiced, 2),
            'collected' => round($collected, 2),
            'costs' => round($costs, 2),
            'quotes' => $quotes,
            'orders' => $orders,
            'ddts' => $ddts,
            'invoices' => $invoices,
            'reports' => $reports,
            'events' => $events,
            'expenses' => $expenses,
            'documents' => $documents,
        ];
    }
}
