<?php

use App\Models\User;
use App\Services\Sri\AccessKey;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function sriAccessKey(): string
{
    $first48 = '09122026'.'01'.'1792161037001'.'2'.'001001'.'000123456'.'12345678'.'1';

    return $first48.AccessKey::checkDigit($first48);
}

function sriTaxpayerJson(string $ruc = '1712345678001', string $name = 'QUISHPE PALOMO DARWIN DANILO'): array
{
    return [[
        'numeroRuc' => $ruc,
        'razonSocial' => $name,
        'estadoContribuyenteRuc' => 'ACTIVO',
        'actividadEconomicaPrincipal' => 'ACTIVIDADES DE PROGRAMACIÓN INFORMÁTICA.',
        'tipoContribuyente' => 'PERSONA NATURAL',
        'regimen' => 'RIMPE',
        'categoria' => 'EMPRENDEDOR',
        'obligadoLlevarContabilidad' => 'NO',
        'agenteRetencion' => 'NO',
        'contribuyenteEspecial' => 'NO',
        'informacionFechasContribuyente' => ['fechaInicioActividades' => '2020-01-15 00:00:00.0'],
    ]];
}

function sriAuthorizationXml(string $key, string $buyerId = '1712345678', string $status = 'AUTORIZADO'): string
{
    $invoice = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<factura id="comprobante" version="1.1.0">
  <infoTributaria>
    <ambiente>2</ambiente><tipoEmision>1</tipoEmision>
    <razonSocial>PUNTONET S.A.</razonSocial><nombreComercial>PUNTONET</nombreComercial>
    <ruc>1792161037001</ruc><claveAcceso>{$key}</claveAcceso><codDoc>01</codDoc>
    <estab>001</estab><ptoEmi>001</ptoEmi><secuencial>000123456</secuencial>
    <dirMatriz>AV. AMAZONAS Y NNUU</dirMatriz>
  </infoTributaria>
  <infoFactura>
    <fechaEmision>09/12/2026</fechaEmision>
    <tipoIdentificacionComprador>05</tipoIdentificacionComprador>
    <razonSocialComprador>QUISHPE PALOMO DARWIN DANILO</razonSocialComprador>
    <identificacionComprador>{$buyerId}</identificacionComprador>
    <totalSinImpuestos>23.99</totalSinImpuestos><totalDescuento>0.00</totalDescuento>
    <totalConImpuestos>
      <totalImpuesto><codigo>2</codigo><codigoPorcentaje>4</codigoPorcentaje><baseImponible>23.99</baseImponible><valor>3.60</valor></totalImpuesto>
    </totalConImpuestos>
    <propina>0.00</propina><importeTotal>27.59</importeTotal><moneda>DOLAR</moneda>
    <pagos><pago><formaPago>20</formaPago><total>27.59</total></pago></pagos>
  </infoFactura>
  <detalles>
    <detalle>
      <codigoPrincipal>PLAN300</codigoPrincipal><descripcion>PLAN INTERNET HOGAR 300 MBPS</descripcion>
      <cantidad>1.000000</cantidad><precioUnitario>23.990000</precioUnitario><descuento>0.00</descuento>
      <precioTotalSinImpuesto>23.99</precioTotalSinImpuesto>
    </detalle>
  </detalles>
</factura>
XML;

    return <<<XML
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body>
<ns2:autorizacionComprobanteResponse xmlns:ns2="http://ec.gob.sri.ws.autorizacion">
<RespuestaAutorizacionComprobante>
  <claveAccesoConsultada>{$key}</claveAccesoConsultada>
  <numeroComprobantes>1</numeroComprobantes>
  <autorizaciones><autorizacion>
    <estado>{$status}</estado>
    <numeroAutorizacion>{$key}</numeroAutorizacion>
    <fechaAutorizacion>2026-12-09T10:15:00-05:00</fechaAutorizacion>
    <ambiente>PRODUCCIÓN</ambiente>
    <comprobante><![CDATA[{$invoice}]]></comprobante>
    <mensajes/>
  </autorizacion></autorizaciones>
</RespuestaAutorizacionComprobante>
</ns2:autorizacionComprobanteResponse></soap:Body></soap:Envelope>
XML;
}

beforeEach(function () {
    $this->user = User::factory()->create();
});

test('a ruc can be looked up and saved once', function () {
    Http::fake([
        '*ConsolidadoContribuyente*' => Http::response(sriTaxpayerJson()),
        '*Establecimiento*' => Http::response([[
            'numeroEstablecimiento' => '001', 'nombreFantasiaComercial' => 'DQ CODE',
            'direccionCompleta' => 'PICHINCHA / QUITO', 'estado' => 'ABIERTO', 'matriz' => 'SI',
        ]]),
    ]);

    $this->actingAs($this->user)
        ->getJson(route('sri.taxpayer', ['ruc' => '1712345678001']))
        ->assertOk()
        ->assertJsonPath('taxpayer.name', 'QUISHPE PALOMO DARWIN DANILO')
        ->assertJsonPath('taxpayer.status', 'ACTIVO')
        ->assertJsonPath('taxpayer.keeps_accounting', false)
        ->assertJsonPath('taxpayer.started_at', '15/01/2020')
        ->assertJsonPath('taxpayer.establishments.0.name', 'DQ CODE');

    $this->putJson(route('sri.ruc.save'), ['ruc' => '1712345678001'])->assertOk();

    expect($this->user->refresh()->ruc)->toBe('1712345678001')
        ->and($this->user->ruc_data['name'])->toBe('QUISHPE PALOMO DARWIN DANILO');

    $this->get(route('expenses.create'))
        ->assertInertia(fn ($page) => $page->where('sri.ruc', '1712345678001'));

    $this->deleteJson(route('sri.ruc.forget'))->assertOk();
    expect($this->user->refresh()->ruc)->toBeNull();
});

test('an unknown or malformed ruc is rejected', function () {
    Http::fake(['*' => Http::response([])]);

    $this->actingAs($this->user)
        ->getJson(route('sri.taxpayer', ['ruc' => '12345']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('ruc');

    $this->getJson(route('sri.taxpayer', ['ruc' => '1712345678001']))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'El SRI no tiene registrado ese RUC.');

    $this->putJson(route('sri.ruc.save'), ['ruc' => '1712345678001'])->assertUnprocessable();
    expect($this->user->refresh()->ruc)->toBeNull();
});

test('an invoice is read by its access key', function () {
    $key = sriAccessKey();
    $this->user->update(['ruc' => '1712345678001']);
    Http::fake(['*AutorizacionComprobantesOffline*' => Http::response(sriAuthorizationXml($key))]);

    $this->actingAs($this->user)
        ->postJson(route('sri.document'), ['clave_acceso' => chunk_split($key, 7, ' ')])
        ->assertOk()
        ->assertJsonPath('document.status', 'AUTORIZADO')
        ->assertJsonPath('document.issuer.name', 'PUNTONET S.A.')
        ->assertJsonPath('document.document.number', '001-001-000123456')
        ->assertJsonPath('document.document.issue_date', '2026-12-09')
        ->assertJsonPath('document.buyer.matches_user', true)
        ->assertJsonPath('document.items.0.description', 'PLAN INTERNET HOGAR 300 MBPS')
        ->assertJsonPath('document.items.0.quantity', '1')
        ->assertJsonPath('document.totals.taxes.0.label', 'IVA 15%')
        ->assertJsonPath('document.totals.total', '27.59')
        ->assertJsonPath('document.suggested', [
            'amount' => '27.59',
            'spent_on' => '2026-12-09',
            'description' => 'PUNTONET',
            'payment_method' => 'transferencia',
        ]);

    Http::assertSent(fn (Request $request) => str_contains($request->body(), "<claveAccesoComprobante>{$key}</claveAccesoComprobante>"));
});

test('an invoice issued to someone else is flagged', function () {
    $key = sriAccessKey();
    $this->user->update(['ruc' => '1712345678001']);
    Http::fake(['*' => Http::response(sriAuthorizationXml($key, buyerId: '0999999999'))]);

    $this->actingAs($this->user)
        ->postJson(route('sri.document'), ['clave_acceso' => $key])
        ->assertOk()
        ->assertJsonPath('document.buyer.matches_user', false);
});

test('invalid, missing or unauthorized access keys give a clear error', function () {
    $key = sriAccessKey();
    $this->actingAs($this->user);

    $this->postJson(route('sri.document'), ['clave_acceso' => $key])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Primero registra tu RUC.');

    $this->user->update(['ruc' => '1712345678001']);

    $this->postJson(route('sri.document'), ['clave_acceso' => substr($key, 0, 48).'0'.substr($key, 49)])
        ->assertJsonValidationErrors('clave_acceso');

    Http::fake(['*' => Http::sequence()
        ->push('<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><RespuestaAutorizacionComprobante><numeroComprobantes>0</numeroComprobantes><autorizaciones/></RespuestaAutorizacionComprobante></soap:Body></soap:Envelope>')
        ->push(sriAuthorizationXml($key, status: 'NO AUTORIZADO'))
        ->push('<html>error</html>', 500),
    ]);

    $this->postJson(route('sri.document'), ['clave_acceso' => $key])
        ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'no encontró'));
    $this->postJson(route('sri.document'), ['clave_acceso' => $key])
        ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'NO AUTORIZADO'));
    $this->postJson(route('sri.document'), ['clave_acceso' => $key])
        ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, '(500)'));
});

test('the sri is unreachable', function () {
    $this->user->update(['ruc' => '1712345678001']);
    Http::fake(fn () => throw new ConnectionException('timeout'));

    $this->actingAs($this->user)
        ->postJson(route('sri.document'), ['clave_acceso' => sriAccessKey()])
        ->assertUnprocessable()
        ->assertJsonPath('message', fn ($m) => str_contains($m, 'No se pudo conectar'));
});

test('guests cannot use the sri endpoints', function () {
    $this->getJson(route('sri.taxpayer', ['ruc' => '1712345678001']))->assertUnauthorized();
    $this->postJson(route('sri.document'), ['clave_acceso' => sriAccessKey()])->assertUnauthorized();
});
