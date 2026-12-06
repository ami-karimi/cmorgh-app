@props(['actions' => [], 'badges' => []])
@if(count($actions) > 0)
    <div class="m-action-grid" role="group" aria-label="عملیات سریع">
        @foreach($actions as $action)
            @php $count = (int) ($badges[$action['badge'] ?? ''] ?? 0); @endphp
            @if(!empty($action['url']))
                <a href="{{ $action['url'] }}" wire:navigate class="m-action {{ ($action['primary'] ?? false) ? 'is-primary' : '' }} m-action--{{ $action['tone'] ?? 'brand' }}">
                    <span class="m-action-icon"><x-ui.icon :name="$action['icon'] ?? 'sparkles'" /></span>
                    <span class="m-action-label">{{ $action['label'] }}</span>
                    <x-mobile.navigation-badge :count="$count" />
                </a>
            @else
                <button type="button"
                        class="m-action {{ ($action['primary'] ?? false) ? 'is-primary' : '' }} m-action--{{ $action['tone'] ?? 'brand' }}"
                        @click="$dispatch('mobile-sheet:close'); $dispatch('mobile-sheet:open', { name: '{{ $action['sheet'] }}' })">
                    <span class="m-action-icon"><x-ui.icon :name="$action['icon'] ?? 'sparkles'" /></span>
                    <span class="m-action-label">{{ $action['label'] }}</span>
                    <x-mobile.navigation-badge :count="$count" />
                </button>
            @endif
        @endforeach
    </div>
@endif
