# Pfarrplaner — Coding Guide

## Project Overview

Laravel 11 / PHP 8.4 application for collaborative church service planning. Frontend uses Inertia.js (Vue). GPL-3.0-or-later license.

## Autoloading (PSR-4)

| Namespace | Path |
|---|---|
| `App\` | `app/` |
| `Database\Factories\` | `database/factories/` |
| `Database\Seeders\` | `database/seeds/` |
| `Tests\` | `tests/` |

## Naming Conventions

- **Models**: singular PascalCase — `Service`, `User`, `Funeral`
- **Controllers**: `{Model}Controller` — `ServiceController`
- **Traits**: `{Descriptive}Trait` suffix — `TracksChangesTrait`, `HasAttachmentsTrait`
- **Scopes** (global): `{Name}Scope` — `ServicesOnlyScope`
- **Actions**: `{Verb}{Model}` extending `AbstractAction` — `CreateService`
- **Form Requests**: `Store{Model}Request` / `Update{Model}Request`
- **Tests**: `{Model}FeatureTest`

## Directory Organization

Models are grouped by domain under `app/Models/`:
- `Models/People/` — `User`, persons
- `Models/Rites/` — `Funeral`, other rites
- `Models/Seating/` — `Booking`, seating-related

Controllers have subdirectories for `Api/`, `Auth/`, `Extranet/`.

## Class Architecture

### Models
- Extend `Illuminate\Database\Eloquent\Model` directly
- Use `HasFactory` trait plus domain traits (`HasCommentsTrait`, `TracksChangesTrait`, `HasAttachmentsTrait`, etc.); use `HasAttributeLabels` for translated attribute labels and `HasNameLabel` when the `label` accessor should derive from `name`
- CRUD module metadata belongs exclusively in `config/model_modules.php`; models must not define static routing, controller, contract, Vue, admin or validation-rule conventions
- Declare `$fillable`, `$casts`, `$with`, `$appends`, `$attributes` in that order
- Use legacy accessor/mutator style: `get{Name}Attribute()` / `set{Name}Attribute()`
- Return types on relationship methods: `public function city(): BelongsTo`
- BelongsToMany: always chain `->withTimestamps()` and `->withPivot()` where applicable
- Query scopes prefixed `scope`: `scopeAtDate()`, `scopeInCities()`
- Global scopes applied in `boot()`: `static::addGlobalScope(new ServicesOnlyScope())`
- Static helper methods for common query patterns: `Service::mix(...)`, `User::createIfNotExists(...)`

### Controllers
- Extend `AbstractCRUDController` (web) or `AbstractApiCRUDController` (API)
- Authorize via `Gate::authorize('index', $this->modelClass)`
- Authentication middleware in constructor: `$this->middleware('auth')->except([...])`
- Return Inertia responses: `Inertia::render('View/Name', $data)`
- Validation via dedicated Form Request classes, not inline `$request->validate()`

### Actions
- Business logic lives in action classes under `app/Actions/`
- Extend `AbstractAction` or `AbstractCreateAction`

## Routes

- CRUD module routes are declared explicitly in `config/model_modules.php` and registered through `App\Architecture\ModuleRegistry`
- The registry is invoked from `routes/web.php` and `RouteServiceProvider`
- Additional routes live in `routes/web/**/*.php` and `routes/api/**/*.php`
- Existing resource route names remain stable (e.g. `service.index`, `service.edit`)

## Migrations

- Column ordering: primary key → foreign keys → data columns → booleans → timestamps
- IDs: `$table->increments('id')`
- Foreign keys: `$table->foreignId('city_id')->references('id')->on('cities')`
- Timestamps: always `$table->timestamps()`
- Both `up()` and `down()` must be implemented

## Blade / Frontend

- Layout: `@extends('layouts.app', [...])`
- Component slot pattern: `@component('components.ui.card') @slot('cardHeader') ... @endslot @endcomponent`
- Blade includes registered as aliases in `AppServiceProvider` via `Blade::include()`
- Inertia.js used for all interactive views; traditional Blade for emails and print layouts
- Blade-Templates werden mit `blade-formatter` formatiert; die Konfiguration
  steht in `.bladeformatterrc.json`, die ausgeschlossenen Vendor-Templates in
  `.bladeignore`.
- CSS, SCSS und Sass werden mit Prettier formatiert. Die Formatierung und
  Prüfung erfolgt über `./planer dev format` beziehungsweise
  `./planer dev format:check`.
- JSON- und YAML-Dateien unter `src/` werden ebenfalls mit Prettier geprüft;
  `package-lock.json` bleibt der npm-eigenen Formatierung überlassen.
- Blade-Direktiven, eingebettetes PHP sowie Mail- und Druck-Markup dürfen durch
  die Formatierung semantisch nicht verändert werden. Für nachweislich
  instabile Fremd- oder Kommentarbereiche ist die lokale
  `blade-formatter-disable`-Direktive zu verwenden und zu begründen.
- `window.moment` in the frontend is `dayjs` with the `utc` plugin, not Moment Timezone
- Any user-facing date/time output in frontend, generated files, exports, emails, PDFs, and similar surfaces must be rendered in `Europe/Berlin`

## File Headers

Every PHP file carries this block comment immediately after `<?php`:

```php
/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */
```

## Docblocks

- All public methods get a docblock with `@param` and `@return`
- Single-line property annotations: `/** @var string[] cached user settings */`
- Scopes document the filter logic, not just the signature
- Jede neue oder geänderte Klasse, jedes Interface, Trait, Enum, jede Funktion
  und jede Methode erhält einen aussagekräftigen PHPDoc-Block, unabhängig von
  Sichtbarkeit oder statischem Status.
- PHPDoc erklärt Zweck, Parameter, Rückgabe, Seiteneffekte und relevante
  Ausnahmen. Platzhaltertexte und Kommentare ohne Informationswert sind nicht
  zulässig.

## JavaScript, Vue und JSDoc

- Neue oder geänderte JavaScript-Funktionen, Methoden, Composables,
  Event-Handler und vergleichbare Deklarationen erhalten aussagekräftige
  JSDoc-Blöcke.
- Vue-Komponenten dokumentieren Zweck, Props, Emits und nicht offensichtliche
  Nebenwirkungen. Fachlogik gehört nicht in Templates.
- ESLint, eslint-plugin-vue und Prettier sind verbindlich; TypeScript wird in
  diesem Projekt nicht implizit eingeführt.

## Tests

- Framework: PHPUnit 11
- Location: `tests/Feature/{Model}FeatureTest.php`
- Method naming: `public function test{Description}()` (camelCase, `test` prefix)
- Factories: `Model::factory()->create([...])`
- Auth: `$this->actingAs($this->user)->patch(route(...), $data)`
- Never, ever, EVER overwrite .env!

## Key Packages

- `inertiajs/inertia-laravel` — frontend bridge
- `spatie/laravel-permission` — roles & permissions (`HasRoles`)
- `laravel/sanctum` — API tokens (`HasApiTokens`)
- `nesbot/carbon` — dates
- `barryvdh/laravel-ide-helper` — IDE support

## Commit Messages

Conventional Commits format, **description always in German**:

```
<type>(<scope>): Kurze Beschreibung auf Deutsch.
```

Common types observed: `feat`, `fix`, `chore`, `build`. Scope is optional (used for `chore(release)`). Description is a capitalized German sentence, ending with a period for `fix` commits, no period for `feat`/`chore`.

Examples:
```
feat: KI-Prompt für Gottesdienste
fix: Falsche Einrückungen beim Zitaten in Word-Dokumenten.
chore(release): 2026.10.2
build: Mix toolchain auf v6 aktualisiert
```

## Dev Instructions
- Never commit or push unless I specifically ask you to.
- In this workspace, the repository `.git` directory is on a read-only mount for the sandbox. Any `git` command that writes there, such as `git add`, `git commit`, or similar index/ref updates, needs elevated permissions from the start.
- Dusk runs need elevated permissions from the start because ChromeDriver and the Laravel test server must bind local ports.
- When changing models, migrations, fillable/cast fields, personal data fields, attachments, calendar integrations, seating bookings, rites, user/profile data, or demo-login behavior, check whether `app/Console/Commands/DevBuilder/DemoBuilder.php` must be updated so the online demo remains buildable and safely anonymized.
- If a change introduces new user-facing or personally identifying data, either extend the DemoBuilder anonymization/deletion logic in the same change or explicitly document why no DemoBuilder update is needed.
- All dates and times stored in the database must be UTC.

## Releases
- Until Pfarrplaner 3 is released, legacy CalVer `YYYY.MINOR.PATCH` remains valid for transition releases. The first 3.x release is explicitly `3.0.0` (`v3.0.0`); afterwards Semantic Versioning applies.
- A calendar year change alone never bumps a version or publishes a release. Only an explicit call to the release process creates one.
- In the legacy era a new year first forms the unversioned basis `YYYY.0.0` and applies the automatic type (`YYYY.0.1` or `YYYY.1.0`); the basis is never published.
- From 3.0.0 the release script determines the type exclusively from commits since the last published release: `!` headers and `BREAKING CHANGE:`/`BREAKING-CHANGE:` footers select major, `feat:` selects minor, `fix:`/`perf:` select patch; pure `docs`, `test`, `style`, `ci`, `chore`, `build` and `refactor` create no release unless breaking. Manual release type overrides are removed. The documented one-time transition to `3.0.0` uses `PFARRPLANER_RELEASE_SEMVER_TRANSITION=1 ./planer release`.
- `./planer release --dry-run` previews type, version, commit range and release notes without filesystem, git or network writes.
- `src/package.json`, the root versions in `src/package-lock.json`, and `src/CHANGELOG.md` are updated together; historical comparison links remain correct, and immutable build metadata (version, commit, release date, schema) is baked into the production image while runtime environment stays separate.
- Conventional commits with German descriptions remain mandatory; PR titles and merge-relevant commits are checked in CI.
- Release PR/publish/direct workflows, quality gates, Docker tags, and deployment pipelines remain unchanged, and historical tags are never rewritten or renamed.
- Run releases from `main` through the root `./planer release` workflow; do not create or push release tags directly.

## Documentation
- Every code change must be checked against all Pfarrplaner manuals and reflected there whenever the change affects documented behavior, configuration, operation, interfaces, or administrator/developer knowledge.
- This documentation duty does not apply to fixes that only restore already expected and already documented behavior without changing workflows, requirements, configuration, or interfaces.
- Maintain three separate manuals with the same overall quality standard and chapter-based Markdown/PDF workflow:
  - End-user manual
  - Administrator's manual
  - Technical manual including the full API documentation
- All manuals should exist as `.md` files in suitable folders and be published as separate manuals/PDFs on the handbook site.
- Each manual needs links to its own index and table of contents.
- Each manual needs a build step that produces a downloadable PDF with table of contents and index where appropriate.
- Where useful, add or update Dusk screenshot coverage that prepares the right screen state and saves screenshots into the documentation assets.
- All German handbook text must use correct German umlauts and `ß` in normal prose. Do not replace them with `ae`, `oe`, `ue` or `ss`, except inside technical literals such as filenames, URLs, code, CLI options, or identifiers that must stay ASCII.

### End-user manual
- The end-user manual must stay focused on user-visible behavior. Do not document technical implementation details, bugfix internals, data formats, or similar developer-facing information unless they directly change what users see or do.
- When essential new user-visible features or major workflow improvements are added, also review `/was-ist-der-pfarrplaner` and update the page if the public-facing product description, screenshots, feature overview, or handbook link placement should change.
- The app layout needs to include a help button on every page (somewhere on the right side of the Top Nav), opening the appropriate manual page in a separate tab.
- Documentation needs to explain each screen to the fullest, covering every UI element relevant to the user.
- The documentation needs to be structured into chapters arranged by useful topic, guiding a novice user into the app.
- Documentation must be entirely in German, using simple, non-technical language an average user in a church office can understand. Correct German umlauts must be used.

### Administrator's manual
- The administrator's manual must cover installation, updates, hosting requirements, security-relevant settings, operations, backups, cron/queue setup, troubleshooting, and all administrator-facing workflows.
- It must describe each supported installation and update path in full, including prerequisite software, server setup, and required runtime dependencies.
- It must stay focused on what an administrator needs to run and maintain Pfarrplaner safely in practice, in clear German.

### Technical manual
- The technical manual must cover architecture, domain concepts, development-relevant configuration, deployment internals, background jobs, storage, integrations, and extension points as needed for technical operators and developers.
- It must include and keep current a full API documentation covering authentication, endpoints, payloads, permissions, and relevant examples.
- Technical documentation may include implementation details where they are necessary for developers or operators.
