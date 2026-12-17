<?php

use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->user = User::factory()->create();
});

function csvUpload(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('gastos.csv', $contents);
}

test('expenses can be imported from csv', function () {
    $csv = "fecha,monto,categoria,pago,descripcion\n"
        ."2026-12-14,10.00,Comida,Transferencia,Picaña\n"
        ."02/12/2026,\"1.234,50\",transporte,efectivo,\"Gasolina, viaje\"\n"
        ."2026-12-20,5,,,\n";

    $this->actingAs($this->user)
        ->post(route('expenses.csv.import'), ['file' => csvUpload($csv)])
        ->assertSessionHasNoErrors();

    $expenses = $this->user->expenses()->orderBy('spent_on')->get();
    expect($expenses)->toHaveCount(3)
        ->and($expenses[0]->amount_cents)->toBe(123450)
        ->and($expenses[0]->description)->toBe('Gasolina, viaje')
        ->and($expenses[1]->category->value)->toBe('comida')
        ->and($expenses[2]->category->value)->toBe('otros');
});

test('semicolon separated csv is accepted', function () {
    $this->actingAs($this->user)
        ->post(route('expenses.csv.import'), ['file' => csvUpload("fecha;monto;categoria;pago;descripcion\n2026-12-14;10,00;Salud;Tarjeta de débito;Farmacia\n")])
        ->assertSessionHasNoErrors();

    expect($this->user->expenses()->sole()->payment_method->value)->toBe('debito');
});

test('nothing is imported when a row is invalid', function () {
    $csv = "2026-12-14,10.00,Comida,Efectivo,ok\n2026-13-40,abc,Comida,Efectivo,mal\n";

    $this->actingAs($this->user)
        ->post(route('expenses.csv.import'), ['file' => csvUpload($csv)])
        ->assertSessionHasErrors('file');

    expect(Expense::count())->toBe(0);
});

test('the month can be exported as csv and imported back', function () {
    Expense::factory()->for($this->user)->create([
        'amount_cents' => 1000, 'spent_on' => '2026-12-14', 'category' => 'comida',
        'payment_method' => 'transferencia', 'description' => '=HYPERLINK("x")',
    ]);
    Expense::factory()->for($this->user)->create(['spent_on' => '2026-11-14']);

    $response = $this->actingAs($this->user)
        ->get(route('expenses.csv.export', ['mes' => '2026-12']))
        ->assertOk();

    $csv = $response->getContent();
    expect($csv)->toContain("fecha,monto,categoria,pago,descripcion\n")
        ->toContain('2026-12-14,10.00,Comida,Transferencia,')
        ->toContain("'=HYPERLINK") // formula injection neutralised
        ->not->toContain('2026-11-14');

    $other = User::factory()->create();
    $this->actingAs($other)
        ->post(route('expenses.csv.import'), ['file' => csvUpload($csv)])
        ->assertSessionHasNoErrors();

    expect($other->expenses()->sole()->amount_cents)->toBe(1000);
});
