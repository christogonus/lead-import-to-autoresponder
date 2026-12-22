<?php

use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    config(['admin.emails' => ['admin@example.com']]);
});

function adminUser(): User
{
    return User::factory()->create(['email' => 'admin@example.com']);
}

test('an admin sees the users page and the sidebar link', function () {
    $admin = adminUser();
    User::factory()->create(['email' => 'customer@example.com']);

    $this->actingAs($admin)
        ->get(route('admin.users'))
        ->assertOk()
        ->assertSee('customer@example.com')
        ->assertSeeHtml('data-test="admin-link"');
});

test('a user who is not listed as an admin is refused', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.users'))->assertForbidden();
});

test('an admin address only counts once it is verified', function () {
    $impostor = User::factory()->unverified()->create(['email' => 'admin@example.com']);

    expect($impostor->isAdmin())->toBeFalse();

    $this->actingAs($impostor)->get(route('admin.users'))->assertForbidden();
});

test('admin addresses match regardless of case', function () {
    config(['admin.emails' => ['admin@example.com']]);
    $admin = User::factory()->create(['email' => 'Admin@Example.com']);

    expect($admin->isAdmin())->toBeTrue();
});

test('the admin link is hidden from everyone else', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('billing.show'))
        ->assertDontSeeHtml('data-test="admin-link"');
});

test('an admin can grant complimentary access with an end date', function () {
    $customer = User::factory()->unsubscribed()->create();
    $lastDay = now()->addMonth()->toDateString();

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->call('editAccess', $customer->id)
        ->assertSet('grantUserId', $customer->id)
        ->set('grantUntil', $lastDay)
        ->call('grant')
        ->assertHasNoErrors()
        ->assertDispatched('modal-close', name: 'complimentary-access');

    $customer->refresh();

    expect($customer->hasComplimentaryAccess())->toBeTrue()
        ->and($customer->complimentary_until->toDateString())->toBe($lastDay);
});

test('an admin can grant complimentary access with no end date', function () {
    $customer = User::factory()->unsubscribed()->create();

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->call('editAccess', $customer->id)
        ->call('grant')
        ->assertHasNoErrors();

    expect($customer->fresh())
        ->hasComplimentaryAccess()->toBeTrue()
        ->complimentary_until->toBeNull();
});

test('changing access starts from the current end date', function () {
    $customer = User::factory()->unsubscribed()->create();
    $customer->grantComplimentaryAccess(now()->addWeek()->endOfDay());

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->call('editAccess', $customer->id)
        ->assertSet('grantUntil', now()->addWeek()->toDateString());
});

test('complimentary access cannot end in the past', function () {
    $customer = User::factory()->unsubscribed()->create();

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->call('editAccess', $customer->id)
        ->set('grantUntil', now()->subDay()->toDateString())
        ->call('grant')
        ->assertHasErrors('grantUntil');

    expect($customer->fresh()->hasComplimentaryAccess())->toBeFalse();
});

test('an admin can revoke complimentary access', function () {
    $customer = User::factory()->unsubscribed()->create();
    $customer->grantComplimentaryAccess();

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->call('revoke', $customer->id);

    expect($customer->fresh()->hasComplimentaryAccess())->toBeFalse();
});

test('a non-admin cannot call the admin actions', function () {
    $customer = User::factory()->unsubscribed()->create();
    $customer->grantComplimentaryAccess();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::admin.users')
        ->call('revoke', $customer->id)
        ->assertForbidden();

    expect($customer->fresh()->hasComplimentaryAccess())->toBeTrue();
});

test('the users list can be searched by name or email', function () {
    User::factory()->create(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
    User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    Livewire::actingAs(adminUser())
        ->test('pages::admin.users')
        ->set('search', 'hopper')
        ->assertSee('grace@example.com')
        ->assertDontSee('ada@example.com')
        ->set('search', 'ada@')
        ->assertSee('ada@example.com')
        ->assertDontSee('grace@example.com');
});
