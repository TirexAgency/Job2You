@props([
    'action' => '',
    'method' => 'POST',
    'id' => null,
    'class' => '',
    'enctype' => null,
    'novalidate' => true,
])

<?php
$formId = $id ?? 'form-' . uniqid();
$formClass = 'needs-validation ' . $class;
$formMethod = strtoupper($method);
$csrf = $method !== 'GET' ? csrf_field() : '';
?>

<form
    id="{{ $formId }}"
    action="{{ $action }}"
    method="{{ $formMethod }}"
    class="{{ $formClass }}"
    @if($enctype) enctype="{{ $enctype }}" @endif
    @if($novalidate) novalidate @endif
>
    {{ $csrf }}
    {{ $slot }}
</form>
