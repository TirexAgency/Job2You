@props(['align' => 'right', 'width' => 'auto', 'contentClasses' => ''])

@php
$alignmentClass = match ($align) {
    'left' => 'dropdown-menu-start',
    'top' => 'dropdown-menu-end',
    default => 'dropdown-menu-end',
};
@endphp

<div {{ $attributes->merge(['class' => 'dropdown']) }}>
    <div data-bs-toggle="dropdown" aria-expanded="false" role="button" tabindex="0">
        {{ $trigger }}
    </div>

    <div class="dropdown-menu {{ $alignmentClass }} {{ $contentClasses }}">
        {{ $content }}
    </div>
</div>
