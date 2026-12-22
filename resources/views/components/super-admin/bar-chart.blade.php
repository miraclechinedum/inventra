@props(['series', 'title', 'noun'])
{{-- An SVG bar chart: bar heights are SVG attributes computed from the real maximum, so there is no
     chart library, no script and no inline style for a Content Security Policy to block. The same
     numbers are available as a table for screen readers and keyboard users. --}}
@php
    $points = $series['points'];
    $count = max(count($points), 1);
    $max = max($series['max'], 1);
    $width = $count * 10;
    $first = $points[0]['label'] ?? '';
    $middle = $points[intdiv(count($points), 2)]['label'] ?? '';
    $last = $points[count($points) - 1]['label'] ?? '';
@endphp
<figure class="sa-chart">
    <figcaption><strong>{{ $title }}</strong><span class="sa-muted">{{ number_format($series['total']) }} in this period · peak {{ number_format($series['max']) }}</span></figcaption>
    @if($series['total'] === 0)
        <p class="sa-empty">No {{ Str::plural($noun) }} in this period.</p>
    @else
        <svg class="sa-chart-plot" viewBox="0 0 {{ $width }} 100" preserveAspectRatio="none" role="img" aria-label="{{ $title }}: {{ number_format($series['total']) }} in this period">
            <line x1="0" y1="99.5" x2="{{ $width }}" y2="99.5" class="sa-chart-axis"/>
            @foreach($points as $index => $point)
                @php($height = $point['value'] === 0 ? 0 : max(1.5, round($point['value'] / $max * 96, 2)))
                <rect x="{{ $index * 10 + 1.5 }}" y="{{ 100 - $height }}" width="7" height="{{ $height }}" rx="1" class="sa-chart-bar"><title>{{ $point['label'] }}: {{ number_format($point['value']) }} {{ Str::plural($noun, $point['value']) }}</title></rect>
            @endforeach
        </svg>
        <div class="sa-chart-labels" aria-hidden="true"><span>{{ $first }}</span>@if($count > 2)<span>{{ $middle }}</span>@endif<span>{{ $last }}</span></div>
        <details class="sa-chart-data">
            <summary>Show the numbers</summary>
            <div class="sa-table-wrap">
                <table class="sa-table">
                    <thead><tr><th scope="col">Period</th><th scope="col" class="sa-num">{{ Str::plural(ucfirst($noun)) }}</th></tr></thead>
                    <tbody>@foreach($points as $point)<tr><td>{{ $point['label'] }}</td><td class="sa-num">{{ number_format($point['value']) }}</td></tr>@endforeach</tbody>
                </table>
            </div>
        </details>
    @endif
</figure>
