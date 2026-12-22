<?php

use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Admin · Users')] class extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** The user the complimentary access dialog is open for. */
    public ?int $grantUserId = null;

    /** The last day of complimentary access, as Y-m-d; empty for no end date. */
    public string $grantUntil = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Open the dialog to give a user complimentary access, or change it.
     */
    public function editAccess(User $user): void
    {
        Gate::authorize('admin');

        $this->resetValidation();
        $this->grantUserId = $user->id;
        $this->grantUntil = $user->hasComplimentaryAccess()
            ? ($user->complimentary_until?->toDateString() ?? '')
            : '';

        Flux::modal('complimentary-access')->show();
    }

    /**
     * Give the chosen user complimentary access through the given day, or
     * with no end date when none is given.
     */
    public function grant(): void
    {
        Gate::authorize('admin');

        $validated = $this->validate(
            [
                'grantUserId' => ['required', 'integer', 'exists:users,id'],
                'grantUntil' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            ],
            ['grantUntil.after_or_equal' => __('Choose today or a later day.')],
        );

        $user = User::findOrFail($validated['grantUserId']);
        $until = $validated['grantUntil'] ? Carbon::parse($validated['grantUntil'])->endOfDay() : null;

        $user->grantComplimentaryAccess($until);

        Log::info('Complimentary access granted.', ['user_id' => $user->id, 'until' => $until?->toDateString(), 'admin_id' => Auth::id()]);

        $this->reset('grantUserId', 'grantUntil');
        Flux::modal('complimentary-access')->close();

        Flux::toast(variant: 'success', text: $until
            ? __(':email has complimentary access until :date.', ['email' => $user->email, 'date' => $until->format('j F Y')])
            : __(':email has complimentary access with no end date.', ['email' => $user->email]));
    }

    /**
     * End a user's complimentary access straight away.
     */
    public function revoke(User $user): void
    {
        Gate::authorize('admin');

        $user->revokeComplimentaryAccess();

        Log::info('Complimentary access revoked.', ['user_id' => $user->id, 'admin_id' => Auth::id()]);

        Flux::toast(variant: 'success', text: __('Complimentary access for :email has been revoked.', ['email' => $user->email]));
    }

    /**
     * @return LengthAwarePaginator<User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return User::query()
            ->with('subscriptions')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('email', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')))
            ->latest()
            ->paginate(25);
    }

    #[Computed]
    public function grantUser(): ?User
    {
        return $this->grantUserId ? User::find($this->grantUserId) : null;
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>
        <flux:subheading>
            {{ __('Everyone with a Lead2Crm account. Complimentary access opens a user\'s teams without a Paddle subscription, for them and everyone they invite.') }}
        </flux:subheading>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:text class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ trans_choice('{0}No users|{1}:count user|[2,*]:count users', $this->users->total(), ['count' => number_format($this->users->total())]) }}
        </flux:text>

        <flux:input
            wire:model.live.debounce.300ms="search"
            size="sm"
            icon="magnifying-glass"
            :placeholder="__('Search name or email')"
            :aria-label="__('Search name or email')"
            class="max-w-xs"
            data-test="user-search"
        />
    </div>

    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700 [&_td]:px-6 [&_td]:py-4 [&_th]:px-6 [&_th]:py-3.5">
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('User') }}</flux:table.column>
                <flux:table.column>{{ __('Joined') }}</flux:table.column>
                <flux:table.column>{{ __('Subscription') }}</flux:table.column>
                <flux:table.column>{{ __('Complimentary') }}</flux:table.column>
                <flux:table.column><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->users as $user)
                    @php($subscription = $user->subscription())
                    <flux:table.row :key="$user->id" data-test="user-row">
                        <flux:table.cell>
                            <div class="font-medium text-zinc-900 dark:text-white">{{ $user->name }}</div>
                            <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ $user->email }}</div>
                        </flux:table.cell>
                        <flux:table.cell>{{ $user->created_at->format('j M Y') }}</flux:table.cell>
                        <flux:table.cell>
                            @if ($subscription?->valid())
                                <flux:badge size="sm" color="{{ $subscription->pastDue() ? 'amber' : 'green' }}">
                                    {{ $user->currentPlan()?->label() ?? __('Paid') }}
                                </flux:badge>
                                @if ($subscription->onGracePeriod())
                                    <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cancelled, ends :date', ['date' => $subscription->ends_at->format('j M Y')]) }}</div>
                                @elseif ($subscription->pastDue())
                                    <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ __('Payment overdue') }}</div>
                                @endif
                            @else
                                <span class="text-zinc-500 dark:text-zinc-400">{{ __('None') }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell data-test="complimentary-status">
                            @if ($user->hasComplimentaryAccess())
                                <flux:badge size="sm" color="violet">
                                    {{ $user->complimentary_until ? __('Until :date', ['date' => $user->complimentary_until->format('j M Y')]) : __('No end date') }}
                                </flux:badge>
                            @elseif ($user->complimentary_granted_at)
                                <span class="text-zinc-500 dark:text-zinc-400">{{ __('Ended :date', ['date' => $user->complimentary_until->format('j M Y')]) }}</span>
                            @else
                                <span class="text-zinc-500 dark:text-zinc-400">&mdash;</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex justify-end gap-1">
                                <flux:button variant="ghost" size="xs" icon="gift" wire:click="editAccess({{ $user->id }})" data-test="edit-access-button">
                                    {{ $user->hasComplimentaryAccess() ? __('Change') : __('Grant') }}
                                </flux:button>

                                @if ($user->hasComplimentaryAccess())
                                    <flux:button
                                        variant="ghost"
                                        size="xs"
                                        icon="x-mark"
                                        wire:click="revoke({{ $user->id }})"
                                        wire:confirm="{{ __('End complimentary access for :email now?', ['email' => $user->email]) }}"
                                        data-test="revoke-access-button"
                                    >
                                        {{ __('Revoke') }}
                                    </flux:button>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="text-center text-zinc-500 dark:text-zinc-400">
                            {{ __('No users match ":search".', ['search' => trim($search)]) }}
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </div>

    <div>{{ $this->users->links() }}</div>

    <flux:modal name="complimentary-access" focusable class="max-w-md">
        <form wire:submit="grant" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Complimentary access') }}</flux:heading>
                @if ($this->grantUser)
                    <flux:subheading>
                        {{ __('Give :email Lead2Crm free of charge. Their Paddle subscription, if any, is left as it is.', ['email' => $this->grantUser->email]) }}
                    </flux:subheading>
                @endif
            </div>

            <flux:input
                type="date"
                wire:model="grantUntil"
                :label="__('Last day of access')"
                :description="__('Leave empty for no end date.')"
                :min="now()->toDateString()"
                data-test="grant-until"
            />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="grant-submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
