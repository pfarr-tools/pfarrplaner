<p>Hallo {{ $recipient->fullName() }},</p>

<p>{{ $assignedBy }} hat Sie für eine Beerdigung eingeteilt.</p>

<p>
    <strong>{{ $service->dateText() }}, {{ $service->timeText() }}</strong><br>
    {{ $service->locationText() }}
</p>

<p>Bitte öffnen Sie Pfarrplaner, um die Einteilung einzusehen.</p>
