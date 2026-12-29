@props(['href' => null, 'size' => 'md'])
@php
    $href ??= auth()->check() ? \App\Support\Navigation::home() : route('login');
    $primary = $size === 'lg' ? 'h-14' : ($size === 'sm' ? 'h-8' : 'h-10');
    $secondary = $size === 'lg' ? 'h-12' : ($size === 'sm' ? 'h-7' : 'h-8');
@endphp
<a href="{{ $href }}" @if(auth()->check()) wire:navigate @endif {{ $attributes->class('inline-flex min-w-0 items-center gap-2.5') }}>
    <img src="{{ asset('img/logo.png') }}" alt="WR Window Cleaning & General Contractor" class="{{ $primary }} w-auto max-w-[11rem] object-contain object-left">
    <img src="{{ asset('img/logo1.jpeg') }}" alt="Alpha Building Maintenance & Home Improvement" class="{{ $secondary }} hidden w-auto max-w-[8.5rem] object-contain sm:block">
</a>
