<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CommercialDoc;
use App\Models\Household;

/**
 * Genera XML FatturaPA FPR12 (o FPA12 verso PA) conforme allo schema
 * ufficiale vigente. Nessun valore segnaposto: i dati mancanti vanno
 * elencati prima dell'emissione.
 */
final class InvoiceXmlExporter
{
    /**
     * @param array<string, mixed> $doc
     * @return list<string>
     */
    public static function missingFields(array $doc, int $userId): array
    {
        $company = Household::fiscalProfile($userId);
        $calc = InvoiceCalculator::compute($doc, $company);
        $missing = [];
        $vat = ItalianFiscalId::normalizeVat((string) ($company['vat_number'] ?? ''));
        $cf = ItalianFiscalId::normalizeTaxCode((string) ($company['tax_code'] ?? ''));
        if ($vat === '' || !ItalianFiscalId::isValidVat($vat)) {
            $missing[] = 'Partita IVA dell’azienda (11 cifre, carattere di controllo valido).';
        }
        if ($cf !== '' && !ItalianFiscalId::isValidTaxCode($cf)) {
            $missing[] = 'Codice fiscale dell’azienda non valido.';
        }
        $denom = trim((string) ($company['fiscal_name'] ?? ''));
        $first = trim((string) ($company['fiscal_first_name'] ?? ''));
        $last = trim((string) ($company['fiscal_last_name'] ?? ''));
        if ($denom === '' && ($first === '' || $last === '')) {
            $missing[] = 'Ragione sociale oppure nome e cognome dell’azienda.';
        }
        $regime = strtoupper(trim((string) ($company['tax_regime'] ?? '')));
        if (!isset(Household::TAX_REGIMES[$regime])) {
            $missing[] = 'Regime fiscale dell’azienda (es. RF01 o RF19).';
        }
        foreach (['fiscal_address' => 'Indirizzo', 'fiscal_cap' => 'CAP', 'fiscal_city' => 'Comune', 'fiscal_country' => 'Nazione'] as $key => $label) {
            if (trim((string) ($company[$key] ?? '')) === '') {
                $missing[] = $label . ' della sede aziendale.';
            }
        }
        $cap = preg_replace('/\D+/', '', (string) ($company['fiscal_cap'] ?? '')) ?? '';
        $country = strtoupper(trim((string) ($company['fiscal_country'] ?? 'IT'))) ?: 'IT';
        if ($country === 'IT' && preg_match('/^\d{5}$/', $cap) !== 1) {
            $missing[] = 'CAP aziendale: servono 5 cifre.';
        }
        $prov = strtoupper(trim((string) ($company['fiscal_province'] ?? '')));
        if ($country === 'IT' && preg_match('/^[A-Z]{2}$/', $prov) !== 1) {
            $missing[] = 'Provincia aziendale: due lettere.';
        }

        $custName = trim((string) ($doc['customer_name'] ?? ''));
        $custFirst = trim((string) ($doc['customer_first_name'] ?? ''));
        $custLast = trim((string) ($doc['customer_last_name'] ?? ''));
        if ($custName === '' && ($custFirst === '' || $custLast === '')) {
            $missing[] = 'Denominazione oppure nome e cognome del cliente.';
        }
        $custVat = ItalianFiscalId::normalizeVat((string) ($doc['customer_vat'] ?? ''));
        $custCf = ItalianFiscalId::normalizeTaxCode((string) ($doc['customer_tax_code'] ?? ''));
        $subject = (string) ($doc['customer_subject_type'] ?? 'company');
        $custCountry = strtoupper(trim((string) ($doc['customer_country'] ?? 'IT'))) ?: 'IT';
        if ($custCountry === 'IT') {
            if ($subject === 'private') {
                if ($custCf === '' || !ItalianFiscalId::isValidTaxCode($custCf)) {
                    $missing[] = 'Codice fiscale del cliente privato.';
                }
            } else {
                if ($custVat === '' || !ItalianFiscalId::isValidVat($custVat)) {
                    $missing[] = 'Partita IVA del cliente.';
                }
            }
        } elseif ($custVat === '' && $custCf === '') {
            $missing[] = 'Identificativo fiscale del cliente estero.';
        }
        foreach ([
            'customer_street' => 'Indirizzo cliente',
            'customer_cap' => 'CAP cliente',
            'customer_city' => 'Comune cliente',
            'customer_country' => 'Nazione cliente',
        ] as $key => $label) {
            $val = trim((string) ($doc[$key] ?? ''));
            if ($val === '' && $key === 'customer_street') {
                $val = trim((string) ($doc['customer_address'] ?? ''));
            }
            if ($val === '' && $key === 'customer_country') {
                continue;
            }
            if ($val === '') {
                $missing[] = $label . '.';
            }
        }
        $custCap = preg_replace('/\D+/', '', (string) ($doc['customer_cap'] ?? '')) ?? '';
        if ($custCountry === 'IT' && preg_match('/^\d{5}$/', $custCap) !== 1) {
            $missing[] = 'CAP cliente: servono 5 cifre.';
        }
        $custProv = strtoupper(trim((string) ($doc['customer_province'] ?? '')));
        if ($custCountry === 'IT' && preg_match('/^[A-Z]{2}$/', $custProv) !== 1) {
            $missing[] = 'Provincia cliente: due lettere.';
        }
        $pa = (int) ($doc['einvoice_pa'] ?? 0) === 1 || $subject === 'pa';
        $recipient = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($doc['recipient_code'] ?? '')) ?? '');
        $pec = trim((string) ($doc['pec'] ?? ''));
        if ($pa) {
            if (preg_match('/^[A-Z0-9]{6}$/', $recipient) !== 1) {
                $missing[] = 'Codice ufficio PA di 6 caratteri.';
            }
        } else {
            if ($recipient === '') {
                $recipient = '0000000';
            }
            if (preg_match('/^[A-Z0-9]{7}$/', $recipient) !== 1 && $recipient !== 'XXXXXXX') {
                $missing[] = 'Codice destinatario di 7 caratteri, oppure 0000000.';
            }
            if ($pec !== '' && $recipient !== '0000000') {
                $missing[] = 'La PEC destinatario si indica solo con codice destinatario 0000000.';
            }
            if ($pec !== '' && !filter_var($pec, FILTER_VALIDATE_EMAIL)) {
                $missing[] = 'PEC destinatario non valida.';
            }
        }
        if ($calc['lines'] === []) {
            $missing[] = 'Almeno una riga di dettaglio.';
        }
        foreach ($calc['lines'] as $line) {
            if (DecimalMoney::isZero((string) $line['vat_rate']) && trim((string) $line['natura']) === '') {
                $missing[] = 'Codice Natura sulla riga «' . $line['description'] . '» con aliquota zero.';
            }
        }
        $type = CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? 'TD01'));
        if ($type === 'TD04') {
            if (trim((string) ($doc['related_invoice_number'] ?? '')) === '' || trim((string) ($doc['related_invoice_date'] ?? '')) === '') {
                $missing[] = 'Numero e data della fattura collegata alla nota di credito.';
            }
        }
        $fundPct = DecimalMoney::of($doc['pension_fund_percent'] ?? 0, 2);
        if (DecimalMoney::cmp($fundPct, '0', 2) > 0) {
            $tc = strtoupper(trim((string) ($doc['pension_fund_type'] ?? $company['pension_fund_type'] ?? '')));
            if (preg_match('/^TC\d{2}$/', $tc) !== 1) {
                $missing[] = 'Tipo cassa previdenziale (TC01–TC22).';
            }
        }
        $wh = DecimalMoney::of($doc['withholding_percent'] ?? 0, 2);
        if (DecimalMoney::cmp($wh, '0', 2) > 0) {
            $causale = strtoupper(trim((string) ($doc['withholding_reason'] ?? '')));
            if ($causale === '') {
                $missing[] = 'Causale pagamento della ritenuta (codice modello CU).';
            }
            $tipoRit = strtoupper(trim((string) ($doc['withholding_type'] ?? '')));
            if (preg_match('/^RT0[1-6]$/', $tipoRit) !== 1) {
                $missing[] = 'Tipo ritenuta (RT01–RT06).';
            }
        }
        $paymentMethod = CommercialDoc::normalizePaymentMethod((string) ($doc['payment_method'] ?? ''));
        $iban = strtoupper(preg_replace('/\s+/', '', (string) ($doc['iban'] ?? '')) ?? '');
        $installments = CommercialDoc::decodeInstallments($doc['payment_installments_json'] ?? '[]');
        if (($iban !== '' || $installments !== [] || trim((string) ($doc['payment_due_on'] ?? '')) !== '') && $paymentMethod === '') {
            $missing[] = 'Modalità di pagamento della fattura.';
        }
        $number = trim((string) ($doc['number'] ?? ''));
        if ($number === '' && CommercialDoc::isIssued($doc) === false && (string) ($doc['status'] ?? '') !== 'bozza') {
            $missing[] = 'Numero fattura.';
        }
        $date = (string) ($doc['doc_date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $missing[] = 'Data documento.';
        }

        return array_values(array_unique($missing));
    }

    /** @param array<string, mixed> $doc */
    public static function build(array $doc, int $userId): string
    {
        $missing = self::missingFields($doc, $userId);
        if ($missing !== []) {
            throw new \RuntimeException('Dati mancanti per l’XML: ' . implode(' ', $missing));
        }
        $company = Household::fiscalProfile($userId);
        $calc = InvoiceCalculator::compute($doc, $company);
        $pa = (int) ($doc['einvoice_pa'] ?? 0) === 1 || (string) ($doc['customer_subject_type'] ?? '') === 'pa';
        $format = $pa ? 'FPA12' : 'FPR12';
        $progressivo = self::progressivo($doc);
        $vat = ItalianFiscalId::normalizeVat((string) $company['vat_number']);
        $cf = ItalianFiscalId::normalizeTaxCode((string) ($company['tax_code'] ?? ''));
        $transmitter = $cf !== '' ? $cf : $vat;
        $transmitterCountry = strtoupper(trim((string) ($company['fiscal_country'] ?? 'IT'))) ?: 'IT';

        $xml = new \DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $root = $xml->createElementNS(
            'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2',
            'p:FatturaElettronica'
        );
        $root->setAttribute('versione', $format);
        $xml->appendChild($root);

        $header = self::append($xml, $root, 'FatturaElettronicaHeader');
        $datiTx = self::append($xml, $header, 'DatiTrasmissione');
        $idTx = self::append($xml, $datiTx, 'IdTrasmittente');
        self::text($xml, $idTx, 'IdPaese', $transmitterCountry);
        self::text($xml, $idTx, 'IdCodice', $transmitter);
        self::text($xml, $datiTx, 'ProgressivoInvio', $progressivo);
        self::text($xml, $datiTx, 'FormatoTrasmissione', $format);
        $recipient = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($doc['recipient_code'] ?? '')) ?? '');
        $custCountry = strtoupper(trim((string) ($doc['customer_country'] ?? 'IT'))) ?: 'IT';
        if ($pa) {
            $recipient = substr($recipient, 0, 6);
        } elseif ($custCountry !== 'IT') {
            $recipient = $recipient !== '' ? substr($recipient, 0, 7) : 'XXXXXXX';
        } elseif ($recipient === '') {
            $recipient = '0000000';
        } else {
            $recipient = substr($recipient, 0, 7);
        }
        self::text($xml, $datiTx, 'CodiceDestinatario', $recipient);
        $pec = trim((string) ($doc['pec'] ?? ''));
        if (!$pa && $pec !== '' && $recipient === '0000000') {
            self::text($xml, $datiTx, 'PECDestinatario', mb_substr($pec, 0, 256));
        }

        $cedente = self::append($xml, $header, 'CedentePrestatore');
        $datiAna = self::append($xml, $cedente, 'DatiAnagrafici');
        $idFisc = self::append($xml, $datiAna, 'IdFiscaleIVA');
        self::text($xml, $idFisc, 'IdPaese', 'IT');
        self::text($xml, $idFisc, 'IdCodice', $vat);
        if ($cf !== '') {
            self::text($xml, $datiAna, 'CodiceFiscale', $cf);
        }
        self::anagrafica(
            $xml,
            $datiAna,
            trim((string) ($company['fiscal_name'] ?? '')),
            trim((string) ($company['fiscal_first_name'] ?? '')),
            trim((string) ($company['fiscal_last_name'] ?? ''))
        );
        self::text($xml, $datiAna, 'RegimeFiscale', strtoupper((string) $company['tax_regime']));
        self::sede(
            $xml,
            $cedente,
            trim((string) $company['fiscal_address']),
            '',
            preg_replace('/\D+/', '', (string) $company['fiscal_cap']) ?? '',
            trim((string) $company['fiscal_city']),
            strtoupper(trim((string) ($company['fiscal_province'] ?? ''))),
            strtoupper(trim((string) ($company['fiscal_country'] ?? 'IT'))) ?: 'IT'
        );
        $email = trim((string) ($company['company_email'] ?? ''));
        if ($email !== '') {
            $contatti = self::append($xml, $cedente, 'Contatti');
            self::text($xml, $contatti, 'Email', mb_substr($email, 0, 256));
        }

        $cessionario = self::append($xml, $header, 'CessionarioCommittente');
        $cliAna = self::append($xml, $cessionario, 'DatiAnagrafici');
        $custVat = ItalianFiscalId::normalizeVat((string) ($doc['customer_vat'] ?? ''));
        $custCf = ItalianFiscalId::normalizeTaxCode((string) ($doc['customer_tax_code'] ?? ''));
        $custVatCountry = $custCountry !== '' ? $custCountry : 'IT';
        if ($custVat !== '') {
            $cliVat = self::append($xml, $cliAna, 'IdFiscaleIVA');
            self::text($xml, $cliVat, 'IdPaese', $custVatCountry);
            self::text($xml, $cliVat, 'IdCodice', $custVat);
        }
        if ($custCf !== '') {
            self::text($xml, $cliAna, 'CodiceFiscale', $custCf);
        }
        self::anagrafica(
            $xml,
            $cliAna,
            trim((string) ($doc['customer_name'] ?? '')),
            trim((string) ($doc['customer_first_name'] ?? '')),
            trim((string) ($doc['customer_last_name'] ?? ''))
        );
        $street = trim((string) ($doc['customer_street'] ?? ''));
        if ($street === '') {
            $street = trim((string) ($doc['customer_address'] ?? ''));
        }
        $custCap = preg_replace('/\D+/', '', (string) ($doc['customer_cap'] ?? '')) ?? '';
        self::sede(
            $xml,
            $cessionario,
            $street,
            trim((string) ($doc['customer_street_number'] ?? '')),
            $custCap,
            trim((string) ($doc['customer_city'] ?? '')),
            strtoupper(trim((string) ($doc['customer_province'] ?? ''))),
            $custCountry
        );

        $body = self::append($xml, $root, 'FatturaElettronicaBody');
        $datiGenerali = self::append($xml, $body, 'DatiGenerali');
        $datiDoc = self::append($xml, $datiGenerali, 'DatiGeneraliDocumento');
        $tipo = CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? 'TD01'));
        self::text($xml, $datiDoc, 'TipoDocumento', $tipo);
        $currency = strtoupper(trim((string) ($doc['currency'] ?? 'EUR'))) ?: 'EUR';
        self::text($xml, $datiDoc, 'Divisa', $currency);
        self::text($xml, $datiDoc, 'Data', (string) $doc['doc_date']);
        $number = trim((string) ($doc['number'] ?? ''));
        if ($number === '') {
            throw new \RuntimeException('La fattura non ha ancora un numero definitivo.');
        }
        self::text($xml, $datiDoc, 'Numero', mb_substr($number, 0, 20));
        $wh = $calc['withholding_amount'];
        if (!DecimalMoney::isZero($wh)) {
            $rit = self::append($xml, $datiDoc, 'DatiRitenuta');
            $tipoRit = strtoupper(trim((string) ($doc['withholding_type'] ?? '')));
            self::text($xml, $rit, 'TipoRitenuta', $tipoRit);
            self::text($xml, $rit, 'ImportoRitenuta', DecimalMoney::amount2($wh));
            self::text($xml, $rit, 'AliquotaRitenuta', DecimalMoney::rate((string) ($doc['withholding_percent'] ?? '0')));
            self::text($xml, $rit, 'CausalePagamento', strtoupper(trim((string) ($doc['withholding_reason'] ?? ''))));
        }
        if (!DecimalMoney::isZero($calc['stamp_amount'])) {
            $bollo = self::append($xml, $datiDoc, 'DatiBollo');
            self::text($xml, $bollo, 'BolloVirtuale', 'SI');
            self::text($xml, $bollo, 'ImportoBollo', DecimalMoney::amount2($calc['stamp_amount']));
        }
        $fundPct = DecimalMoney::of($doc['pension_fund_percent'] ?? 0, 2);
        if (DecimalMoney::cmp($fundPct, '0', 2) > 0) {
            $cassa = self::append($xml, $datiDoc, 'DatiCassaPrevidenziale');
            $tc = strtoupper(trim((string) ($doc['pension_fund_type'] ?? $company['pension_fund_type'] ?? '')));
            self::text($xml, $cassa, 'TipoCassa', $tc);
            self::text($xml, $cassa, 'AlCassa', DecimalMoney::rate((string) $fundPct));
            self::text($xml, $cassa, 'ImportoContributoCassa', DecimalMoney::amount2($calc['pension_fund_amount']));
            self::text($xml, $cassa, 'ImponibileCassa', DecimalMoney::amount2(DecimalMoney::sub($calc['net'], $calc['pension_fund_amount'], 2)));
            $regime = strtoupper((string) $company['tax_regime']);
            $fundRate = $regime === 'RF19' ? '0.00' : DecimalMoney::rate((string) ($doc['pension_fund_vat'] ?? '22'));
            self::text($xml, $cassa, 'AliquotaIVA', $fundRate);
            if (DecimalMoney::isZero($fundRate)) {
                self::text($xml, $cassa, 'Natura', 'N2.2');
            }
        }
        self::text($xml, $datiDoc, 'ImportoTotaleDocumento', DecimalMoney::amount2($calc['document_total']));
        $notes = trim((string) ($doc['notes'] ?? ''));
        if ($notes !== '') {
            foreach (self::splitCausale($notes) as $chunk) {
                self::text($xml, $datiDoc, 'Causale', $chunk);
            }
        }
        if ($tipo === 'TD04') {
            $coll = self::append($xml, $datiGenerali, 'DatiFattureCollegate');
            self::text($xml, $coll, 'IdDocumento', mb_substr(trim((string) $doc['related_invoice_number']), 0, 20));
            $relDate = (string) ($doc['related_invoice_date'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $relDate) === 1) {
                self::text($xml, $coll, 'Data', $relDate);
            }
        }

        $beni = self::append($xml, $body, 'DatiBeniServizi');
        foreach ($calc['lines'] as $line) {
            $det = self::append($xml, $beni, 'DettaglioLinee');
            self::text($xml, $det, 'NumeroLinea', (string) $line['numero']);
            self::text($xml, $det, 'Descrizione', mb_substr((string) $line['description'], 0, 1000));
            self::text($xml, $det, 'Quantita', DecimalMoney::qty((string) $line['qty']));
            self::text($xml, $det, 'UnitaMisura', mb_substr((string) $line['unit'], 0, 10));
            self::text($xml, $det, 'PrezzoUnitario', DecimalMoney::amount8((string) $line['price']));
            if (DecimalMoney::cmp((string) $line['discount_percent'], '0', 2) > 0) {
                $sc = self::append($xml, $det, 'ScontoMaggiorazione');
                self::text($xml, $sc, 'Tipo', 'SC');
                self::text($xml, $sc, 'Percentuale', DecimalMoney::rate((string) $line['discount_percent']));
            } elseif (DecimalMoney::cmp((string) $line['discount_amount'], '0', 2) > 0) {
                $sc = self::append($xml, $det, 'ScontoMaggiorazione');
                self::text($xml, $sc, 'Tipo', 'SC');
                self::text($xml, $sc, 'Importo', DecimalMoney::amount8((string) $line['discount_amount']));
            }
            self::text($xml, $det, 'PrezzoTotale', DecimalMoney::amount8((string) $line['net']));
            self::text($xml, $det, 'AliquotaIVA', DecimalMoney::rate((string) $line['vat_rate']));
            if (DecimalMoney::isZero((string) $line['vat_rate'])) {
                self::text($xml, $det, 'Natura', (string) $line['natura']);
            }
        }
        $collect = CommercialDoc::normalizeVatCollectability((string) ($doc['vat_collectability'] ?? ''));
        foreach ($calc['summaries'] as $sum) {
            $riep = self::append($xml, $beni, 'DatiRiepilogo');
            self::text($xml, $riep, 'AliquotaIVA', DecimalMoney::rate((string) $sum['aliquota']));
            if (DecimalMoney::isZero((string) $sum['aliquota']) && (string) $sum['natura'] !== '') {
                self::text($xml, $riep, 'Natura', (string) $sum['natura']);
            }
            self::text($xml, $riep, 'ImponibileImporto', DecimalMoney::amount2((string) $sum['imponibile']));
            self::text($xml, $riep, 'Imposta', DecimalMoney::amount2((string) $sum['imposta']));
            if ($collect !== '') {
                self::text($xml, $riep, 'EsigibilitaIVA', $collect);
            }
            if (trim((string) $sum['riferimento_normativo']) !== '') {
                self::text($xml, $riep, 'RiferimentoNormativo', mb_substr((string) $sum['riferimento_normativo'], 0, 100));
            }
        }

        $installments = CommercialDoc::decodeInstallments($doc['payment_installments_json'] ?? '[]');
        $paymentMethod = CommercialDoc::normalizePaymentMethod((string) ($doc['payment_method'] ?? ''));
        $iban = strtoupper(preg_replace('/\s+/', '', (string) (($doc['iban'] ?? '') !== '' ? $doc['iban'] : ($company['fiscal_iban'] ?? ''))) ?? '');
        if ($installments !== [] || $paymentMethod !== '' || $iban !== '') {
            $pagamento = self::append($xml, $body, 'DatiPagamento');
            $cond = count($installments) > 1 ? 'TP01' : 'TP02';
            self::text($xml, $pagamento, 'CondizioniPagamento', $cond);
            if ($installments === []) {
                $installments = [[
                    'due_on' => (string) ($doc['payment_due_on'] ?? $doc['doc_date'] ?? ''),
                    'amount' => $calc['amount_due'],
                ]];
            }
            foreach ($installments as $rata) {
                $detPag = self::append($xml, $pagamento, 'DettaglioPagamento');
                $benef = trim((string) ($doc['beneficiary_name'] ?? ''));
                if ($benef === '') {
                    $benef = trim((string) ($company['fiscal_name'] ?? ''));
                }
                if ($benef !== '') {
                    self::text($xml, $detPag, 'Beneficiario', mb_substr($benef, 0, 200));
                }
                $payCode = self::paymentCode($paymentMethod);
                if ($payCode === '') {
                    throw new \RuntimeException('Modalità di pagamento mancante.');
                }
                self::text($xml, $detPag, 'ModalitaPagamento', $payCode);
                $due = (string) ($rata['due_on'] ?? '');
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1) {
                    self::text($xml, $detPag, 'DataScadenzaPagamento', $due);
                }
                self::text($xml, $detPag, 'ImportoPagamento', DecimalMoney::amount2((string) ($rata['amount'] ?? $calc['amount_due'])));
                $bank = trim((string) ($doc['bank_name'] ?? ''));
                if ($bank !== '') {
                    self::text($xml, $detPag, 'IstitutoFinanziario', mb_substr($bank, 0, 80));
                }
                if ($iban !== '') {
                    self::text($xml, $detPag, 'IBAN', mb_substr($iban, 0, 34));
                }
            }
        }

        return (string) $xml->saveXML();
    }

    /** @param array<string, mixed> $doc */
    public static function filename(array $doc, int $userId = 0): string
    {
        $company = $userId > 0 ? Household::fiscalProfile($userId) : [];
        $country = strtoupper(trim((string) ($company['fiscal_country'] ?? 'IT'))) ?: 'IT';
        $vat = ItalianFiscalId::normalizeVat((string) ($company['vat_number'] ?? ''));
        $cf = ItalianFiscalId::normalizeTaxCode((string) ($company['tax_code'] ?? ''));
        $id = $cf !== '' ? $cf : $vat;
        $progressivo = self::progressivo($doc);

        return $country . $id . '_' . $progressivo . '.xml';
    }

    /** @param array<string, mixed> $doc */
    public static function progressivo(array $doc): string
    {
        $stored = strtoupper(trim((string) ($doc['xml_progressivo'] ?? '')));
        if ($stored !== '') {
            return mb_substr($stored, 0, 10);
        }
        $id = max(1, (int) ($doc['id'] ?? 1));
        $base = strtoupper(base_convert((string) $id, 10, 36));

        return str_pad(substr($base, -5), 5, '0', STR_PAD_LEFT);
    }

    private static function append(\DOMDocument $xml, \DOMNode $parent, string $name): \DOMElement
    {
        $node = $xml->createElement($name);
        $parent->appendChild($node);

        return $node;
    }

    private static function text(\DOMDocument $xml, \DOMNode $parent, string $name, string $value): \DOMElement
    {
        $node = $xml->createElement($name);
        $node->appendChild($xml->createTextNode($value));
        $parent->appendChild($node);

        return $node;
    }

    private static function anagrafica(\DOMDocument $xml, \DOMNode $parent, string $denom, string $first, string $last): void
    {
        $ana = self::append($xml, $parent, 'Anagrafica');
        if ($denom !== '') {
            self::text($xml, $ana, 'Denominazione', mb_substr($denom, 0, 80));
            return;
        }
        self::text($xml, $ana, 'Nome', mb_substr($first, 0, 60));
        self::text($xml, $ana, 'Cognome', mb_substr($last, 0, 60));
    }

    private static function sede(
        \DOMDocument $xml,
        \DOMNode $parent,
        string $street,
        string $number,
        string $cap,
        string $city,
        string $province,
        string $country
    ): void {
        $sede = self::append($xml, $parent, 'Sede');
        self::text($xml, $sede, 'Indirizzo', mb_substr($street, 0, 60));
        if ($number !== '' && preg_match('/^[\x20-\x7E]{1,8}$/', $number) === 1) {
            self::text($xml, $sede, 'NumeroCivico', $number);
        }
        if ($country !== 'IT') {
            // Specifiche FatturaPA: per soggetti non residenti il CAP è 00000.
            $cap = '00000';
        }
        self::text($xml, $sede, 'CAP', $cap);
        self::text($xml, $sede, 'Comune', mb_substr($city, 0, 60));
        if ($country === 'IT' && preg_match('/^[A-Z]{2}$/', $province) === 1) {
            self::text($xml, $sede, 'Provincia', $province);
        }
        self::text($xml, $sede, 'Nazione', $country !== '' ? $country : 'IT');
    }

    /** @return list<string> */
    private static function splitCausale(string $notes): array
    {
        $notes = trim($notes);
        $out = [];
        while ($notes !== '') {
            $out[] = mb_substr($notes, 0, 200);
            $notes = mb_substr($notes, 200);
        }

        return $out;
    }

    private static function paymentCode(string $method): string
    {
        return match ($method) {
            'Contanti' => 'MP01',
            'Assegno' => 'MP02',
            'Bonifico' => 'MP05',
            'RID' => 'MP09',
            'Carta', 'PayPal' => 'MP08',
            default => '',
        };
    }
}
