<?php

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Order;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Delivery Tracking')] class extends Component
{
    public Order $order;

    public function mount(Order $order): void
    {
        $this->authorize('view', $order);

        $this->order = $order->load([
            'business',
            'items',
            'delivery.rider.user',
            'delivery.events',
        ]);
    }

    #[Computed]
    public function delivery(): ?Delivery
    {
        return $this->order->delivery;
    }

    #[Computed]
    public function timeline()
    {
        return $this->delivery()?->events?->sortBy('created_at') ?? collect();
    }

    public function eventLabel(mixed $status): string
    {
        if ($status instanceof DeliveryStatus) {
            return $status->label();
        }

        return DeliveryStatus::tryFrom((string) $status)?->label() ?? 'Update';
    }

    public function vehicleLabel(): ?string
    {
        $vehicle = $this->delivery()?->rider?->vehicle_type;

        if ($vehicle === null || $vehicle === '') {
            return null;
        }

        if ($vehicle instanceof \BackedEnum) {
            return Str::headline((string) $vehicle->value);
        }

        return Str::headline((string) $vehicle);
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
    <x-ui.mobile-header :title="__('Delivery Tracking')" :back="route('orders.show', $order)">
        <x-slot:actions>
            <span class="rounded-full border border-ink/30 bg-white px-2 py-1 text-[9px] font-semibold dark:border-zinc-700 dark:bg-zinc-900">
                {{ $order->number }}
            </span>
        </x-slot:actions>
    </x-ui.mobile-header>

    <x-ui.return-button :href="route('orders.show', $order)" />

    <div class="hidden lg:flex lg:items-start lg:justify-between lg:gap-6">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-honey-deep dark:text-honey">Bee Flight</p>
            <h1 class="mt-1 font-display text-4xl font-semibold tracking-tight">Delivery Tracking</h1>
            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                Order {{ $order->number }} · {{ $order->business?->name ?? 'Marketplace seller' }}
            </p>
        </div>

        @if ($this->delivery())
            <span class="mt-2 inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold {{ $this->statusClasses($this->delivery()->status) }}">
                <span class="size-1.5 rounded-full {{ $this->statusDot($this->delivery()->status) }}" aria-hidden="true"></span>
                {{ $this->delivery()->status->label() }}
            </span>
        @endif
    </div>

    @if ($this->delivery() === null)
        <x-ui.empty-state
            title="No delivery booked yet"
            description="When {{ $order->business?->name ?? 'the seller' }} hands this order to a rider, live tracking will appear here."
            icon="truck">
            <a href="{{ route('orders.show', $order) }}" class="ui-btn" wire:navigate>Back to order</a>
        </x-ui.empty-state>
    @else
        @php($delivery = $this->delivery())

        <section class="ui-card-honey p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.14em] text-zinc-700 dark:text-zinc-200">Delivery status</p>
                    <p class="mt-1 font-display text-2xl font-semibold">{{ $delivery->status->label() }}</p>

                    @if ($delivery->tracking_code)
                        <p class="mt-1.5 inline-flex items-center gap-1.5 rounded-full border border-ink/30 bg-white/70 px-2.5 py-1 text-xs font-semibold text-ink dark:border-zinc-700 dark:bg-zinc-950/60 dark:text-zinc-100">
                            <flux:icon name="qr-code" class="size-3.5" />
                            {{ $delivery->tracking_code }}
                        </p>
                    @else
                        <p class="mt-1.5 text-xs text-zinc-700 dark:text-zinc-200">Tracking code will be issued with the rider assignment.</p>
                    @endif
                </div>

                <span class="clip-hex grid size-14 place-items-center bg-white/80 dark:bg-zinc-950/60">
                    <flux:icon name="truck" class="size-6 text-honey-deep dark:text-honey" />
                </span>
            </div>
        </section>

        <div class="grid gap-4 lg:grid-cols-[1fr_340px] lg:items-start">
            <section class="ui-card bg-paper p-4 dark:bg-zinc-900 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-display text-xl font-semibold">Flight timeline</h2>
                        <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $this->timeline()->count() }} {{ Str::plural('update', $this->timeline()->count()) }} from the delivery team
                        </p>
                    </div>

                    <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-semibold {{ $this->statusClasses($delivery->status) }}">
                        <span class="size-1.5 rounded-full {{ $this->statusDot($delivery->status) }}" aria-hidden="true"></span>
                        {{ $delivery->status->label() }}
                    </span>
                </div>

                <ol class="mt-5 space-y-0">
                    @forelse ($this->timeline() as $event)
                        <li class="relative flex gap-3 pb-5 last:pb-0">
                            @unless ($loop->last)
                                <span class="absolute start-[13px] top-7 bottom-0 w-px bg-honey-deep/40 dark:bg-zinc-700" aria-hidden="true"></span>
                            @endunless

                            <span class="relative z-10 mt-0.5 grid size-7 shrink-0 place-items-center rounded-full border border-[#B8860B] bg-honey text-ink">
                                <flux:icon name="check" class="size-3.5" stroke-width="3" />
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                                    <p class="text-sm font-semibold">{{ $this->eventLabel($event->status) }}</p>
                                    @if ($event->created_at)
                                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $event->created_at->format('M j, Y · g:i a') }}</p>
                                    @endif
                                </div>

                                @if ($event->note)
                                    <p class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{{ $event->note }}</p>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="flex gap-3">
                            <span class="relative z-10 mt-0.5 grid size-7 shrink-0 place-items-center rounded-full border border-[#B8860B] bg-honey text-ink">
                                <span class="size-2 rounded-full bg-ink" aria-hidden="true"></span>
                            </span>

                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold">{{ $delivery->status->label() }}</p>
                                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    Waiting for the first courier update.
                                </p>
                            </div>
                        </li>
                    @endforelse
                </ol>

                @if ($delivery->notes)
                    <div class="mt-4 rounded-xl border border-ink/10 bg-white/60 px-4 py-3 dark:border-zinc-800 dark:bg-zinc-950/50">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-zinc-500 dark:text-zinc-400">Courier note</p>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">{{ $delivery->notes }}</p>
                    </div>
                @endif
            </section>

            <aside class="space-y-4">
                <section class="ui-card bg-paper p-4 dark:bg-zinc-900">
                    <div class="flex items-center gap-2">
                        <flux:icon name="user-circle" class="size-4 text-honey-deep dark:text-honey" />
                        <h2 class="font-display text-lg font-semibold">Your rider</h2>
                    </div>

                    @if ($delivery->rider?->user)
                        <div class="mt-3 flex items-center gap-3">
                            <span class="clip-hex grid size-11 shrink-0 place-items-center bg-honey font-display text-sm font-bold text-ink">
                                {{ Str::upper(Str::substr($delivery->rider->user->name, 0, 1)) }}
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold">{{ $delivery->rider->user->name }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $this->vehicleLabel() ?? 'Rider' }}
                                    @if ($delivery->rider->plate_number)
                                        · {{ $delivery->rider->plate_number }}
                                    @endif
                                </p>
                            </div>
                        </div>
                    @else
                        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                            A rider will be assigned soon. Your tracking code will stay the same when they pick up the order.
                        </p>
                    @endif
                </section>

                <section class="ui-card bg-paper p-4 dark:bg-zinc-900">
                    <h2 class="font-display text-lg font-semibold">Delivery clock</h2>

                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">Requested</dt>
                            <dd class="text-end">{{ $delivery->created_at?->format('M j, Y · g:i a') ?? '—' }}</dd>
                        </div>

                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">Picked up</dt>
                            <dd class="text-end">
                                {{ $delivery->pickup_at?->format('M j, Y · g:i a') ?? 'Waiting for pickup' }}
                            </dd>
                        </div>

                        <div class="flex justify-between gap-3">
                            <dt class="text-zinc-500 dark:text-zinc-400">Delivered</dt>
                            <dd class="text-end">
                                {{ $delivery->delivered_at?->format('M j, Y · g:i a') ?? 'Not yet' }}
                            </dd>
                        </div>

                        @if ($delivery->failed_at)
                            <div class="flex justify-between gap-3 border-t border-ink/10 pt-2 text-red-700 dark:border-zinc-800 dark:text-red-300">
                                <dt>Failed</dt>
                                <dd class="text-end">{{ $delivery->failed_at->format('M j, Y · g:i a') }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>

                <a href="{{ route('orders.show', $order) }}" class="ui-btn ui-btn-ghost w-full" wire:navigate>
                    <flux:icon name="cube" class="size-4" />
                    View order details
                </a>
            </aside>
        </div>
    @endif
</div>
