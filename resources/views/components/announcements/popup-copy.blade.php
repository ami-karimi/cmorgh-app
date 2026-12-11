@props(['popup'])
<div class="ann-popup-category">{{ $popup['category']['name'] }}</div>
<h2 id="ann-popup-title" class="ann-popup-title">{{ $popup['title'] }}</h2>
<div class="ann-popup-body">{{ $popup['message'] }}</div>
@if($popup['cta'])
    <a href="{{ $popup['cta']['url'] }}" class="ann-popup-cta" data-ann-popup-cta>{{ $popup['cta']['text'] }}</a>
@endif
