@if (empty($widgetSetting) || $widgetSetting->status == 1)
    @php
        $tag = $widget->route ? 'a' : 'div';
        $color = $widget->color ?: 'primary';
        $tone = preg_match('/^#[0-9a-f]{3,8}$/iD', $color)
            ? $color
            : 'var(--bb-'.(preg_match('/^[a-z][a-z0-9-]*$/D', $color) ? $color : 'primary').', var(--bb-primary))';
    @endphp
    <{{ $tag }} class="card dashboard-metric" style="--metric-tone: {{ $tone }}"
        @if ($widget->route) href="{{ $widget->route }}" @endif>
        <span class="dashboard-metric__label">{{ $widget->title }}</span>
        @if ($widget->icon)
            <span class="dashboard-metric__icon" aria-hidden="true"><x-core::icon :name="$widget->icon" /></span>
        @endif
        <bdi class="dashboard-metric__value">{{ is_int($widget->statsTotal) ? number_format($widget->statsTotal) : $widget->statsTotal }}</bdi>
        @if (filled($widget->statsDescription))
            <span class="dashboard-metric__hint">{{ $widget->statsDescription }}</span>
        @endif
    </{{ $tag }}>
@endif
