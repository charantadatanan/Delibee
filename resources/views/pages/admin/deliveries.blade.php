<?php

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\DeliveryRider;
use App\Models\Order;
use App\Services\DeliveryService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Hive Guard — Deliveries')] class extends Component
{
    use WithPagination;

    public string $statusFilter = 'all';

    public bool $unassignedOnly = false;

    public bool $creating = false;

    public string $orderToCreate = '';

    /**
     * The rider chosen for each delivery card, keyed by delivery id.
     *
     * @var array<int, string>
     */
    public array $riderSelections = [];

    #[Computed]
    public function deliveries()
    {
        return Delivery::query()
            ->with(['order.user', 'order.business', 'rider.user'])
            ->when(
                $this->statusFilter !== 'all',
                fn ($query) => $query->where('status', $this->statusFilter),
            )
            ->when($this->unassignedOnly, fn ($query) => $query->whereNull('rider_id'))
            ->latest('created_at')
            ->paginate(20);
    }

    #[Computed]
    public function activeRiders()
    {
        return DeliveryRider::query()
            ->with('user')
            ->where('status', 'active')
            ->get()
            ->sortBy(fn (DeliveryRider $rider): string => $rider->user?->name ?? '')
            ->values();
    }

    #[Computed]
    public function eligibleOrders()
    {
        return Order::query()
            ->with('user')
            ->doesntHave('delivery')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->latest('created_at')
            ->limit(50)
            ->get();
    }

    public function setStatusFilter(string $filter): void
    {
        $this->statusFilter = $filter;
        $this->resetPage();
    }

    public function toggleUnassigned(): void
    {
        $this->unassignedOnly = ! $this->unassignedOnly;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->statusFilter = 'all';
        $this->unassignedOnly = false;
        $this->resetPage();
    }

    public function toggleCreating(): void
    {
        $this->creating = ! $this->creating;
    }

    public function createDelivery(): void
    {
        $validated = $this->validate([
            'orderToCreate' => ['required', 'integer', 'exists:orders,id'],
        ]);

        $order = Order::query()->findOrFail((int) $validated['orderToCreate']);

        if ($order->delivery()->exists()) {
            Flux::toast("{$order->number} already has a delivery.", variant: 'danger');

            return;
        }

        try {
            app(DeliveryService::class)->createForOrder($order);
        } catch (\Throwable $exception) {
            Flux::toast($exception->getMessage() ?: 'The delivery could not be created.', variant: 'danger');

            return;
        }

        $this->reset(['orderToCreate', 'creating']);

        unset($this->deliveries, $this->eligibleOrders);

        Flux::toast("Delivery created for {$order->number}.", variant: 'success');
    }

    public function assign(int $deliveryId): void
    {
        $delivery = Delivery::query()->with('order')->findOrFail($deliveryId);
        $riderId = (int) ($this->riderSelections[$deliveryId] ?? 0);

        if ($riderId === 0) {
            Flux::toast('Choose a rider before assigning.', variant: 'danger');

            return;
        }

        $rider = DeliveryRider::query()
            ->with('user')
            ->where('status', 'active')
            ->findOrFail($riderId);

        try {
            app(DeliveryService::class)->assign($delivery, $rider, auth()->user());
        } catch (\Throwable $exception) {
            Flux::toast($exception->getMessage() ?: 'The rider could not be assigned.', variant: 'danger');

            return;
        }

        $orderNumber = $delivery->order?->number ?? "delivery #{$delivery->id}";

        unset($this->riderSelections[$deliveryId], $this->deliveries, $this->activeRiders);

        Flux::toast(($rider->user?->name ?? 'Rider')." assigned to {$orderNumber}.", variant: 'success');
    }

    public function statusClasses(DeliveryStatus $status): string
    {
        $value = $status->value;

        return match (true) {
            str_contains($value, 'deliver') => 'border-[#7BA663] bg-[#E4F2DA] text-[#315D22] dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
            str_contains($value, 'fail'), str_contains($value, 'cancel') => 'border-[#C99A9A] bg-[#F6E7E7] text-[#7A2E2E] dark:border-red-900 dark:bg-red-950/40 dark:text-red-300',
            str_contains($value, 'transit'), str_contains($value, 'pick'), str_contains($value, 'way') => 'border-[#8FB4D9] bg-[#E4EFFB] text-[#1C4E8A] dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300',
            default => 'border-[#D9AE55] bg-[#FFF1CE] text-[#6A4700] dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300',
        };
    }

    public function statusDot(DeliveryStatus $status): string
    {
        $value = $status->value;

        return match (true) {
            str_contains($value, 'deliver') => 'bg-[#4E7A39]',
            str_contains($value, 'fail'), str_contains($value, 'cancel') => 'bg-[#9A4B4B]',
            str_contains($value, 'transit'), str_contains($value, 'pick'), str_contains($value, 'way') => 'bg-[#3C6EA5]',
            default => 'bg-[#B77C00]',
        };
    }
};
?>

<div class="space-y-5">
    <x-ui.mobile-header :title="__('Deliveries')" :back="route('dashboard')">
        <x-slot:actions>
            <a href="{{ route('admin.riders') }}"
               class="grid size-9 place-items-center rounded-full border border-ink/30 bg-white dark:border-zinc-700 dark:bg-zinc-900"
               aria-label="{{ __('Manage riders') }}"
               wire:navigate>
                <flux:icon name="users" class="size-4" />
            </a>
        </x-slot:actions>
    </x-ui.mobile-header>

    <x-ui.return-button :href="route('dashboard')" />

    <div class="hidden lg:flex lg:items-end lg:justify-between lg:gap-4">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-honey-deep dark:text-honey">Hive Guard</p>
            <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight">Deliveries</h1>
            <p class="mt-2 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
                Dispatch every Bee Flight. Create a delivery for an order, then put an active rider on it.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.riders') }}" class="ui-btn ui-btn-ghost ui-btn-sm" wire:navigate>
                <flux:icon name="users" class="size-4" />
                Manage riders
            </a>
            <button type="button" wire:click="toggleCreating" class="ui-btn ui-btn-sm">
                <flux:icon name="{{ $creating ? 'x-mark' : 'plus' }}" class="size-4" />
                {{ $creating ? 'Close' : 'New delivery' }}
            </button>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 lg:hidden">
        <button type="button" wire:click="toggleCreating" class="ui-btn ui-btn-sm">
            <flux:icon name="{{ $creating ? 'x-mark' : 'plus' }}" class="size-4" />
            {{ $creating ? 'Close' : 'New delivery' }}
        </button>

        <a href="{{ route('admin.riders') }}" class="ui-btn ui-btn-ghost ui-btn-sm" wire:navigate>
            <flux:icon name="users" class="size-4" />
            Riders
        </a>
    </div>

    @if ($creating)
        <section class="ui-card bg-paper p-4 dark:bg-zinc-900 sm:p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="font-display text-xl font-semibold">Start a delivery</h2>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        Pick an order that does not have a delivery yet. A tracking code is issued automatically.
                    </p>
                </div>
                <button type="button"
                        wire:click="toggleCreating"
                        class="grid size-9 shrink-0 place-items-center rounded-full border border-ink/30 bg-white dark:border-zinc-700 dark:bg-zinc-950"
                        aria-label="{{ __('Close delivery form') }}">
                    <flux:icon name="x-mark" class="size-4" />
                </button>
            </div>

            @if ($this->eligibleOrders()->isEmpty())
                <p class="mt-4 rounded-xl border border-dashed border-comb bg-white/50 px-4 py-3 text-sm text-zinc-600 dark:border-zinc-700 dark:bg-zinc-950/50 dark:text-zinc-400">
                    Every open order already has a delivery.
                    <a href="{{ route('admin.orders') }}" class="font-semibold text-honey-deep underline-offset-4 hover:underline dark:text-honey" wire:navigate>
                        Review orders
                    </a>
                </p>
            @else
                <form wire:submit="createDelivery" class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="block min-w-0 flex-1">
                        <span class="ui-label">Order</span>
                        <select wire:model="orderToCreate" class="ui-field mt-1.5">
                            <option value="">Choose an order</option>
                            @foreach ($this->eligibleOrders() as $order)
                                <option value="{{ $order->id }}">
                                    #{{ $order->number }} — {{ $order->user?->name ?? 'Customer' }} — {{ $order->status->label() }}
                                </option>
                            @endforeach
                        </select>
                        @error('orderToCreate')
                            <p class="mt-1 text-xs font-medium text-red-700 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </label>

                    <button type="submit" wire:loading.attr="disabled" class="ui-btn">
                        <flux:icon name="plus" class="size-4" />
                        Create delivery
                    </button>
                </form>
            @endif
        </section>
    @endif

    <div class="no-scrollbar -mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:px-0" role="group" aria-label="{{ __('Filter deliveries by status') }}">
        <button type="button"
                wire:click="setStatusFilter('all')"
                aria-pressed="{{ $statusFilter === 'all' ? 'true' : 'false' }}"
                class="min-h-9 shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $statusFilter === 'all' ? 'border-ink bg-honey text-ink' : 'border-ink/40 bg-white text-zinc-600 hover:border-ink dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
            All
        </button>

        @foreach (DeliveryStatus::cases() as $status)
            <button type="button"
                    wire:click="setStatusFilter('{{ $status->value }}')"
                    aria-pressed="{{ $statusFilter === $status->value ? 'true' : 'false' }}"
                    class="min-h-9 shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $statusFilter === $status->value ? 'border-ink bg-honey text-ink' : 'border-ink/40 bg-white text-zinc-600 hover:border-ink dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
                {{ $status->label() }}
            </button>
        @endforeach

        <span class="mx-1 w-px shrink-0 self-stretch bg-ink/15 dark:bg-zinc-700" aria-hidden="true"></span>

        <button type="button"
                wire:click="toggleUnassigned"
                aria-pressed="{{ $unassignedOnly ? 'true' : 'false' }}"
                class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $unassignedOnly ? 'border-ink bg-honey text-ink' : 'border-ink/40 bg-white text-zinc-600 hover:border-ink dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300' }}">
            <flux:icon name="user-minus" class="size-3.5" />
            Unassigned
        </button>
    </div>

    @if ($this->deliveries()->isEmpty())
        <x-ui.empty-state
            title="No deliveries on the board"
            description="Create a delivery for an order, or clear the filters to see the whole hive."
            icon="truck">
            @if ($statusFilter !== 'all' || $unassignedOnly)
                <button type="button" wire:click="clearFilters" class="ui-btn">Clear filters</button>
            @else
                <button type="button" wire:click="toggleCreating" class="ui-btn">Create a delivery</button>
            @endif
        </x-ui.empty-state>
    @else
        <ul class="space-y-3">
            @foreach ($this->deliveries() as $delivery)
                @php
                    $order = $delivery->order;
                    $rider = $delivery->rider;
                    $fee = (int) ($delivery->fee_minor ?? 0);
                    $currency = $delivery->currency ?: ($order?->currency ?? 'PHP');
                    $canAssign = in_array($delivery->status, [DeliveryStatus::Pending, DeliveryStatus::Assigned], true);
                @endphp

                <li class="ui-card bg-paper p-4 dark:bg-zinc-900">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($order)
                                    <a href="{{ route('orders.show', $order) }}"
                                       class="font-display text-lg font-semibold transition-colors hover:text-honey-deep dark:hover:text-honey"
                                       wire:navigate>
                                        {{ $order->number }}
                                    </a>
                                @else
                                    <span class="font-display text-lg font-semibold">Order #{{ $delivery->order_id }}</span>
                                @endif

                                <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold {{ $this->statusClasses($delivery->status) }}">
                                    <span class="size-1.5 rounded-full {{ $this->statusDot($delivery->status) }}" aria-hidden="true"></span>
                                    {{ $delivery->status->label() }}
                                </span>

                                @if (! $delivery->rider_id)
                                    <span class="rounded-full border border-[#D9AE55] bg-[#FFF1CE] px-2.5 py-1 text-[11px] font-semibold text-[#6A4700] dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300">
                                        Unassigned
                                    </span>
                                @endif
                            </div>

                            <p class="mt-1 text-sm font-medium">{{ $order?->user?->name ?? 'Unknown customer' }}</p>
                            <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                {{ $order?->business?->name ?? 'Unknown business' }}
                                @if ($order?->user?->email)
                                    · {{ $order->user->email }}
                                @endif
                            </p>
                        </div>

                        <div class="text-end">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Fee</p>
                            <p class="ui-price text-lg">{{ Money::format($fee, $currency) }}</p>
                            <p class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ $delivery->created_at?->format('M j, Y') }}</p>
                        </div>
                    </div>

                    <div class="mt-3 grid gap-3 rounded-xl border border-ink/10 bg-white/60 p-3 dark:border-zinc-800 dark:bg-zinc-950/50 sm:grid-cols-2">
                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Tracking</p>
                            <p class="mt-0.5 flex items-center gap-1.5 truncate text-xs font-semibold">
                                <flux:icon name="qr-code" class="size-3.5 shrink-0 text-honey-deep dark:text-honey" />
                                {{ $delivery->tracking_code ?: 'Not generated yet' }}
                            </p>
                        </div>

                        <div class="min-w-0">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Rider</p>
                            @if ($rider)
                                <p class="mt-0.5 truncate text-xs font-semibold">
                                    {{ $rider->user?->name ?? 'Unknown rider' }}
                                    <span class="font-normal text-zinc-500 dark:text-zinc-400">
                                        · {{ $rider->vehicle_type ? Str::headline($rider->vehicle_type) : 'Vehicle unknown' }}
                                        @if ($rider->plate_number)
                                            · {{ $rider->plate_number }}
                                        @endif
                                    </span>
                                </p>
                            @else
                                <p class="mt-0.5 text-xs font-semibold text-honey-deep dark:text-honey">Waiting for a rider</p>
                            @endif
                        </div>
                    </div>

                    @if ($canAssign)
                        @if ($this->activeRiders()->isEmpty())
                            <p class="mt-3 border-t border-ink/10 pt-3 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                                No active riders yet.
                                <a href="{{ route('admin.riders') }}" class="font-semibold text-honey-deep underline-offset-4 hover:underline dark:text-honey" wire:navigate>
                                    Add a rider
                                </a>
                                before assigning this delivery.
                            </p>
                        @else
                            <div class="mt-3 flex flex-wrap items-end gap-2 border-t border-ink/10 pt-3 dark:border-zinc-800">
                                <label class="block min-w-0 flex-1">
                                    <span class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">
                                        {{ $rider ? 'Reassign rider' : 'Assign rider' }}
                                    </span>
                                    <select wire:model="riderSelections.{{ $delivery->id }}" class="ui-field mt-1 min-h-9 py-1.5 text-xs">
                                        <option value="">Choose a rider</option>
                                        @foreach ($this->activeRiders() as $activeRider)
                                            <option value="{{ $activeRider->id }}">
                                                {{ $activeRider->user?->name ?? 'Unknown rider' }}{{ $activeRider->plate_number ? ' · '.$activeRider->plate_number : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>

                                <button type="button"
                                        wire:click="assign({{ $delivery->id }})"
                                        wire:loading.attr="disabled"
                                        class="ui-btn ui-btn-sm">
                                    {{ $rider ? 'Reassign' : 'Assign' }}
                                </button>
                            </div>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-5">{{ $this->deliveries()->links() }}</div>
    @endif
</div>
