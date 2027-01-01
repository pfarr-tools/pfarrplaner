[//]: # (TOC: 10. OpenAPI und Schnittstellenpflege)

# OpenAPI und Schnittstellenpflege

Pfarrplaner enthält bereits eine technische Grundlage für eine maschinenlesbare API-Beschreibung.

## Generator

Der OpenAPI-Build wird über diesen Artisan-Befehl erzeugt:

```bash
./planer artisan openapi:generate
```

Standardziel ist:

```text
public/openapi.json
```

## Technische Grundlage

- `app/Console/Commands/GenerateOpenApiSpec.php`
- `app/Http/Controllers/Api/OpenApiSpec.php`
- `app/Http/Controllers/Api/OpenApiSchemas.php`
- OpenAPI-Attribute direkt an API-Controllern
- `scripts/generate-openapi-types.mjs` und `resources/js/types/openapi.generated.d.ts`

Für die lokale Entwicklung werden die Spezifikation und anschließend die
TypeScript-Verträge erzeugt:

```bash
./planer dev exec -u 0 app php artisan openapi:generate
./planer dev npm run api:types
./planer dev api:types:check
```

Die dritte Prüfung läuft als Teil von `./planer dev quality` und schlägt fehl,
wenn `openapi.generated.d.ts` nicht zur Spezifikation passt.

## Veröffentlichung im Handbuch

Wenn `public/openapi.json` vorhanden ist, wird die Datei beim Build des technischen Handbuchs zusätzlich in die statische Handbook-Site kopiert. Damit kann sie gemeinsam mit der technischen Dokumentation ausgeliefert werden.

## Empfohlener Pflegeprozess

1. API-Route anlegen oder ändern.
2. Controller und Request-Klassen anpassen.
3. OpenAPI-Attribute ergänzen oder aktualisieren.
4. `./planer dev exec -u 0 app php artisan openapi:generate` ausführen.
5. `./planer dev npm run api:types` ausführen und die generierten Typen in
   Clients oder Vertragsdateien verwenden.
6. Technisches Handbuch prüfen und gegebenenfalls Kapiteltexte aktualisieren.

## Zielbild

Langfristig sollte jede öffentlich oder integrationsrelevant genutzte API-Funktion sowohl:

- in `openapi.json` beschrieben sein
- als erklärender Text im technischen Handbuch auftauchen

So bleibt die Dokumentation sowohl für Menschen als auch für Werkzeuge brauchbar.

## Härtungsregel für neue Endpunkte

Bei neuen API-Routen gilt im Projekt jetzt die Regel:

- `/api` ist standardmäßig geschützt
- öffentliche Ausnahmen müssen ausdrücklich begründet und dokumentiert werden
- derzeit ist der Health-Check unter `/api/health` die vorgesehene öffentliche Ausnahme

Bei Änderungen an der API-Dokumentation ist deshalb immer mitzupflegen, ob ein Endpunkt geschützt oder bewusst öffentlich ist.
