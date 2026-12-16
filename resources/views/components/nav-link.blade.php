@props(['active'])

@php
$classes = ($active ?? false)
    ? 'nav-link public-nav-link active'
    : 'nav-link public-nav-link';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }} @if($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
