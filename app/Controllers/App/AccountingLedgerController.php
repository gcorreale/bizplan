<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Models\AccountingLedger;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Services\StorageQuota;
use App\Services\Trash;

final class AccountingLedgerController
{
    /** Filtro Stato: valore nell'URL (`stato`) → filtro del modello. Senza parametro valgono tutte. */
    private const STATUS_PARAMS = ['open' => 'aperte', 'completed' => 'completate'];

    private const BULK_ACTIONS = ['completa', 'riapri', 'condividi', 'nascondi'];

    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'ledgers');
        $filters = $this->listFilters($request, $ids);
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $filtered = AccountingLedger::filtered($ids, $filters, 5000, $uid);
        $printQuery = array_filter([
            'from' => $filters['from'] !== '' ? $filters['from'] : null,
            'to' => $filters['to'] !== '' ? $filters['to'] : null,
            'user_id' => (int) $filters['user_id'] > 0 ? (string) (int) $filters['user_id'] : null,
            'q' => $filters['q'] !== '' ? $filters['q'] : null,
            'soggetto' => $filters['subject'] !== '' ? $filters['subject'] : null,
            'centro_costo' => $filters['cost_centers'] !== [] ? $filters['cost_centers'] : null,
            'ritenuta' => $filters['withholding'] !== '' ? $filters['withholding'] : null,
            'stato' => self::STATUS_PARAMS[$filters['status']] ?? null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            View::render('app.ledgers-print', [
                'title' => 'Stampa schede contabili',
                'items' => $filtered,
                'filters' => $filters,
                'shared' => $shared,
            ], '');
        }
        [$items, $page, $totalPages, $totalRows] = paginate_slice($filtered, $page, $perPage);
        View::render('app.ledgers', [
            'title' => 'Schede contabili',
            'items' => $items,
            'filtered' => $filtered,
            'shared' => $shared,
            'filters' => $filters,
            'subjects' => AccountingLedger::subjects($ids, $uid),
            'costCenters' => AccountingLedger::costCenters($ids, $uid),
            'perPage' => $perPage,
            'page' => $page,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'printUrl' => '/app/schede-contabili?' . http_build_query($printQuery),
            'currentUserId' => $uid,
        ], 'app');
    }

    public function create(Request $request): void
    {
        View::render('app.ledger-form', [
            'title' => 'Nuova Scheda contabile',
            'ledger' => null,
            'attachments' => [],
            'backTo' => $this->backTo($request),
        ], 'app');
    }

    /**
     * Apre il form di una nuova scheda già compilato con i dati di una scheda visibile.
     * Il salvataggio passa da store(): l'originale non cambia e gli allegati non vengono copiati.
     */
    public function duplicate(Request $request): void
    {
        $uid = Auth::userId();
        $source = AccountingLedger::find((int) $request->param('id'));
        if ($source === null || !HouseholdAccess::canViewRecord(
            $uid,
            (int) ($source['user_id'] ?? 0),
            'ledgers',
            HouseholdAccess::rowIsShared($source)
        )) {
            Response::abort(404, 'Scheda contabile non trovata.');
        }
        View::render('app.ledger-form', [
            'title' => 'Duplica scheda contabile',
            'ledger' => null,
            'duplicate' => $source,
            'sourceAttachments' => count(AccountingLedger::attachments((int) $source['id'])),
            'attachments' => [],
            'backTo' => $this->backTo($request),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $data = $this->payload($request);
        $id = AccountingLedger::create(['user_id' => $uid, ...$data]);
        $this->storeAttachments($request, $id, $uid);
        Session::flash('success', $request->int('duplicate_of') > 0
            ? 'Scheda contabile duplicata: l\'originale non è cambiato.'
            : 'Scheda contabile registrata.');
        Response::redirect($this->backTo($request));
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $ledger = AccountingLedger::findManageable((int) $request->param('id'), $uid, 'ledgers', 'Scheda contabile non trovata.');
        View::render('app.ledger-form', [
            'title' => 'Modifica scheda contabile',
            'ledger' => $ledger,
            'attachments' => AccountingLedger::attachments((int) $ledger['id']),
            'backTo' => $this->backTo($request),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $ledger = AccountingLedger::findManageable((int) $request->param('id'), $uid, 'ledgers', 'Scheda contabile non trovata.');
        $id = (int) $ledger['id'];
        AccountingLedger::updateById($id, $this->payload($request));
        $this->storeAttachments($request, $id, $uid);
        $remove = $request->input('remove_attachments');
        if (is_array($remove)) {
            foreach ($remove as $attachmentId) {
                $aid = (int) $attachmentId;
                if ($aid > 0) {
                    AccountingLedger::deleteAttachmentOwned($aid, $uid);
                }
            }
        }
        Session::flash('success', 'Scheda contabile aggiornata.');
        Response::redirect($this->backTo($request));
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $ledger = AccountingLedger::findManageable((int) $request->param('id'), $uid, 'ledgers', 'Scheda contabile non trovata.');
        Trash::discardAccountingLedger($ledger, $uid);
        Session::flash('success', 'Scheda contabile spostata nel cestino.');
        Response::redirect($this->backTo($request));
    }

    /** Completata / Riapri sulla singola scheda, come nelle scadenze. */
    public function complete(Request $request): void
    {
        $uid = Auth::userId();
        $ledger = AccountingLedger::findManageable((int) $request->param('id'), $uid, 'ledgers', 'Scheda contabile non trovata.');
        $done = (int) ($ledger['is_completed'] ?? 0) === 1;
        $this->setCompleted((int) $ledger['id'], !$done);
        Session::flash('success', $done ? 'Scheda contabile riaperta.' : 'Scheda contabile completata.');
        Response::redirect($this->backTo($request));
    }

    /**
     * Operazioni massive come in Scadenze: Completa, Riapri, Condividi con l'azienda, Non condividere.
     * Ogni scheda passa dai permessi del record; condividere o nascondere spetta all'autore o al referente.
     */
    public function bulk(Request $request): void
    {
        $uid = Auth::userId();
        $azione = $request->string('azione');
        $rawIds = $request->input('ids', []);
        $ids = [];
        foreach (is_array($rawIds) ? $rawIds : [] as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === [] || !in_array($azione, self::BULK_ACTIONS, true)) {
            Session::flash('error', 'Seleziona almeno una scheda contabile.');
            Response::redirect($this->backTo($request));
        }
        $done = 0;
        $alreadyOpen = 0;
        foreach ($ids as $id) {
            $row = AccountingLedger::find($id);
            if ($row === null) {
                continue;
            }
            $recordOwner = (int) ($row['user_id'] ?? 0);
            if (!HouseholdAccess::canEditRecord($uid, $recordOwner, 'ledgers', HouseholdAccess::rowIsShared($row))) {
                continue;
            }
            if ($azione === 'completa') {
                $this->setCompleted($id, true);
                $done++;
                continue;
            }
            if ($azione === 'riapri') {
                if ((int) ($row['is_completed'] ?? 0) !== 1) {
                    $alreadyOpen++;
                    continue;
                }
                $this->setCompleted($id, false);
                $done++;
                continue;
            }
            if ($recordOwner !== $uid && !HouseholdAccess::isPrincipalOf($uid, $recordOwner)) {
                continue;
            }
            $hide = $azione === 'nascondi' || HouseholdAccess::sharedFlag($uid, 'ledgers', true) === 0;
            AccountingLedger::updateById($id, ['hide_from_family' => $hide ? 1 : 0]);
            $done++;
        }
        $msg = match ($azione) {
            'completa' => $done === 1 ? '1 scheda contabile completata.' : $done . ' schede contabili completate.',
            'riapri' => $done === 1 ? '1 scheda contabile riaperta.' : $done . ' schede contabili riaperte.',
            'condividi' => $done === 1 ? '1 scheda contabile condivisa con l\'azienda.' : $done . ' schede contabili condivise con l\'azienda.',
            default => $done === 1 ? '1 scheda contabile non più condivisa.' : $done . ' schede contabili non più condivise.',
        };
        $msg .= bulk_skipped_note($alreadyOpen, count($ids) - $done - $alreadyOpen);
        Session::flash('success', $msg);
        Response::redirect($this->backTo($request));
    }

    private function setCompleted(int $id, bool $completed): void
    {
        AccountingLedger::updateById($id, ['is_completed' => $completed ? 1 : 0]);
    }

    private function backTo(Request $request): string
    {
        $to = $request->string('to');

        return $to !== '' ? safe_app_path($to, '/app/schede-contabili') : '/app/schede-contabili';
    }

    /**
     * @param list<int> $ids
     * @return array{from:string,to:string,user_id:int,q:string,subject:string,cost_centers:list<string>,withholding:string,status:string}
     */
    private function listFilters(Request $request, array $ids): array
    {
        $from = parse_date_ymd($request->string('from'));
        $to = parse_date_ymd($request->string('to'));
        $memberRaw = $request->string('user_id');
        $member = 0;
        if ($memberRaw !== '' && $memberRaw !== '0') {
            $member = (int) $memberRaw;
            if (!in_array($member, $ids, true)) {
                $member = 0;
            }
        }
        $withholding = $request->string('ritenuta');
        if (!in_array($withholding, ['con', 'senza'], true)) {
            $withholding = '';
        }
        $status = (string) (array_search($request->string('stato'), self::STATUS_PARAMS, true) ?: '');

        return [
            'from' => $from,
            'to' => $to,
            'user_id' => $member,
            'q' => mb_substr($request->string('q'), 0, 120),
            'subject' => mb_substr($request->string('soggetto'), 0, 160),
            'cost_centers' => $this->costCenterFilter($request->input('centro_costo')),
            'withholding' => $withholding,
            'status' => $status,
        ];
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

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $errors = Validator::validate($request->all(), [
            'subject' => 'required',
            'invoice_on' => 'required',
            'taxable_amount' => 'required',
            'vat_percent' => 'required',
            'debit_amount' => 'required',
            'credit_amount' => 'required',
            'payment_description' => 'required',
            'cost_center' => 'required',
        ]);
        $invoiceOn = parse_date_ymd($request->string('invoice_on'));
        if ($invoiceOn === '') {
            $errors['invoice_on'] = 'Indica la data fattura.';
        }
        $amounts = [];
        foreach ([
            'taxable_amount' => 'Imponibile',
            'debit_amount' => 'Dare',
            'credit_amount' => 'Avere',
        ] as $field => $label) {
            $parsed = parse_signed_amount_it($request->input($field));
            if ($parsed === null) {
                $errors[$field] = $label . ' non valido.';
            } else {
                $amounts[$field] = round($parsed, 2);
            }
        }
        if (trim((string) $request->input('vat_percent', '')) === '') {
            $errors['vat_percent'] = 'Indica l\'IVA in percentuale.';
        }
        $percents = [];
        foreach ([
            'pension_fund_percent' => 'La cassa',
            'vat_percent' => 'L\'IVA',
            'withholding_percent' => 'La ritenuta d\'acconto',
        ] as $field => $label) {
            $raw = trim((string) $request->input($field, ''));
            $percents[$field] = 0.0;
            if ($raw === '' || isset($errors[$field])) {
                continue;
            }
            $parsed = parse_signed_amount_it($raw);
            if ($parsed === null || $parsed < 0 || $parsed > 100) {
                $errors[$field] = $label . ' deve essere una percentuale tra 0 e 100.';
            } else {
                $percents[$field] = round($parsed, 2);
            }
        }
        $manual = [];
        foreach (AccountingLedger::DERIVED_AMOUNTS as $field => $label) {
            if ((string) $request->input($field . '_manual', '0') !== '1') {
                continue;
            }
            $parsed = parse_signed_amount_it($request->input($field));
            if ($parsed === null) {
                $errors[$field] = $label . ' non valido.';
            } else {
                $manual[$field] = round($parsed, 2);
            }
        }
        $paidOn = parse_date_ymd($request->string('paid_on'));
        $daysRaw = trim((string) $request->input('collection_days', ''));
        $days = null;
        if ($daysRaw !== '') {
            if (!preg_match('/^-?\d+$/', $daysRaw)) {
                $errors['collection_days'] = 'I giorni di incasso devono essere un numero intero.';
            } else {
                $days = (int) $daysRaw;
            }
        } elseif ($paidOn !== '' && $invoiceOn !== '') {
            $days = AccountingLedger::daysBetween($invoiceOn, $paidOn);
        }
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }

        $calc = AccountingLedger::amounts(
            $amounts['taxable_amount'],
            $percents['pension_fund_percent'],
            $percents['vat_percent'],
            $percents['withholding_percent'],
            $manual
        );

        return [
            'subject' => mb_substr($request->string('subject'), 0, 160),
            'invoice_on' => $invoiceOn,
            'description' => mb_substr($request->string('description'), 0, 240),
            'taxable_amount' => $amounts['taxable_amount'],
            ...$calc,
            'debit_amount' => $amounts['debit_amount'],
            'credit_amount' => $amounts['credit_amount'],
            'collection_days' => $days,
            'paid_on' => $paidOn,
            'payment_description' => mb_substr($request->string('payment_description'), 0, 240),
            'cost_center' => mb_substr($request->string('cost_center'), 0, 120),
            'notes' => mb_substr($request->string('notes'), 0, 4000),
            'hide_from_family' => $request->bool('hide_from_family') ? 1 : 0,
        ];
    }

    private function storeAttachments(Request $request, int $ledgerId, int $userId): void
    {
        $shared = !$request->bool('hide_from_family');
        foreach ($this->uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, 'ledgers', 10485760);
                AccountingLedger::addAttachment($ledgerId, $userId, $stored);
                $this->mirrorAttachmentToFiles($userId, $stored, $shared, $ledgerId);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /** @param array{path:string,mime:string,size:int,original:string} $stored */
    private function mirrorAttachmentToFiles(int $userId, array $stored, bool $shared, int $ledgerId): void
    {
        $sourcePath = (string) ($stored['path'] ?? '');
        if ($sourcePath === '' || !str_starts_with($sourcePath, '/uploads/')) {
            return;
        }
        $sourceFull = App::path('public' . $sourcePath);
        if (!is_file($sourceFull)) {
            return;
        }
        $ext = pathinfo($sourceFull, PATHINFO_EXTENSION);
        $dir = App::path('public/uploads/files');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . ($ext !== '' ? '.' . $ext : '');
        $destFull = $dir . DIRECTORY_SEPARATOR . $name;
        if (!@copy($sourceFull, $destFull)) {
            return;
        }
        $hid = Household::ensure($userId);
        $title = mb_substr((string) ($stored['original'] ?? 'Allegato scheda contabile'), 0, 200);
        CompanyAsset::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => $title !== '' ? $title : 'Allegato scheda #' . $ledgerId,
            'original_name' => mb_substr((string) ($stored['original'] ?? ''), 0, 240),
            'path' => '/uploads/files/' . $name,
            'mime' => mb_substr((string) ($stored['mime'] ?? ''), 0, 120),
            'size_bytes' => (int) ($stored['size'] ?? 0),
            'share_mode' => $shared && HouseholdAccess::can($userId, 'files', HouseholdAccess::ACTION_EDIT) ? 'company' : 'private',
            'supplier' => '',
            'category' => 'Schede contabili',
            'cost_center' => '',
            'description' => 'Caricato dalla scheda contabile #' . $ledgerId,
            'invoice_number' => '',
            'document_date' => date('Y-m-d'),
            'currency' => 'EUR',
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function uploadedFiles(Request $request, string $key): array
    {
        $file = $request->file($key);
        if ($file === null) {
            return [];
        }
        if (!isset($file['name']) || !is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach ($file['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$i] ?? 0,
            ];
        }

        return $out;
    }
}
