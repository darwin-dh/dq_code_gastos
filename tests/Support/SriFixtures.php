<?php

use App\Models\Company;
use App\Models\User;
use App\Services\Sri\AccessKey;

// Shared fixtures for the SRI tests (loaded from tests/Pest.php).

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

function giveCompany(User $user, string $ruc = '1712345678001'): void
{
    $user->company()->associate(Company::create(['ruc' => $ruc, 'name' => 'QUISHPE PALOMO DARWIN DANILO']));
    $user->save();
}
