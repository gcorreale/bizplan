<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Account;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Job;
use App\Models\Warehouse;
use App\Services\FatturaPaReader;
use App\Services\SupplierInvoiceArchive;
use App\Services\SupplierInvoiceImporter;
use App\Services\SupplierInvoicePayments;

final class SupplierInvoiceController
{
    public function index(Request $request): void
    {
        $uid = $this->guardView();
        $hid = Household::ensure($uid);
        $filters = $this->filters($request);
        $items = SupplierInvoiceArchive::listed($hid, $filters);
        View::render('app.supplier-invoices', [
            'title' => 'Fatture fornitori',
            'items' => $items,
            'filters' => $filters,
            'contacts' => $this->contacts($uid),
            'canEdit' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_EDIT),
        ], 'app');
    }

    public function csv(Request $request): void
    {
        $uid = $this->guardView();
        $csv = SupplierInvoiceArchive::csv(Household::ensure($uid), $this->filters($request));
        Response::download($csv, 'fatture-fornitori.csv', 'text/csv; charset=UTF-8');
    }

    public function importForm(Request $request): void
    {
        $this->guardEdit();
        View::render('app.supplier-invoice-import', [
            'title' => 'Importa XML',
            'preview' => Session::get('supplier_import_preview'),
            'contacts' => $this->contacts(Auth::userId()),
        ], 'app');
    }

    public function importPreview(Request $request): void
    {
        $uid = $this->guardEdit();
        try {
            $preview = SupplierInvoiceImporter::preview($uid, $this->uploaded($request));
            Session::set('supplier_import_preview', $preview);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/fatture-fornitori/importa');
    }

    public function importConfirm(Request $request): void
    {
        $uid = $this->guardEdit();
        $preview = Session::get('supplier_import_preview');
        if (!is_array($preview)) {
            Session::flash('error', 'Nessuna anteprima da confermare.');
            Response::redirect('/app/fatture-fornitori/importa');
        }
        $choices = $request->input('choice', []);
        $results = SupplierInvoiceImporter::confirm($uid, $preview, is_array($choices) ? $choices : []);
        SupplierInvoiceImporter::clearStage((string) ($preview['token'] ?? ''));
        Session::forget('supplier_import_preview');
        $created = 0;
        $dups = 0;
        foreach ($results as $row) {
            if (!empty($row['duplicate_of'])) {
                $dups++;
            } elseif (!empty($row['ok'])) {
                $created++;
            }
        }
        Session::flash('success', 'Importate ' . $created . ' fatture.' . ($dups > 0 ? ' ' . $dups . ' da unire con una fattura manuale.' : ''));
        Response::redirect('/app/fatture-fornitori');
    }

    public function importCancel(Request $request): void
    {
        $this->guardEdit();
        $preview = Session::get('supplier_import_preview');
        if (is_array($preview)) {
            SupplierInvoiceImporter::clearStage((string) ($preview['token'] ?? ''));
        }
        Session::forget('supplier_import_preview');
        Response::redirect('/app/fatture-fornitori');
    }

    public function create(Request $request): void
    {
        $uid = $this->guardEdit();
        View::render('app.supplier-invoice-form', $this->formData($uid, null), 'app');
    }

    public function store(Request $request): void
    {
        $uid = $this->guardEdit();
        $hid = Household::ensure($uid);
        try {
            $payload = $this->manualPayload($request, $uid);
            $saved = SupplierInvoiceArchive::save($hid, $uid, $payload);
            if (!$saved['created']) {
                throw new \RuntimeException($saved['message']);
            }
            $this->storeManualAttachment($request, $hid, (int) $saved['id']);
            Session::flash('success', 'Fattura salvata.');
            Response::redirect('/app/fatture-fornitori/' . (int) $saved['id']);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/fatture-fornitori/nuova');
        }
    }

    public function show(Request $request): void
    {
        $uid = $this->guardView();
        $hid = Household::ensure($uid);
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), $hid);
        if ($item === null) {
            Response::abort(404);
        }
        $dup = null;
        if ((int) ($item['duplicate_of_id'] ?? 0) > 0) {
            $dup = SupplierInvoiceArchive::owned((int) $item['duplicate_of_id'], $hid);
        } else {
            foreach (SupplierInvoiceArchive::listed($hid) as $row) {
                if ((int) ($row['duplicate_of_id'] ?? 0) === (int) $item['id']) {
                    $dup = $row;
                    break;
                }
            }
        }
        View::render('app.supplier-invoice-show', [
            'title' => 'Fattura ' . (string) ($item['invoice_number'] ?? ''),
            'item' => $item,
            'duplicate' => $dup,
            'payments' => SupplierInvoicePayments::forInvoice((int) $item['id']),
            'accounts' => Account::forUser($uid),
            'categories' => Category::forUser($uid),
            'jobs' => Job::options($uid),
            'products' => Warehouse::products($hid),
            'canEdit' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_EDIT),
            'canPay' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_EDIT)
                && HouseholdAccess::can($uid, 'transactions', HouseholdAccess::ACTION_EDIT),
        ], 'app');
    }

    public function edit(Request $request): void
    {
        $uid = $this->guardEdit();
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        if ((string) ($item['origin'] ?? '') !== 'manuale' || \App\Services\DecimalMoney::cmp((string) ($item['paid_amount'] ?? '0'), '0', 2) > 0) {
            Session::flash('error', 'Questa fattura non è modificabile.');
            Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
        }
        View::render('app.supplier-invoice-form', $this->formData($uid, $item), 'app');
    }

    public function update(Request $request): void
    {
        $uid = $this->guardEdit();
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        try {
            SupplierInvoiceArchive::updateManual($item, $uid, $this->manualPayload($request, $uid));
            $this->storeManualAttachment($request, (int) $item['household_id'], (int) $item['id']);
            Session::flash('success', 'Fattura aggiornata.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
    }

    public function pay(Request $request): void
    {
        $uid = $this->guardEdit();
        HouseholdAccess::require($uid, 'transactions', HouseholdAccess::ACTION_EDIT, '/app/fatture-fornitori');
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        try {
            SupplierInvoicePayments::pay(
                $item,
                $uid,
                $request->int('account_id'),
                $request->string('amount'),
                $request->string('paid_on', date('Y-m-d')),
                $request->string('notes'),
                $request->int('deadline_id') ?: null,
                $request->int('existing_transaction_id') ?: null
            );
            Session::flash('success', 'Pagamento registrato in prima nota.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
    }

    public function merge(Request $request): void
    {
        $uid = $this->guardEdit();
        $hid = Household::ensure($uid);
        $keep = $request->int('keep_id');
        $incoming = $request->int('incoming_id');
        try {
            SupplierInvoiceArchive::merge($keep, $incoming, $hid, $uid);
            Session::flash('success', 'Fatture unite. Pagamenti, categorie e commesse sono stati conservati.');
            Response::redirect('/app/fatture-fornitori/' . $keep);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/fatture-fornitori/' . (int) $request->param('id'));
        }
    }

    public function classify(Request $request): void
    {
        $uid = $this->guardEdit();
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        $lineLinks = $request->input('line', []);
        SupplierInvoiceArchive::classify(
            $item,
            $uid,
            $request->int('category_id'),
            $request->int('job_id'),
            is_array($lineLinks) ? $lineLinks : []
        );
        Session::flash('success', 'Collegamenti salvati.');
        Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
    }

    public function warehouse(Request $request): void
    {
        $uid = $this->guardEdit();
        HouseholdAccess::require($uid, 'warehouse', HouseholdAccess::ACTION_EDIT, '/app/fatture-fornitori');
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        $lineLinks = $request->input('line', []);
        if (is_array($lineLinks)) {
            SupplierInvoiceArchive::classify($item, $uid, (int) ($item['category_id'] ?? 0), (int) ($item['job_id'] ?? 0), $lineLinks);
            $item = SupplierInvoiceArchive::owned((int) $item['id'], (int) $item['household_id']) ?? $item;
        }
        try {
            $n = SupplierInvoiceArchive::loadWarehouse($item, $uid);
            Session::flash('success', 'Caricate ' . $n . ' righe a magazzino.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
    }

    public function xml(Request $request): void
    {
        $uid = $this->guardView();
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null) {
            Response::abort(404);
        }
        $xml = (string) ($item['xml_body'] ?? '');
        if ($xml === '' && (string) ($item['original_path'] ?? '') !== '') {
            $path = SupplierInvoiceArchive::absolutePath((string) $item['original_path']);
            $xml = is_file($path) ? (string) file_get_contents($path) : '';
        }
        if ($xml === '') {
            Session::flash('error', 'Nessun file originale.');
            Response::redirect('/app/fatture-fornitori/' . (int) $item['id']);
        }
        $name = 'fattura-fornitore-' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($item['invoice_number'] ?: $item['id'])) . '.xml';
        Response::download($xml, $name, 'application/xml; charset=UTF-8');
    }

    public function attachment(Request $request): void
    {
        $uid = $this->guardView();
        $item = SupplierInvoiceArchive::owned((int) $request->param('id'), Household::ensure($uid));
        if ($item === null || (string) ($item['attachment_path'] ?? '') === '') {
            Response::abort(404);
        }
        $path = SupplierInvoiceArchive::absolutePath((string) $item['attachment_path']);
        if (!is_file($path)) {
            Response::abort(404);
        }
        Response::download(
            (string) file_get_contents($path),
            (string) ($item['attachment_name'] ?: 'allegato'),
            (string) ($item['attachment_mime'] ?: 'application/octet-stream')
        );
    }

    private function guardView(): int
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app');

        return $uid;
    }

    private function guardEdit(): int
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, '/app/fatture-fornitori');

        return $uid;
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return [
            'fornitore' => $request->int('fornitore'),
            'dal' => $request->string('dal'),
            'al' => $request->string('al'),
            'stato' => $request->string('stato'),
            'origine' => $request->string('origine'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function contacts(int $uid): array
    {
        return Contact::listed(HouseholdAccess::visibleMemberIds($uid, 'contacts'), $uid);
    }

    /** @return array<string, mixed> */
    private function formData(int $uid, ?array $item): array
    {
        return [
            'title' => $item === null ? 'Nuova fattura fornitore' : 'Modifica fattura',
            'item' => $item,
            'contacts' => $this->contacts($uid),
            'categories' => Category::forUser($uid),
            'jobs' => Job::options($uid),
        ];
    }

    /** @return array<string, mixed> */
    private function manualPayload(Request $request, int $uid): array
    {
        $contactId = $request->int('contact_id');
        $newName = trim($request->string('new_supplier_name'));
        $newVat = trim($request->string('new_supplier_vat'));
        $mode = $request->string('entry_mode', 'lines');
        $lines = [];
        $rates = [];
        if ($mode === 'rates') {
            $rawRates = $request->input('rate', []);
            if (is_array($rawRates)) {
                foreach ($rawRates as $row) {
                    if (is_array($row)) {
                        $rates[] = $row;
                    }
                }
            }
            $computed = FatturaPaReader::computeRates($rates);
        } else {
            $rawLines = $request->input('line', []);
            if (is_array($rawLines)) {
                foreach ($rawLines as $row) {
                    if (is_array($row)) {
                        $lines[] = $row;
                    }
                }
            }
            $computed = FatturaPaReader::computeLines($lines);
        }
        if ($computed['lines'] === []) {
            throw new \RuntimeException('Inserisci almeno una riga o un totale per aliquota.');
        }
        $installments = [];
        $rawDue = $request->input('due', []);
        if (is_array($rawDue)) {
            foreach ($rawDue as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $due = trim((string) ($row['due_on'] ?? ''));
                $amount = trim((string) ($row['amount'] ?? ''));
                if ($due === '') {
                    continue;
                }
                $installments[] = ['due_on' => $due, 'amount' => $amount !== '' ? $amount : $computed['total']];
            }
        }
        $type = strtoupper($request->string('document_type', 'TD01')) === 'TD04' ? 'TD04' : 'TD01';

        return [
            'origin' => 'manuale',
            'document_type' => $type,
            'invoice_number' => $request->string('invoice_number'),
            'invoice_date' => $request->string('invoice_date'),
            'contact_id' => $contactId,
            'create_supplier' => $contactId < 1 && $newName !== '',
            'supplier_name' => $newName,
            'supplier_vat' => $newVat,
            'lines' => $computed['lines'],
            'summaries' => $computed['summaries'],
            'installments' => $installments,
            'payment_method' => $request->string('payment_method'),
            'notes' => $request->string('notes'),
            'category_id' => $request->int('category_id'),
            'job_id' => $request->int('job_id'),
            'taxable' => $computed['taxable'],
            'vat' => $computed['vat'],
            'total' => $computed['total'],
            'rates' => $rates,
        ];
    }

    private function storeManualAttachment(Request $request, int $hid, int $id): void
    {
        $file = $request->file('attachment');
        if ($file === null || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return;
        }
        if ((int) ($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Allegato non caricato.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size > 10485760) {
            throw new \RuntimeException('Allegato troppo grande (max 10 MB).');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        $name = (string) ($file['name'] ?? 'allegato');
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new \RuntimeException('Allega un PDF o una foto.');
        }
        $bytes = is_file($tmp) ? (string) file_get_contents($tmp) : '';
        $path = SupplierInvoiceArchive::storeUpload($hid, $name, $bytes);
        \App\Core\Database::execute(
            'UPDATE sdi_received_invoices SET attachment_path = ?, attachment_name = ?, attachment_mime = ? WHERE id = ? AND household_id = ?',
            [$path, mb_substr($name, 0, 240), $ext === 'pdf' ? 'application/pdf' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext), $id, $hid]
        );
    }

    /** @return list<array{name:string,tmp:string,size:int,error:int}> */
    private function uploaded(Request $request): array
    {
        $file = $request->file('files');
        if ($file === null) {
            return [];
        }
        if (isset($file['name']) && is_array($file['name'])) {
            $out = [];
            foreach ($file['name'] as $i => $name) {
                $out[] = [
                    'name' => (string) $name,
                    'tmp' => (string) ($file['tmp_name'][$i] ?? ''),
                    'size' => (int) ($file['size'][$i] ?? 0),
                    'error' => (int) ($file['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                ];
            }

            return $out;
        }

        return [[
            'name' => (string) ($file['name'] ?? ''),
            'tmp' => (string) ($file['tmp_name'] ?? ''),
            'size' => (int) ($file['size'] ?? 0),
            'error' => (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE),
        ]];
    }
}
