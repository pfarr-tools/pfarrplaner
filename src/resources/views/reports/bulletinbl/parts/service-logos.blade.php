<span class="service-logos">
    @if ($service->baptism)
        <img class="service-logo" alt="Symbol Taufe" src="{{ resource_path('img/bulletinbl/taufe.png') }}"
            height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('familien-gd'))
        <img alt="Symbol Familien-Gottesdienst" src="{{ resource_path('img/bulletinbl/familien-gd.png') }}"
            height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('kirchenkaffee'))
        <img alt="Symbol Kirchenkaffee" src="{{ resource_path('img/bulletinbl/kirchenkaffee.png') }}" height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('musik-im-gd'))
        <img alt="Symbol Musik im Gottesdienst" src="{{ resource_path('img/bulletinbl/musik.png') }}" height="3mm" />
    @endif
    @if ($service->eucharist)
        <img class="service-logo" alt="Symbol Abendmahl" src="{{ resource_path('img/bulletinbl/abendmahl.png') }}"
            height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('mit-posaunenchor'))
        <img alt="Symbol Posaunenchor" src="{{ resource_path('img/bulletinbl/posaunenchor.png') }}" height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('fahrdienst'))
        <img alt="Symbol Fahrdienst" src="{{ resource_path('img/bulletinbl/fahrdienst.png') }}" height="3mm" />
    @endif
    @if ($service->tags->pluck('code')->contains('infos-im-gemeindebrief'))
        <img alt="Symbol Informationen im Gemeindebrief" src="{{ resource_path('img/bulletinbl/info.png') }}"
            height="3mm" />
    @endif
</span>
