<?php

use App\Models\Expense;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $this->get(route('expenses.index'))->assertRedirect(route('login'));
    $this->get('/')->assertRedirect('/gastos');
});

test('the summary shows the month total, categories and evolution', function () {
    $this->travelTo('2026-12-17 10:00:00');
    $user = User::factory()->create();

    Expense::factory()->for($user)->create(['amount_cents' => 1000, 'spent_on' => '2026-12-14', 'category' => 'comida', 'description' => 'Picaña']);
    Expense::factory()->for($user)->create(['amount_cents' => 3000, 'spent_on' => '2026-12-02', 'category' => 'transporte']);
    Expense::factory()->for($user)->create(['amount_cents' => 2000, 'spent_on' => '2026-11-20', 'category' => 'comida']);
    // Another user's expense must never show up.
    Expense::factory()->create(['amount_cents' => 99900, 'spent_on' => '2026-12-10']);

    $this->actingAs($user)
        ->get(route('expenses.index', ['mes' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/Index')
            ->where('month', '2026-12')
            ->where('summary.total', 4000)
            ->where('summary.count', 2)
            ->where('summary.previousTotal', 2000)
            ->where('summary.isFirstMonth', false)
            ->where('evolution.10', 2000)
            ->where('evolution.11', 4000)
            ->has('categories', 2)
            ->where('categories.0.value', 'transporte')
            ->has('expenses', 2)
            ->where('expenses.0.description', 'Picaña')
        );
});

test('the first month with data is flagged', function () {
    $user = User::factory()->create();
    Expense::factory()->for($user)->create(['spent_on' => '2026-12-14']);

    $this->actingAs($user)
        ->get(route('expenses.index', ['mes' => '2026-12']))
        ->assertInertia(fn (Assert $page) => $page->where('summary.isFirstMonth', true));
});

test('an invalid month falls back to the current one', function () {
    $this->travelTo('2026-12-17 10:00:00');

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.index', ['mes' => 'abc']))
        ->assertInertia(fn (Assert $page) => $page->where('month', '2026-12'));
});

test('the new expense page renders with the month summary', function () {
    $this->travelTo('2027-01-10 10:00:00');
    $user = User::factory()->create();
    Expense::factory()->for($user)->create(['amount_cents' => 1000, 'spent_on' => '2026-12-14']);

    $this->actingAs($user)
        ->get(route('expenses.create', ['mes' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/Form')
            ->where('summary.total', 1000)
            ->where('summary.count', 1)
            ->where('defaultDate', '2026-12-01')
            ->where('expense', null)
            ->has('categories')
            ->has('paymentMethods')
        );
});
