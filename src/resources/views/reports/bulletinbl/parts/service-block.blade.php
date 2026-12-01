@if (isset($serviceList[$location->id][$day]))
    <?php $service = $serviceList[$location->id][$day]->first(); ?>
    @if (is_object($service))
        {{ $service->participantsText('P', false, false, '|') }}
        @if (is_object($service->location))
            @if ($service->time != $service->location->default_time)
                <b>{{ $service->timeText(true, '.') }}</b>
            @else
                @include('reports.bulletinbl.parts.service-logos')
            @endif
        @endif
        @if ($service->description)
            <br />{{ $service->description }}
        @endif
        @if (is_object($service->location))
            @if ($service->time != $service->location->default_time)
                @include('reports.bulletinbl.parts.service-logos')
            @endif
        @else
            @include('reports.bulletinbl.parts.service-logos')
        @endif
    @else
        @if ($empty[$location->id][$day->id])
            {{ \App\Support\SafeHtmlText::withLineBreaks($empty[$location->id][$day->id]) }}
        @endif
    @endif
@endif
