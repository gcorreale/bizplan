<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\CommercialDoc;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Services\FatturaPaValidator;
use App\Services\InvoiceXmlExporter;
use App\Services\Sdi\SdiConfig;
use App\Services\Sdi\SdiService;
use App\Services\Sdi\SdiTransmitterFactory;

final class SdiController
{
    public function setup(Request $request): void
    {
        $uid = Auth::userId();
        if (!SdiConfig::enabled()) {
            Session::flash('error', 'Il servizio SDI non è attivo.');
            Response::redirect('/app/fatture');
        }
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app/fatture');
        $hid = Household::ensure($uid);
        View::render('app.sdi-setup', [
            'title' => 'Fatturazione elettronica SDI',
            'isOwner' => Household::isOwner($uid),
            'company' => SdiService::company($hid),
            'fiscal' => Household::fiscalProfile($uid),
            'recipient' => SdiConfig::recipientCode(),
            'ready' => SdiService::companyReady($hid),
            'quota' => SdiService::quotaState($hid),
        ], 'app');
    }

    public function requestVat(Request $request): void
    {
        $uid = Auth::userId();
        if (!SdiConfig::enabled()) {
            Response::abort(404);
        }
        try {
            SdiService::requestVat($uid, $request->string('vat_number'), $request->string('notify_email'));
            Session::flash('success', 'Richiesta inviata. L’amministratore deve approvare la partita IVA prima della registrazione.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }
        Response::redirect('/app/fatture/sdi');
    }

    public function register(Request $request): void
    {
        $uid = Auth::userId();
        if (!SdiConfig::enabled() || !Household::isOwner($uid)) {
            Response::abort(403);
        }
        $result = SdiService::registerCompany(Household::ensure($uid));
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect('/app/fatture/sdi');
    }

    public function send(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_EDIT, '/app/fatture');
        $doc = CommercialDoc::findAccessible((int) $request->param('id'), $uid, 'invoices', HouseholdAccess::ACTION_EDIT);
        if (!SdiConfig::enabled()) {
            Session::flash('error', 'Il servizio SDI è spento. Scarica l’XML.');
            Response::redirect('/app/fatture/' . (int) $doc['id']);
        }
        $missing = InvoiceXmlExporter::missingFields($doc, $uid);
        if ($missing !== []) {
            Session::flash('error', 'Dati mancanti: ' . implode(' ', $missing));
            Response::redirect('/app/fatture/' . (int) $doc['id']);
        }
        try {
            $xml = InvoiceXmlExporter::build($doc, $uid);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect('/app/fatture/' . (int) $doc['id']);
        }
        $valid = FatturaPaValidator::validate($xml);
        if (!$valid['ok']) {
            Session::flash('error', 'XML non conforme allo schema: ' . implode(' ', $valid['errors']));
            Response::redirect('/app/fatture/' . (int) $doc['id']);
        }
        $invoice = $doc;
        $invoice['_user_id'] = $uid;
        $result = SdiTransmitterFactory::make()->transmit($invoice, $xml);
        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);
        Response::redirect('/app/fatture/' . (int) $doc['id']);
    }

    public function received(Request $request): void
    {
        $uid = Auth::userId();
        if (!SdiService::userFeaturesVisible($uid)) {
            Response::redirect('/app/fatture');
        }
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app/fatture');
        View::render('app.sdi-received', [
            'title' => 'Fatture passive SDI',
            'items' => SdiService::receivedForHousehold(Household::ensure($uid)),
        ], 'app');
    }

    public function receivedShow(Request $request): void
    {
        $uid = Auth::userId();
        if (!SdiService::userFeaturesVisible($uid)) {
            Response::abort(404);
        }
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app/fatture');
        $row = SdiService::receivedOwned((int) $request->param('id'), Household::ensure($uid));
        if ($row === null) {
            Response::abort(404);
        }
        View::render('app.sdi-received-show', [
            'title' => 'Fattura passiva',
            'item' => $row,
        ], 'app');
    }

    public function receivedXml(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'invoices', HouseholdAccess::ACTION_VIEW, '/app/fatture');
        $row = SdiService::receivedOwned((int) $request->param('id'), Household::ensure($uid));
        if ($row === null) {
            Response::abort(404);
        }
        $name = 'fattura-passiva-' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) ($row['invoice_number'] ?: $row['uuid'])) . '.xml';
        Response::download((string) ($row['xml_body'] ?? ''), $name, 'application/xml; charset=UTF-8');
    }
}
