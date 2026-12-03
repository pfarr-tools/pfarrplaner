@if (count($services))
    @if ($title)
        <h3>{{ $title }}</h3>
    @endif
    <div id="{{ $id }}">
        <template id="buttonstyles">
            .service-list-table td {
            vertical-align: top;
            }
            .service-list-table tr.youtube {
            cursor: pointer;
            }
            .service-list-table tr:hover td {
            background-color: #eee;
            }
            .youtube-button {
            display: inline-block;
            margin-top: 1px; margin-bottom: 3px;
            border: solid 1px darkgray; background-color: white; padding: 7px; border-radius: 0;
            }
            .youtube-button:hover {
            background-color: #dddddd;
            }
            .service-list-table .small-button {
            font-size: .8em;
            border: solid 1px darkgray;
            padding: 4px 7px;
            border-radius: 0;
            color: black;
            }
            .fa-info-circle {
            color: gray;
            }
            .fa-info-circle:hover {
            color: black;
            }
            .liturgical-day {
            margin: 0;
            padding: 0;
            font-style: italic;
            }
        </template>
        <table class="ce-table service-list-table ">
            <thead>
                <th>Datum</th>
                <th>Uhrzeit</th>
                @if (!isset($locationIds) || count($locationIds) > 1)
                    <th>Ort</th>
                @endif
                <th></th>
                <th>Liturg*in</th>
            </thead>
            <tbody>
                <?php $lastDate = ''; ?>
                @foreach ($services as $service)
                    @php
                        $youtubeUrl = \App\Support\SafeUrl::sanitize($service->youtube_url ?? null);
                        $songsheetUrl = $service->songsheet ? \App\Support\SafeUrl::sanitize($service->songsheetUrl) : null;
                        $offeringsUrl = \App\Support\SafeUrl::sanitize($service->offerings_url);
                        $ccStreamingUrl = \App\Support\SafeUrl::sanitize($service->cc_streaming_url);
                        $externalUrl = \App\Support\SafeUrl::sanitize($service->external_url);
                    @endphp
                    <tr data-url="{{ $youtubeUrl ?? '' }}" class="{{ $youtubeUrl ? 'youtube' : '' }}"
                        title="{{ $youtubeUrl ? 'Klicken Sie hier, um den Gottesdienst auf Youtube anzuschauen' : '' }}">
                        @if ($lastDate != $service->date->format('d.m.'))
                            <td>{{ $lastDate = $service->date->format('d.m.') }}</td>
                        @else
                            <td></td>
                        @endif
                        <td>{{ $service->timeText() }}</td>
                        @if (!isset($locationIds) || count($locationIds) > 1)
                            <td>{{ in_array($service->city->id, $ids) ? $service->locationText() : (str_contains($service->locationText(), $service->city->name) ? $service->locationText() : $service->locationText() . ' ' . $service->city->name) }}
                            </td>
                        @endif
                        <td>
                            @if ($service->liturgicalInfo)
                                <div class="liturgical-day">{{ $service->liturgicalInfo['Bezeichnung'] }}</div>
                            @endif
                            @if ($service->titleText(true) != 'GD')
                                <div><b>{{ $service->titleText(false) }}</b></div>
                            @endif
                            {{ $service->descriptionText() }}
                            @if ($service->controlled_access)
                                @component('components.service.controlledAccess', ['service' => $service])
                                @endcomponent
                            @endif
                            @if (is_object($service->location) && $service->location->instructions != '')
                                @if ($service->descriptionText() != '')
                                    <br />
                                @endif
                                {{ \App\Support\SafeHtmlText::withLineBreaks($service->location->instructions) }}<br />
                            @endif
                            @if ($youtubeUrl)
                                @if ($service->descriptionText() != '')
                                    <br />
                                @endif
                                <img src="{{ asset('img/brands/youtube.png') }}" alt=""
                                    style="max-height: 16px; display: inline; margin-right: 4px;" /><a
                                    href="{{ $youtubeUrl }}" target="_blank">Klicken Sie hier, um
                                    den Gottesdienst auf YouTube anzuschauen</a>
                            @endif
                            <br />
                            @if ($service->songsheet && $songsheetUrl)
                                <span class="small-button" href="{{ $songsheetUrl }}"
                                    title="Klicken Sie hier, um das Liedblatt herunterzuladen"><span
                                        class="fa fa-file-pdf"></span> Liedblatt</span>
                            @endif
                            @if ($offeringsUrl)
                                <span class="small-button" href="{{ $offeringsUrl }}"
                                    title="Klicken Sie hier, um online zu spenden"><span class="fa fa-coins"></span>
                                    Opfer</span>
                            @endif
                            @if ($ccStreamingUrl)
                                <span class="small-button"
                                    href="{{ $ccStreamingUrl }}"title="Klicken Sie hier, um den Kindergottesdienst auf YouTube anzuschauen"><img
                                        src="{{ asset('img/cc.png') }}" alt="" height="12px"> Kinderkirche</span>
                            @endif
                            @if ($externalUrl)
                                <span class="small-button" href="{{ $externalUrl }}"
                                    title="Klicken Sie hier, um zur Predigtseite zu gelangen"><span
                                        class="fa fa-globe"></span> Externe Seite zur Predigt</span>
                            @endif
                        </td>
                        <td>{{ $service->participantsText('P') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <script nonce="{{ $cspNonce ?? '' }}">
        $('<link rel="stylesheet" href="https://use.fontawesome.com/releases/v5.7.1/css/all.css" />').appendTo("head");
        $("<style type='text/css'>" + $('#buttonstyles').html() + "</style>").attr('nonce', '{{ $cspNonce ?? '' }}').appendTo("head");
        $('.service-list-table tr').click(function(e) {
            e.preventDefault();
            if ($(this).data('url')) window.open($(this).data('url'));
        });
        $('.service-list-table span.small-button').click(function(e) {
            e.preventDefault();
            e.stopPropagation();
            if ($(this).attr('href')) window.open($(this).attr('href'));
        });
        $('.fa-info-circle').click(function(e) {
            e.stopPropagation();
            e.preventDefault();
            if ($(this).data('location')) window.open($(this).data('location'));
        });
    </script>
@endif
