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
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Warehouse;
use App\Services\InvoiceXmlExporter;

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
        $suggested = CommercialDoc::nextNumber($hid, $kind, $invoiceType !== '' ? $invoiceType : 'fiscale');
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
        CommercialDoc::create($payload);
        Session::flash('success', 'Documento creato.');
        Response::redirect($base);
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
        View::render('app.commercial-doc-show', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $base,
            'doc' => $doc,
            'lines' => CommercialDoc::decodeLines($doc['lines_json'] ?? '[]'),
            'canEdit' => HouseholdAccess::canEditRecord(
                $uid,
                (int) ($doc['user_id'] ?? 0),
                $section,
                (int) ($doc['shared_with_family'] ?? 0) === 1
            ),
            'isOwner' => (int) ($doc['user_id'] ?? 0) === $uid,
        ], 'app');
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
        if (!$canEdit) {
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
        $payload = $this->payload($request, $kind, $uid);
        unset($payload['user_id'], $payload['household_id'], $payload['kind']);
        if ((int) ($doc['user_id'] ?? 0) !== $uid
            && !HouseholdAccess::isPrincipalOf($uid, (int) ($doc['user_id'] ?? 0))
        ) {
            unset($payload['shared_with_family']);
        }
        CommercialDoc::updateById($id, $payload);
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
        \App\Services\Trash::discardCommercialDoc($doc, $uid);
        Session::flash('success', 'Documento spostato nel cestino.');
        Response::redirect($base);
    }

    public function convert(Request $request): void
    {
        [$kind, $base, , $section, $module] = $this->resolve($request);
        $this->guardModule($module);
        $uid = Auth::userId();
        HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $base);
        if ($kind === 'invoice') {
            HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, $base);
        } elseif ($kind === 'quote') {
            if (!module_enabled(Auth::user(), 'invoices')) {
                Session::flash('error', 'Abilita il modulo Fatture nel profilo per convertire.');
                Response::redirect($base);
            }
            HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, $base);
        } else {
            Response::abort(404);
        }
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, $section);
        try {
            $created = $kind === 'quote'
                ? CommercialDoc::convertQuoteToInvoice($doc, $uid)
                : CommercialDoc::convertProformaToFiscal($doc, $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($base);
        }
        Session::flash(
            'success',
            $kind === 'quote' ? 'Fattura creata dal preventivo.' : 'Fattura fiscale creata dalla pro forma.'
        );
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
        $body = InvoiceXmlExporter::build($doc, $uid);
        Response::download($body, InvoiceXmlExporter::filename($doc), 'application/xml; charset=UTF-8');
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
        $warehouseEnabled = in_array($kind, ['quote', 'invoice'], true)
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

        return $vars;
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, string $kind, int $uid): array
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
                $line = [
                    'description' => mb_substr($desc, 0, 500),
                    'unit' => CommercialDoc::normalizeUnit((string) (is_array($units) ? ($units[$i] ?? 'Pz') : 'Pz')),
                    'qty' => $qty,
                    'price' => $price,
                    'vat' => $vat,
                ];
                if ($productId > 0) {
                    $line['product_id'] = $productId;
                }
                $lines[] = $line;
            }
        }
        if ($lines === []) {
            Validator::fail($request, ['lines' => 'Aggiungi almeno una riga.']);
        }

        $invoiceType = CommercialDoc::normalizeInvoiceType('invoice', $request->string('invoice_type', 'fiscale'));
        $number = mb_substr(trim($request->string('number')), 0, 80);
        if ($number === '') {
            $number = CommercialDoc::nextNumber(
                Household::ensure($uid),
                $kind,
                $kind === 'invoice' ? $invoiceType : 'fiscale'
            );
        }

        $payload = [
            'user_id' => $uid,
            'household_id' => Household::ensure($uid),
            'kind' => $kind,
            'invoice_type' => $kind === 'invoice' ? $invoiceType : '',
            'number' => $number,
            'doc_date' => $request->string('doc_date'),
            'customer_name' => mb_substr(trim($request->string('customer_name')), 0, 200),
            'customer_vat' => mb_substr(trim($request->string('customer_vat')), 0, 40),
            'customer_address' => mb_substr(trim($request->string('customer_address')), 0, 2000),
            'status' => in_array($request->string('status', 'bozza'), ['bozza', 'inviato', 'confermato', 'pagato', 'annullato'], true)
                ? $request->string('status', 'bozza')
                : 'bozza',
            'currency' => array_key_exists($request->string('currency', 'EUR'), document_currencies())
                ? $request->string('currency', 'EUR')
                : 'EUR',
            'notes' => mb_substr($request->string('notes'), 0, 4000),
            'lines_json' => CommercialDoc::encodeLines($lines),
            'total_amount' => CommercialDoc::sumLines($lines),
            'shared_with_family' => HouseholdAccess::sharedFlag($uid, CommercialDoc::SECTIONS[$kind], $request->bool('shared_with_family')),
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
            ]));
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
