<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Account;
use App\Models\CommercialDoc;
use App\Models\Contact;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Job;
use App\Models\Warehouse;
use App\Services\DocumentFlow;
use App\Services\DocumentWarehouse;
use App\Services\FatturaPaValidator;
use App\Services\InvoiceCalculator;
use App\Services\InvoiceCollections;
use App\Services\InvoiceIssuer;
use App\Services\InvoiceXmlExporter;
use App\Services\Sdi\ManualSdiTransmitter;

final class CommercialDocController
{
    public function index(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, '/app');
        $scopeIds = HouseholdAccess::visibleMemberIds($uid, $section);
        $q = mb_substr($request->string('q'), 0, 120);
        $status = mb_substr($request->string('stato'), 0, 40);
        $invoiceType = mb_substr($request->string('tipo'), 0, 40);
        $from = $request->string('dal');
        $to = $request->string('al');
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        $filters = [
            'q' => $q,
            'status' => $status,
            'invoice_type' => $invoiceType,
            'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : '',
            'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : '',
        ];
        $filtered = CommercialDoc::listed($kind, $scopeIds, $uid, $filters);
        $printQuery = array_filter([
            'q' => $q !== '' ? $q : null,
            'stato' => $status !== '' ? $status : null,
            'tipo' => $kind === 'invoice' && $invoiceType !== '' ? $invoiceType : null,
            'dal' => $filters['from'] !== '' ? $filters['from'] : null,
            'al' => $filters['to'] !== '' ? $filters['to'] : null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            View::render('app.commercial-docs-print', [
                'title' => 'Stampa ' . $title,
                'kind' => $kind,
                'items' => $filtered,
                'q' => $q,
                'statusFilter' => $status,
                'invoiceTypeFilter' => $invoiceType,
                'from' => $from,
                'to' => $to,
            ], '');

            return;
        }
        [$items, $page, $totalPages, $totalRows] = paginate_slice($filtered, $page, $perPage);
        View::render('app.commercial-docs', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $base,
            'items' => $items,
            'q' => $q,
            'statusFilter' => $status,
            'invoiceTypeFilter' => $invoiceType,
            'from' => $from,
            'to' => $to,
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'currentUserId' => $uid,
            'canEdit' => HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT),
            'sdiVisible' => $kind === 'invoice' && \App\Services\Sdi\SdiService::userFeaturesVisible($uid),
            'printUrl' => $base . '?' . http_build_query($printQuery),
            'chartSeries' => in_array($kind, ['invoice', 'order'], true) ? $this->docChartSeries($filtered) : [],
            'chartStatus' => in_array($kind, ['invoice', 'order'], true) ? $this->docStatusBreakdown($filtered) : [],
        ], 'app');
    }

    public function create(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $hid = Household::ensure($uid);
        $invoiceType = $kind === 'invoice'
            ? CommercialDoc::normalizeInvoiceType('invoice', $request->string('tipo', 'fiscale'))
            : '';
        $suggested = ($kind === 'invoice' && $invoiceType === 'fiscale')
            ? ''
            : CommercialDoc::nextNumber($hid, $kind, $invoiceType !== '' ? $invoiceType : 'fiscale');
        View::render('app.commercial-doc-form', $this->formVars([
            'title' => 'Nuovo · ' . $title,
            'kind' => $kind,
            'basePath' => $base,
            'doc' => null,
            'invoiceType' => $invoiceType !== '' ? $invoiceType : 'fiscale',
            'suggestedNumber' => $suggested,
            'suggestedFiscal' => $kind === 'invoice' ? CommercialDoc::nextNumber($hid, 'invoice', 'fiscale') : $suggested,
            'suggestedProforma' => $kind === 'invoice' ? CommercialDoc::nextNumber($hid, 'invoice', 'proforma') : $suggested,
            'lines' => [['description' => '', 'unit' => 'Pz', 'qty' => '1', 'price' => '', 'vat' => '22']],
            'canEdit' => true,
        ], $uid, $kind), 'app');
    }

    public function store(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $payload = $this->payload($request, $kind, $uid);
        $id = CommercialDoc::create($payload);
        $created = CommercialDoc::find($id);
        if ($created !== null) {
            $created = DocumentFlow::persistLineKeys($created);
            $warnings = DocumentWarehouse::syncDoc($created, $uid);
            if ($warnings !== []) {
                Session::flash('warn', implode(' ', $warnings));
            }
        }
        Session::flash('success', 'Documento creato.');
        Response::redirect($kind === 'invoice' ? $base . '/' . $id : $base);
    }

    public function show(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        if ((string) ($doc['kind'] ?? '') !== $kind) {
            Response::abort(404);
        }
        if ($request->string('stampa') === '1') {
            View::render('app.commercial-doc-print', [
                'title' => 'Stampa ' . $title,
                'kind' => $kind,
                'doc' => $doc,
                'lines' => CommercialDoc::decodeLines($doc['lines_json'] ?? '[]'),
            ], '');

            return;
        }
        $canEdit = HouseholdAccess::canEditRecord(
            $uid,
            (int) ($doc['user_id'] ?? 0),
            $section,
            (int) ($doc['shared_with_family'] ?? 0) === 1
        );
        $locked = CommercialDoc::isLocked($doc);
        $nextKind = DocumentFlow::nextKind($kind);
        $remainingKind = $nextKind !== '' ? $nextKind : ($kind === 'quote' ? 'invoice' : '');
        View::render('app.commercial-doc-show', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $base,
            'doc' => $doc,
            'lines' => $remainingKind !== ''
                ? DocumentFlow::remainingLines($doc, $remainingKind)
                : CommercialDoc::decodeLines($doc['lines_json'] ?? '[]'),
            'linkedDocs' => DocumentFlow::linkedDocs((int) $doc['id'], (int) ($doc['household_id'] ?? 0)),
            'warehouseMoves' => DocumentWarehouse::movesForDoc((int) $doc['id'], (int) ($doc['household_id'] ?? 0)),
            'nextKind' => $nextKind,
            'canEdit' => $canEdit && !$locked,
            'canManageSdi' => $canEdit,
            'isOwner' => (int) ($doc['user_id'] ?? 0) === $uid,
            'locked' => $locked,
            'missingXml' => $kind === 'invoice' && CommercialDoc::isFiscal($doc)
                ? InvoiceXmlExporter::missingFields($doc, $uid)
                : [],
            'events' => $kind === 'invoice' ? InvoiceIssuer::events((int) $doc['id'], (int) ($doc['household_id'] ?? 0)) : [],
            'collections' => $kind === 'invoice' ? InvoiceCollections::forDoc((int) $doc['id']) : [],
            'accounts' => $kind === 'invoice' ? Account::forUser($uid) : [],
            'collected' => $kind === 'invoice' ? InvoiceCollections::collectedAmount((int) $doc['id']) : '0.00',
            'sdiEnabled' => $kind === 'invoice' && \App\Services\Sdi\SdiConfig::enabled(),
            'sdiVisible' => $kind === 'invoice' && \App\Services\Sdi\SdiService::userFeaturesVisible($uid),
            'sdiCanSend' => $kind === 'invoice' && \App\Services\Sdi\SdiService::companyReady((int) ($doc['household_id'] ?? 0)),
            'sdiTransmissions' => $kind === 'invoice' ? \App\Services\Sdi\SdiService::transmissionsForDoc((int) $doc['id'], (int) ($doc['household_id'] ?? 0)) : [],
            'sdiRecipient' => \App\Services\Sdi\SdiConfig::recipientCode(),
        ], 'app');
    }

    public function detail(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        if ((string) ($doc['kind'] ?? '') !== $kind) {
            Response::abort(404);
        }
        $number = trim((string) ($doc['number'] ?? '')) !== '' ? (string) $doc['number'] : ('#' . (int) $doc['id']);
        View::render('app.record-detail', [
            'kind' => 'invoice',
            'heading' => $title . ' ' . $number,
            'record' => $doc,
            'lines' => CommercialDoc::decodeLines($doc['lines_json'] ?? '[]'),
            'currentUserId' => $uid,
            'detailUrl' => $base . '/' . (int) $doc['id'],
        ], '');
    }

    public function edit(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        if ((string) ($doc['kind'] ?? '') !== $kind) {
            Response::abort(404);
        }
        $isOwner = (int) ($doc['user_id'] ?? 0) === $uid;
        $canEdit = HouseholdAccess::canEditRecord(
            $uid,
            (int) ($doc['user_id'] ?? 0),
            $section,
            (int) ($doc['shared_with_family'] ?? 0) === 1
        );
        if (!$canEdit || CommercialDoc::isLocked($doc)) {
            if (CommercialDoc::isLocked($doc)) {
                Session::flash('error', 'La fattura emessa non è modificabile. Usa una nota di credito, oppure segnala lo scarto SDI.');
            }
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $hid = (int) ($doc['household_id'] ?? Household::ensure($uid));
        View::render('app.commercial-doc-form', $this->formVars([
            'title' => 'Modifica · ' . $title,
            'kind' => $kind,
            'basePath' => $base,
            'doc' => $doc,
            'invoiceType' => CommercialDoc::normalizeInvoiceType(
                'invoice',
                (string) ($doc['invoice_type'] ?? 'fiscale')
            ) ?: 'fiscale',
            'suggestedNumber' => (string) ($doc['number'] ?? ''),
            'suggestedFiscal' => $kind === 'invoice' ? CommercialDoc::nextNumber($hid, 'invoice', 'fiscale') : '',
            'suggestedProforma' => $kind === 'invoice' ? CommercialDoc::nextNumber($hid, 'invoice', 'proforma') : '',
            'lines' => CommercialDoc::decodeLines($doc['lines_json'] ?? '[]')
                ?: [['description' => '', 'unit' => 'Pz', 'qty' => '1', 'price' => '', 'vat' => '22']],
            'canEdit' => $canEdit,
            'isOwner' => $isOwner,
        ], $uid, $kind), 'app');
    }

    public function update(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $id = (int) $request->param('id');
        $doc = CommercialDoc::findAccessible($id, $uid, $section, HouseholdAccess::ACTION_EDIT);
        if ((string) ($doc['kind'] ?? '') !== $kind) {
            Response::abort(404);
        }
        try {
            CommercialDoc::assertMutable($doc);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $payload = $this->payload($request, $kind, $uid, $doc);
        unset($payload['user_id'], $payload['household_id'], $payload['kind']);
        if ((int) ($doc['user_id'] ?? 0) !== $uid
            && !HouseholdAccess::isPrincipalOf($uid, (int) ($doc['user_id'] ?? 0))
        ) {
            unset($payload['shared_with_family']);
        }
        CommercialDoc::updateById($id, $payload);
        $updated = CommercialDoc::find($id);
        if ($updated !== null) {
            $updated = DocumentFlow::persistLineKeys($updated);
            $warnings = DocumentWarehouse::syncDoc($updated, $uid);
            if ($warnings !== []) {
                Session::flash('warn', implode(' ', $warnings));
            }
        }
        Session::flash('success', 'Documento aggiornato.');
        Response::redirect($base);
    }

    public function destroy(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section, HouseholdAccess::ACTION_EDIT);
        try {
            CommercialDoc::assertMutable($doc);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        if ((string) ($doc['kind'] ?? '') === 'ddt') {
            DocumentWarehouse::reverseDoc($doc, $uid);
        }
        DocumentFlow::forgetDoc((int) $doc['id']);
        \App\Services\Trash::discardCommercialDoc($doc, $uid);
        Session::flash('success', 'Documento spostato nel cestino.');
        Response::redirect($base);
    }

    public function convertForm(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        $dest = $request->string('verso');
        if ($dest === '') {
            $dest = $kind === 'quote' ? 'order' : DocumentFlow::nextKind($kind);
        }
        if ($kind === 'quote' && $dest === 'invoice') {
            $dest = 'invoice';
        } elseif ($dest !== DocumentFlow::nextKind($kind) && !($kind === 'quote' && $dest === 'invoice')) {
            Response::abort(404);
        }
        $destModule = CommercialDoc::MODULES[$dest] ?? '';
        if ($destModule === '' || !module_enabled(Auth::user(), $destModule)) {
            Session::flash('error', 'Abilita il modulo di destinazione nel profilo per convertire.');
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        HouseholdAccess::require($uid, CommercialDoc::SECTIONS[$dest], HouseholdAccess::ACTION_EDIT, $base);
        View::render('app.commercial-doc-convert', [
            'title' => 'Converti documento',
            'kind' => $kind,
            'basePath' => $base,
            'doc' => $doc,
            'destKind' => $dest,
            'lines' => DocumentFlow::remainingLines($doc, $dest),
        ], 'app');
    }

    public function convert(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        try {
            if ($kind === 'invoice') {
                HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, $base);
                $created = CommercialDoc::convertProformaToFiscal($doc, $uid);
                Session::flash('success', 'Fattura fiscale creata dalla pro forma.');
                Response::redirect('/app/fatture/' . (int) $created['id'] . '/modifica');
            }
            $dest = $request->string('verso');
            if ($dest === '') {
                $dest = $kind === 'quote' ? 'invoice' : DocumentFlow::nextKind($kind);
            }
            $destModule = CommercialDoc::MODULES[$dest] ?? '';
            if ($destModule === '' || !module_enabled(Auth::user(), $destModule)) {
                throw new \RuntimeException('Abilita il modulo di destinazione nel profilo per convertire.');
            }
            HouseholdAccess::require($uid, CommercialDoc::SECTIONS[$dest], HouseholdAccess::ACTION_EDIT, $base);
            $qtyByKey = [];
            $keys = $request->input('line_key');
            $qtys = $request->input('convert_qty');
            if (is_array($keys) && is_array($qtys)) {
                foreach ($keys as $i => $key) {
                    $qtyByKey[(string) $key] = (string) ($qtys[$i] ?? '0');
                }
            }
            $created = DocumentFlow::convert($doc, $uid, $dest, $qtyByKey);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $destPath = CommercialDoc::PATHS[$dest] ?? '/app/fatture';
        Session::flash('success', 'Documento creato. Controlla le quantità residue sul documento di origine.');
        Response::redirect($destPath . '/' . (int) $created['id'] . ($dest === 'invoice' ? '/modifica' : ''));
    }

    public function mergeDdtsForm(Request $request): void
    {
        $this->guardModule('ddt');
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'ddt', HouseholdAccess::ACTION_EDIT, '/app/ddt');
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, '/app/ddt');
        $ids = HouseholdAccess::visibleMemberIds($uid, 'ddt');
        View::render('app.ddt-merge', [
            'title' => 'Accorpa DDT',
            'items' => CommercialDoc::listed('ddt', $ids, $uid, []),
        ], 'app');
    }

    public function mergeDdts(Request $request): void
    {
        $this->guardModule('ddt');
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'ddt', HouseholdAccess::ACTION_EDIT, '/app/ddt');
        if (!module_enabled(Auth::user(), 'invoices')) {
            Session::flash('error', 'Abilita il modulo Fatture nel profilo per fatturare i DDT.');
            Response::redirect('/app/ddt');
        }
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, '/app/ddt');
        $ids = $request->input('ddt_ids');
        try {
            $created = DocumentFlow::mergeDdtsToInvoice(is_array($ids) ? $ids : [], $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/ddt/accorpa');
        }
        Session::flash('success', 'Fattura creata dai DDT selezionati.');
        Response::redirect('/app/fatture/' . (int) $created['id'] . '/modifica');
    }

    public function xml(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        if ($kind !== 'invoice') {
            Response::abort(404);
        }
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        if (!CommercialDoc::isFiscal($doc)) {
            Session::flash('error', 'L’XML è disponibile solo per le fatture fiscali.');
            Response::redirect($base);
        }
        if (!CommercialDoc::isIssued($doc)) {
            Session::flash('error', 'Emetti la fattura prima di scaricare l’XML.');
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $missing = InvoiceXmlExporter::missingFields($doc, $uid);
        if ($missing !== []) {
            Session::flash('error', 'Dati mancanti: ' . implode(' ', $missing));
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        try {
            $body = InvoiceXmlExporter::build($doc, $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $valid = FatturaPaValidator::validate($body);
        if (!$valid['ok']) {
            Session::flash('error', 'XML non conforme allo schema: ' . implode(' ', $valid['errors']));
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        InvoiceIssuer::log((int) ($doc['household_id'] ?? 0), (int) $doc['id'], $uid, 'xml_download', InvoiceXmlExporter::filename($doc, $uid));
        Response::download($body, InvoiceXmlExporter::filename($doc, $uid), 'application/xml; charset=UTF-8');
    }

    public function issue(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        if ($kind !== 'invoice') {
            Response::abort(404);
        }
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section, HouseholdAccess::ACTION_EDIT);
        try {
            $issued = InvoiceIssuer::issue($doc, $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $warnings = DocumentWarehouse::syncDoc($issued, $uid);
        if ($warnings !== []) {
            Session::flash('warn', implode(' ', $warnings));
        }
        Session::flash('success', 'Fattura emessa con numero ' . (string) ($issued['number'] ?? '') . '. Scarica l’XML e caricalo sul portale dell’Agenzia delle Entrate. BizPlan non sostituisce la conservazione a norma.');
        Response::redirect($base . '/' . (int) $issued['id']);
    }

    public function markRejected(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section, HouseholdAccess::ACTION_EDIT);
        try {
            InvoiceIssuer::markRejected($doc, $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        Session::flash('success', 'Fattura segnata come scartata dallo SDI. Puoi correggerla mantenendo numero e data.');
        Response::redirect($base . '/' . (int) $doc['id'] . '/modifica');
    }

    public function creditNote(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        if (!CommercialDoc::isIssued($doc) || CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? '')) === 'TD04') {
            Session::flash('error', 'La nota di credito si crea da una fattura emessa.');
            Response::redirect($base);
        }
        $id = CommercialDoc::create([
            'user_id' => $uid,
            'household_id' => (int) $doc['household_id'],
            'kind' => 'invoice',
            'invoice_type' => 'fiscale',
            'number' => '',
            'doc_date' => date('Y-m-d'),
            'customer_name' => (string) ($doc['customer_name'] ?? ''),
            'customer_vat' => (string) ($doc['customer_vat'] ?? ''),
            'customer_address' => (string) ($doc['customer_address'] ?? ''),
            'status' => 'bozza',
            'currency' => (string) ($doc['currency'] ?? 'EUR'),
            'notes' => 'Nota di credito relativa alla fattura ' . (string) ($doc['number'] ?? ''),
            'lines_json' => (string) ($doc['lines_json'] ?? '[]'),
            'total_amount' => (float) ($doc['total_amount'] ?? 0),
            'shared_with_family' => (int) ($doc['shared_with_family'] ?? 1),
            ...CommercialDoc::invoiceExtrasFrom($doc),
            'document_type' => 'TD04',
            'related_invoice_id' => (int) $doc['id'],
            'related_invoice_number' => (string) ($doc['number'] ?? ''),
            'related_invoice_date' => (string) ($doc['doc_date'] ?? ''),
        ]);
        Session::flash('success', 'Bozza di nota di credito creata. Puoi ridurre le righe per uno storno parziale.');
        Response::redirect($base . '/' . $id . '/modifica');
    }

    public function collect(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        HouseholdAccess::require($uid, 'transactions', HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section, HouseholdAccess::ACTION_EDIT);
        try {
            InvoiceCollections::collect(
                $doc,
                $uid,
                $request->int('account_id'),
                $request->string('amount'),
                $request->string('collected_on', date('Y-m-d')),
                $request->string('notes'),
                $request->int('deadline_id') ?: null
            );
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        Session::flash('success', 'Incasso registrato in prima nota.');
        Response::redirect($base . '/' . (int) $doc['id']);
    }

    public function ledger(Request $request): void
    {
        $uid = Auth::userId();
        $this->guardModule('invoices');
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app/fatture');
        $hid = Household::ensure($uid);
        $ids = HouseholdAccess::visibleMemberIds($uid, 'invoices');
        $tipo = $request->string('tipo');
        if (!in_array($tipo, ['incassi', 'pagamenti', ''], true)) {
            $tipo = '';
        }
        View::render('app.invoice-ledger', [
            'title' => 'Scadenzario',
            'items' => InvoiceCollections::ledger($ids, $hid),
            'payments' => \App\Services\SupplierInvoicePayments::ledger($hid),
            'tipo' => $tipo,
            'canEdit' => HouseholdAccess::can($uid, 'invoices', HouseholdAccess::ACTION_EDIT),
        ], 'app');
    }

    public function reminderForm(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        $contact = null;
        if ((int) ($doc['contact_id'] ?? 0) > 0) {
            $contact = Contact::visibleTo((int) $doc['contact_id'], $uid);
        }
        $to = trim((string) ($contact['email'] ?? ''));
        $number = trim((string) ($doc['number'] ?? ''));
        $calc = InvoiceCalculator::compute($doc, \App\Models\Household::fiscalProfile($uid));
        $remaining = \App\Services\DecimalMoney::sub(
            $calc['amount_due'],
            InvoiceCollections::collectedAmount((int) $doc['id']),
            2
        );
        $subject = 'Sollecito fattura ' . $number;
        $body = "Gentile cliente,\nrisulta ancora da incassare la fattura {$number} del " . (string) ($doc['doc_date'] ?? '') . ".\nImporto residuo: {$remaining} EUR.\nCordiali saluti";
        View::render('app.invoice-reminder', [
            'title' => 'Sollecito',
            'doc' => $doc,
            'basePath' => $base,
            'to' => $to,
            'subject' => $subject,
            'body' => $body,
        ], 'app');
    }

    public function reminderSend(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section, HouseholdAccess::ACTION_EDIT);
        $to = mb_strtolower(trim($request->string('email')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Indica un indirizzo email valido.');
            Response::redirect($base . '/' . (int) $doc['id'] . '/sollecito');
        }
        $subject = mb_substr(trim($request->string('subject')), 0, 200);
        $body = trim($request->string('body'));
        $html = '<p>' . nl2br(e($body)) . '</p>';
        $ok = Mailer::sendForUser($uid, $to, $subject !== '' ? $subject : 'Sollecito', $html);
        InvoiceIssuer::log((int) $doc['household_id'], (int) $doc['id'], $uid, 'reminder', $to);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Sollecito inviato a ' . $to . '.' : 'Invio non riuscito. Controlla SMTP.');
        Response::redirect($base . '/' . (int) $doc['id']);
    }

    public function email(Request $request): void
    {
        [$kind, $base, $title, $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_VIEW, $base);
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        $to = mb_strtolower(trim($request->string('email')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Indica un indirizzo email valido.');
            Response::redirect($base . '/' . (int) $doc['id']);
        }
        $number = trim((string) ($doc['number'] ?? '')) ?: ('#' . (int) $doc['id']);
        $customer = trim((string) ($doc['customer_name'] ?? '')) ?: 'Cliente';
        $lines = CommercialDoc::decodeLines($doc['lines_json'] ?? '[]');
        $totals = CommercialDoc::totals($lines);
        $currency = (string) ($doc['currency'] ?? 'EUR');
        $subject = $title . ' ' . $number . ' — ' . $customer;
        $html = '<p>Ti inviamo il documento <strong>' . e($number) . '</strong> del '
            . e(date('d/m/Y', strtotime((string) $doc['doc_date']) ?: time()))
            . '.</p><p>Cliente: <strong>' . e($customer) . '</strong><br>'
            . 'Totale: ' . e(money($totals['net'], $currency)) . '<br>'
            . 'IVA: ' . e(money($totals['vat'], $currency)) . '<br>'
            . 'Totale ivato: ' . e(money($totals['gross'], $currency)) . '</p>';
        if (trim((string) ($doc['notes'] ?? '')) !== '') {
            $html .= '<p>Note: ' . nl2br(e((string) $doc['notes'])) . '</p>';
        }
        $ok = Mailer::sendForUser($uid, $to, $subject, $html);
        Session::flash($ok ? 'success' : 'error', $ok ? 'Email inviata a ' . $to . '.' : 'Invio email non riuscito. Controlla SMTP.');
        Response::redirect($base . '/' . (int) $doc['id']);
    }

    /** @return array{0:string,1:string,2:string,3:string,4:string} */
    private function resolve(Request $request): array
    {
        $path = $request->path();
        foreach (CommercialDoc::PATHS as $kind => $base) {
            if ($path === $base || str_starts_with($path, $base . '/')) {
                return [
                    $kind,
                    $base,
                    CommercialDoc::KINDS[$kind],
                    CommercialDoc::SECTIONS[$kind],
                    CommercialDoc::MODULES[$kind],
                ];
            }
        }
        Response::abort(404);

        return ['', '', '', '', ''];
    }

    private function guardModule(string $module): void
    {
        if (!module_enabled(Auth::user(), $module)) {
            Session::flash('error', 'Modulo disattivato nel profilo.');
            Response::redirect('/app');
        }
    }

    /**
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    private function formVars(array $vars, int $uid, string $kind): array
    {
        $warehouseProducts = [];
        $warehouseEnabled = in_array($kind, ['quote', 'invoice', 'order', 'ddt'], true)
            && module_enabled(Auth::user(), 'warehouse')
            && HouseholdAccess::can($uid, 'warehouse', HouseholdAccess::ACTION_VIEW);
        if ($warehouseEnabled) {
            $products = Warehouse::products(Household::ensure($uid));
            foreach ($products as $product) {
                if (array_key_exists('is_active', $product) && (int) $product['is_active'] !== 1) {
                    continue;
                }
                $warehouseProducts[] = [
                    'id' => (int) ($product['id'] ?? 0),
                    'name' => (string) ($product['name'] ?? ''),
                    'sku' => (string) ($product['sku'] ?? ''),
                    'unit' => CommercialDoc::normalizeUnit((string) ($product['unit'] ?? 'Pz')),
                    'price' => (float) ($product['unit_cost'] ?? 0),
                ];
            }
        }
        $vars['warehouseEnabled'] = $warehouseEnabled;
        $vars['warehouseProducts'] = $warehouseProducts;
        $vars['contacts'] = [];
        if (in_array($kind, ['quote', 'invoice', 'order', 'ddt'], true) && HouseholdAccess::can($uid, 'contacts', HouseholdAccess::ACTION_VIEW)) {
            $vars['contacts'] = Contact::listed(HouseholdAccess::visibleMemberIds($uid, 'contacts'), $uid);
        }
        $vars['fiscalProfile'] = Household::fiscalProfile($uid);
        $vars['jobOptions'] = Job::options($uid);
        $vars['jobSelected'] = (int) (($vars['doc']['job_id'] ?? 0));

        return $vars;
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, string $kind, int $uid, ?array $existing = null): array
    {
        $errors = Validator::validate($request->all(), [
            'doc_date' => 'required',
            'customer_name' => 'max:200',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $lines = [];
        $descriptions = $request->input('line_description');
        $units = $request->input('line_unit');
        $qtys = $request->input('line_qty');
        $prices = $request->input('line_price');
        $vats = $request->input('line_vat');
        $productIds = $request->input('line_product_id');
        if (is_array($descriptions)) {
            foreach ($descriptions as $i => $desc) {
                $desc = trim((string) $desc);
                if ($desc === '') {
                    continue;
                }
                $qtyRaw = is_array($qtys) ? (string) ($qtys[$i] ?? '1') : '1';
                $priceRaw = is_array($prices) ? (string) ($prices[$i] ?? '') : '';
                $vatRaw = is_array($vats) ? (string) ($vats[$i] ?? '22') : '22';
                $qty = parse_amount_it($qtyRaw) ?? (float) str_replace(',', '.', $qtyRaw);
                $price = $priceRaw === '' ? 0.0 : (parse_amount_it($priceRaw) ?? 0.0);
                $vat = parse_amount_it($vatRaw);
                if ($vat === null) {
                    $vat = (float) str_replace(',', '.', $vatRaw);
                }
                $vat = max(0.0, min(100.0, $vat));
                $productId = is_array($productIds) ? (int) ($productIds[$i] ?? 0) : 0;
                $lineKeys = $request->input('line_key');
                $lineKey = is_array($lineKeys) ? trim((string) ($lineKeys[$i] ?? '')) : '';
                $naturas = $request->input('line_natura');
                $normas = $request->input('line_norma');
                $discPcts = $request->input('line_discount_percent');
                $discAmts = $request->input('line_discount_amount');
                $line = [
                    'description' => mb_substr($desc, 0, 500),
                    'unit' => CommercialDoc::normalizeUnit((string) (is_array($units) ? ($units[$i] ?? 'Pz') : 'Pz')),
                    'qty' => $qty,
                    'price' => $price,
                    'vat' => $vat,
                    'natura' => mb_substr(strtoupper(trim((string) (is_array($naturas) ? ($naturas[$i] ?? '') : ''))), 0, 4),
                    'riferimento_normativo' => mb_substr(trim((string) (is_array($normas) ? ($normas[$i] ?? '') : '')), 0, 100),
                    'discount_percent' => parse_amount_it((string) (is_array($discPcts) ? ($discPcts[$i] ?? '0') : '0')) ?? 0,
                    'discount_amount' => parse_amount_it((string) (is_array($discAmts) ? ($discAmts[$i] ?? '0') : '0')) ?? 0,
                ];
                if ($productId > 0) {
                    $line['product_id'] = $productId;
                }
                if ($lineKey !== '') {
                    $line['line_key'] = mb_substr($lineKey, 0, 40);
                }
                $lines[] = $line;
            }
        }
        if ($lines === []) {
            Validator::fail($request, ['lines' => 'Aggiungi almeno una riga.']);
        }

        $invoiceType = CommercialDoc::normalizeInvoiceType('invoice', $request->string('invoice_type', 'fiscale'));
        $number = mb_substr(trim($request->string('number')), 0, 80);
        $fiscalDraft = $kind === 'invoice' && $invoiceType === 'fiscale';
        $rejected = $existing !== null && ((string) ($existing['sdi_status'] ?? '') === 'scartata' || (string) ($existing['status'] ?? '') === 'sdi_scartata');
        if ($fiscalDraft && !$rejected) {
            $number = '';
        } elseif ($rejected) {
            $number = (string) ($existing['number'] ?? '');
        } elseif ($number === '') {
            $number = CommercialDoc::nextNumber(
                Household::ensure($uid),
                $kind,
                $kind === 'invoice' ? $invoiceType : 'fiscale'
            );
        }
        $docDate = $request->string('doc_date');
        if ($rejected) {
            $docDate = (string) ($existing['doc_date'] ?? $docDate);
        }

        $payload = [
            'user_id' => $uid,
            'household_id' => Household::ensure($uid),
            'kind' => $kind,
            'invoice_type' => $kind === 'invoice' ? $invoiceType : '',
            'number' => $number,
            'doc_date' => $docDate,
            'customer_name' => mb_substr(trim($request->string('customer_name')), 0, 200),
            'customer_vat' => mb_substr(trim($request->string('customer_vat')), 0, 40),
            'customer_address' => mb_substr(trim($request->string('customer_address')), 0, 2000),
            'status' => $fiscalDraft
                ? ($rejected ? 'sdi_scartata' : 'bozza')
                : (in_array($request->string('status', 'bozza'), ['bozza', 'inviato', 'confermato', 'pagato', 'annullato'], true)
                    ? $request->string('status', 'bozza')
                    : 'bozza'),
            'currency' => array_key_exists($request->string('currency', 'EUR'), document_currencies())
                ? $request->string('currency', 'EUR')
                : 'EUR',
            'notes' => mb_substr($request->string('notes'), 0, 4000),
            'lines_json' => CommercialDoc::encodeLines(DocumentFlow::withLineKeys($lines)),
            'total_amount' => CommercialDoc::sumLines($lines),
            'shared_with_family' => HouseholdAccess::sharedFlag($uid, CommercialDoc::SECTIONS[$kind], $request->bool('shared_with_family')),
            'job_id' => Job::idForHousehold($request->int('job_id'), $uid),
        ];
        if ($kind === 'invoice') {
            $payload = array_merge($payload, CommercialDoc::invoiceExtrasFrom([
                'notes_print_visible' => $request->bool('notes_print_visible') ? 1 : 0,
                'einvoice_attach_pdf' => $request->bool('einvoice_attach_pdf') ? 1 : 0,
                'einvoice_pa' => $request->bool('einvoice_pa') ? 1 : 0,
                'recipient_code' => $request->string('recipient_code'),
                'pec' => $request->string('pec'),
                'vat_collectability' => $request->string('vat_collectability'),
                'issued_following' => $request->string('issued_following'),
                'payment_method' => $request->string('payment_method'),
                'bank_name' => $request->string('bank_name'),
                'iban' => $request->string('iban'),
                'beneficiary_name' => $request->string('beneficiary_name'),
                'document_type' => $request->string('document_type', 'TD01'),
                'extra_attributes' => $request->string('extra_attributes'),
                'pension_fund_percent' => $request->string('pension_fund_percent'),
                'withholding_percent' => $request->string('withholding_percent'),
                'contact_id' => $request->int('contact_id'),
                'customer_tax_code' => $request->string('customer_tax_code'),
                'customer_subject_type' => $request->string('customer_subject_type', 'company'),
                'customer_first_name' => $request->string('customer_first_name'),
                'customer_last_name' => $request->string('customer_last_name'),
                'customer_street' => $request->string('customer_street'),
                'customer_street_number' => $request->string('customer_street_number'),
                'customer_cap' => $request->string('customer_cap'),
                'customer_city' => $request->string('customer_city'),
                'customer_province' => $request->string('customer_province'),
                'customer_country' => $request->string('customer_country', 'IT'),
                'related_invoice_id' => $request->int('related_invoice_id'),
                'related_invoice_number' => $request->string('related_invoice_number'),
                'related_invoice_date' => $request->string('related_invoice_date'),
                'stamp_duty' => $request->bool('stamp_duty') ? 1 : 0,
                'payment_due_on' => $request->string('payment_due_on'),
                'payment_installments_json' => $this->installmentsFromRequest($request),
                'pension_fund_type' => $request->string('pension_fund_type'),
                'pension_fund_vat' => $request->string('pension_fund_vat', '22'),
                'withholding_type' => $request->string('withholding_type', 'RT01'),
                'withholding_reason' => $request->string('withholding_reason'),
            ]));
            $contactId = (int) ($payload['contact_id'] ?? 0);
            if ($contactId > 0) {
                $contact = Contact::visibleTo($contactId, $uid);
                if ($contact !== null) {
                    $payload = $this->applyContactSnapshot($payload, $contact);
                }
            }
            $payload['fiscal_snapshot_json'] = json_encode([
                'customer_name' => $payload['customer_name'],
                'customer_vat' => $payload['customer_vat'],
                'customer_tax_code' => $payload['customer_tax_code'] ?? '',
                'customer_address' => $payload['customer_address'],
                'contact_id' => $payload['contact_id'] ?? null,
            ], JSON_UNESCAPED_UNICODE) ?: '';
        } else {
            $contactId = $request->int('contact_id');
            if ($contactId > 0 && Contact::visibleTo($contactId, $uid) !== null) {
                $payload['contact_id'] = $contactId;
            }
        }

        return $payload;
    }

    private function installmentsFromRequest(Request $request): string
    {
        $dues = $request->input('installment_due');
        $amounts = $request->input('installment_amount');
        $rows = [];
        if (is_array($dues)) {
            foreach ($dues as $i => $due) {
                $due = trim((string) $due);
                $amount = is_array($amounts) ? trim((string) ($amounts[$i] ?? '')) : '';
                if ($due === '' && $amount === '') {
                    continue;
                }
                $rows[] = ['due_on' => $due, 'amount' => $amount];
            }
        }

        return json_encode($rows, JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $contact
     * @return array<string, mixed>
     */
    private function applyContactSnapshot(array $payload, array $contact): array
    {
        $name = trim((string) ($contact['company'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($contact['display_as'] ?? ''));
        }
        if ($name !== '' && trim((string) ($payload['customer_name'] ?? '')) === '') {
            $payload['customer_name'] = mb_substr($name, 0, 200);
        }
        if (trim((string) ($payload['customer_vat'] ?? '')) === '' && trim((string) ($contact['vat_number'] ?? '')) !== '') {
            $payload['customer_vat'] = (string) $contact['vat_number'];
        }
        if (trim((string) ($payload['customer_tax_code'] ?? '')) === '' && trim((string) ($contact['tax_code'] ?? '')) !== '') {
            $payload['customer_tax_code'] = (string) $contact['tax_code'];
        }
        if (trim((string) ($payload['customer_subject_type'] ?? '')) === '' || ($payload['customer_subject_type'] ?? '') === 'company') {
            $type = (string) ($contact['subject_type'] ?? 'company');
            if (in_array($type, ['company', 'private', 'pa'], true)) {
                $payload['customer_subject_type'] = $type;
            }
        }
        foreach ([
            'customer_street' => 'address_street',
            'customer_street_number' => 'address_number',
            'customer_cap' => 'postal_code',
            'customer_city' => 'city',
            'customer_province' => 'province',
            'customer_country' => 'country',
        ] as $docKey => $contactKey) {
            if (trim((string) ($payload[$docKey] ?? '')) === '' && trim((string) ($contact[$contactKey] ?? '')) !== '') {
                $payload[$docKey] = (string) $contact[$contactKey];
            }
        }
        if (trim((string) ($payload['customer_address'] ?? '')) === '' && trim((string) ($contact['address'] ?? '')) !== '') {
            $payload['customer_address'] = (string) $contact['address'];
        }
        if (trim((string) ($payload['recipient_code'] ?? '')) === '' && trim((string) ($contact['sdi_code'] ?? '')) !== '') {
            $payload['recipient_code'] = (string) $contact['sdi_code'];
        }
        if (trim((string) ($payload['pec'] ?? '')) === '' && trim((string) ($contact['pec'] ?? '')) !== '') {
            $payload['pec'] = (string) $contact['pec'];
        }
        if (($payload['customer_subject_type'] ?? '') === 'pa') {
            $payload['einvoice_pa'] = 1;
        }

        return $payload;
    }

    /**
     * @param list<array<string, mixed>> $docs
     * @return list<array{label:string,a:float,b:float}>
     */
    private function docChartSeries(array $docs): array
    {
        $monthsIt = [1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago', 9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic'];
        $bucket = [];
        foreach ($docs as $row) {
            if ((string) ($row['status'] ?? '') === 'annullato') {
                continue;
            }
            $date = (string) ($row['doc_date'] ?? '');
            if (!preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
                continue;
            }
            $key = $m[1] . '-' . $m[2];
            $lines = CommercialDoc::decodeLines($row['lines_json'] ?? '[]');
            $totals = CommercialDoc::totals($lines);
            if (!isset($bucket[$key])) {
                $monthNum = (int) $m[2];
                $bucket[$key] = [
                    'label' => ($monthsIt[$monthNum] ?? $m[2]) . ' ' . substr($m[1], 2),
                    'a' => 0.0,
                    'b' => 0.0,
                ];
            }
            $bucket[$key]['a'] += (float) $totals['gross'];
            $bucket[$key]['b'] += 1.0;
        }
        ksort($bucket);
        $out = [];
        foreach ($bucket as $row) {
            $out[] = [
                'label' => (string) $row['label'],
                'a' => round((float) $row['a'], 2),
                'b' => (float) $row['b'],
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $docs
     * @return list<array{label:string,total:float,count:int}>
     */
    private function docStatusBreakdown(array $docs): array
    {
        $labels = [
            'bozza' => 'Bozza',
            'inviato' => 'Inviato',
            'confermato' => 'Confermato',
            'pagato' => 'Pagato',
            'annullato' => 'Annullato',
        ];
        $bucket = [];
        foreach ($docs as $row) {
            $status = (string) ($row['status'] ?? 'bozza');
            if (!isset($bucket[$status])) {
                $bucket[$status] = [
                    'label' => $labels[$status] ?? $status,
                    'total' => 0.0,
                    'count' => 0,
                ];
            }
            $lines = CommercialDoc::decodeLines($row['lines_json'] ?? '[]');
            $bucket[$status]['total'] += CommercialDoc::totals($lines)['gross'];
            $bucket[$status]['count']++;
        }
        $out = [];
        foreach ($labels as $key => $_) {
            if (!isset($bucket[$key])) {
                continue;
            }
            $out[] = [
                'label' => (string) $bucket[$key]['label'],
                'total' => round((float) $bucket[$key]['total'], 2),
                'count' => (int) $bucket[$key]['count'],
            ];
        }
        foreach ($bucket as $key => $row) {
            if (isset($labels[$key])) {
                continue;
            }
            $out[] = [
                'label' => (string) $row['label'],
                'total' => round((float) $row['total'], 2),
                'count' => (int) $row['count'],
            ];
        }

        return $out;
    }
}
