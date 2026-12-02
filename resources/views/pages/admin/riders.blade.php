<?php

use App\Models\DeliveryRider;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Hive Guard — Riders')] class extends Component
{
    use WithPagination;

    public bool $creating = false;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $vehicleType = 'motorcycle';

    public string $plateNumber = '';

    #[Computed]
    public function riders()
    {
        return DeliveryRider::query()
            ->with('user')
            ->withCount('deliveries')
            ->latest('created_at')
            ->paginate(20);
    }

    public function toggleCreating(): void
    {
        $this->creating = ! $this->creating;
    }

    public function createRider(): void
    {
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'vehicleType' => ['required', 'string', Rule::in(['motorcycle', 'scooter', 'bicycle', 'car', 'van'])],
            'plateNumber' => ['nullable', 'string', 'max:20'],
        ]);

        $name = trim($validated['name']);
        $email = $validated['email'];
        $plateNumber = trim((string) ($validated['plateNumber'] ?? ''));

        try {
            DB::transaction(function () use ($name, $email, $validated, $plateNumber): void {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $validated['password'],
                ]);

                // Riders are created by Hive Guard, so their email is trusted
                // and verified up front; there is no sign-up mail to wait on.
                $user->forceFill(['email_verified_at' => now()])->save();

                $user->assignRole('rider');

                DeliveryRider::create([
                    'user_id' => $user->id,
                    'vehicle_type' => $validated['vehicleType'],
                    'plate_number' => $plateNumber !== '' ? Str::upper($plateNumber) : null,
                    'status' => 'active',
                ]);
            });
        } catch (\Throwable $exception) {
            Flux::toast($exception->getMessage() ?: 'The rider account could not be created.', variant: 'danger');

            return;
        }

        $this->reset(['creating', 'name', 'email', 'password', 'vehicleType', 'plateNumber']);

        unset($this->riders);

        Flux::toast("{$name} can now take deliveries.", variant: 'success');
    }

    public function statusClasses(string $status): string
    {
        return match (true) {
            str_contains($status, 'active'), str_contains($status, 'available'), str_contains($status, 'online') => 'border-leaf/40 bg-leaf/10 text-leaf dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
            str_contains($status, 'pause'), str_contains($status, 'busy'), str_contains($status, 'leave') => 'border-[#D9AE55] bg-[#FFF1CE] text-[#6A4700] dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
            default => 'border-ink/20 bg-zinc-100 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-400',
        };
    }
};
?>

<div class="space-y-5">
    <x-ui.mobile-header :title="__('Riders')" :back="route('dashboard')">
        <x-slot:actions>
            <a href="{{ route('admin.deliveries') }}"
               class="grid size-9 place-items-center rounded-full border border-ink/30 bg-white dark:border-zinc-700 dark:bg-zinc-900"
               aria-label="{{ __('Open deliveries') }}"
               wire:navigate>
                <flux:icon name="truck" class="size-4" />
            </a>
        </x-slot:actions>
    </x-ui.mobile-header>

    <x-ui.return-button :href="route('dashboard')" />

    <div class="hidden lg:flex lg:items-end lg:justify-between lg:gap-4">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-honey-deep dark:text-honey">Hive Guard</p>
            <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight">Riders</h1>
            <p class="mt-2 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
                The riders who carry Bee Flights. Create an account here, then assign deliveries from the dispatch board.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.deliveries') }}" class="ui-btn ui-btn-ghost ui-btn-sm" wire:navigate>
                <flux:icon name="truck" class="size-4" />
                Deliveries
            </a>
            <button type="button" wire:click="toggleCreating" class="ui-btn ui-btn-sm">
                <flux:icon name="{{ $creating ? 'x-mark' : 'plus' }}" class="size-4" />
                {{ $creating ? 'Close' : 'Add rider' }}
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 lg:hidden">
        <button type="button" wire:click="toggleCreating" class="ui-btn ui-btn-sm">
            <flux:icon name="{{ $creating ? 'x-mark' : 'plus' }}" class="size-4" />
            {{ $creating ? 'Close' : 'Add rider' }}
        </button>

        <a href="{{ route('admin.deliveries') }}" class="ui-btn ui-btn-ghost ui-btn-sm" wire:navigate>
            <flux:icon name="truck" class="size-4" />
            Deliveries
        </a>
    </div>

    @if ($creating)
        <form wire:submit="createRider" class="ui-card bg-paper p-4 dark:bg-zinc-900 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-xl font-semibold">Add a rider</h2>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        They can sign in with this email and password right away. The account is verified automatically.
                    </p>
                </div>
                <button type="button"
                        wire:click="toggleCreating"
                        class="grid size-9 shrink-0 place-items-center rounded-full border border-ink/30 bg-white dark:border-zinc-700 dark:bg-zinc-950"
                        aria-label="{{ __('Close rider form') }}">
                    <flux:icon name="x-mark" class="size-4" />
                </button>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="ui-label">Full name</span>
                    <input type="text" wire:model="name" placeholder="Maya Reyes" autocomplete="name" class="ui-field mt-1.5">
                    @error('name')
                        <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </label>

                <label class="block">
                    <span class="ui-label">Email</span>
                    <input type="email" wire:model="email" placeholder="rider@delibee.test" autocomplete="email" class="ui-field mt-1.5">
                    @error('email')
                        <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </label>

                <label class="block">
                    <span class="ui-label">Password</span>
                    <input type="password" wire:model="password" placeholder="At least 8 characters" autocomplete="new-password" class="ui-field mt-1.5">
                    @error('password')
                        <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </label>

                <label class="block">
                    <span class="ui-label">Vehicle</span>
                    <select wire:model="vehicleType" class="ui-field mt-1.5">
                        <option value="motorcycle">Motorcycle</option>
                        <option value="scooter">Scooter</option>
                        <option value="bicycle">Bicycle</option>
                        <option value="car">Car</option>
                        <option value="van">Van</option>
                    </select>
                    @error('vehicleType')
                        <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </label>

                <label class="block sm:col-span-2">
                    <span class="ui-label">Plate number <span class="font-normal text-zinc-500 dark:text-zinc-400">(optional)</span></span>
                    <input type="text" wire:model="plateNumber" placeholder="ABC 1234" class="ui-field mt-1.5 uppercase">
                    @error('plateNumber')
                        <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </label>
            </div>

            <button type="submit" wire:loading.attr="disabled" class="ui-btn mt-4">
                <flux:icon name="plus" class="size-4" />
                <span wire:loading.remove wire:target="createRider">Create rider</span>
                <span wire:loading wire:target="createRider">Creating…</span>
            </button>
        </form>
    @endif

    @if ($this->riders()->isEmpty())
        <x-ui.empty-state
            title="No riders in the hive"
            description="Create the first rider account so deliveries can leave the nest."
            icon="users">
            <button type="button" wire:click="toggleCreating" class="ui-btn">Add a rider</button>
        </x-ui.empty-state>
    @else
        <ul class="space-y-3">
            @foreach ($this->riders() as $rider)
                @php
                    $riderName = $rider->user?->name ?? 'Unknown rider';
                    $status = Str::lower((string) $rider->status);
                @endphp

                <li class="ui-card bg-paper p-4 dark:bg-zinc-900">
                    <div class="flex items-start gap-3">
                        <span class="clip-hex grid size-11 shrink-0 place-items-center bg-honey font-display text-sm font-bold text-ink">
                            {{ Str::upper(Str::substr($riderName, 0, 1)) }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-display text-lg font-semibold">{{ $riderName }}</p>
                                <span class="rounded-full border px-2.5 py-1 text-[11px] font-semibold {{ $this->statusClasses($status) }}">
                                    {{ $rider->status ? Str::headline((string) $rider->status) : 'Pending' }}
                                </span>
                            </div>

                            <p class="mt-0.5 truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $rider->user?->email ?? 'No email on file' }}</p>

                            <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                                <span class="inline-flex items-center gap-1 rounded-full border border-ink/20 bg-white/70 px-2 py-0.5 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                    <flux:icon name="truck" class="size-3" />
                                    {{ $rider->vehicle_type ? Str::headline($rider->vehicle_type) : 'No vehicle' }}
                                </span>

                                @if ($rider->plate_number)
                                    <span class="rounded-full border border-ink/20 bg-white/70 px-2 py-0.5 font-mono text-zinc-600 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                        {{ $rider->plate_number }}
                                    </span>
                                @endif

                                <span class="rounded-full border border-ink/20 bg-white/70 px-2 py-0.5 text-zinc-600 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300">
                                    {{ $rider->deliveries_count }} {{ Str::plural('delivery', $rider->deliveries_count) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="mt-5">{{ $this->riders()->links() }}</div>
    @endif
</div>
