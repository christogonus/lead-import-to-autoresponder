<?php

use App\Actions\Lists\RemoveListOverlap;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Delivery;
use App\Models\DeliveryContact;
use App\Models\User;
use Livewire\Livewire;

/**
 * A list on the user's current team holding one contact per given email.
 *
 * @param  array<int, string>  $emails
 */
function overlapTestList(User $user, string $name, array $emails, array $attributes = []): ContactList
{
    $list = ContactList::factory()->create([
        'team_id' => $user->currentTeam->id,
        'name' => $name,
        ...$attributes,
    ]);

    foreach ($emails as $email) {
        Contact::factory()->create([
            'team_id' => $list->team_id,
            'contact_list_id' => $list->id,
            'email' => $email,
        ]);
    }

    return $list;
}

test('removing the overlap deletes this list\'s contacts that are also on the other list', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com', 'b@example.com', 'c@example.com']);
    $listB = overlapTestList($user, 'List B', ['b@example.com', 'c@example.com', 'd@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $listA->id)
        ->assertSet('overlapCount', 2)
        ->call('removeOverlap')
        ->assertHasNoErrors()
        ->assertDispatched('modal-close', name: 'remove-overlap');

    expect($listB->contacts()->pluck('email')->all())->toBe(['d@example.com'])
        ->and($listA->contacts()->orderBy('email')->pluck('email')->all())
        ->toBe(['a@example.com', 'b@example.com', 'c@example.com']);
});

test('the overlap dialog lists the overlapping email addresses', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com', 'b@example.com', 'c@example.com']);
    $listB = overlapTestList($user, 'List B', ['c@example.com', 'b@example.com', 'd@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $listA->id)
        ->assertSet('overlapEmails', collect(['b@example.com', 'c@example.com']))
        ->assertSeeHtml('data-test="overlap-emails"')
        ->assertSeeInOrder(['b@example.com', 'c@example.com'])
        ->assertDontSeeHtml('data-test="overlap-emails-more"');
});

test('the overlapping emails are listed alphabetically up to the limit', function () {
    $user = User::factory()->create();
    $emails = collect(range(1, 3))->map(fn (int $i) => "person{$i}@example.com")->all();
    $listA = overlapTestList($user, 'List A', $emails);
    $listB = overlapTestList($user, 'List B', $emails);

    expect(app(RemoveListOverlap::class)->emails($listB, $listA, 2)->all())
        ->toBe(['person1@example.com', 'person2@example.com']);
});

test('the overlap dialog links to a csv of every overlapping contact', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com']);
    $listB = overlapTestList($user, 'List B', ['a@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $listA->id)
        ->assertSee(route('lists.overlap.export', [$listB, $listA]));
});

test('the overlap downloads as a csv of the contacts that would be removed', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'Webinar', ['a@example.com', 'b@example.com']);
    $listB = overlapTestList($user, 'Launch', ['b@example.com', 'a@example.com', 'c@example.com']);
    $listB->contacts()->where('email', 'b@example.com')->update(['first_name' => 'Grace', 'last_name' => 'Hopper']);

    $response = $this->actingAs($user)->get(route('lists.overlap.export', [$listB, $listA]));

    $response->assertOk()
        ->assertDownload('launch-webinar-overlap.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    $rows = array_map(str_getcsv(...), preg_split('/\R/', trim($response->streamedContent())));

    expect($rows[0])->toBe(['First Name', 'Last Name', 'Email', 'Phone', 'Country'])
        ->and(collect($rows)->skip(1)->pluck(2)->sort()->values()->all())->toBe(['a@example.com', 'b@example.com'])
        ->and(collect($rows)->firstWhere(2, 'b@example.com'))->toMatchArray([0 => 'Grace', 1 => 'Hopper']);
});

test('the overlap csv cannot compare against another team\'s list or the list itself', function (string $which) {
    $user = User::factory()->create();
    $listB = overlapTestList($user, 'List B', ['a@example.com']);

    $reference = $which === 'same list' ? $listB : ContactList::factory()->create();

    $this->actingAs($user)
        ->get(route('lists.overlap.export', [$listB, $reference]))
        ->assertStatus($which === 'same list' ? 404 : 403);
})->with(['same list', 'another team']);

test('the overlap dialog offers the team\'s other lists to compare against', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com']);
    $listB = overlapTestList($user, 'List B', ['a@example.com']);

    $this->actingAs($user);

    // The menu item has to open the dialog through Flux's own trigger — Flux
    // listens for "modal-show", and a bare "open-modal" event opens nothing.
    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->assertSeeHtml("\$dispatch('modal-show', { name: 'remove-overlap' })")
        ->assertSeeHtml('value="'.$listA->id.'"')
        ->assertSee('List A');
});

test('removing the overlap can compare against a drafted list', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com'], ['drafted_at' => now()]);
    $listB = overlapTestList($user, 'List B', ['a@example.com', 'b@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $listA->id)
        ->call('removeOverlap')
        ->assertHasNoErrors();

    expect($listB->contacts()->pluck('email')->all())->toBe(['b@example.com']);
});

test('removing the overlap requires a list to compare against', function () {
    $user = User::factory()->create();
    $listB = overlapTestList($user, 'List B', ['a@example.com']);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->call('removeOverlap')
        ->assertHasErrors('overlapListId');
});

test('removing the overlap cannot compare against another team\'s list or the list itself', function (string $which) {
    $user = User::factory()->create();
    $listB = overlapTestList($user, 'List B', ['a@example.com']);

    $reference = $listB;

    if ($which === 'foreign') {
        $reference = ContactList::factory()->create();
        Contact::factory()->create([
            'team_id' => $reference->team_id,
            'contact_list_id' => $reference->id,
            'email' => 'a@example.com',
        ]);
    }

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $reference->id)
        ->assertSet('overlapCount', null)
        ->call('removeOverlap')
        ->assertHasErrors('overlapListId');

    expect($listB->contacts()->count())->toBeGreaterThan(0);
})->with(['foreign', 'self']);

test('removing the overlap is refused on a drafted list', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com']);
    $listB = overlapTestList($user, 'List B', ['a@example.com'], ['drafted_at' => now()]);

    $this->actingAs($user);

    Livewire::test('pages::lists.show', ['contactList' => $listB])
        ->set('overlapListId', $listA->id)
        ->call('removeOverlap')
        ->assertForbidden();

    expect($listB->contacts()->count())->toBe(1);
});

test('removing the overlap settles a delivery whose remaining contacts were removed', function () {
    $user = User::factory()->create();
    $listA = overlapTestList($user, 'List A', ['a@example.com']);
    $listB = overlapTestList($user, 'List B', ['a@example.com', 'b@example.com']);

    $delivery = Delivery::factory()->create([
        'team_id' => $listB->team_id,
        'contact_list_id' => $listB->id,
        'status' => Delivery::STATUS_PROCESSING,
        'total_count' => 2,
    ]);
    DeliveryContact::factory()->synced()->create([
        'delivery_id' => $delivery->id,
        'contact_id' => $listB->contacts()->where('email', 'b@example.com')->value('id'),
    ]);
    DeliveryContact::factory()->create([
        'delivery_id' => $delivery->id,
        'contact_id' => $listB->contacts()->where('email', 'a@example.com')->value('id'),
    ]);

    $removed = app(RemoveListOverlap::class)->handle($listB, $listA);

    expect($removed)->toBe(1)
        ->and($delivery->fresh())
        ->status->toBe(Delivery::STATUS_COMPLETED)
        ->total_count->toBe(1)
        ->synced_count->toBe(1);
});

test('the overlap action refuses lists from different teams', function () {
    $user = User::factory()->create();
    $listB = overlapTestList($user, 'List B', ['a@example.com']);
    $foreign = ContactList::factory()->create();

    expect(fn () => app(RemoveListOverlap::class)->handle($listB, $foreign))
        ->toThrow(RuntimeException::class);
});
