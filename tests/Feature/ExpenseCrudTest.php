<?php

use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->user = User::factory()->create();
});

test('an expense can be stored', function (string $typed, int $cents) {
    $this->actingAs($this->user)
        ->post(route('expenses.store'), [
            'amount' => $typed,
            'spent_on' => '2026-12-14',
            'payment_method' => 'transferencia',
            'category' => 'comida',
            'description' => '  Picaña  ',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('expenses.create', ['mes' => '2026-12']));

    $expense = $this->user->expenses()->sole();
    expect($expense->amount_cents)->toBe($cents)
        ->and($expense->description)->toBe('Picaña')
        ->and($expense->spent_on->toDateString())->toBe('2026-12-14');
})->with([
    ['10', 1000],
    ['10.5', 1050],
    ['10,50', 1050],
    ['$ 1.234,56', 123456],
    ['1,234.56', 123456],
]);

test('invalid data is rejected', function (array $override, string $field) {
    $this->actingAs($this->user)
        ->post(route('expenses.store'), [
            'amount' => '10',
            'spent_on' => '2026-12-14',
            'payment_method' => 'efectivo',
            'category' => 'comida',
            ...$override,
        ])
        ->assertSessionHasErrors($field);

    expect(Expense::count())->toBe(0);
})->with([
    'missing amount' => [['amount' => ''], 'amount'],
    'zero amount' => [['amount' => '0'], 'amount_cents'],
    'text amount' => [['amount' => 'diez'], 'amount_cents'],
    'three decimals' => [['amount' => '1.234'], 'amount_cents'],
    'bad date' => [['spent_on' => '14/12/2026'], 'spent_on'],
    'unknown category' => [['category' => 'casino'], 'category'],
    'unknown payment' => [['payment_method' => 'bitcoin'], 'payment_method'],
]);

test('receipt images are stored privately and only the owner can see them', function () {
    $this->actingAs($this->user)
        ->post(route('expenses.store'), [
            'amount' => '25',
            'spent_on' => '2026-12-14',
            'payment_method' => 'efectivo',
            'category' => 'compras',
            'receipts' => [
                UploadedFile::fake()->image('factura1.jpg'),
                UploadedFile::fake()->image('factura2.png'),
            ],
        ])
        ->assertSessionHasNoErrors();

    $expense = $this->user->expenses()->sole();
    expect($expense->receipts)->toHaveCount(2);

    $receipt = $expense->receipts->first();
    Storage::disk('local')->assertExists($receipt->path);

    $this->get(route('expenses.receipts.show', [$expense, $receipt]))->assertOk();

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.receipts.show', [$expense, $receipt]))
        ->assertNotFound();
});

test('non image receipts are rejected', function () {
    $this->actingAs($this->user)
        ->post(route('expenses.store'), [
            'amount' => '25',
            'spent_on' => '2026-12-14',
            'payment_method' => 'efectivo',
            'category' => 'compras',
            'receipts' => [UploadedFile::fake()->create('virus.php', 10, 'text/x-php')],
        ])
        ->assertSessionHasErrors('receipts.0');
});

test('an expense can be updated by its owner', function () {
    $expense = Expense::factory()->for($this->user)->create(['spent_on' => '2026-11-03']);

    $this->actingAs($this->user)
        ->get(route('expenses.edit', $expense))
        ->assertOk();

    $this->put(route('expenses.update', $expense), [
        'amount' => '42.10',
        'spent_on' => '2026-12-01',
        'payment_method' => 'credito',
        'category' => 'salud',
        'description' => 'Farmacia',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('expenses.index', ['mes' => '2026-12']));

    expect($expense->refresh())
        ->amount_cents->toBe(4210)
        ->description->toBe('Farmacia');
});

test('deleting an expense removes its receipts from disk', function () {
    $expense = Expense::factory()->for($this->user)->create();
    $path = UploadedFile::fake()->image('f.jpg')->store('receipts/'.$this->user->id, 'local');
    $receipt = $expense->receipts()->create(['path' => $path, 'original_name' => 'f.jpg']);

    $this->actingAs($this->user)
        ->delete(route('expenses.destroy', $expense))
        ->assertRedirect();

    expect(Expense::count())->toBe(0);
    Storage::disk('local')->assertMissing($receipt->path);
});

test('users cannot see, edit or delete expenses of other users', function () {
    $expense = Expense::factory()->create();

    $this->actingAs($this->user);

    $this->get(route('expenses.edit', $expense))->assertNotFound();
    $this->put(route('expenses.update', $expense), [
        'amount' => '1', 'spent_on' => '2026-12-01', 'payment_method' => 'efectivo', 'category' => 'otros',
    ])->assertNotFound();
    $this->delete(route('expenses.destroy', $expense))->assertNotFound();

    expect(Expense::count())->toBe(1);
});
