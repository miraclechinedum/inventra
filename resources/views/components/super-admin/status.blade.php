@props(['value'])
@php
    $value = $value instanceof \BackedEnum ? $value->value : (string) $value;
    $tone = match ($value) {
        'active' => 'sa-pill-active',
        'suspended', 'locked' => 'sa-pill-suspended',
        'grace', 'inactive' => 'sa-pill-warning',
        default => 'sa-pill-neutral',
    };
    $label = match ($value) {
        'trialing' => 'Free trial',
        'grace' => 'Grace period',
        default => ucfirst(str_replace('_', ' ', $value)),
    };
@endphp
<span class="sa-pill {{ $tone }}">{{ $label }}</span>
