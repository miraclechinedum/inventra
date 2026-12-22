@props(['action', 'keep' => ['sort', 'direction'], 'label' => 'Filters'])
{{-- A GET form, so every filter is a shareable URL. Sorting is carried along; the page is not, so
     a new filter always starts from the first page. --}}
<form method="GET" action="{{ $action }}" class="sa-filters" role="search" aria-label="{{ $label }}">
    @foreach($keep as $name)
        @php($value = request()->query($name))
        @if(is_string($value) && $value !== '')<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
    @endforeach
    {{ $slot }}
    <div class="sa-filters-actions">
        <button type="submit" class="sa-button sa-button-sm">Apply</button>
        <a href="{{ $action }}" class="sa-button sa-button-sm sa-button-ghost">Reset</a>
    </div>
</form>
@if($errors->any())
    <p class="sa-error sa-filters-error" role="alert">{{ $errors->first() }}</p>
@endif
