@props(['active'])

@php
$classes = ($active ?? false)
    ? 'nav-link dashboard-nav-link active'
    : 'nav-link dashboard-nav-link';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
