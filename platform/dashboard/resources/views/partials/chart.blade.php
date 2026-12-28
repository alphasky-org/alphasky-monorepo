<div class="widget-chart {{ $class ?? '' }}" data-bb-chart="{{ json_encode($options, JSON_THROW_ON_ERROR) }}"
     role="img" aria-label="{{ data_get($options, 'series.0.name', '') }}"></div>
