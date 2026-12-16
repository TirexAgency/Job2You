@props([
    'name' => null,
    'show' => false,
    'maxWidth' => '2xl',
    'title' => null,
])

@php
$maxWidthClass = [
    'sm' => 'modal-sm',
    'md' => '',
    'lg' => 'modal-lg',
    'xl' => 'modal-xl',
    '2xl' => 'modal-xl',
][$maxWidth] ?? '';
@endphp

<div
    class="modal fade {{ $show ? 'show d-block' : '' }}"
    id="{{ $name ?? 'app-modal' }}"
    tabindex="-1"
    aria-labelledby="{{ $name ?? 'app-modal' }}-label"
    @if($show) aria-modal="true" role="dialog" @else aria-hidden="true" @endif
    @unless($show) style="display: none;" @endunless
>
    <div class="modal-dialog modal-dialog-centered {{ $maxWidthClass }}">
        <div class="modal-content">
            @if($title)
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="{{ $name ?? 'app-modal' }}-label">{{ $title }}</h2>
                    @if($name)
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    @endif
                </div>
            @endif

            <div class="modal-body">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>

@if($show)
    <div class="modal-backdrop fade show"></div>
@endif
