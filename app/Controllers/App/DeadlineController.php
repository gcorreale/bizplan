<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Deadline;
use App\Models\DeadlineArchiveFolder;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdParam;
use App\Services\DeadlineExcelImport;
use App\Services\FilePreview;
use App\Services\RecordAttachments;

final class DeadlineController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'deadlines');
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        [$scopeIds, $chi, $scopeLabel] = $this->scope($request->string('chi', 'famiglia'), $uid, $shared, $ids);
        $today = date('Y-m-d');
        Deadline::autoCompletePast($ids, $today);
        $showMonthTotal = $request->string('totale') === '1' || $request->has('mese');
        $month = $request->string('mese');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }
        $titleFilter = mb_substr($request->string('titolo'), 0, 160);
        $dateFrom = parse_date_ymd($request->string('dal'));
        $dateTo = parse_date_ymd($request->string('al'));
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $recipient = mb_substr($request->string('destinatario'), 0, 120);
        $recipientType = $request->string('tipo_destinatario');
        if (!array_key_exists($recipientType, deadline_recipient_types())) {
            $recipientType = '';
        }
        $payer = mb_substr($request->string('chi_paga'), 0, 120);
        $amountRaw = mb_substr(trim($request->string('importo')), 0, 40);
        $amount = $amountRaw !== '' ? parse_amount_it($amountRaw) : null;
        $status = $request->string('stato', 'aperte');
        if (!in_array($status, ['tutte', 'aperte', 'completate', 'disattivate', 'archiviate'], true)) {
            $status = 'aperte';
        }
        $archiveFolderFilter = max(0, $request->int('cartella_archivio', 0));
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $archiveFolders = DeadlineArchiveFolder::listedForUsers($ids);
        $costCenterOptions = Deadline::costCenters($scopeIds, $uid);
        $costCenters = [];
        foreach ($this->costCenterFilter($request->input('centro_costo')) as $costCenter) {
            if (in_array($costCenter, $costCenterOptions, true)) {
                $costCenters[] = $costCenter;
                continue;
            }
            // Accetta anche valore digitato/case diverso già presente (match case-insensitive).
            foreach ($costCenterOptions as $option) {
                if (mb_strtolower($option) === mb_strtolower($costCenter)) {
                    $costCenters[] = $option;
                    break;
                }
            }
        }
        $listFilters = [
            'title' => $titleFilter,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'recipient' => $recipient,
            'recipient_type' => $recipientType,
            'cost_centers' => $costCenters,
            'payer' => $payer,
            'amount_raw' => $amountRaw,
            'amount' => $amount,
            'status' => match ($status) {
                'aperte' => 'open',
                'completate' => 'completed',
                'disattivate' => 'inactive',
                'archiviate' => 'archived',
                default => '',
            },
        ];
        if ($status === 'archiviate' && $archiveFolderFilter > 0) {
            $listFilters['archive_folder_id'] = $archiveFolderFilter;
        }
        if ($showMonthTotal && $status !== 'archiviate') {
            $listFilters['month'] = $month;
        }
        $filtered = Deadline::listed($scopeIds, $uid, true, $listFilters);
        [$items, $page, $totalPages, $totalRows] = paginate_slice($filtered, $page, $perPage);
        $monthTotal = $showMonthTotal && $status !== 'archiviate'
            ? Deadline::monthTotal($scopeIds, $uid, $month)
            : ['total' => 0.0, 'count' => 0, 'with_amount' => 0];
        $allForMonths = Deadline::listed($scopeIds, $uid, true);
        $printQuery = array_filter([
            'totale' => $showMonthTotal ? '1' : null,
            'mese' => $showMonthTotal ? $month : null,
            'titolo' => $titleFilter !== '' ? $titleFilter : null,
            'dal' => $dateFrom !== '' ? $dateFrom : null,
            'al' => $dateTo !== '' ? $dateTo : null,
            'destinatario' => $recipient !== '' ? $recipient : null,
            'tipo_destinatario' => $recipientType !== '' ? $recipientType : null,
            'centro_costo' => count($costCenters) === 1 ? $costCenters[0] : ($costCenters ?: null),
            'chi_paga' => $payer !== '' ? $payer : null,
            'importo' => $amountRaw !== '' ? $amountRaw : null,
            'stato' => $status,
            'cartella_archivio' => $status === 'archiviate' && $archiveFolderFilter > 0
                ? (string) $archiveFolderFilter
                : null,
            'chi' => $chi,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            View::render('app.deadlines-print', [
                'title' => 'Stampa scadenze',
                'items' => $filtered,
                'today' => $today,
                'currentUserId' => $uid,
                'showMonthTotal' => $showMonthTotal,
                'month' => $month,
                'monthTotal' => $monthTotal,
                'statusFilter' => $status,
                'chi' => $chi,
                'scopeLabel' => $scopeLabel,
                'shared' => $shared,
                'titleFilter' => $titleFilter,
                'dateFrom' => $dateFrom,
                'dateTo' => $dateTo,
                'recipientFilter' => $recipient,
                'recipientTypeFilter' => $recipientType,
                'costCenterFilter' => $costCenters,
                'payerFilter' => $payer,
                'amountFilter' => $amountRaw,
            ], '');
        }
        View::render('app.deadlines', [
            'title' => 'Scadenze',
            'items' => $items,
            'today' => $today,
            'alerts' => Deadline::alerting($ids, $uid, $today),
            'currentUserId' => $uid,
            'showMonthTotal' => $showMonthTotal,
            'month' => $month,
            'monthTotal' => $monthTotal,
            'monthOptions' => $this->monthOptions($allForMonths, $today),
            'titleFilter' => $titleFilter,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'recipientFilter' => $recipient,
            'recipientTypeFilter' => $recipientType,
            'costCenterFilter' => $costCenters,
            'costCenterOptions' => $costCenterOptions,
            'payerFilter' => $payer,
            'amountFilter' => $amountRaw,
            'statusFilter' => $status,
            'archiveFolderFilter' => $archiveFolderFilter,
            'archiveFolders' => $archiveFolders,
            'perPage' => $perPage,
            'page' => $page,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'chi' => $chi,
            'scopeLabel' => $scopeLabel,
            'shared' => $shared,
            'canEditDeadlines' => HouseholdAccess::can($uid, 'deadlines', HouseholdAccess::ACTION_EDIT),
            'printUrl' => '/app/scadenze?' . http_build_query($printQuery),
        ], 'app');
    }

    public function downloadTemplate(Request $request): void
    {
        Response::download(
            DeadlineExcelImport::templateBinary(),
            'template_scadenze.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    }

    public function importForm(Request $request): void
    {
        View::render('app.deadline-import', [
            'title' => 'Importa scadenze',
        ], 'app');
    }

    public function import(Request $request): void
    {
        $uid = Auth::userId();
        $file = $request->file('file');
        if ($file === null) {
            Session::flash('error', 'Scegli un file Excel (.xlsx).');
            Response::redirect('/app/scadenze/importa');
        }
        try {
            $result = DeadlineExcelImport::importFromUpload(
                $uid,
                $file,
                $request->bool('shared_with_family')
            );
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/scadenze/importa');
        }
        $msg = 'Importate ' . (int) $result['imported'] . ' scadenze.';
        if ((int) ($result['duplicates'] ?? 0) > 0) {
            $msg .= ' Duplicate saltate: ' . (int) $result['duplicates'] . '.';
        }
        if ((int) $result['skipped'] > 0) {
            $msg .= ' Non valide/vuote: ' . (int) $result['skipped'] . '.';
        }
        if ($result['errors'] !== []) {
            $msg .= ' ' . implode(' ', $result['errors']);
        }
        $ok = (int) $result['imported'] > 0
            || ((int) ($result['duplicates'] ?? 0) > 0 && (int) $result['skipped'] === 0 && $result['errors'] === []);
        Session::flash($ok ? 'success' : 'error', $msg);
        Response::redirect('/app/scadenze');
    }

    public function create(Request $request): void
    {
        $uid = Auth::userId();
        View::render('app.deadline-form', [
            'title' => 'Nuova scadenza',
            'deadline' => null,
            'attachments' => [],
            'people' => Household::members($uid),
            'currentUserId' => $uid,
            'backTo' => $this->backTo($request, '/app/scadenze'),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        [$payload, $cadence, $amountMode] = $this->payload($request, true, $uid);
        $created = $this->createInstallmentSeries($uid, $payload, $cadence, $amountMode);
        $this->storeAttachments($request, $created['first_id'], $uid);
        $count = $created['count'];
        Session::flash(
            'success',
            $count > 1
                ? 'Create ' . $count . ' scadenze a rate.'
                : 'Scadenza creata.'
        );
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function detail(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $deadline['owner_name'] = record_user_name((int) ($deadline['user_id'] ?? 0));
        $attachments = [];
        foreach (Deadline::attachments((int) $deadline['id']) as $file) {
            $file['href'] = '/app/scadenze/' . (int) $deadline['id'] . '/allegati/' . (int) ($file['id'] ?? 0);
            $attachments[] = $file;
        }
        View::render('app.record-detail', [
            'kind' => 'deadline',
            'heading' => (string) ($deadline['title'] ?? 'Scadenza'),
            'record' => $deadline,
            'attachments' => $attachments,
            'people' => Household::members($uid),
            'currentUserId' => $uid,
        ], '');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $canEdit = HouseholdAccess::canEditRecord(
            $uid,
            (int) ($deadline['user_id'] ?? 0),
            'deadlines',
            (int) ($deadline['shared_with_family'] ?? 0) === 1
        );
        View::render('app.deadline-form', [
            'title' => 'Modifica scadenza',
            'deadline' => $deadline,
            'attachments' => Deadline::attachments((int) $deadline['id']),
            'people' => Household::members($uid),
            'currentUserId' => $uid,
            'canEditDeadline' => $canEdit,
            'backTo' => $this->backTo($request, '/app/scadenze'),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        [$payload] = $this->payload($request, false, $uid);
        $today = date('Y-m-d');
        if ((string) ($payload['due_on'] ?? '') >= $today) {
            $payload['prevent_auto_complete'] = 0;
        }
        Deadline::updateById((int) $deadline['id'], $payload);
        $this->storeAttachments($request, (int) $deadline['id'], $uid);
        $this->removeAttachments($request, $uid);
        Session::flash('success', 'Scadenza aggiornata.');
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function downloadAttachment(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $att = Deadline::findAttachment((int) $request->param('attId'));
        if ($att === null || (int) ($att['deadline_id'] ?? 0) !== (int) $deadline['id']) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $full = FilePreview::safeResolveUpload((string) ($att['path'] ?? ''));
        if ($full === null) {
            Response::abort(404, 'Allegato non trovato.');
        }
        $body = (string) file_get_contents($full);
        $name = (string) ($att['original_name'] ?? 'file');
        $mime = (string) ($att['mime'] ?? 'application/octet-stream');
        Response::download($body, $name !== '' ? $name : 'file.bin', $mime !== '' ? $mime : 'application/octet-stream');
    }

    public function toggle(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        $active = (int) ($deadline['is_active'] ?? 0) === 1 ? 0 : 1;
        Deadline::updateById((int) $deadline['id'], [
            'is_active' => $active,
            'alert_muted' => $active === 1 ? 0 : 1,
        ]);
        Session::flash('success', $active === 1 ? 'Scadenza riattivata.' : 'Scadenza disattivata.');
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function complete(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        $done = (int) ($deadline['is_completed'] ?? 0) === 1;
        if ($done) {
            Deadline::updateById((int) $deadline['id'], $this->reopenFields($deadline));
            Session::flash('success', 'Scadenza riaperta.');
        } else {
            Deadline::updateById((int) $deadline['id'], [
                'is_completed' => 1,
                'alert_muted' => 1,
            ]);
            Session::flash('success', 'Scadenza completata.');
        }
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    /**
     * Una scadenza già passata riaperta a mano non deve richiudersi da sola al prossimo controllo.
     *
     * @param array<string, mixed> $deadline
     * @return array<string, int>
     */
    private function reopenFields(array $deadline): array
    {
        $due = (string) ($deadline['due_on'] ?? '');

        return [
            'is_completed' => 0,
            'prevent_auto_complete' => $due < date('Y-m-d') ? 1 : 0,
            'alert_muted' => 0,
        ];
    }

    public function mute(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        if ($id > 0) {
            $deadline = Deadline::findAccessible($id, $uid, HouseholdAccess::ACTION_EDIT);
            Deadline::updateById((int) $deadline['id'], ['alert_muted' => 1]);
            Session::flash('success', 'Allarme disattivato per questa scadenza.');
            Response::redirect($this->backTo($request, '/app/scadenze'));
        }
        $ids = Household::memberIds($uid);
        $today = date('Y-m-d');
        $canEditShared = HouseholdAccess::can($uid, 'deadlines', HouseholdAccess::ACTION_EDIT);
        foreach (Deadline::alerting($ids, $uid, $today) as $row) {
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, (int) ($row['user_id'] ?? 0), 'deadlines', $shared)) {
                continue;
            }
            Deadline::updateById((int) $row['id'], ['alert_muted' => 1]);
        }
        $eventIds = HouseholdAccess::visibleMemberIds($uid, 'events');
        foreach (\App\Models\Event::alerting($eventIds, $uid, $today) as $row) {
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, (int) ($row['user_id'] ?? 0), 'events', $shared)) {
                continue;
            }
            \App\Models\Event::updateById((int) $row['id'], ['alert_muted' => 1]);
        }
        Session::flash('success', 'Allarmi silenziati.');
        Response::redirect($this->backTo($request, '/app'));
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        \App\Services\Trash::discardDeadline($deadline, $uid);
        Session::flash('success', 'Scadenza spostata nel cestino.');
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function bulk(Request $request): void
    {
        $uid = Auth::userId();
        $azione = $request->string('azione');
        $rawIds = $request->input('ids', []);
        if (!is_array($rawIds)) {
            $rawIds = [];
        }
        $ids = [];
        foreach ($rawIds as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === [] || !in_array($azione, ['annulla', 'completa', 'riapri', 'elimina', 'condividi', 'nascondi', 'archivia', 'ripristina'], true)) {
            Session::flash('error', 'Seleziona almeno una scadenza.');
            Response::redirect($this->backTo($request, '/app/scadenze'));
        }
        $archiveFolderId = null;
        if ($azione === 'archivia') {
            try {
                $archiveFolderId = $this->resolveArchiveFolder($request, $uid);
            } catch (\Throwable $e) {
                Session::flash('error', $e->getMessage());
                Response::redirect($this->backTo($request, '/app/scadenze'));
            }
        }
        $done = 0;
        $alreadyOpen = 0;
        foreach ($ids as $id) {
            $row = Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$id]);
            if (!is_array($row)) {
                continue;
            }
            $recordOwner = (int) ($row['user_id'] ?? 0);
            $shared = (int) ($row['shared_with_family'] ?? 0) === 1;
            if (!HouseholdAccess::canEditRecord($uid, $recordOwner, 'deadlines', $shared)) {
                continue;
            }
            $isAuthor = $recordOwner === $uid;
            $isPrincipal = HouseholdAccess::isPrincipalOf($uid, $recordOwner);
            if ($azione === 'elimina') {
                if (!$isAuthor && !$isPrincipal) {
                    continue;
                }
                \App\Services\Trash::discardDeadline($row, $uid);
                $done++;
                continue;
            }
            if ($azione === 'completa') {
                Deadline::updateById($id, [
                    'is_completed' => 1,
                    'alert_muted' => 1,
                ]);
                $done++;
                continue;
            }
            if ($azione === 'riapri') {
                if ((int) ($row['is_completed'] ?? 0) !== 1) {
                    $alreadyOpen++;
                    continue;
                }
                Deadline::updateById($id, $this->reopenFields($row));
                $done++;
                continue;
            }
            if ($azione === 'condividi') {
                if (!$isAuthor && !$isPrincipal) {
                    continue;
                }
                Deadline::updateById($id, [
                    'shared_with_family' => HouseholdAccess::sharedFlag($uid, 'deadlines', true),
                ]);
                $done++;
                continue;
            }
            if ($azione === 'nascondi') {
                if (!$isAuthor && !$isPrincipal) {
                    continue;
                }
                Deadline::updateById($id, ['shared_with_family' => 0]);
                $done++;
                continue;
            }
            if ($azione === 'archivia') {
                Deadline::updateById($id, [
                    'is_archived' => 1,
                    'archive_folder_id' => $archiveFolderId,
                    'archived_at' => date('Y-m-d H:i:s'),
                    'alert_muted' => 1,
                ]);
                $done++;
                continue;
            }
            if ($azione === 'ripristina') {
                Deadline::updateById($id, [
                    'is_archived' => 0,
                    'archive_folder_id' => null,
                    'archived_at' => null,
                    'alert_muted' => 0,
                ]);
                $done++;
                continue;
            }
            Deadline::updateById($id, [
                'is_active' => 0,
                'alert_muted' => 1,
            ]);
            $done++;
        }
        $msg = match ($azione) {
            'completa' => $done === 1 ? '1 scadenza completata.' : $done . ' scadenze completate.',
            'riapri' => $done === 1 ? '1 scadenza riaperta.' : $done . ' scadenze riaperte.',
            'elimina' => $done === 1 ? '1 scadenza eliminata.' : $done . ' scadenze eliminate.',
            'condividi' => $done === 1 ? '1 scadenza condivisa con l\'azienda.' : $done . ' scadenze condivise con l\'azienda.',
            'nascondi' => $done === 1 ? '1 scadenza non più condivisa.' : $done . ' scadenze non più condivise.',
            'archivia' => $done === 1 ? '1 scadenza archiviata.' : $done . ' scadenze archiviate.',
            'ripristina' => $done === 1 ? '1 scadenza ripristinata.' : $done . ' scadenze ripristinate.',
            default => $done === 1 ? '1 scadenza disattivata.' : $done . ' scadenze disattivate.',
        };
        if ($azione === 'riapri') {
            $msg .= bulk_skipped_note($alreadyOpen, count($ids) - $done - $alreadyOpen);
        }
        Session::flash('success', $msg);
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function restore(Request $request): void
    {
        $uid = Auth::userId();
        $deadline = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_EDIT);
        Deadline::updateById((int) $deadline['id'], [
            'is_archived' => 0,
            'archive_folder_id' => null,
            'archived_at' => null,
            'alert_muted' => 0,
        ]);
        Session::flash('success', 'Scadenza ripristinata.');
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    public function duplicateForm(Request $request): void
    {
        $uid = Auth::userId();
        $source = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $old = [
            'title' => (string) ($source['title'] ?? ''),
            'description' => (string) ($source['description'] ?? ''),
            'due_on' => (string) ($source['due_on'] ?? date('Y-m-d')),
            'amount' => $source['amount'] ?? '',
            'color' => (string) ($source['color'] ?? '#C45C26'),
            'is_active' => '1',
            'alert_muted' => '0',
            'shared_with_family' => (int) ($source['shared_with_family'] ?? 0) === 1 ? '1' : '0',
            'remind_before_minutes' => $source['remind_before_minutes'] ?? 0,
            'remind_from' => (string) ($source['remind_from'] ?? ''),
            'remind_to' => (string) ($source['remind_to'] ?? ''),
            'remind_all_day' => (int) ($source['remind_all_day'] ?? 1) === 1 ? '1' : '0',
            'payment_method' => (string) ($source['payment_method'] ?? ''),
            'installment_number' => $source['installment_number'] ?? 1,
            'installment_total' => $source['installment_total'] ?? 1,
            'installment_cadence' => 'monthly',
            'amount_mode' => 'repeat',
            'recipient' => (string) ($source['recipient'] ?? ''),
            'recipient_type' => (string) ($source['recipient_type'] ?? ''),
            'cost_center' => (string) ($source['cost_center'] ?? ''),
            'url' => (string) ($source['url'] ?? ''),
            'payer_mode' => (string) ($source['payer_mode'] ?? 'self'),
            'payer_user_id' => $source['payer_user_id'] ?? $uid,
            'payer_other' => (string) ($source['payer_other'] ?? ''),
            'is_completed' => '0',
        ];
        if ((string) ($old['payer_mode'] ?? '') === 'other') {
            $old['payer_choice'] = 'other';
        } elseif ((string) ($old['payer_mode'] ?? '') === 'member' && (int) ($old['payer_user_id'] ?? 0) > 0) {
            $old['payer_choice'] = 'member:' . (int) $old['payer_user_id'];
        } else {
            $old['payer_choice'] = 'self';
        }
        View::render('app.deadline-form', [
            'title' => 'Duplica scadenza',
            'deadline' => null,
            'old' => $old,
            'duplicating' => true,
            'sourceAttachments' => count(Deadline::attachments((int) $source['id'])),
            'attachments' => [],
            'people' => Household::members($uid),
            'currentUserId' => $uid,
            'canEditDeadline' => true,
            'backTo' => $this->backTo($request, '/app/scadenze'),
        ], 'app');
    }

    public function duplicate(Request $request): void
    {
        $uid = Auth::userId();
        $source = Deadline::findAccessible((int) $request->param('id'), $uid, HouseholdAccess::ACTION_VIEW);
        $dueOn = $request->string('due_on');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueOn)) {
            Validator::fail($request, ['due_on' => 'Scegli una data valida.']);
        }

        $paymentMethod = (string) ($source['payment_method'] ?? '');
        $installmentNumber = $source['installment_number'] ?? null;
        $installmentTotal = $source['installment_total'] ?? null;
        $cadence = '';
        $amountMode = 'repeat';
        $createSeries = false;

        if ($paymentMethod === 'installments') {
            $totRaw = trim((string) $request->input('installment_total', (string) ($installmentTotal ?? '1')));
            if ($totRaw === '' || !ctype_digit($totRaw) || (int) $totRaw < 1 || (int) $totRaw > 200) {
                Validator::fail($request, ['installment_total' => 'Indica quante rate sono in totale (1–200).']);
            }
            $installmentTotal = (int) $totRaw;

            $numRaw = trim((string) $request->input('installment_number', '1'));
            if ($numRaw === '' || !ctype_digit($numRaw) || (int) $numRaw < 1) {
                Validator::fail($request, ['installment_number' => 'Indica il numero della rata.']);
            }
            $installmentNumber = (int) $numRaw;
            if ($installmentNumber > $installmentTotal) {
                Validator::fail($request, ['installment_number' => 'Il numero rata non può superare il totale.']);
            }

            $cadence = $request->string('installment_cadence', 'monthly');
            if ($installmentTotal > 1 && !array_key_exists($cadence, installment_cadences())) {
                Validator::fail($request, ['installment_cadence' => 'Scegli la cadenza delle rate.']);
            }
            if ($installmentTotal === 1) {
                $cadence = '';
            }
            $amountMode = $request->string('amount_mode', 'repeat');
            if (!in_array($amountMode, ['repeat', 'divide'], true)) {
                Validator::fail($request, ['amount_mode' => 'Scegli se ripetere o dividere l’importo.']);
            }
            $createSeries = $request->bool('create_series')
                || ($installmentNumber === 1 && $installmentTotal > 1 && $cadence !== '');
        }

        $copy = [
            'title' => (string) $source['title'],
            'description' => (string) ($source['description'] ?? ''),
            'due_on' => $dueOn,
            'amount' => $source['amount'] ?? null,
            'color' => (string) ($source['color'] ?? '#C45C26'),
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => HouseholdAccess::sharedFlag(
                $uid,
                'deadlines',
                (int) ($source['shared_with_family'] ?? 0) === 1
            ),
            'remind_before_minutes' => remind_before_normalize($source['remind_before_minutes'] ?? 0),
            'remind_from' => $source['remind_from'] ?? null,
            'remind_to' => $source['remind_to'] ?? null,
            'remind_all_day' => (int) ($source['remind_all_day'] ?? 1) === 1 ? 1 : 0,
            'payment_method' => $paymentMethod,
            'installment_number' => $installmentNumber,
            'installment_total' => $installmentTotal,
            'installment_group_id' => '',
            'recipient' => (string) ($source['recipient'] ?? ''),
            'recipient_type' => (string) ($source['recipient_type'] ?? ''),
            'cost_center' => (string) ($source['cost_center'] ?? ''),
            'url' => (string) ($source['url'] ?? ''),
            'payer_mode' => (string) ($source['payer_mode'] ?? 'self'),
            'payer_user_id' => $source['payer_user_id'] ?? null,
            'payer_other' => (string) ($source['payer_other'] ?? ''),
            'is_completed' => 0,
            'prevent_auto_complete' => 0,
            'is_archived' => 0,
            'archive_folder_id' => null,
            'archived_at' => null,
        ];

        if ($paymentMethod === 'installments' && $createSeries) {
            $created = $this->createInstallmentSeries($uid, $copy, $cadence, $amountMode);
            $this->storeAttachments($request, $created['first_id'], $uid);
            Session::flash(
                'success',
                $created['count'] === 1 ? 'Scadenza duplicata.' : ('Serie duplicata: create ' . $created['count'] . ' rate.')
            );
        } else {
            $newId = Deadline::create(['user_id' => $uid, ...$copy]);
            $this->storeAttachments($request, $newId, $uid);
            Session::flash('success', 'Scadenza duplicata.');
        }
        Response::redirect($this->backTo($request, '/app/scadenze'));
    }

    /**
     * @return array{0:array<string, mixed>,1:string,2:string}
     */
    private function payload(Request $request, bool $creating, int $uid): array
    {
        $errors = Validator::validate($request->all(), [
            'title' => 'required|max:120',
            'due_on' => 'required',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $color = $request->string('color', '#C45C26');
        $amountRaw = trim((string) $request->input('amount', ''));
        $amount = null;
        if ($amountRaw !== '') {
            $amount = parse_amount_it($amountRaw);
            if ($amount === null) {
                Validator::fail($request, ['amount' => 'Indica un importo valido (es. 1.234,56).']);
            }
        }

        $active = $request->has('is_active_present')
            ? ($request->bool('is_active') ? 1 : 0)
            : 1;

        $paymentMethod = $request->string('payment_method');
        if ($paymentMethod !== '' && !array_key_exists($paymentMethod, payment_methods())) {
            Validator::fail($request, ['payment_method' => 'Scegli una modalità di pagamento valida.']);
        }

        $installmentNumber = null;
        $installmentTotal = null;
        $cadence = '';
        $amountMode = 'repeat';
        if ($paymentMethod === 'installments') {
            $totRaw = trim((string) $request->input('installment_total', ''));
            if ($totRaw === '' || !ctype_digit($totRaw) || (int) $totRaw < 1 || (int) $totRaw > 200) {
                Validator::fail($request, ['installment_total' => 'Indica quante rate sono in totale (1–200).']);
            }
            $installmentTotal = (int) $totRaw;
            if ($creating) {
                $installmentNumber = 1;
                $cadence = $request->string('installment_cadence', 'monthly');
                if ($installmentTotal > 1 && !array_key_exists($cadence, installment_cadences())) {
                    Validator::fail($request, ['installment_cadence' => 'Scegli la cadenza delle rate.']);
                }
                if ($installmentTotal === 1) {
                    $cadence = '';
                }
                $amountMode = $request->string('amount_mode', 'repeat');
                if (!in_array($amountMode, ['repeat', 'divide'], true)) {
                    Validator::fail($request, ['amount_mode' => 'Scegli se ripetere o dividere l’importo.']);
                }
            } else {
                $numRaw = trim((string) $request->input('installment_number', ''));
                if ($numRaw === '' || !ctype_digit($numRaw) || (int) $numRaw < 1) {
                    Validator::fail($request, ['installment_number' => 'Indica il numero della rata.']);
                }
                $installmentNumber = (int) $numRaw;
                if ($installmentNumber > $installmentTotal) {
                    Validator::fail($request, ['installment_number' => 'Il numero rata non può superare il totale.']);
                }
            }
        }

        $payerChoice = $request->string('payer_choice', 'self');
        $payerMode = 'self';
        $payerUserId = $uid;
        $payerOther = '';
        $memberIds = Household::memberIds($uid);
        if ($payerChoice === 'self') {
            $payerMode = 'self';
            $payerUserId = $uid;
        } elseif ($payerChoice === 'other') {
            $payerMode = 'other';
            $payerUserId = null;
            $payerOther = mb_substr($request->string('payer_other'), 0, 160);
            if ($payerOther === '') {
                Validator::fail($request, ['payer_other' => 'Indica chi paga.']);
            }
        } elseif (preg_match('/^member:(\d+)$/', $payerChoice, $m) === 1) {
            $payerUserId = (int) $m[1];
            if (!in_array($payerUserId, $memberIds, true)) {
                Validator::fail($request, ['payer_choice' => 'Scegli un componente dell\'azienda.']);
            }
            $payerMode = $payerUserId === $uid ? 'self' : 'member';
        } else {
            Validator::fail($request, ['payer_choice' => 'Scegli chi paga.']);
        }

        [$remindMinutes, $remindFrom, $remindTo, $remindAllDay] = $this->remindPayload($request);

        return [[
            'title' => $request->string('title'),
            'description' => $request->string('description'),
            'due_on' => $request->string('due_on'),
            'amount' => $amount,
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? $color : '#C45C26',
            'is_active' => $active,
            'alert_muted' => $request->bool('alert_muted') ? 1 : 0,
            'shared_with_family' => HouseholdAccess::sharedFlag(Auth::userId(), 'deadlines', $request->bool('shared_with_family')),
            'remind_before_minutes' => $remindMinutes,
            'remind_from' => $remindFrom,
            'remind_to' => $remindTo,
            'remind_all_day' => $remindAllDay,
            'payment_method' => $paymentMethod,
            'installment_number' => $installmentNumber,
            'installment_total' => $installmentTotal,
            'recipient' => mb_substr($request->string('recipient'), 0, 160),
            'recipient_type' => $this->resolveRecipientType($request, $uid),
            'cost_center' => mb_substr(trim($request->string('cost_center')), 0, 120),
            'url' => $this->optionalUrl($request),
            'payer_mode' => $payerMode,
            'payer_user_id' => $payerUserId,
            'payer_other' => $payerOther,
        ], $cadence, $amountMode];
    }

    private function optionalUrl(Request $request): string
    {
        $url = normalize_optional_http_url($request->string('url'));
        if ($url === null) {
            Validator::fail($request, ['url' => 'Inserisci un URL valido (es. https://esempio.it).']);
        }

        return $url;
    }

    /**
     * @return array{0:int,1:?string,2:?string,3:int}
     */
    private function remindPayload(Request $request): array
    {
        $minutes = remind_before_normalize($request->input('remind_before_minutes', 0));
        // Con hidden remind_all_day_present: checkbox assente = off; senza il campo (form vecchi) = on.
        $allDay = $request->has('remind_all_day_present')
            ? ($request->bool('remind_all_day') ? 1 : 0)
            : 1;
        $from = null;
        $to = null;
        if ($minutes === remind_before_range_minutes()) {
            $fromDate = trim($request->string('remind_from_date'));
            $toDate = trim($request->string('remind_to_date'));
            $fromTime = trim($request->string('remind_from_time'));
            $toTime = trim($request->string('remind_to_time'));
            $fromRaw = $fromDate . ($allDay === 1 || $fromTime === '' ? '' : (' ' . $fromTime));
            $toRaw = $toDate . ($allDay === 1 || $toTime === '' ? '' : (' ' . $toTime));
            $from = remind_datetime_normalize($fromRaw, $allDay === 1, false);
            $to = remind_datetime_normalize($toRaw, $allDay === 1, true);
            if ($from === null) {
                Validator::fail($request, ['remind_from' => 'Indica la data di inizio del promemoria.']);
            }
            if ($to === null) {
                Validator::fail($request, ['remind_to' => 'Indica la data di fine del promemoria.']);
            }
            $fromTs = remind_datetime_to_ts($from, false);
            $toTs = remind_datetime_to_ts($to, true);
            if ($fromTs === null || $toTs === null || $toTs < $fromTs) {
                Validator::fail($request, ['remind_to' => 'L’intervallo «Dal .. al» non è valido.']);
            }
        }

        return [$minutes, $from, $to, $allDay];
    }

    private function resolveArchiveFolder(Request $request, int $uid): int
    {
        $newName = mb_substr(trim($request->string('archive_folder_new')), 0, 120);
        if ($newName !== '') {
            return DeadlineArchiveFolder::findOrCreateByName($uid, $newName);
        }
        $folderId = (int) $request->input('archive_folder_id', 0);
        if ($folderId < 1) {
            throw new \InvalidArgumentException('Scegli una cartella di archivio o creane una nuova.');
        }
        $folder = DeadlineArchiveFolder::findAccessible($folderId, $uid);
        if ($folder === null) {
            throw new \InvalidArgumentException('Cartella di archivio non valida.');
        }

        return $folderId;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{count:int,first_id:int}
     */
    private function createInstallmentSeries(int $uid, array $payload, string $cadence, string $amountMode = 'repeat'): array
    {
        $total = (int) ($payload['installment_total'] ?? 0);
        $method = (string) ($payload['payment_method'] ?? '');
        $baseDue = (string) $payload['due_on'];
        $baseAmount = array_key_exists('amount', $payload) && $payload['amount'] !== null
            ? (float) $payload['amount']
            : null;
        $payload['is_completed'] = 0;
        $payload['prevent_auto_complete'] = 0;
        if ($method !== 'installments' || $total < 1) {
            $payload['installment_group_id'] = '';
            $firstId = Deadline::create(['user_id' => $uid, ...$payload]);

            return ['count' => 1, 'first_id' => $firstId];
        }
        $groupId = bin2hex(random_bytes(8));
        $payload['installment_group_id'] = $groupId;
        $amounts = installment_amounts($baseAmount, $total, $amountMode);
        $payload['installment_number'] = 1;
        $payload['amount'] = $amounts[0] ?? $baseAmount;
        $firstId = Deadline::create(['user_id' => $uid, ...$payload]);
        $created = 1;
        if ($total === 1 || $cadence === '' || installment_cadence_months($cadence) < 1) {
            return ['count' => $created, 'first_id' => $firstId];
        }
        for ($n = 2; $n <= $total; $n++) {
            $row = $payload;
            $row['installment_number'] = $n;
            $row['installment_group_id'] = $groupId;
            $row['due_on'] = installment_due_on($baseDue, $cadence, $n - 1);
            $row['amount'] = $amounts[$n - 1] ?? $baseAmount;
            $row['alert_muted'] = 0;
            $row['is_completed'] = 0;
            $row['prevent_auto_complete'] = 0;
            Deadline::create(['user_id' => $uid, ...$row]);
            $created++;
        }

        return ['count' => $created, 'first_id' => $firstId];
    }

    private function storeAttachments(Request $request, int $deadlineId, int $userId): void
    {
        if ($deadlineId < 1) {
            return;
        }
        RecordAttachments::storeUploaded(
            $request,
            $deadlineId,
            $userId,
            'deadlines',
            [Deadline::class, 'addAttachment'],
            $request->bool('shared_with_family'),
            'Scadenze',
            'Caricato dalla scadenza #'
        );
    }

    private function removeAttachments(Request $request, int $userId): void
    {
        $remove = $request->input('remove_attachments');
        if (!is_array($remove)) {
            return;
        }
        foreach ($remove as $attachmentId) {
            $aid = (int) $attachmentId;
            if ($aid > 0) {
                Deadline::deleteAttachmentOwned($aid, $userId);
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $shared
     * @param list<int> $ids
     * @return array{0:list<int>,1:string,2:string}
     */
    private function scope(string $chi, int $uid, array $shared, array $ids): array
    {
        if ($chi === '' || $chi === 'famiglia') {
            return [$ids, 'famiglia', 'Tutta l\'azienda'];
        }
        if ($chi === 'io') {
            return [[$uid], 'io', 'Solo tu'];
        }
        if ($chi === 'altri') {
            $others = array_values(array_filter($ids, static fn (int $id): bool => $id !== $uid));

            return [$others, 'altri', 'Tutti tranne te'];
        }
        $picked = (int) $chi;
        if ($picked > 0 && in_array($picked, $ids, true)) {
            if ($picked === $uid) {
                return [[$uid], 'io', 'Solo tu'];
            }
            $name = 'Questo collega';
            foreach ($shared as $member) {
                if ((int) $member['id'] === $picked) {
                    $name = (string) $member['name'];
                    break;
                }
            }

            return [[$picked], (string) $picked, 'Scadenze di ' . $name];
        }

        return [$ids, 'famiglia', 'Tutta l\'azienda'];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{value:string,label:string}>
     */
    private function monthOptions(array $items, string $today): array
    {
        $names = month_names_it();
        $keys = [];
        $keys[date('Y-m', strtotime($today) ?: time())] = true;
        foreach ($items as $row) {
            $due = (string) ($row['due_on'] ?? '');
            if (preg_match('/^(\d{4}-\d{2})/', $due, $m) === 1) {
                $keys[$m[1]] = true;
            }
        }
        for ($i = 0; $i < 6; $i++) {
            $keys[date('Y-m', strtotime('+' . $i . ' months', strtotime($today) ?: time()) ?: time())] = true;
        }
        ksort($keys);
        $out = [];
        foreach (array_keys($keys) as $value) {
            [$y, $m] = array_map('intval', explode('-', $value));
            $out[] = [
                'value' => $value,
                'label' => ($names[$m] ?? $value) . ' ' . $y,
            ];
        }

        return $out;
    }

    private function resolveRecipientType(Request $request, int $uid): string
    {
        $hid = Household::ensure($uid);
        $types = deadline_recipient_types($hid);
        $type = $request->string('recipient_type');
        $other = mb_substr(trim($request->string('recipient_type_other')), 0, 120);
        if ($type === 'altro') {
            if ($other === '') {
                Validator::fail($request, ['recipient_type_other' => 'Indica il tipo destinatario.']);
            }
            return HouseholdParam::addCustom($hid, HouseholdParam::CATALOG_RECIPIENT_TYPES, $other);
        }
        if ($type !== '' && !array_key_exists($type, $types)) {
            return '';
        }

        return $type;
    }

    private function backTo(Request $request, string $fallback = '/app/scadenze'): string
    {
        $to = $request->string('to');
        if ($to === 'calendario') {
            return '/app/avvenimenti';
        }
        if ($to !== '') {
            return safe_app_path($to, $fallback);
        }

        $fromFilters = $this->listUrlFromFilters($request);
        if ($fromFilters !== null) {
            return $fromFilters;
        }

        return $fallback;
    }

    /**
     * Centri di costo scelti nel filtro: `centro_costo[]` (pillole) o il vecchio `centro_costo` singolo.
     *
     * @return list<string>
     */
    private function costCenterFilter(mixed $raw): array
    {
        $chosen = [];
        foreach (is_array($raw) ? $raw : [$raw] as $value) {
            if (!is_string($value)) {
                continue;
            }
            $name = mb_substr(trim($value), 0, 120);
            if ($name === '') {
                continue;
            }
            $chosen[mb_strtolower($name)] ??= $name;
            if (count($chosen) >= 50) {
                break;
            }
        }

        return array_values($chosen);
    }

    /**
     * Ricostruisce l’URL elenco dai campi filtro postati (fallback se manca `to`).
     */
    private function listUrlFromFilters(Request $request): ?string
    {
        $keys = [
            'totale', 'mese', 'titolo', 'dal', 'al', 'destinatario', 'tipo_destinatario',
            'centro_costo', 'chi_paga', 'importo', 'stato', 'cartella_archivio', 'per_page', 'page', 'chi',
        ];
        $query = [];
        $found = false;
        foreach ($keys as $key) {
            if (!$request->has($key)) {
                continue;
            }
            $raw = $request->input($key);
            if ($key === 'centro_costo' && is_array($raw)) {
                $centers = $this->costCenterFilter($raw);
                if ($centers !== []) {
                    $query[$key] = count($centers) === 1 ? $centers[0] : $centers;
                    $found = true;
                }
                continue;
            }
            if (!is_scalar($raw)) {
                continue;
            }
            $value = trim((string) $raw);
            if ($value === '') {
                continue;
            }
            $query[$key] = $value;
            $found = true;
        }
        if (!$found) {
            return null;
        }

        return safe_app_path(
            '/app/scadenze' . ($query !== [] ? '?' . http_build_query($query) : ''),
            '/app/scadenze'
        );
    }
}
