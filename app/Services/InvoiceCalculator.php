<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CommercialDoc;
use App\Models\Household;

/**
 * Calcoli di fattura con aritmetica decimale e arrotondamento al centesimo.
 */
final class InvoiceCalculator
{
    public const BOLLO_THRESHOLD = '77.47';
    public const BOLLO_AMOUNT = '2.00';

    /**
     * @param array<string, mixed> $doc
     * @return array{
     *   lines:list<array<string,mixed>>,
     *   summaries:list<array<string,string>>,
     *   net:string,vat:string,gross:string,
     *   pension_fund_amount:string,withholding_amount:string,
     *   stamp_amount:string,document_total:string,amount_due:string
     * }
     */
    public static function compute(array $doc, ?array $company = null): array
    {
        $regime = strtoupper(trim((string) ($company['tax_regime'] ?? $doc['company_tax_regime'] ?? '')));
        $forfettario = $regime === 'RF19';
        $rawLines = CommercialDoc::decodeLines($doc['lines_json'] ?? '[]');
        $lines = [];
        $summaries = [];
        $net = '0.00';
        $vat = '0.00';
        $lineNo = 0;
        foreach ($rawLines as $row) {
            $desc = trim((string) ($row['description'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $lineNo++;
            $qty = DecimalMoney::of($row['qty'] ?? '1', 8);
            $price = DecimalMoney::of($row['price'] ?? '0', 8);
            $discountPct = DecimalMoney::of($row['discount_percent'] ?? '0', 8);
            $discountAmt = DecimalMoney::of($row['discount_amount'] ?? '0', 8);
            $unitAfter = $price;
            if (DecimalMoney::cmp($discountPct, '0', 8) > 0) {
                $factor = DecimalMoney::sub('1', DecimalMoney::div($discountPct, '100', 8), 8);
                $unitAfter = DecimalMoney::mul($unitAfter, $factor, 8);
            }
            if (DecimalMoney::cmp($discountAmt, '0', 8) > 0) {
                $unitAfter = DecimalMoney::sub($unitAfter, $discountAmt, 8);
            }
            $lineNet = DecimalMoney::round2(DecimalMoney::mul($qty, $unitAfter, 8));
            $rate = $forfettario ? '0.00' : DecimalMoney::rate((string) ($row['vat'] ?? '22'));
            $natura = strtoupper(trim((string) ($row['natura'] ?? '')));
            $norma = trim((string) ($row['riferimento_normativo'] ?? ''));
            if ($forfettario) {
                $natura = $natura !== '' ? $natura : 'N2.2';
                $norma = $norma !== '' ? $norma : 'Art. 1, commi 54-89, L. 190/2014';
            }
            $lineVat = DecimalMoney::round2(DecimalMoney::mul($lineNet, DecimalMoney::div($rate, '100', 8), 8));
            $lines[] = [
                'numero' => $lineNo,
                'description' => $desc,
                'unit' => CommercialDoc::normalizeUnit((string) ($row['unit'] ?? 'Pz')),
                'qty' => DecimalMoney::qty($qty),
                'price' => DecimalMoney::amount8($price),
                'unit_after_discount' => DecimalMoney::amount8($unitAfter),
                'discount_percent' => DecimalMoney::round2($discountPct),
                'discount_amount' => DecimalMoney::amount8($discountAmt),
                'net' => $lineNet,
                'vat_rate' => $rate,
                'vat' => $lineVat,
                'natura' => $natura,
                'riferimento_normativo' => $norma,
                'product_id' => (int) ($row['product_id'] ?? 0),
            ];
            $net = DecimalMoney::add($net, $lineNet, 2);
            $key = $rate . '|' . $natura;
            if (!isset($summaries[$key])) {
                $summaries[$key] = [
                    'aliquota' => $rate,
                    'natura' => $natura,
                    'imponibile' => '0.00',
                    'imposta' => '0.00',
                    'riferimento_normativo' => $norma,
                ];
            }
            $summaries[$key]['imponibile'] = DecimalMoney::add($summaries[$key]['imponibile'], $lineNet, 2);
            $summaries[$key]['imposta'] = DecimalMoney::add($summaries[$key]['imposta'], $lineVat, 2);
            if ($summaries[$key]['riferimento_normativo'] === '' && $norma !== '') {
                $summaries[$key]['riferimento_normativo'] = $norma;
            }
        }

        $fundPct = DecimalMoney::of($doc['pension_fund_percent'] ?? '0', 2);
        $fundAmount = '0.00';
        if (DecimalMoney::cmp($fundPct, '0', 2) > 0) {
            $fundAmount = DecimalMoney::round2(DecimalMoney::mul($net, DecimalMoney::div($fundPct, '100', 8), 8));
            $fundRate = $forfettario ? '0.00' : DecimalMoney::rate((string) ($doc['pension_fund_vat'] ?? '22'));
            $fundNatura = $forfettario ? 'N2.2' : (DecimalMoney::isZero($fundRate) ? 'N2.2' : '');
            $fundVat = DecimalMoney::round2(DecimalMoney::mul($fundAmount, DecimalMoney::div($fundRate, '100', 8), 8));
            $key = $fundRate . '|' . $fundNatura;
            if (!isset($summaries[$key])) {
                $summaries[$key] = [
                    'aliquota' => $fundRate,
                    'natura' => $fundNatura,
                    'imponibile' => '0.00',
                    'imposta' => '0.00',
                    'riferimento_normativo' => $forfettario ? 'Art. 1, commi 54-89, L. 190/2014' : '',
                ];
            }
            $summaries[$key]['imponibile'] = DecimalMoney::add($summaries[$key]['imponibile'], $fundAmount, 2);
            $summaries[$key]['imposta'] = DecimalMoney::add($summaries[$key]['imposta'], $fundVat, 2);
            $net = DecimalMoney::add($net, $fundAmount, 2);
            $vat = DecimalMoney::add($vat, $fundVat, 2);
        }
        foreach ($summaries as $row) {
            if (!isset($row['from_fund'])) {
                $vat = DecimalMoney::add($vat, $row['imposta'], 2);
            }
        }
        // VAT was added twice if we summed line vat then summaries. Recalc vat from summaries only.
        $vat = '0.00';
        $netFromSummary = '0.00';
        foreach ($summaries as $row) {
            $vat = DecimalMoney::add($vat, $row['imposta'], 2);
            $netFromSummary = DecimalMoney::add($netFromSummary, $row['imponibile'], 2);
        }
        $net = $netFromSummary;
        $gross = DecimalMoney::add($net, $vat, 2);

        $withholdingPct = DecimalMoney::of($doc['withholding_percent'] ?? '0', 2);
        $withholdingBase = DecimalMoney::sub($net, $fundAmount, 2);
        $withholding = '0.00';
        if (DecimalMoney::cmp($withholdingPct, '0', 2) > 0) {
            $withholding = DecimalMoney::round2(DecimalMoney::mul($withholdingBase, DecimalMoney::div($withholdingPct, '100', 8), 8));
        }

        $stamp = '0.00';
        $wantBollo = (int) ($doc['stamp_duty'] ?? 0) === 1 || $forfettario;
        if ($wantBollo && DecimalMoney::cmp($gross, self::BOLLO_THRESHOLD, 2) > 0 && DecimalMoney::isZero($vat)) {
            $stamp = self::BOLLO_AMOUNT;
        }
        $documentTotal = DecimalMoney::add($gross, $stamp, 2);
        $amountDue = DecimalMoney::sub($documentTotal, $withholding, 2);

        return [
            'lines' => $lines,
            'summaries' => array_values($summaries),
            'net' => $net,
            'vat' => $vat,
            'gross' => $gross,
            'pension_fund_amount' => $fundAmount,
            'withholding_amount' => $withholding,
            'stamp_amount' => $stamp,
            'document_total' => $documentTotal,
            'amount_due' => $amountDue,
        ];
    }

    /** @return array<string, mixed> */
    public static function companyFor(int $userId): array
    {
        return Household::fiscalProfile($userId);
    }
}
