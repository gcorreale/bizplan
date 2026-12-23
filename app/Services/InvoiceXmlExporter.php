<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CommercialDoc;
use App\Models\Household;

/**
 * Esporta una fattura fiscale in XML in stile FatturaPA (semplificato).
 * Non è una trasmissione SDI certificata: serve per download/conversione.
 */
final class InvoiceXmlExporter
{
    /** @param array<string, mixed> $doc */
    public static function build(array $doc, int $userId): string
    {
        $branding = Household::branding($userId);
        $lines = CommercialDoc::decodeLines($doc['lines_json'] ?? '[]');
        $currency = (string) ($doc['currency'] ?? 'EUR');
        $total = round((float) ($doc['total_amount'] ?? CommercialDoc::sumLines($lines)), 2);
        $number = trim((string) ($doc['number'] ?? ''));
        if ($number === '') {
            $number = (string) (int) ($doc['id'] ?? 0);
        }
        $date = (string) ($doc['doc_date'] ?? date('Y-m-d'));
        $customerName = trim((string) ($doc['customer_name'] ?? '')) ?: 'Cliente';
        $customerVat = preg_replace('/\s+/', '', (string) ($doc['customer_vat'] ?? '')) ?: '00000000000';
        $customerAddress = trim((string) ($doc['customer_address'] ?? ''));
        $notes = trim((string) ($doc['notes'] ?? ''));
        $company = trim((string) ($branding['name'] ?? '')) ?: 'Azienda';
        $companyEmail = trim((string) ($branding['company_email'] ?? ''));
        $publicAdmin = (int) ($doc['einvoice_pa'] ?? 0) === 1;

        $xml = new \DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $root = $xml->createElementNS(
            'http://ivaservizi.agenziaentrate.gov.it/docs/xsd/fatture/v1.2',
            'p:FatturaElettronica'
        );
        $root->setAttribute('versione', 'FPR12');
        $xml->appendChild($root);

        $header = self::append($xml, $root, 'FatturaElettronicaHeader');
        $datiTrasmissione = self::append($xml, $header, 'DatiTrasmissione');
        $idTx = self::append($xml, $datiTrasmissione, 'IdTrasmittente');
        self::text($xml, $idTx, 'IdPaese', 'IT');
        self::text($xml, $idTx, 'IdCodice', self::digitsOrFallback($customerVat, '00000000000'));
        self::text($xml, $datiTrasmissione, 'ProgressivoInvio', self::progressivo($doc));
        self::text($xml, $datiTrasmissione, 'FormatoTrasmissione', 'FPR12');
        $recipient = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($doc['recipient_code'] ?? '')) ?? '');
        if ($recipient === '') {
            $recipient = '0000000';
        }
        self::text($xml, $datiTrasmissione, 'CodiceDestinatario', mb_substr($recipient, 0, 7));
        $pec = trim((string) ($doc['pec'] ?? ''));
        if ($pec !== '' && !$publicAdmin) {
            self::text($xml, $datiTrasmissione, 'PECDestinatario', mb_substr($pec, 0, 256));
        }

        $cedente = self::append($xml, $header, 'CedentePrestatore');
        $datiAnagrafici = self::append($xml, $cedente, 'DatiAnagrafici');
        $idFisc = self::append($xml, $datiAnagrafici, 'IdFiscaleIVA');
        self::text($xml, $idFisc, 'IdPaese', 'IT');
        self::text($xml, $idFisc, 'IdCodice', '00000000000');
        $ana = self::append($xml, $datiAnagrafici, 'Anagrafica');
        self::text($xml, $ana, 'Denominazione', $company);
        if ($companyEmail !== '') {
            $contatti = self::append($xml, $cedente, 'Contatti');
            self::text($xml, $contatti, 'Email', $companyEmail);
        }

        $cessionario = self::append($xml, $header, 'CessionarioCommittente');
        $cliAna = self::append($xml, $cessionario, 'DatiAnagrafici');
        if (self::looksLikeVat($customerVat)) {
            $cliVat = self::append($xml, $cliAna, 'IdFiscaleIVA');
            self::text($xml, $cliVat, 'IdPaese', 'IT');
            self::text($xml, $cliVat, 'IdCodice', self::digitsOrFallback($customerVat, '00000000000'));
        } else {
            self::text($xml, $cliAna, 'CodiceFiscale', strtoupper(substr($customerVat, 0, 16)));
        }
        $cliName = self::append($xml, $cliAna, 'Anagrafica');
        self::text($xml, $cliName, 'Denominazione', $customerName);
        if ($customerAddress !== '') {
            $sede = self::append($xml, $cessionario, 'Sede');
            self::text($xml, $sede, 'Indirizzo', mb_substr($customerAddress, 0, 60));
            self::text($xml, $sede, 'CAP', '00000');
            self::text($xml, $sede, 'Comune', '-');
            self::text($xml, $sede, 'Nazione', 'IT');
        }

        $totals = CommercialDoc::totals($lines);
        $body = self::append($xml, $root, 'FatturaElettronicaBody');
        $datiGenerali = self::append($xml, $body, 'DatiGenerali');
        $datiDoc = self::append($xml, $datiGenerali, 'DatiGeneraliDocumento');
        self::text($xml, $datiDoc, 'TipoDocumento', CommercialDoc::normalizeDocumentType((string) ($doc['document_type'] ?? 'TD01')));
        self::text($xml, $datiDoc, 'Divisa', $currency !== '' ? $currency : 'EUR');
        self::text($xml, $datiDoc, 'Data', $date);
        self::text($xml, $datiDoc, 'Numero', $number);
        self::text($xml, $datiDoc, 'ImportoTotaleDocumento', self::amount($totals['gross']));
        if ($notes !== '') {
            self::text($xml, $datiDoc, 'Causale', mb_substr($notes, 0, 200));
        }

        $beni = self::append($xml, $body, 'DatiBeniServizi');
        $lineNo = 0;
        $byRate = [];
        foreach ($lines as $row) {
            $lineNo++;
            $qty = (float) ($row['qty'] ?? 0);
            $price = (float) ($row['price'] ?? 0);
            $vatRate = (float) ($row['vat'] ?? 0);
            $lineTotal = CommercialDoc::lineNet($row);
            $det = self::append($xml, $beni, 'DettaglioLinee');
            self::text($xml, $det, 'NumeroLinea', (string) $lineNo);
            self::text($xml, $det, 'Descrizione', mb_substr((string) ($row['description'] ?? 'Voce'), 0, 1000));
            self::text($xml, $det, 'Quantita', self::amount($qty));
            self::text($xml, $det, 'UnitaMisura', mb_substr(CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz')), 0, 10));
            self::text($xml, $det, 'PrezzoUnitario', self::amount($price));
            self::text($xml, $det, 'PrezzoTotale', self::amount($lineTotal));
            self::text($xml, $det, 'AliquotaIVA', self::amount($vatRate));
            $key = self::amount($vatRate);
            if (!isset($byRate[$key])) {
                $byRate[$key] = ['net' => 0.0, 'vat' => 0.0];
            }
            $byRate[$key]['net'] += $lineTotal;
            $byRate[$key]['vat'] += CommercialDoc::lineVat($row);
        }
        if ($byRate === []) {
            $byRate['0.00'] = ['net' => $totals['net'], 'vat' => 0.0];
        }
        foreach ($byRate as $rate => $bucket) {
            $riep = self::append($xml, $beni, 'DatiRiepilogo');
            self::text($xml, $riep, 'AliquotaIVA', (string) $rate);
            self::text($xml, $riep, 'ImponibileImporto', self::amount(round((float) $bucket['net'], 2)));
            self::text($xml, $riep, 'Imposta', self::amount(round((float) $bucket['vat'], 2)));
            $collect = CommercialDoc::normalizeVatCollectability((string) ($doc['vat_collectability'] ?? ''));
            self::text($xml, $riep, 'EsigibilitaIVA', $collect !== '' ? $collect : 'I');
        }

        $paymentMethod = CommercialDoc::normalizePaymentMethod((string) ($doc['payment_method'] ?? ''));
        $iban = strtoupper(preg_replace('/\s+/', '', (string) ($doc['iban'] ?? '')) ?? '');
        $bankName = trim((string) ($doc['bank_name'] ?? ''));
        $beneficiary = trim((string) ($doc['beneficiary_name'] ?? ''));
        if ($paymentMethod !== '' || $iban !== '' || $bankName !== '' || $beneficiary !== '') {
            $pagamento = self::append($xml, $body, 'DatiPagamento');
            self::text($xml, $pagamento, 'CondizioniPagamento', 'TP02');
            $detPag = self::append($xml, $pagamento, 'DettaglioPagamento');
            self::text($xml, $detPag, 'ModalitaPagamento', self::paymentCode($paymentMethod));
            self::text($xml, $detPag, 'ImportoPagamento', self::amount($totals['gross']));
            if ($iban !== '') {
                self::text($xml, $detPag, 'IBAN', mb_substr($iban, 0, 34));
            }
            if ($bankName !== '') {
                self::text($xml, $detPag, 'IstitutoFinanziario', mb_substr($bankName, 0, 80));
            }
            if ($beneficiary !== '') {
                self::text($xml, $detPag, 'Beneficiario', mb_substr($beneficiary, 0, 200));
            }
        }

        return (string) $xml->saveXML();
    }

    /** @param array<string, mixed> $doc */
    public static function filename(array $doc): string
    {
        $number = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim((string) ($doc['number'] ?? ''))) ?: ('fattura-' . (int) ($doc['id'] ?? 0));

        return 'IT_fattura_' . $number . '.xml';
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

    /** @param array<string, mixed> $doc */
    private static function progressivo(array $doc): string
    {
        $id = (int) ($doc['id'] ?? 1);

        return strtoupper(substr(base_convert((string) max(1, $id), 10, 36), 0, 10));
    }

    private static function amount(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private static function digitsOrFallback(string $value, string $fallback): string
    {
        $digits = preg_replace('/\D+/', '', $value) ?: '';

        return $digits !== '' ? $digits : $fallback;
    }

    private static function paymentCode(string $method): string
    {
        return match ($method) {
            'Contanti' => 'MP01',
            'Assegno' => 'MP02',
            'Bonifico' => 'MP05',
            'RID' => 'MP12',
            'Carta', 'PayPal' => 'MP08',
            default => 'MP05',
        };
    }

    private static function looksLikeVat(string $value): bool
    {
        $digits = preg_replace('/\D+/', '', $value) ?: '';

        return strlen($digits) === 11;
    }
}
