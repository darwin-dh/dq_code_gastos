<?php

namespace App\Services\Sri;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use Throwable;

/**
 * Reads public data from the SRI (Ecuador's tax authority):
 * - the taxpayer register (catastro) for a RUC;
 * - the authorization web service, which returns the XML of an electronic document by its access key.
 */
class SriClient
{
    private const TAX_LABELS = [
        '0' => 'IVA 0%',
        '2' => 'IVA 12%',
        '3' => 'IVA 14%',
        '4' => 'IVA 15%',
        '5' => 'IVA 5%',
        '6' => 'No objeto de IVA',
        '7' => 'Exento de IVA',
        '8' => 'IVA diferenciado',
        '10' => 'IVA 13%',
    ];

    private const PAYMENT_LABELS = [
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
    private const PAYMENT_METHODS = [
        '01' => 'efectivo',
        '16' => 'debito',
        '19' => 'credito',
        '20' => 'transferencia',
    ];

    /**
     * Taxpayer record for a RUC.
     *
     * @return array<string, mixed>
     */
    public function taxpayer(string $ruc): array
    {
        return Cache::remember("sri:ruc:{$ruc}", now()->addDay(), function () use ($ruc) {
            $records = $this->getJson(config('services.sri.taxpayer_url'), ['ruc' => $ruc]);
            $record = is_array($records) && array_is_list($records) ? ($records[0] ?? null) : $records;

            if (! is_array($record) || empty($record['razonSocial'])) {
                throw new SriException('El SRI no tiene registrado ese RUC.');
            }

            $establishments = [];

            try {
                $rows = $this->getJson(config('services.sri.establishments_url'), ['numeroRuc' => $ruc]);

                foreach (is_array($rows) ? $rows : [] as $row) {
                    if (is_array($row)) {
                        $establishments[] = [
                            'number' => $this->str($row['numeroEstablecimiento'] ?? null),
                            'name' => $this->str($row['nombreFantasiaComercial'] ?? null),
                            'address' => $this->str($row['direccionCompleta'] ?? null),
                            'status' => $this->str($row['estado'] ?? null),
                            'main' => ($row['matriz'] ?? null) === 'SI',
                        ];
                    }
                }
            } catch (SriException) {
                // Establishments are a nice-to-have; the taxpayer record is enough.
            }

            $dates = is_array($record['informacionFechasContribuyente'] ?? null) ? $record['informacionFechasContribuyente'] : [];

            return [
                'ruc' => $this->str($record['numeroRuc'] ?? $ruc),
                'name' => $this->str($record['razonSocial']),
                'status' => $this->str($record['estadoContribuyenteRuc'] ?? null),
                'type' => $this->str($record['tipoContribuyente'] ?? null),
                'regime' => $this->str($record['regimen'] ?? null),
                'category' => $this->str($record['categoria'] ?? null),
                'activity' => $this->str($record['actividadEconomicaPrincipal'] ?? null),
                'keeps_accounting' => $this->yesNo($record['obligadoLlevarContabilidad'] ?? null),
                'withholding_agent' => $this->yesNo($record['agenteRetencion'] ?? null),
                'special_taxpayer' => $this->yesNo($record['contribuyenteEspecial'] ?? null),
                'started_at' => $this->displayDate($dates['fechaInicioActividades'] ?? null),
                'establishments' => $establishments,
            ];
        });
    }

    /**
     * Authorization status and contents of an electronic document.
     *
     * @return array<string, mixed>
     */
    public function document(AccessKey $key): array
    {
        $cacheKey = "sri:doc:{$key->value}";

        if (is_array($cached = Cache::get($cacheKey))) {
            return $cached;
        }

        $xml = $this->soap($key->value);
        $authorization = $xml->xpath("//*[local-name()='autorizacion']")[0] ?? null;

        if (! $authorization instanceof SimpleXMLElement) {
            throw new SriException('El SRI no encontró un comprobante con esa clave de acceso. Si la factura es de hoy, puede tardar unas horas en aparecer.');
        }

        $status = trim((string) $authorization->estado);

        if ($status !== 'AUTORIZADO') {
            $message = trim((string) ($authorization->xpath(".//*[local-name()='mensaje']/*[local-name()='mensaje']")[0] ?? ''));

            throw new SriException('El comprobante no está autorizado ('.($status ?: 'sin estado').')'.($message ? ": {$message}" : '.'));
        }

        $document = $this->parseXml(trim((string) $authorization->comprobante), 'El SRI devolvió un comprobante que no se pudo leer.');

        if ($document->getName() !== 'factura') {
            throw new SriException('Por ahora solo se pueden consultar facturas. Esta clave corresponde a: '.$key->toArray()['document_type'].'.');
        }

        $result = [
            'access_key' => $key->toArray(),
            'status' => $status,
            'authorization_number' => trim((string) $authorization->numeroAutorizacion),
            'authorized_at' => trim((string) $authorization->fechaAutorizacion),
            ...$this->parseInvoice($document),
        ];

        Cache::put($cacheKey, $result, now()->addDay());

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseInvoice(SimpleXMLElement $invoice): array
    {
        $tax = $invoice->infoTributaria;
        $info = $invoice->infoFactura;

        $items = [];
        foreach ($invoice->detalles->detalle ?? [] as $line) {
            $items[] = [
                'code' => trim((string) ($line->codigoPrincipal ?? '')),
                'description' => trim((string) $line->descripcion),
                'quantity' => $this->number((string) $line->cantidad),
                'unit_price' => $this->money((string) $line->precioUnitario),
                'discount' => $this->money((string) $line->descuento),
                'subtotal' => $this->money((string) $line->precioTotalSinImpuesto),
            ];
        }

        $taxes = [];
        foreach ($info->totalConImpuestos->totalImpuesto ?? [] as $row) {
            $code = trim((string) $row->codigo);
            $rate = trim((string) $row->codigoPorcentaje);
            $taxes[] = [
                'label' => match ($code) {
                    '2' => self::TAX_LABELS[$rate] ?? "IVA ({$rate})",
                    '3' => 'ICE',
                    '5' => 'IRBPNR',
                    default => "Impuesto {$code}",
                },
                'base' => $this->money((string) $row->baseImponible),
                'value' => $this->money((string) $row->valor),
            ];
        }

        $payments = [];
        foreach ($info->pagos->pago ?? [] as $payment) {
            $code = trim((string) $payment->formaPago);
            $payments[] = [
                'code' => $code,
                'label' => self::PAYMENT_LABELS[$code] ?? "Forma de pago {$code}",
                'amount' => $this->money((string) $payment->total),
            ];
        }

        $issuerName = trim((string) $tax->razonSocial);
        $tradeName = trim((string) ($tax->nombreComercial ?? ''));
        $total = $this->money((string) $info->importeTotal);
        $issueDate = $this->date((string) $info->fechaEmision);

        // The biggest payment decides the suggested payment method.
        usort($payments, fn ($a, $b) => (float) $b['amount'] <=> (float) $a['amount']);

        return [
            'issuer' => [
                'ruc' => trim((string) $tax->ruc),
                'name' => $issuerName,
                'trade_name' => $tradeName !== '' ? $tradeName : null,
                'address' => trim((string) ($info->dirEstablecimiento ?? '')) ?: trim((string) $tax->dirMatriz),
            ],
            'document' => [
                'number' => trim((string) $tax->estab).'-'.trim((string) $tax->ptoEmi).'-'.trim((string) $tax->secuencial),
                'issue_date' => $issueDate,
            ],
            'buyer' => [
                'name' => trim((string) $info->razonSocialComprador),
                'identification' => trim((string) $info->identificacionComprador),
            ],
            'items' => $items,
            'totals' => [
                'subtotal' => $this->money((string) $info->totalSinImpuestos),
                'discount' => $this->money((string) $info->totalDescuento),
                'taxes' => $taxes,
                'tip' => $this->money((string) ($info->propina ?? '0')),
                'total' => $total,
                'currency' => trim((string) ($info->moneda ?? '')) ?: 'DOLAR',
            ],
            'payments' => $payments,
            'suggested' => [
                'amount' => $total,
                'spent_on' => $issueDate,
                'description' => mb_substr($tradeName !== '' ? $tradeName : $issuerName, 0, 255),
                'payment_method' => self::PAYMENT_METHODS[$payments[0]['code'] ?? ''] ?? null,
            ],
        ];
    }

    private function soap(string $accessKey): SimpleXMLElement
    {
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ec="http://ec.gob.sri.ws.autorizacion">'
            .'<soapenv:Header/><soapenv:Body><ec:autorizacionComprobante>'
            .'<claveAccesoComprobante>'.$accessKey.'</claveAccesoComprobante>'
            .'</ec:autorizacionComprobante></soapenv:Body></soapenv:Envelope>';

        $response = $this->send(fn () => $this->http()->withHeaders(['SOAPAction' => '""'])
            ->withBody($envelope, 'text/xml; charset=utf-8')
            ->post(config('services.sri.authorization_url')));

        return $this->parseXml($response->body(), 'El SRI devolvió una respuesta que no se pudo leer.');
    }

    /**
     * @param  array<string, string>  $query
     */
    private function getJson(mixed $url, array $query): mixed
    {
        $response = $this->send(fn () => $this->http()->acceptJson()->get((string) $url, $query));

        if (trim($response->body()) === '') {
            return null;
        }

        try {
            return $response->json();
        } catch (Throwable) {
            throw new SriException('El SRI devolvió una respuesta que no se pudo leer.');
        }
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new SriException('No se pudo conectar con el SRI. Puede estar caído o lento; inténtalo en unos minutos.');
        }

        if ($response->status() === 404) {
            throw new SriException('El SRI no encontró la información solicitada.');
        }

        if ($response->failed()) {
            throw new SriException('El SRI respondió con un error ('.$response->status().'). Inténtalo más tarde.');
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int) config('services.sri.timeout', 15))
            ->connectTimeout(8)
            // Retry only network failures; the SRI is often slow at peak hours.
            ->retry(2, 500, fn (Throwable $e) => $e instanceof ConnectionException, throw: false);
    }

    private function parseXml(string $xml, string $error): SimpleXMLElement
    {
        if ($xml === '') {
            throw new SriException($error);
        }

        $previous = libxml_use_internal_errors(true);

        try {
            // LIBXML_NONET: never fetch external resources referenced by the document.
            $parsed = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $parsed instanceof SimpleXMLElement) {
            throw new SriException($error);
        }

        return $parsed;
    }

    private function money(string $value): string
    {
        return number_format((float) str_replace(',', '.', trim($value)), 2, '.', '');
    }

    private function number(string $value): string
    {
        $number = (float) str_replace(',', '.', trim($value));

        return rtrim(rtrim(number_format($number, 6, '.', ''), '0'), '.');
    }

    /** SRI dates come as dd/mm/yyyy. */
    private function date(string $value): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim($value), $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : null;
    }

    /** "2020-01-15 00:00:00.0" → "15/01/2020"; anything else is shown as received. */
    private function displayDate(mixed $value): ?string
    {
        $value = $this->str($value);

        return $value !== null && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : $value;
    }

    private function str(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function yesNo(mixed $value): ?bool
    {
        return match (is_string($value) ? mb_strtoupper(trim($value)) : null) {
            'SI', 'SÍ', 'S' => true,
            'NO', 'N' => false,
            default => null,
        };
    }
}
