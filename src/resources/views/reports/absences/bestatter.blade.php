<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm 12mm; }
        body { color: #202124; font-family: sans-serif; font-size: 10pt; }
        h1 { font-size: 19pt; margin: 0 0 4mm; }
        h2 { font-size: 14pt; margin: 9mm 0 3mm; }
        .metadata { color: #4b5563; margin-bottom: 7mm; }
        .created { color: #6b7280; font-size: 8pt; margin-top: 2mm; }
        table { border-collapse: collapse; margin-bottom: 5mm; width: 100%; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        th, td { border: 1px solid #b8c0cc; padding: 2.5mm; text-align: left; vertical-align: top; }
        th { background: #eef2f7; font-weight: 600; }
        .person { font-weight: 600; width: 22%; }
        .contact { width: 26%; }
        .absence { margin-bottom: 2mm; }
        .absence:last-child { margin-bottom: 0; }
        .replacement { margin-left: 3mm; }
        .muted { color: #606b78; }
        .empty { color: #606b78; font-style: italic; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="metadata">
        <div>{{ $scopeName }}</div>
        <div>Zeitraum: {{ $rangeStart->format('d.m.Y') }} bis {{ $rangeEnd->format('d.m.Y') }}</div>
        <div class="created">Erstellt am {{ $generatedAt->format('d.m.Y H:i') }}</div>
    </div>

    @forelse ($sections as $section)
        <h2>{{ $section['city'] }}</h2>
        @if ($section['people'] === [])
            <p class="empty">Keine berechtigten Pfarrpersonen für diese Gemeinde.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th class="person">Pfarrperson</th>
                        <th class="contact">Dienstlicher Kontakt</th>
                        <th>Abwesenheit und Vertretung</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($section['people'] as $person)
                        <tr>
                            <td class="person">{{ $person['name'] }}</td>
                            <td class="contact">
                                @if ($person['office'] !== '')
                                    {{ $person['office'] }}<br>
                                @endif
                                @if ($person['phone'] !== '')
                                    Tel. {{ $person['phone'] }}<br>
                                @endif
                                @if ($person['email'] !== '')
                                    {{ $person['email'] }}
                                @endif
                            </td>
                            <td>
                                @forelse ($person['segments'] as $segment)
                                    <div class="absence">
                                        <strong>{{ $segment['period'] }}</strong><br>
                                        @if ($segment['contacts'] === [])
                                            <span class="empty">Abwesend; eine Vertretung wurde bisher nicht angegeben.</span>
                                        @else
                                            @foreach ($segment['contacts'] as $contact)
                                                <div class="replacement">
                                                    {{ $contact['name'] }}
                                                    @if ($contact['office'] !== '')
                                                        — {{ $contact['office'] }}
                                                    @endif
                                                    @if ($contact['phone'] !== '')
                                                        · Tel. {{ $contact['phone'] }}
                                                    @endif
                                                    @if ($contact['email'] !== '')
                                                        · {{ $contact['email'] }}
                                                    @endif
                                                </div>
                                            @endforeach
                                        @endif
                                    </div>
                                @empty
                                    <span class="muted">Keine Abwesenheit im gewählten Zeitraum.</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @empty
        <p class="empty">Für diesen Zeitraum liegen keine freigegebenen Angaben vor.</p>
    @endforelse
</body>
</html>
