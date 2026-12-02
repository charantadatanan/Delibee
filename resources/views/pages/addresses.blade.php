<?php

use App\Models\UserAddress;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Addresses')] class extends Component
{
    public bool $showForm = false;

    public ?int $editingId = null;

    public string $label = 'Home';

    public string $recipient_name = '';

    public string $phone = '';

    public string $line1 = '';

    public string $line2 = '';

    public string $city = '';

    public string $state = '';

    public string $postal_code = '';

    public string $country = 'PH';

    public function mount(): void
    {
        $this->resetForm();
    }

    /**
     * Ordered by the relation: default first, then oldest.
     */
    #[Computed]
    public function addresses()
    {
        return auth()->user()->addresses()->get();
    }

    public function openCreate(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $addressId): void
    {
        $address = $this->findAddress($addressId);

        $this->editingId = $address->id;
        $this->label = $address->label;
        $this->recipient_name = $address->recipient_name;
        $this->phone = $address->phone;
        $this->line1 = $address->line1;
        $this->line2 = $address->line2 ?? '';
        $this->city = $address->city;
        $this->state = $address->state ?? '';
        $this->postal_code = $address->postal_code ?? '';
        $this->country = $address->country;
        $this->showForm = true;

        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->resetForm();
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $validated = $this->validate([
            'label' => ['required', 'string', 'max:40'],
            'recipient_name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'line1' => ['required', 'string', 'max:255'],
            'line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', 'size:2'],
        ]);

        $attributes = $this->normalised($validated);
        $user = auth()->user();

        DB::transaction(function () use ($user, $attributes): void {
            if ($this->editingId !== null) {
                $address = $user->addresses()->findOrFail($this->editingId);
                $address->update($attributes);
            } else {
                $user->addresses()->create([
                    ...$attributes,
                    // The first address becomes the default so checkout has
                    // something to select immediately.
                    'is_default' => $user->addresses()->doesntExist(),
                ]);
            }
        });

        unset($this->addresses);

        $this->resetForm();
        $this->resetErrorBag();

        Flux::toast(variant: 'success', text: __('Address saved.'));
    }

    public function setDefault(int $addressId): void
    {
        $user = auth()->user();

        DB::transaction(function () use ($user, $addressId): void {
            $address = $user->addresses()->lockForUpdate()->findOrFail($addressId);

            $user->addresses()
                ->whereKeyNot($address->getKey())
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $address->update(['is_default' => true]);
        });

        unset($this->addresses);

        Flux::toast(variant: 'success', text: __('Default address updated.'));
    }

    public function delete(int $addressId): void
    {
        $user = auth()->user();

        DB::transaction(function () use ($user, $addressId): void {
            $address = $user->addresses()->lockForUpdate()->findOrFail($addressId);

            $address->delete();

            if (! $user->addresses()->where('is_default', true)->exists()) {
                $user->addresses()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });

        if ($this->editingId === $addressId) {
            $this->cancel();
        }

        unset($this->addresses);

        Flux::toast(variant: 'success', text: __('Address removed.'));
    }

    private function findAddress(int $addressId): UserAddress
    {
        return auth()->user()->addresses()->findOrFail($addressId);
    }

    private function resetForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->label = 'Home';
        $this->recipient_name = auth()->user()->name;
        $this->phone = auth()->user()->profile?->phone ?? '';
        $this->line1 = '';
        $this->line2 = '';
        $this->city = '';
        $this->state = '';
        $this->postal_code = '';
        $this->country = 'PH';
    }

    /**
     * Empty optional fields are stored as null, and the country code is
     * normalised to the two uppercase letters the schema expects.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function normalised(array $validated): array
    {
        foreach (['line2', 'state', 'postal_code'] as $optional) {
            $validated[$optional] = filled($validated[$optional] ?? null)
                ? $validated[$optional]
                : null;
        }

        $validated['country'] = strtoupper((string) $validated['country']);

        return $validated;
    }
};
?>

<div class="space-y-5">
    <x-ui.mobile-header :title="__('Addresses')" :back="route('dashboard')" />

    <x-ui.return-button :href="route('dashboard')" />

    <div class="hidden lg:block">
        <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-honey-deep dark:text-honey">Delivery</p>
        <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight">Saved addresses</h1>
        <p class="mt-2 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
            Keep the places you order to ready, so checkout only takes a tap.
        </p>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm font-medium text-zinc-600 dark:text-zinc-400">
            {{ $this->addresses()->count() }} {{ \Illuminate\Support\Str::plural('address', $this->addresses()->count()) }} saved
        </p>

        <button type="button" wire:click="openCreate" class="ui-btn">
            <flux:icon name="plus" class="size-4" />
            {{ __('Add address') }}
        </button>
    </div>

    @if ($showForm)
        <section class="ui-card bg-paper p-4 dark:bg-zinc-900 sm:p-5" aria-label="{{ $editingId ? __('Edit address') : __('New address') }}">
            <div class="flex items-center gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-full border border-ink/50 bg-honey">
                    <flux:icon name="map-pin" class="size-5 text-ink" />
                </span>
                <div>
                    <h2 class="font-display text-xl font-semibold">{{ $editingId ? __('Edit address') : __('New address') }}</h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Where should the hive deliver?') }}</p>
                </div>
            </div>

            <form wire:submit="save" class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="block sm:col-span-2">
                    <span class="ui-label">{{ __('Label') }}</span>
                    <input type="text" wire:model="label" maxlength="40" list="address-labels" placeholder="Home, Work, Other" class="ui-field mt-1.5" @error('label') aria-invalid="true" @enderror>
                    <datalist id="address-labels">
                        <option value="Home"></option>
                        <option value="Work"></option>
                        <option value="Other"></option>
                    </datalist>
                    @error('label') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('Recipient name') }}</span>
                    <input type="text" wire:model="recipient_name" autocomplete="name" class="ui-field mt-1.5" @error('recipient_name') aria-invalid="true" @enderror>
                    @error('recipient_name') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('Phone') }}</span>
                    <input type="tel" wire:model="phone" autocomplete="tel" class="ui-field mt-1.5" @error('phone') aria-invalid="true" @enderror>
                    @error('phone') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block sm:col-span-2">
                    <span class="ui-label">{{ __('Street address') }}</span>
                    <input type="text" wire:model="line1" autocomplete="address-line1" class="ui-field mt-1.5" @error('line1') aria-invalid="true" @enderror>
                    @error('line1') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block sm:col-span-2">
                    <span class="ui-label">{{ __('Apartment, suite or landmark (optional)') }}</span>
                    <input type="text" wire:model="line2" autocomplete="address-line2" class="ui-field mt-1.5" @error('line2') aria-invalid="true" @enderror>
                    @error('line2') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('City') }}</span>
                    <input type="text" wire:model="city" autocomplete="address-level2" class="ui-field mt-1.5" @error('city') aria-invalid="true" @enderror>
                    @error('city') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('State or province (optional)') }}</span>
                    <input type="text" wire:model="state" autocomplete="address-level1" class="ui-field mt-1.5" @error('state') aria-invalid="true" @enderror>
                    @error('state') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('Postal code (optional)') }}</span>
                    <input type="text" wire:model="postal_code" autocomplete="postal-code" maxlength="20" class="ui-field mt-1.5" @error('postal_code') aria-invalid="true" @enderror>
                    @error('postal_code') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <label class="block">
                    <span class="ui-label">{{ __('Country') }}</span>
                    <input type="text" wire:model="country" autocomplete="country" maxlength="2" placeholder="PH" class="ui-field mt-1.5 uppercase" @error('country') aria-invalid="true" @enderror>
                    @error('country') <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p> @enderror
                </label>

                <div class="flex flex-col-reverse gap-2 sm:col-span-2 sm:flex-row sm:justify-end">
                    <button type="button" wire:click="cancel" class="ui-btn ui-btn-ghost">
                        {{ __('Cancel') }}
                    </button>
                    <button type="submit" class="ui-btn">
                        {{ __('Save address') }}
                    </button>
                </div>
            </form>
        </section>
    @endif

    @if ($this->addresses()->isEmpty())
        @unless ($showForm)
            <x-ui.empty-state
                title="No saved addresses yet"
                description="Add the place where you want your honey delivered."
                icon="map-pin">
                <button type="button" wire:click="openCreate" class="ui-btn">
                    <flux:icon name="plus" class="size-4" />
                    {{ __('Add your first address') }}
                </button>
            </x-ui.empty-state>
        @endunless
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($this->addresses() as $address)
                <article wire:key="address-{{ $address->id }}" class="ui-card flex flex-col bg-paper p-4 dark:bg-zinc-900">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="font-display text-lg font-semibold">{{ $address->label }}</h2>

                        @if ($address->is_default)
                            <span class="inline-flex items-center gap-1 rounded-full border border-ink/40 bg-honey px-2.5 py-0.5 text-[10px] font-semibold text-ink">
                                <flux:icon name="check" class="size-3" />
                                {{ __('Default') }}
                            </span>
                        @endif
                    </div>

                    <div class="mt-2 space-y-0.5 text-sm text-zinc-600 dark:text-zinc-400">
                        <p class="font-medium text-ink dark:text-zinc-100">{{ $address->recipient_name }}</p>
                        <p>{{ $address->phone }}</p>
                        <p class="pt-1 leading-relaxed">
                            {{ $address->line1 }}@if ($address->line2)<br>{{ $address->line2 }}@endif<br>
                            {{ $address->city }}@if ($address->state), {{ $address->state }}@endif @if ($address->postal_code){{ $address->postal_code }}@endif<br>
                            {{ $address->country }}
                        </p>
                    </div>

                    <div class="mt-auto flex flex-wrap gap-2 border-t border-ink/15 pt-3 dark:border-zinc-800">
                        <button type="button" wire:click="openEdit({{ $address->id }})" class="ui-btn ui-btn-ghost ui-btn-sm min-h-11">
                            <flux:icon name="pencil" class="size-4" />
                            {{ __('Edit') }}
                        </button>

                        @unless ($address->is_default)
                            <button type="button" wire:click="setDefault({{ $address->id }})" class="ui-btn ui-btn-sm min-h-11">
                                <flux:icon name="star" class="size-4" />
                                {{ __('Set default') }}
                            </button>
                        @endunless

                        <button type="button"
                                wire:click="delete({{ $address->id }})"
                                wire:confirm="{{ __('Delete this address?') }}"
                                class="ui-btn ui-btn-ghost ui-btn-sm ms-auto min-h-11 text-red-700 dark:text-red-400"
                                aria-label="{{ __('Delete :label address', ['label' => $address->label]) }}">
                            <flux:icon name="trash" class="size-4" />
                            {{ __('Delete') }}
                        </button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
