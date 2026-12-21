@foreach($items as $item)
<li class="menu-order-item" data-menu-key="{{ $item['key'] }}" data-level="{{ $level }}">
    <div class="menu-order-row" style="padding-left:{{ 10 + $level * 18 }}px;">
        <span class="menu-order-seq">01</span>
        <span class="menu-order-title">{{ $item['title'] }}</span>
        <span class="menu-order-key">{{ $item['key'] }}</span>
        <span class="menu-order-actions">
            <button type="button" class="menu-order-up">上移</button>
            <button type="button" class="menu-order-down">下移</button>
        </span>
    </div>
    @if(!empty($item['children']))
    <ul class="menu-order-list" data-parent="{{ $item['key'] }}">
        @include('menu-order/tree', ['items' => $item['children'], 'level' => $level + 1])
    </ul>
    @endif
</li>
@endforeach
