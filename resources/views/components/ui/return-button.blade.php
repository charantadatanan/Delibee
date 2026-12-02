@props([
    'href',
    'label' => 'Return',
    'showOnMobile' => false,
])

@php
    $isInternal = str_starts_with($href, '/') || str_starts_with($href, url('/'));
@endphp

<a href="{{ $href }}"
   @if ($isInternal) wire:navigate @endif
   aria-label="{{ $label }}"
   {{ $attributes->class([
       'ui-btn ui-btn-ghost ui-btn-sm min-h-11',
       'hidden lg:inline-flex' => ! $showOnMobile,
   ]) }}>
    <flux:icon name="arrow-left" class="size-4" aria-hidden="true" />
    {{ $label }}
</a>
