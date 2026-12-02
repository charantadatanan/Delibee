<?php

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryRider;
use App\Services\DeliveryService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('My Deliveries')] class extends Component
{
    use WithPagination;

    /**
     * Optional notes written by the rider, keyed by delivery id.
     *
     * @var array<int, string>
     */
    public array $notes = [];

    #[Computed]
    public function rider(): ?DeliveryRider
    {
        return auth()->user()->deliveryRider;
    }

    #[Computed]
    public function deliveries()
    {
        $rider = $this->rider();

        if ($rider === null) {
            return new LengthAwarePaginator([], 0, 20);
        }

        return $rider->deliveries()
            ->with(['order.user', 'order.business', 'order.items', 'events'])
            ->orderByDesc('updated_at')
            ->paginate(20);
    }

    /**
     * Unassigned deliveries any active rider may take.
     */
    #[Computed]
    public function availableDeliveries()
    {
        $rider = $this->rider();

        if ($rider === null) {
            return new LengthAwarePaginator([], 0, 10);
        }

        return Delivery::query()
            ->where('status', DeliveryStatus::Pending)
            ->whereNull('rider_id')
            ->with(['order.user', 'order.business', 'order.items'])
            ->orderBy('created_at')
            ->paginate(10, ['*'], 'availablePage');
    }

    public function claimDelivery(int $deliveryId): void
    {
        $rider = $this->rider();

        if ($rider === null) {
            abort(403);
        }

        $delivery = Delivery::query()->whereKey($deliveryId)->first();

        if ($delivery === null) {
            abort(404);
        }

        try {
            app(DeliveryService::class)->claim($delivery, $rider, auth()->user());
        } catch (\Throwable $exception) {
            Flux::toast(
                $exception->getMessage() ?: 'This delivery could not be claimed.',
                variant: 'danger',
            );

            return;
        }

        unset($this->availableDeliveries, $this->deliveries);

        Flux::toast('Delivery claimed. It is now in your saddlebag.', variant: 'success');
    }

    public function nextFor(Delivery $delivery): ?DeliveryStatus
    {
        return app(DeliveryService::class)->nextStatus($delivery);
    }

    public function advanceDelivery(int $deliveryId): void
    {
        $delivery = $this->findDelivery($deliveryId);
        $next = app(DeliveryService::class)->nextStatus($delivery);

        if ($next === null) {
            Flux::toast('This delivery has no next step.', variant: 'danger');

            return;
        }

        $this->advanceTo($delivery, $next);
    }

    public function failDelivery(int $deliveryId): void
    {
        $delivery = $this->findDelivery($deliveryId);

        if (! $delivery->status->canTransitionTo(DeliveryStatus::Failed)) {
            Flux::toast('This delivery can no longer be marked failed.', variant: 'danger');

            return;
        }

        $this->advanceTo($delivery, DeliveryStatus::Failed);
    }

    public function cancelDelivery(int $deliveryId): void
    {
        $delivery = $this->findDelivery($deliveryId);

        if (! $delivery->status->canTransitionTo(DeliveryStatus::Cancelled)) {
            Flux::toast('This delivery can no longer be cancelled.', variant: 'danger');

            return;
        }

        $this->advanceTo($delivery, DeliveryStatus::Cancelled);
    }

    public function canFail(Delivery $delivery): bool
    {
        return $delivery->status->canTransitionTo(DeliveryStatus::Failed);
    }

    public function canCancel(Delivery $delivery): bool
    {
        return $delivery->status->canTransitionTo(DeliveryStatus::Cancelled);
    }

    public function eventLabel(mixed $status): string
    {
        if ($status instanceof DeliveryStatus) {
            return $status->label();
        }

        return DeliveryStatus::tryFrom((string) $status)?->label() ?? 'Update';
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

    private function advanceTo(Delivery $delivery, DeliveryStatus $status): void
    {
        $note = trim((string) ($this->notes[$delivery->id] ?? ''));
        $note = $note === '' ? null : $note;

        try {
            app(DeliveryService::class)->advance($delivery, $status, auth()->user(), $note);
        } catch (\Throwable $exception) {
            Flux::toast($exception->getMessage() ?: 'The delivery could not be updated.', variant: 'danger');

            return;
        }

        unset($this->notes[$delivery->id], $this->deliveries);

        Flux::toast("Delivery marked {$status->label()}.", variant: 'success');
    }

    /**
     * Only this rider's deliveries can be found, so a forged id cannot touch
     * another rider's route.
     */
    private function findDelivery(int $deliveryId): Delivery
    {
        $rider = $this->rider();

        if ($rider === null) {
            abort(403);
        }

        $delivery = $rider->deliveries()->find($deliveryId);

        if ($delivery === null) {
            abort(403);
        }

        return $delivery;
    }
};
?>

<div class="space-y-5">
    <x-ui.mobile-header :title="__('My Deliveries')" :back="route('dashboard')">
        <x-slot:actions>
            <span class="rounded-full border border-ink/30 bg-white px-2 py-1 text-[9px] font-semibold dark:border-zinc-700 dark:bg-zinc-900">
                {{ $this->deliveries()->total() }}
            </span>
        </x-slot:actions>
    </x-ui.mobile-header>

    <x-ui.return-button :href="route('dashboard')" />

    <div class="hidden lg:flex lg:items-end lg:justify-between lg:gap-4">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-honey-deep dark:text-honey">Rider desk</p>
            <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight">My Deliveries</h1>
            <p class="mt-2 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
                Your assigned Bee Flights. Move each delivery along its route and leave a note when something goes wrong.
            </p>
        </div>

        @if ($this->rider())
            <div class="flex items-center gap-3 rounded-2xl border border-ink/15 bg-white/70 px-4 py-2.5 dark:border-zinc-800 dark:bg-zinc-900">
                <span class="clip-hex grid size-10 place-items-center bg-honey font-display text-sm font-bold text-ink">
                    {{ Str::upper(Str::substr(auth()->user()->name, 0, 1)) }}
                </span>
                <div>
                    <p class="text-sm font-semibold">{{ auth()->user()->name }}</p>
                    <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                        {{ $this->rider()->vehicle_type ? Str::headline($this->rider()->vehicle_type) : 'Rider' }}
                        @if ($this->rider()->plate_number)
                            · {{ $this->rider()->plate_number }}
                        @endif
                    </p>
                </div>
            </div>
        @endif
    </div>

    @if ($this->rider() && $this->availableDeliveries()->isNotEmpty())
        <section class="ui-card-honey p-4 sm:p-5" aria-label="Available deliveries">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-zinc-600">Dispatch pool</p>
                    <h2 class="mt-0.5 font-display text-2xl font-semibold">Available to take</h2>
                    <p class="mt-1 text-xs text-zinc-700">
                        Unassigned Bee Flights. Take as many as you can carry — each one moves to your saddlebag.
                    </p>
                </div>
                <span class="ui-chip">{{ $this->availableDeliveries()->total() }} open</span>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($this->availableDeliveries() as $available)
                    @php
                        $availableOrder = $available->order;
                        $availableAddress = $availableOrder?->shipping_address ?? [];
                        $availableFee = (int) ($available->fee_minor ?? 0);
                        $availableCurrency = $available->currency ?: ($availableOrder?->currency ?? 'PHP');
                    @endphp

                    <article class="rounded-xl border border-ink/40 bg-white/70 p-3 dark:border-zinc-700 dark:bg-zinc-950">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate font-display text-base font-semibold">
                                    {{ $availableOrder?->number ? '#'.$availableOrder->number : 'Delivery #'.$available->id }}
                                </p>
                                <p class="mt-0.5 truncate text-xs text-zinc-600 dark:text-zinc-400">
                                    {{ $availableOrder?->business?->name ?? 'Marketplace seller' }}
                                    · {{ $availableOrder?->items->count() ?? 0 }} {{ Str::plural('item', $availableOrder?->items->count() ?? 0) }}
                                </p>
                            </div>
                            <p class="ui-price shrink-0 text-sm">{{ Money::format($availableFee, $availableCurrency) }}</p>
                        </div>

                        <p class="mt-2 flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-400">
                            <flux:icon name="map-pin" class="size-3.5 shrink-0" />
                            <span class="truncate">
                                {{ $availableAddress['city'] ?? 'Address at pickup' }}
                                @if (! empty($availableAddress['postal_code']))
                                    {{ $availableAddress['postal_code'] }}
                                @endif
                            </span>
                        </p>

                        <button type="button"
                                wire:click="claimDelivery({{ $available->id }})"
                                wire:confirm="Take this delivery?"
                                wire:loading.attr="disabled"
                                class="ui-btn ui-btn-sm mt-3">
                            <flux:icon name="hand-raised" class="size-4" />
                            Take delivery
                        </button>
                    </article>
                @endforeach
            </div>

            <div class="mt-4">{{ $this->availableDeliveries()->links() }}</div>
        </section>
    @endif

    @if ($this->rider() === null)
        <x-ui.empty-state
            title="Rider profile not found"
            description="An admin needs to set up your rider account before deliveries can be assigned to you."
            icon="identification">
            <a href="{{ route('dashboard') }}" class="ui-btn" wire:navigate>Back to dashboard</a>
        </x-ui.empty-state>
    @elseif ($this->deliveries()->isEmpty())
        <x-ui.empty-state
            title="No deliveries in your saddlebag"
            description="Dispatch will assign Bee Flights to you here as soon as they are ready."
            icon="truck">
            <a href="{{ route('marketplace') }}" class="ui-btn" wire:navigate>Browse the marketplace</a>
        </x-ui.empty-state>
    @else
        <ul class="space-y-4">
            @foreach ($this->deliveries() as $delivery)
                @php
                    $order = $delivery->order;
                    $address = $order?->shipping_address ?? [];
                    $fee = (int) ($delivery->fee_minor ?? 0);
                    $currency = $delivery->currency ?: ($order?->currency ?? 'PHP');
                    $itemCount = $order?->items->count() ?? 0;
                    $next = $delivery->status->isTerminal() ? null : $this->nextFor($delivery);
                @endphp

                <li class="ui-card bg-paper p-4 dark:bg-zinc-900 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display text-lg font-semibold">
                                    {{ $order?->number ? '#'.$order->number : 'Delivery #'.$delivery->id }}
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold {{ $this->statusClasses($delivery->status) }}">
                                    <span class="size-1.5 rounded-full {{ $this->statusDot($delivery->status) }}" aria-hidden="true"></span>
                                    {{ $delivery->status->label() }}
                                </span>
                            </div>

                            <p class="mt-1 text-sm font-medium">{{ $order?->user?->name ?? 'Customer details unavailable' }}</p>
                            <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                {{ $order?->business?->name ?? 'Marketplace seller' }}
                                · {{ $itemCount }} {{ Str::plural('item', $itemCount) }}
                            </p>
                        </div>

                        <div class="text-end">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Delivery fee</p>
                            <p class="ui-price text-lg">{{ Money::format($fee, $currency) }}</p>
                        </div>
                    </div>

                    @if ($order?->shipping_address)
                        <div class="mt-3 flex items-start gap-2 rounded-xl border border-ink/10 bg-white/60 p-3 dark:border-zinc-800 dark:bg-zinc-950/50">
                            <flux:icon name="map-pin" class="mt-0.5 size-4 shrink-0 text-honey-deep dark:text-honey" />
                            <div class="min-w-0 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300">
                                @if (! empty($address['name']))
                                    <p class="font-semibold text-ink dark:text-zinc-100">{{ $address['name'] }}</p>
                                @endif
                                @if (! empty($address['line1']))
                                    <p>{{ $address['line1'] }}</p>
                                @endif
                                @if (! empty($address['city']) || ! empty($address['postal_code']))
                                    <p>{{ $address['city'] ?? '' }} {{ $address['postal_code'] ?? '' }}</p>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-start">
                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Timeline</p>

                            <ol class="mt-2 space-y-0">
                                @forelse ($delivery->events->sortBy('created_at') as $event)
                                    <li class="relative flex gap-2.5 pb-3 last:pb-0">
                                        @unless ($loop->last)
                                            <span class="absolute start-[7px] top-4 bottom-0 w-px bg-honey-deep/30 dark:bg-zinc-700" aria-hidden="true"></span>
                                        @endunless

                                        <span class="relative z-10 mt-0.5 size-3.5 shrink-0 rounded-full border-2 border-honey-deep/70 bg-honey" aria-hidden="true"></span>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                                                <p class="text-xs font-semibold">{{ $this->eventLabel($event->status) }}</p>
                                                <p class="text-[10px] text-zinc-500 dark:text-zinc-400">{{ $event->created_at?->format('M j · g:i a') }}</p>
                                            </div>
                                            @if ($event->note)
                                                <p class="mt-0.5 text-[11px] text-zinc-600 dark:text-zinc-400">{{ $event->note }}</p>
                                            @endif
                                        </div>
                                    </li>
                                @empty
                                    <li class="flex gap-2.5">
                                        <span class="mt-0.5 size-3.5 shrink-0 rounded-full border-2 border-honey-deep/70 bg-honey" aria-hidden="true"></span>
                                        <div>
                                            <p class="text-xs font-semibold">{{ $delivery->status->label() }}</p>
                                            <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">No timeline updates yet.</p>
                                        </div>
                                    </li>
                                @endforelse
                            </ol>
                        </div>

                        <div class="min-w-0 text-xs sm:text-end">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Tracking</p>
                            <p class="mt-0.5 flex items-center gap-1.5 font-semibold sm:justify-end">
                                <flux:icon name="qr-code" class="size-3.5 text-honey-deep dark:text-honey" />
                                {{ $delivery->tracking_code ?: 'Not issued' }}
                            </p>
                            @if ($delivery->pickup_at)
                                <p class="mt-1 text-[10px] text-zinc-500 dark:text-zinc-400">Pickup {{ $delivery->pickup_at->format('M j · g:i a') }}</p>
                            @endif
                        </div>
                    </div>

                    @if ($delivery->status->isTerminal())
                        <div class="mt-4 flex items-center gap-2 rounded-xl border border-ink/10 bg-white/60 px-3 py-2.5 text-xs font-medium text-zinc-600 dark:border-zinc-800 dark:bg-zinc-950/50 dark:text-zinc-300">
                            <flux:icon name="check-badge" class="size-4 text-leaf dark:text-emerald-300" />
                            This delivery is closed. No further steps are needed.
                        </div>
                    @else
                        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-ink/10 pt-3 dark:border-zinc-800">
                            @if ($next)
                                <button type="button"
                                        wire:click="advanceDelivery({{ $delivery->id }})"
                                        wire:confirm="Mark this delivery as {{ $next->label() }}?"
                                        wire:loading.attr="disabled"
                                        class="ui-btn ui-btn-sm">
                                    <flux:icon name="truck" class="size-4" />
                                    Mark {{ $next->label() }}
                                </button>
                            @else
                                <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Waiting for dispatch.</span>
                            @endif

                            @if ($delivery->delivered_at)
                                <span class="text-[11px] text-zinc-500 dark:text-zinc-400">Delivered {{ $delivery->delivered_at->format('M j · g:i a') }}</span>
                            @endif
                        </div>

                        @if ($this->canFail($delivery) || $this->canCancel($delivery))
                            <details class="mt-3 rounded-xl border border-ink/15 bg-white/60 p-3 dark:border-zinc-800 dark:bg-zinc-950/60">
                                <summary class="inline-flex min-h-9 cursor-pointer list-none items-center gap-1.5 rounded-full border border-ink/30 bg-white px-3.5 text-xs font-semibold text-ink marker:content-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                                    <flux:icon name="exclamation-triangle" class="size-3.5" />
                                    Something went wrong?
                                </summary>

                                <label class="mt-3 block">
                                    <span class="ui-label">Note <span class="font-normal text-zinc-500 dark:text-zinc-400">(optional)</span></span>
                                    <textarea wire:model="notes.{{ $delivery->id }}"
                                              rows="2"
                                              class="ui-field mt-1.5 text-xs"
                                              placeholder="Tell dispatch what happened."></textarea>
                                </label>

                                <div class="mt-2 flex flex-wrap gap-2">
                                    @if ($this->canFail($delivery))
                                        <button type="button"
                                                wire:click="failDelivery({{ $delivery->id }})"
                                                wire:confirm="Report this delivery as failed?"
                                                wire:loading.attr="disabled"
                                                class="rounded-full border border-red-300 bg-red-50 px-3.5 py-1.5 text-xs font-semibold text-red-700 transition hover:bg-red-100 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                                            Report failed
                                        </button>
                                    @endif

                                    @if ($this->canCancel($delivery))
                                        <button type="button"
                                                wire:click="cancelDelivery({{ $delivery->id }})"
                                                wire:confirm="Cancel this delivery?"
                                                wire:loading.attr="disabled"
                                                class="rounded-full border border-ink/30 bg-white px-3.5 py-1.5 text-xs font-semibold text-zinc-600 transition hover:border-ink dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">
                                            Cancel delivery
                                        </button>
                                    @endif
                                </div>
                            </details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>

        <div class="mt-5">{{ $this->deliveries()->links() }}</div>
    @endif
</div>
