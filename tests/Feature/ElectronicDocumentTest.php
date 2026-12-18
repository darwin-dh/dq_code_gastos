<?php

use App\Models\Company;
use App\Models\ElectronicDocument;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->user = User::factory()->create();
    giveCompany($this->user);
    $this->key = sriAccessKey();
    Http::fake(['*AutorizacionComprobantesOffline*' => Http::response(sriAuthorizationXml($this->key))]);
});

function consult(string $key): int
{
    return test()->postJson(route('sri.document'), ['clave_acceso' => $key])->assertOk()->json('document.id');
}

test('consulting an invoice stores the supplier, the header with its xml and the detail', function () {
    $this->actingAs($this->user);
    $id = consult($this->key);

    $document = ElectronicDocument::with(['items', 'partner'])->findOrFail($id);

    expect($document->user_id)->toBe($this->user->id)
        ->and($document->number)->toBe('001-001-000123456')
        ->and($document->issue_date->toDateString())->toBe('2026-12-09')
        ->and($document->total_cents)->toBe(2759)
        ->and($document->tax_cents)->toBe(360)
        ->and($document->xml)->toContain('<factura')
        ->and($document->xml)->toContain('PLAN INTERNET HOGAR')
        ->and($document->items)->toHaveCount(1)
        ->and($document->items[0]->description)->toBe('PLAN INTERNET HOGAR 300 MBPS')
        ->and($document->items[0]->subtotal_cents)->toBe(2399)
        ->and($document->partner->name)->toBe('PUNTONET S.A.')
        ->and($document->partner->identification)->toBe('1792161037001')
        ->and($document->partner->is_supplier)->toBeTrue()
        ->and($document->partner->is_customer)->toBeFalse();

    // Consulting again updates the same rows instead of duplicating them.
    expect(consult($this->key))->toBe($id)
        ->and(ElectronicDocument::count())->toBe(1)
        ->and($this->user->partners()->count())->toBe(1);
});

test('an invoice issued by the user stores the buyer as a customer', function () {
    $this->user->company->update(['ruc' => '1792161037001']);
    $this->actingAs($this->user);

    $document = ElectronicDocument::with('partner')->findOrFail(consult($this->key));

    expect($document->partner->identification)->toBe('1712345678')
        ->and($document->partner->is_customer)->toBeTrue()
        ->and($document->partner->is_supplier)->toBeFalse();
});

test('an expense saved from an invoice is linked to it and shows its detail', function () {
    $this->actingAs($this->user);
    $id = consult($this->key);

    $this->post(route('expenses.store'), [
        'amount' => '27.59',
        'spent_on' => '2026-12-09',
        'payment_method' => 'transferencia',
        'category' => 'servicios',
        'description' => 'PUNTONET',
        'electronic_document_id' => $id,
    ])->assertSessionHasNoErrors();

    $expense = $this->user->expenses()->sole();
    expect(ElectronicDocument::find($id)->expense_id)->toBe($expense->id);

    $this->get(route('expenses.index', ['mes' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->where('expenses.0.has_invoice', true));

    $this->get(route('expenses.show', $expense))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/Show')
            ->where('document.number', '001-001-000123456')
            ->where('document.partner.name', 'PUNTONET S.A.')
            ->where('document.items.0.description', 'PLAN INTERNET HOGAR 300 MBPS')
            ->where('document.totals.total', 2759)
            ->missing('document.xml')
        );

    // The same invoice cannot be used for a second expense, and the dialog says where it is.
    $this->postJson(route('sri.document'), ['clave_acceso' => $this->key])
        ->assertJsonPath('document.linked_expense.id', $expense->id);

    $this->post(route('expenses.store'), [
        'amount' => '27.59', 'spent_on' => '2026-12-09', 'payment_method' => 'efectivo',
        'category' => 'servicios', 'electronic_document_id' => $id,
    ])->assertSessionHasErrors('electronic_document_id');
    expect($this->user->expenses()->count())->toBe(1);
});

test('the ride and the xml are available for the linked invoice only to its owner', function () {
    $this->actingAs($this->user);
    $document = ElectronicDocument::findOrFail(consult($this->key));
    $expense = Expense::factory()->for($this->user)->create();
    $document->expense()->associate($expense)->save();

    $this->get(route('expenses.ride', $expense))
        ->assertOk()
        ->assertSee('FACTURA')
        ->assertSee('001-001-000123456')
        ->assertSee('PUNTONET S.A.')
        ->assertSee('PLAN INTERNET HOGAR 300 MBPS')
        ->assertSee('SUBTOTAL 15%')
        ->assertSee('IVA 15%')
        ->assertSee('27.59')
        ->assertSee('<svg', false)
        ->assertSee($this->key);

    $this->get(route('expenses.xml', $expense))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee('<factura', false);

    $other = User::factory()->create();
    $this->actingAs($other)->get(route('expenses.ride', $expense))->assertNotFound();
    $this->actingAs($other)->get(route('expenses.xml', $expense))->assertNotFound();
    $this->actingAs($other)->get(route('expenses.show', $expense))->assertNotFound();
});

test('an expense without invoice has no ride', function () {
    $expense = Expense::factory()->for($this->user)->create();

    $this->actingAs($this->user)->get(route('expenses.show', $expense))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('document', null));
    $this->get(route('expenses.ride', $expense))->assertNotFound();
});

test('deleting an expense keeps its invoice stored, unlinked', function () {
    $this->actingAs($this->user);
    $document = ElectronicDocument::findOrFail(consult($this->key));
    $expense = Expense::factory()->for($this->user)->create();
    $document->expense()->associate($expense)->save();

    $this->delete(route('expenses.destroy', $expense))->assertRedirect();

    expect($document->refresh()->expense_id)->toBeNull();
});

test('another user cannot link my invoice', function () {
    $this->actingAs($this->user);
    $id = consult($this->key);

    $other = User::factory()->create();
    $this->actingAs($other)->post(route('expenses.store'), [
        'amount' => '1', 'spent_on' => '2026-12-09', 'payment_method' => 'efectivo',
        'category' => 'otros', 'electronic_document_id' => $id,
    ])->assertSessionHasErrors('electronic_document_id');
});

test('companies table keeps every consulted ruc', function () {
    Http::fake([
        '*ConsolidadoContribuyente*' => Http::response(sriTaxpayerJson('1792161037001', 'PUNTONET S.A.')),
        '*Establecimiento*' => Http::response([]),
    ]);

    $this->actingAs($this->user)
        ->getJson(route('sri.taxpayer', ['ruc' => '1792161037001']))
        ->assertOk();

    expect(Company::where('ruc', '1792161037001')->value('name'))->toBe('PUNTONET S.A.');
});

test('an invoice cached by a previous version is read again with the current parser', function () {
    // Shape cached before the invoice tables existed: parsed data, no xml, no main_address.
    Cache::put('sri:doc:'.$this->key, ['access_key' => ['value' => $this->key], 'issuer' => ['ruc' => '1792161037001', 'name' => 'PUNTONET S.A.']], now()->addDay());
    Cache::put('sri:authorization:'.$this->key, ['status' => 'AUTORIZADO'], now()->addDay());

    $this->actingAs($this->user)
        ->postJson(route('sri.document'), ['clave_acceso' => $this->key])
        ->assertOk()
        ->assertJsonPath('document.issuer.main_address', 'AV. AMAZONAS Y NNUU');

    expect(ElectronicDocument::sole()->xml)->toContain('<factura');
});

test('the authorization is cached so a second consult does not call the sri', function () {
    $this->actingAs($this->user);

    consult($this->key);
    consult($this->key);

    Http::assertSentCount(1);
});
