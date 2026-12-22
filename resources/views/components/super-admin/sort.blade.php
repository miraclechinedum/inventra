@props(['key', 'label', 'default' => null, 'defaultDirection' => 'desc', 'class' => null])
@php
    $current = request()->query('sort');
    $current = is_string($current) && $current !== '' ? $current : $default;
    $direction = request()->query('direction');
    $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection;
    $active = $current === $key;
    $next = $active && $direction === 'asc' ? 'desc' : ($active ? 'asc' : ($key === $default ? $defaultDirection : 'asc'));
    $url = request()->fullUrlWithQuery(['sort' => $key, 'direction' => $next, 'page' => null]);
@endphp
<th scope="col" @class([$class]) @if($active) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a href="{{ $url }}" class="sa-sort {{ $active ? 'is-active' : '' }}">{{ $label }}<svg viewBox="0 0 12 12" aria-hidden="true">@if($active && $direction === 'asc')<path d="M3 7.5 6 4.5l3 3"/>@elseif($active)<path d="M3 4.5 6 7.5l3-3"/>@else<path d="M3.5 5 6 2.5 8.5 5M3.5 7 6 9.5 8.5 7"/>@endif</svg><span class="sa-sr-only">, sort {{ $next === 'asc' ? 'ascending' : 'descending' }}</span></a>
</th>
