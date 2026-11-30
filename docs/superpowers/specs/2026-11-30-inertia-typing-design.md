# Design: Durchgängige Typisierung Backend ↔ Frontend

Datum: 2026-11-30
Issue: #187 (unter #168)

## Ziel

Gemeinsame Verträge zwischen Laravel und Vue so typisieren, dass Tippfehler
und Strukturänderungen beim Typcheck auffallen, ohne eine große Migration
oder neue schwere Abhängigkeiten einzuführen.

## Entscheidungen

### JavaScript bleibt, JSDoc ist der Vertrag

Die Vue-Komponenten bleiben bei JavaScript. `vue-tsc` prüft Templates und
Script-Blöcke über `allowJs`/`checkJs`; eine flächige Migration auf
`<script lang="ts">` würde 341 Komponenten betreffen und brächte gegenüber
den bestehenden JSDoc-Verträgen keinen fachlichen Gewinn. Für kleine,
in sich geschlossene Hilfsmodule wird TypeScript punktuell eingesetzt
(`uid.ts`, `sanitizeHtml.ts`).

### Zentrale Inertia-Props statt vieler Einzelcasts

`resources/js/types/inertia.d.ts` beschreibt die von
`HandleInertiaRequests::share()` gelieferten Props als `SharedPageProps`
beziehungsweise `AuthenticatedPageProps` und erweitert `@inertiajs/core`
`PageProps`. Damit entfallen die wiederholten `unknown`-Zwischencasts in
Einzelkomponenten. Ein PHP-Test prüft die exakte Schlüsselmenge gegen das
Backend; vergisst man einen Schlüssel im TypeScript-Vertrag, schlägt
`vue-tsc` fehl.

### Kein Generator für DTOs/Enums

Es gibt keine PHP-Enums, keine DTO-Klasse und kein `spatie/laravel-data`.
Payloads werden als Arrays und `JsonResource` übergeben. Ein Generator
würde derzeit nichts erzeugen; die manuelle, testgestützte Vertragsdefinition
ist der kleinste belastbare Schritt.

### Ziggy v1 bleibt allgemein typisiert

Ziggy v1 bietet keine Typgenerierung. `route()` bleibt als `name: string`
typisiert; die 267 verwendeten Routennamen werden nicht in eine generierte
Union überführt, da dafür ein eigener Artisan-Generator nötig wäre und
Tippfehler zur Laufzeit weiterhin durch Laravel gemeldet werden.

## Strikte Compileroptionen

Zusätzlich zu `strict` sind aktiv:

- `noUncheckedIndexedAccess`
- `exactOptionalPropertyTypes`
- `noImplicitOverride`
- `noPropertyAccessFromIndexSignature`
- `noFallthroughCasesInSwitch`

Alle Befunde wurden an der Ursache behoben; es gibt keine `@ts-ignore`,
`@ts-expect-error` oder `any`-Zusätze durch diese Optionen.

## Verifikation

`./planer dev quality` und `./planer dev typecheck` müssen grün sein.

## Ergebnis

- Die 699 `PropType<any>`-Annotationen wurden vollständig durch konkrete
  Typen ersetzt (0 verbleibend); Folgefehler wurden in mehreren Subagent-Wellen
  an der Ursache behoben. Es gibt weiterhin keine `@ts-ignore`,
  `@ts-expect-error` oder `@ts-nocheck`.
- `uid.js` und `sanitizeHtml.js` sind als erste Module nach TypeScript migriert
  (`uid.ts`, `sanitizeHtml.ts`).
- `vue-tsc` läuft mit allen oben genannten strikten Optionen fehlerfrei;
  PHP- und JavaScript-Tests, Mutation Check und Audit bleiben grün.
