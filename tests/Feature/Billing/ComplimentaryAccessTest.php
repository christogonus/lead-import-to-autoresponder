<?php

use App\Enums\TeamRole;
use App\Models\User;

test('a user with complimentary access reaches their workspace without a subscription', function () {
    $user = User::factory()->unsubscribed()->create();
    $user->grantComplimentaryAccess();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('complimentary access with an end date works until that date', function () {
    $user = User::factory()->unsubscribed()->create();
    $user->grantComplimentaryAccess(now()->addWeek());

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $this->travel(8)->days();

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertRedirect(route('billing.show'));
});

test('revoked complimentary access sends the owner to billing', function () {
    $user = User::factory()->unsubscribed()->create();
    $user->grantComplimentaryAccess();
    $user->revokeComplimentaryAccess();

    $this->actingAs($user)
        ->get(route('lists.index'))
        ->assertRedirect(route('billing.show'));
});

test('invited members ride on the owner\'s complimentary access', function () {
    $owner = User::factory()->unsubscribed()->create();
    $owner->grantComplimentaryAccess();
    $member = User::factory()->unsubscribed()->create();
    $team = $owner->currentTeam;
    $team->members()->attach($member, ['role' => TeamRole::Member->value]);

    $this->actingAs($member)
        ->get(route('lists.index', ['current_team' => $team]))
        ->assertOk();
});

test('the command grants complimentary access with no end date', function () {
    $user = User::factory()->unsubscribed()->create(['email' => 'friend@example.com']);

    $this->artisan('billing:complimentary', ['email' => ' Friend@Example.com '])
        ->expectsOutputToContain('no end date')
        ->assertSuccessful();

    expect($user->fresh())
        ->hasComplimentaryAccess()->toBeTrue()
        ->complimentary_until->toBeNull();
});

test('the command grants complimentary access through the given day', function () {
    $user = User::factory()->unsubscribed()->create();
    $lastDay = now()->addMonth()->toDateString();

    $this->artisan('billing:complimentary', ['email' => $user->email, '--until' => $lastDay])
        ->assertSuccessful();

    expect($user->fresh()->complimentary_until->toDateTimeString())->toBe($lastDay.' 23:59:59');
});

test('the command revokes complimentary access', function () {
    $user = User::factory()->unsubscribed()->create();
    $user->grantComplimentaryAccess();

    $this->artisan('billing:complimentary', ['email' => $user->email, '--revoke' => true])
        ->assertSuccessful();

    expect($user->fresh()->hasComplimentaryAccess())->toBeFalse();
});

test('the command refuses an unknown email, an unreadable date or a past date', function (array $options, string $message) {
    $user = User::factory()->unsubscribed()->create(['email' => 'known@example.com']);

    $this->artisan('billing:complimentary', ['email' => 'known@example.com', ...$options])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect($user->fresh()->hasComplimentaryAccess())->toBeFalse();
})->with([
    'unknown email' => [['email' => 'nobody@example.com'], 'No user has the email address'],
    'unreadable date' => [['--until' => 'not a date'], 'could not be read'],
    'past date' => [['--until' => '2020-01-01'], 'in the past'],
]);

test('the billing page tells a complimentary user and still lets them subscribe', function () {
    $user = User::factory()->unsubscribed()->create();
    $user->grantComplimentaryAccess(now()->addMonth());

    $this->actingAs($user)
        ->get(route('billing.show'))
        ->assertOk()
        ->assertSee('You have complimentary access')
        ->assertSee(now()->addMonth()->format('j F Y'))
        ->assertSeeHtml('wire:click="checkout(');
});
