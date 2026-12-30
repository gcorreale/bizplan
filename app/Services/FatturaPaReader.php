<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Lettura FatturaPA senza entità esterne né rete.
 */
final class FatturaPaReader
{
    public const MAX_XML_BYTES = 20971520;

    /**
     * @return list<array<string, mixed>>
     */
    public static function parseAll(string $xml): array
    {
        $xml = self::sanitize($xml);
        $dom = self::load($xml);
        $xpath = new \DOMXPath($dom);
        $bodies = $xpath->query('//*[local-name()="FatturaElettronicaBody"]');
        if ($bodies === false || $bodies->length === 0) {
            throw new \RuntimeException('Il file non contiene una fattura elettronica.');
        }
        $header = self::header($xpath);
        $out = [];
        foreach ($bodies as $body) {
            if (!$body instanceof \DOMElement) {
                continue;
            }
            $out[] = self::body($xpath, $body, $header);
        }
        if ($out === []) {
            throw new \RuntimeException('Il file non contiene una fattura elettronica.');
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function parseFirst(string $xml): array
    {
        return self::parseAll($xml)[0];
    }

    public static function sanitize(string $xml): string
    {
        $xml = preg_replace('/^\xEF\xBB\xBF/', '', $xml) ?? $xml;
        $xml = trim($xml);
        if ($xml === '') {
            throw new \RuntimeException('XML vuoto.');
        }
        if (strlen($xml) > self::MAX_XML_BYTES) {
            throw new \RuntimeException('XML troppo grande (max 20 MB).');
        }
        if (preg_match('/<!DOCTYPE/i', $xml) === 1 || preg_match('/<!ENTITY/i', $xml) === 1) {
            throw new \RuntimeException('XML non consentito: sono vietate le entità esterne.');
        }

        return $xml;
    }

    private static function load(string $xml): \DOMDocument
    {
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($ok !== true) {
            throw new \RuntimeException('XML non leggibile.');
        }

        return $dom;
    }

    /**
     * @return array{supplier_name:string,supplier_vat:string,supplier_tax_code:string,recipient_name:string,recipient_vat:string,recipient_tax_code:string}
     */
    private static function header(\DOMXPath $xpath): array
    {
        $denom = self::first($xpath, '//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Denominazione"]');
        $nome = self::first($xpath, '//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Nome"]');
        $cognome = self::first($xpath, '//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Cognome"]');
        $name = $denom !== '' ? $denom : trim($cognome . ' ' . $nome);
        $recDenom = self::first($xpath, '//*[local-name()="CessionarioCommittente"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Denominazione"]');
        $recNome = self::first($xpath, '//*[local-name()="CessionarioCommittente"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Nome"]');
        $recCognome = self::first($xpath, '//*[local-name()="CessionarioCommittente"]/*[local-name()="DatiAnagrafici"]/*[local-name()="Anagrafica"]/*[local-name()="Cognome"]');

        return [
            'supplier_name' => $name,
            'supplier_vat' => ItalianFiscalId::normalizeVat(self::first($xpath, '//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="IdFiscaleIVA"]/*[local-name()="IdCodice"]')),
            'supplier_tax_code' => ItalianFiscalId::normalizeTaxCode(self::first($xpath, '//*[local-name()="CedentePrestatore"]/*[local-name()="DatiAnagrafici"]/*[local-name()="CodiceFiscale"]')),
            'recipient_name' => $recDenom !== '' ? $recDenom : trim($recCognome . ' ' . $recNome),
            'recipient_vat' => ItalianFiscalId::normalizeVat(self::first($xpath, '//*[local-name()="CessionarioCommittente"]/*[local-name()="DatiAnagrafici"]/*[local-name()="IdFiscaleIVA"]/*[local-name()="IdCodice"]')),
            'recipient_tax_code' => ItalianFiscalId::normalizeTaxCode(self::first($xpath, '//*[local-name()="CessionarioCommittente"]/*[local-name()="DatiAnagrafici"]/*[local-name()="CodiceFiscale"]')),
        ];
    }

    /**
     * @param array<string, string> $header
     * @return array<string, mixed>
     */
    private static function body(\DOMXPath $xpath, \DOMElement $body, array $header): array
    {
        $type = strtoupper(self::first($xpath, './/*[local-name()="DatiGeneraliDocumento"]/*[local-name()="TipoDocumento"]', $body));
        if ($type === '') {
            $type = 'TD01';
        }
        $number = self::first($xpath, './/*[local-name()="DatiGeneraliDocumento"]/*[local-name()="Numero"]', $body);
        $date = self::first($xpath, './/*[local-name()="DatiGeneraliDocumento"]/*[local-name()="Data"]', $body);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $lines = [];
        $lineNodes = $xpath->query('.//*[local-name()="DettaglioLinee"]', $body);
        if ($lineNodes !== false) {
            foreach ($lineNodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $desc = self::first($xpath, './*[local-name()="Descrizione"]', $node);
                if ($desc === '') {
                    continue;
                }
                $qty = self::first($xpath, './*[local-name()="Quantita"]', $node);
                $price = self::first($xpath, './*[local-name()="PrezzoUnitario"]', $node);
                $rate = self::first($xpath, './*[local-name()="AliquotaIVA"]', $node);
                $natura = strtoupper(self::first($xpath, './*[local-name()="Natura"]', $node));
                $net = self::first($xpath, './*[local-name()="PrezzoTotale"]', $node);
                if ($net === '') {
                    $net = DecimalMoney::round2(DecimalMoney::mul($qty !== '' ? $qty : '1', $price !== '' ? $price : '0'));
                } else {
                    $net = DecimalMoney::round2($net);
                }
                $vat = DecimalMoney::round2(DecimalMoney::mul($net, DecimalMoney::div($rate !== '' ? $rate : '0', '100')));
                $lines[] = [
                    'description' => $desc,
                    'qty' => $qty !== '' ? DecimalMoney::qty($qty) : '1.00',
                    'price' => $price !== '' ? DecimalMoney::amount8($price) : '0.00',
                    'vat' => $rate !== '' ? DecimalMoney::rate($rate) : '0.00',
                    'natura' => $natura,
                    'net' => $net,
                    'vat_amount' => $vat,
                    'category_id' => 0,
                    'job_id' => 0,
                    'product_id' => 0,
                ];
            }
        }
        $summaries = [];
        $sumNodes = $xpath->query('.//*[local-name()="DatiRiepilogo"]', $body);
        if ($sumNodes !== false) {
            foreach ($sumNodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $summaries[] = [
                    'vat' => DecimalMoney::rate(self::first($xpath, './*[local-name()="AliquotaIVA"]', $node) ?: '0'),
                    'natura' => strtoupper(self::first($xpath, './*[local-name()="Natura"]', $node)),
                    'taxable' => DecimalMoney::round2(self::first($xpath, './*[local-name()="ImponibileImporto"]', $node) ?: '0'),
                    'vat_amount' => DecimalMoney::round2(self::first($xpath, './*[local-name()="Imposta"]', $node) ?: '0'),
                ];
            }
        }
        $installments = [];
        $payNodes = $xpath->query('.//*[local-name()="DettaglioPagamento"]', $body);
        $method = '';
        if ($payNodes !== false) {
            foreach ($payNodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $mod = self::first($xpath, './*[local-name()="ModalitaPagamento"]', $node);
                if ($method === '' && $mod !== '') {
                    $method = $mod;
                }
                $due = self::first($xpath, './*[local-name()="DataScadenzaPagamento"]', $node);
                $amount = self::first($xpath, './*[local-name()="ImportoPagamento"]', $node);
                $installments[] = [
                    'due_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : $date,
                    'amount' => DecimalMoney::round2($amount !== '' ? $amount : '0'),
                ];
            }
        }
        $totals = self::totalsFrom($lines, $summaries, self::first($xpath, './/*[local-name()="DatiGeneraliDocumento"]/*[local-name()="ImportoTotaleDocumento"]', $body));
        if ($installments === [] && $type !== 'TD04') {
            $installments[] = ['due_on' => $date, 'amount' => $totals['total']];
        }
        $attachments = [];
        $attNodes = $xpath->query('.//*[local-name()="Allegati"]', $body);
        if ($attNodes !== false) {
            foreach ($attNodes as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $raw = self::first($xpath, './*[local-name()="Attachment"]', $node);
                $decoded = $raw !== '' ? base64_decode(preg_replace('/\s+/', '', $raw) ?? '', true) : false;
                if (!is_string($decoded) || $decoded === '') {
                    continue;
                }
                $attachments[] = [
                    'name' => self::first($xpath, './*[local-name()="NomeAttachment"]', $node) ?: 'allegato.bin',
                    'format' => strtolower(self::first($xpath, './*[local-name()="FormatoAttachment"]', $node)),
                    'content' => $decoded,
                ];
            }
        }
        $related = self::first($xpath, './/*[local-name()="DatiFattureCollegate"]/*[local-name()="IdDocumento"]', $body);

        return [
            'document_type' => $type,
            'number' => $number,
            'date' => $date,
            'supplier_name' => $header['supplier_name'] !== '' ? $header['supplier_name'] : ('Fornitore ' . ($header['supplier_vat'] !== '' ? $header['supplier_vat'] : 'XML')),
            'supplier_vat' => $header['supplier_vat'],
            'supplier_tax_code' => $header['supplier_tax_code'],
            'recipient_name' => $header['recipient_name'],
            'recipient_vat' => $header['recipient_vat'],
            'recipient_tax_code' => $header['recipient_tax_code'],
            'lines' => $lines,
            'summaries' => $summaries !== [] ? $summaries : $totals['summaries'],
            'installments' => $installments,
            'payment_method' => $method,
            'taxable' => $totals['taxable'],
            'vat' => $totals['vat'],
            'total' => $totals['total'],
            'related_number' => $related,
            'attachments' => $attachments,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param list<array<string, string>> $summaries
     * @return array{taxable:string,vat:string,total:string,summaries:list<array<string,string>>}
     */
    public static function totalsFrom(array $lines, array $summaries, string $documentTotal = ''): array
    {
        $taxable = '0.00';
        $vat = '0.00';
        if ($summaries !== []) {
            foreach ($summaries as $row) {
                $taxable = DecimalMoney::add($taxable, (string) ($row['taxable'] ?? '0'), 2);
                $vat = DecimalMoney::add($vat, (string) ($row['vat_amount'] ?? '0'), 2);
            }
        } else {
            $grouped = [];
            foreach ($lines as $line) {
                $taxable = DecimalMoney::add($taxable, (string) ($line['net'] ?? '0'), 2);
                $vat = DecimalMoney::add($vat, (string) ($line['vat_amount'] ?? '0'), 2);
                $key = (string) ($line['vat'] ?? '0') . '|' . (string) ($line['natura'] ?? '');
                if (!isset($grouped[$key])) {
                    $grouped[$key] = [
                        'vat' => (string) ($line['vat'] ?? '0.00'),
                        'natura' => (string) ($line['natura'] ?? ''),
                        'taxable' => '0.00',
                        'vat_amount' => '0.00',
                    ];
                }
                $grouped[$key]['taxable'] = DecimalMoney::add($grouped[$key]['taxable'], (string) ($line['net'] ?? '0'), 2);
                $grouped[$key]['vat_amount'] = DecimalMoney::add($grouped[$key]['vat_amount'], (string) ($line['vat_amount'] ?? '0'), 2);
            }
            $summaries = array_values($grouped);
        }
        $total = DecimalMoney::add($taxable, $vat, 2);
        if ($documentTotal !== '' && is_numeric(str_replace(',', '.', $documentTotal))) {
            $declared = DecimalMoney::round2($documentTotal);
            if (DecimalMoney::cmp($declared, '0', 2) !== 0) {
                $total = $declared;
            }
        }

        return [
            'taxable' => DecimalMoney::round2($taxable),
            'vat' => DecimalMoney::round2($vat),
            'total' => DecimalMoney::round2($total),
            'summaries' => $summaries,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @return array{lines:list<array<string,mixed>>,summaries:list<array<string,string>>,taxable:string,vat:string,total:string}
     */
    public static function computeLines(array $lines): array
    {
        $out = [];
        foreach ($lines as $row) {
            $desc = trim((string) ($row['description'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $qty = DecimalMoney::of($row['qty'] ?? '1', 8);
            $price = DecimalMoney::of($row['price'] ?? '0', 8);
            $rate = DecimalMoney::rate((string) ($row['vat'] ?? '22'));
            $natura = strtoupper(trim((string) ($row['natura'] ?? '')));
            if ($natura !== '') {
                $rate = '0.00';
            }
            $net = DecimalMoney::round2(DecimalMoney::mul($qty, $price, 8));
            $vat = DecimalMoney::round2(DecimalMoney::mul($net, DecimalMoney::div($rate, '100', 8), 8));
            $out[] = [
                'description' => $desc,
                'qty' => DecimalMoney::qty($qty),
                'price' => DecimalMoney::amount8($price),
                'vat' => $rate,
                'natura' => $natura,
                'net' => $net,
                'vat_amount' => $vat,
                'category_id' => (int) ($row['category_id'] ?? 0),
                'job_id' => (int) ($row['job_id'] ?? 0),
                'product_id' => (int) ($row['product_id'] ?? 0),
            ];
        }
        $totals = self::totalsFrom($out, []);

        return [
            'lines' => $out,
            'summaries' => $totals['summaries'],
            'taxable' => $totals['taxable'],
            'vat' => $totals['vat'],
            'total' => $totals['total'],
        ];
    }

    /**
     * @param list<array{taxable?:string,vat?:string,natura?:string}> $rates
     * @return array{lines:list<array<string,mixed>>,summaries:list<array<string,string>>,taxable:string,vat:string,total:string}
     */
    public static function computeRates(array $rates): array
    {
        $summaries = [];
        $lines = [];
        foreach ($rates as $row) {
            $taxable = DecimalMoney::round2((string) ($row['taxable'] ?? '0'));
            if (DecimalMoney::isZero($taxable)) {
                continue;
            }
            $natura = strtoupper(trim((string) ($row['natura'] ?? '')));
            $rate = $natura !== '' ? '0.00' : DecimalMoney::rate((string) ($row['vat'] ?? '22'));
            $vat = DecimalMoney::round2(DecimalMoney::mul($taxable, DecimalMoney::div($rate, '100', 8), 8));
            $summaries[] = [
                'vat' => $rate,
                'natura' => $natura,
                'taxable' => $taxable,
                'vat_amount' => $vat,
            ];
            $lines[] = [
                'description' => 'Imponibile ' . $rate . '%' . ($natura !== '' ? ' ' . $natura : ''),
                'qty' => '1.00',
                'price' => DecimalMoney::amount8($taxable),
                'vat' => $rate,
                'natura' => $natura,
                'net' => $taxable,
                'vat_amount' => $vat,
                'category_id' => 0,
                'job_id' => 0,
                'product_id' => 0,
            ];
        }
        $totals = self::totalsFrom($lines, $summaries);

        return [
            'lines' => $lines,
            'summaries' => $summaries,
            'taxable' => $totals['taxable'],
            'vat' => $totals['vat'],
            'total' => $totals['total'],
        ];
    }

    private static function first(\DOMXPath $xpath, string $query, ?\DOMNode $ctx = null): string
    {
        $nodes = $ctx === null ? $xpath->query($query) : $xpath->query($query, $ctx);
        if ($nodes === false || $nodes->length === 0) {
            return '';
        }

        return trim((string) $nodes->item(0)?->textContent);
    }
}
