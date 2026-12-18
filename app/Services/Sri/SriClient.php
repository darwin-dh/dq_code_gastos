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
        $authorization = $this->authorization($key);
        $document = self::parseXml($authorization['xml'], 'El SRI devolvió un comprobante que no se pudo leer.');

        if ($document->getName() !== 'factura') {
            throw new SriException('Por ahora solo se pueden consultar facturas. Esta clave corresponde a: '.$key->toArray()['document_type'].'.');
        }

        // Parsed on every call (never cached) so a change in the parser applies
        // to invoices consulted before it.
        return [
            'access_key' => $key->toArray(),
            'status' => $authorization['status'],
            'authorization_number' => $authorization['authorization_number'],
            'authorized_at' => $authorization['authorized_at'],
            ...InvoiceParser::parse($document),
            // The authorized XML itself: stored in the database as the source of truth.
            'xml' => $authorization['xml'],
        ];
    }

    /**
     * Raw authorization from the SRI. Only this is cached: an authorized document never changes.
     *
     * @return array{status: string, authorization_number: string, authorized_at: string, xml: string}
     */
    private function authorization(AccessKey $key): array
    {
        $cacheKey = "sri:authorization:{$key->value}";
        $cached = Cache::get($cacheKey);

        if (is_array($cached) && isset($cached['xml'], $cached['status'], $cached['authorization_number'], $cached['authorized_at'])) {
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

        $result = [
            'status' => $status,
            'authorization_number' => trim((string) $authorization->numeroAutorizacion),
            'authorized_at' => trim((string) $authorization->fechaAutorizacion),
            'xml' => trim((string) $authorization->comprobante),
        ];

        Cache::put($cacheKey, $result, now()->addDay());

        return $result;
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

        return self::parseXml($response->body(), 'El SRI devolvió una respuesta que no se pudo leer.');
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

    public static function parseXml(string $xml, string $error = 'No se pudo leer el XML del comprobante.'): SimpleXMLElement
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
