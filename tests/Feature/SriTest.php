<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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

    expect($this->user->refresh()->company->ruc)->toBe('1712345678001')
        ->and($this->user->company->name)->toBe('QUISHPE PALOMO DARWIN DANILO')
        ->and($this->user->company->regime)->toBe('RIMPE')
        ->and($this->user->company->establishments[0]['name'])->toBe('DQ CODE');

    $this->get(route('expenses.create'))
        ->assertInertia(fn ($page) => $page->where('sri.ruc', '1712345678001'));

    $this->deleteJson(route('sri.ruc.forget'))->assertOk();
    expect($this->user->refresh()->company_id)->toBeNull()
        ->and(Company::where('ruc', '1712345678001')->exists())->toBeTrue();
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
    expect($this->user->refresh()->company_id)->toBeNull()
        ->and(Company::count())->toBe(0);
});

test('an invoice is read by its access key', function () {
    $key = sriAccessKey();
    giveCompany($this->user);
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
    giveCompany($this->user);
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

    giveCompany($this->user);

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
    giveCompany($this->user);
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
