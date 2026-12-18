<?php

namespace App\Services\Sri;

use SimpleXMLElement;

/**
 * Reads an SRI electronic invoice (factura, v1.0.0–2.1.0) into a plain array.
 * Used when consulting the SRI and to render the RIDE from the stored XML.
 */
final class InvoiceParser
{
    public const TAX_RATES = [
        '0' => ['label' => 'IVA 0%', 'rate' => 0],
        '2' => ['label' => 'IVA 12%', 'rate' => 12],
        '3' => ['label' => 'IVA 14%', 'rate' => 14],
        '4' => ['label' => 'IVA 15%', 'rate' => 15],
        '5' => ['label' => 'IVA 5%', 'rate' => 5],
        '6' => ['label' => 'No objeto de IVA', 'rate' => null],
        '7' => ['label' => 'Exento de IVA', 'rate' => null],
        '8' => ['label' => 'IVA diferenciado', 'rate' => null],
        '10' => ['label' => 'IVA 13%', 'rate' => 13],
    ];

    public const PAYMENT_LABELS = [
        '01' => 'Sin utilización del sistema financiero',
        '15' => 'Compensación de deudas',
        '16' => 'Tarjeta de débito',
        '17' => 'Dinero electrónico',
        '18' => 'Tarjeta prepago',
        '19' => 'Tarjeta de crédito',
        '20' => 'Otros con utilización del sistema financiero',
        '21' => 'Endoso de títulos',
    ];

    /** SRI payment code → this app's payment method. */
    public const PAYMENT_METHODS = [
        '01' => 'efectivo',
        '16' => 'debito',
        '19' => 'credito',
        '20' => 'transferencia',
    ];

    public const ID_TYPES = [
        '04' => 'RUC',
        '05' => 'Cédula',
        '06' => 'Pasaporte',
        '07' => 'Consumidor final',
        '08' => 'Identificación del exterior',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function parse(SimpleXMLElement $invoice): array
    {
        $tax = $invoice->infoTributaria;
        $info = $invoice->infoFactura;

        $items = [];
        foreach ($invoice->detalles->detalle ?? [] as $line) {
            $lineTaxes = [];
            foreach ($line->impuestos->impuesto ?? [] as $lineTax) {
                $lineTaxes[] = [
                    'code' => self::text($lineTax->codigo),
                    'rate_code' => self::text($lineTax->codigoPorcentaje),
                    'rate' => self::money(self::text($lineTax->tarifa)),
                    'base' => self::money(self::text($lineTax->baseImponible)),
                    'value' => self::money(self::text($lineTax->valor)),
                ];
            }

            $items[] = [
                'code' => self::text($line->codigoPrincipal ?? $line->codigoInterno),
                'auxiliary_code' => self::text($line->codigoAuxiliar ?? $line->codigoAdicional),
                'description' => self::text($line->descripcion),
                'quantity' => self::number(self::text($line->cantidad)),
                'unit_price' => self::money(self::text($line->precioUnitario), 6),
                'discount' => self::money(self::text($line->descuento)),
                'subtotal' => self::money(self::text($line->precioTotalSinImpuesto)),
                'taxes' => $lineTaxes,
            ];
        }

        // Totals per tax: the RIDE lists the base of each IVA rate and the tax value.
        $taxes = [];
        foreach ($info->totalConImpuestos->totalImpuesto ?? [] as $row) {
            $code = self::text($row->codigo);
            $rate = self::text($row->codigoPorcentaje);
            $taxes[] = [
                'code' => $code,
                'rate_code' => $rate,
                'label' => match ($code) {
                    '2' => self::TAX_RATES[$rate]['label'] ?? "IVA ({$rate})",
                    '3' => 'ICE',
                    '5' => 'IRBPNR',
                    default => "Impuesto {$code}",
                },
                'base' => self::money(self::text($row->baseImponible)),
                'value' => self::money(self::text($row->valor)),
            ];
        }

        $payments = [];
        foreach ($info->pagos->pago ?? [] as $payment) {
            $code = self::text($payment->formaPago);
            $payments[] = [
                'code' => $code,
                'label' => self::PAYMENT_LABELS[$code] ?? "Forma de pago {$code}",
                'amount' => self::money(self::text($payment->total)),
                'term' => self::text($payment->plazo) ?: null,
                'term_unit' => self::text($payment->unidadTiempo) ?: null,
            ];
        }
        usort($payments, fn ($a, $b) => (float) $b['amount'] <=> (float) $a['amount']);

        $additional = [];
        foreach ($invoice->infoAdicional->campoAdicional ?? [] as $field) {
            $additional[] = [
                'name' => (string) ($field['nombre'] ?? ''),
                'value' => self::text($field),
            ];
        }

        $issuerName = self::text($tax->razonSocial);
        $tradeName = self::text($tax->nombreComercial);
        $total = self::money(self::text($info->importeTotal));
        $issueDate = self::date(self::text($info->fechaEmision));
        $buyerIdType = self::text($info->tipoIdentificacionComprador);
        $taxTotal = array_sum(array_map(fn ($t) => (float) $t['value'], $taxes));

        return [
            'document_type_code' => self::text($tax->codDoc) ?: '01',
            'environment' => self::text($tax->ambiente) === '2' ? 'PRODUCCIÓN' : 'PRUEBAS',
            'emission' => self::text($tax->tipoEmision) === '1' ? 'NORMAL' : self::text($tax->tipoEmision),
            'issuer' => [
                'ruc' => self::text($tax->ruc),
                'name' => $issuerName,
                'trade_name' => $tradeName !== '' ? $tradeName : null,
                'address' => self::text($info->dirEstablecimiento) ?: self::text($tax->dirMatriz),
                'main_address' => self::text($tax->dirMatriz),
                'establishment_address' => self::text($info->dirEstablecimiento) ?: null,
                'special_taxpayer' => self::text($info->contribuyenteEspecial) ?: null,
                'keeps_accounting' => self::text($info->obligadoContabilidad) ?: null,
                'regime' => self::text($tax->contribuyenteRimpe) ?: null,
                'withholding_agent' => self::text($tax->agenteRetencion) ?: null,
            ],
            'document' => [
                'number' => self::text($tax->estab).'-'.self::text($tax->ptoEmi).'-'.self::text($tax->secuencial),
                'issue_date' => $issueDate,
                'guide' => self::text($info->guiaRemision) ?: null,
            ],
            'buyer' => [
                'name' => self::text($info->razonSocialComprador),
                'identification' => self::text($info->identificacionComprador),
                'identification_type' => $buyerIdType,
                'identification_type_label' => self::ID_TYPES[$buyerIdType] ?? null,
                'address' => self::text($info->direccionComprador) ?: null,
            ],
            'items' => $items,
            'totals' => [
                'subtotal' => self::money(self::text($info->totalSinImpuestos)),
                'discount' => self::money(self::text($info->totalDescuento)),
                'taxes' => $taxes,
                'tax' => number_format($taxTotal, 2, '.', ''),
                'tip' => self::money(self::text($info->propina) ?: '0'),
                'total' => $total,
                'currency' => self::text($info->moneda) ?: 'DOLAR',
            ],
            'payments' => $payments,
            'additional_info' => $additional,
            'suggested' => [
                'amount' => $total,
                'spent_on' => $issueDate,
                'description' => mb_substr($tradeName !== '' ? $tradeName : $issuerName, 0, 255),
                'payment_method' => self::PAYMENT_METHODS[$payments[0]['code'] ?? ''] ?? null,
            ],
        ];
    }

    private static function text(?SimpleXMLElement $node): string
    {
        return $node === null ? '' : trim((string) $node);
    }

    public static function money(string $value, int $maxDecimals = 2): string
    {
        $number = (float) str_replace(',', '.', trim($value));

        if ($maxDecimals <= 2) {
            return number_format($number, 2, '.', '');
        }

        // Unit prices may carry up to 6 decimals; keep at least 2.
        $formatted = rtrim(number_format($number, $maxDecimals, '.', ''), '0');
        [$whole, $fraction] = array_pad(explode('.', $formatted), 2, '');

        return $whole.'.'.str_pad($fraction, 2, '0');
    }

    private static function number(string $value): string
    {
        $number = (float) str_replace(',', '.', trim($value));

        return rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');
    }

    /** SRI dates come as dd/mm/yyyy. */
    private static function date(string $value): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($value), $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }
}
