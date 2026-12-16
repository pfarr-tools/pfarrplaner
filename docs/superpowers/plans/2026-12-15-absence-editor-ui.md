# AbsenceEditor UI Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [x]`) syntax for tracking.

**Goal:** Make absence editing clearer, make pool representation and existing poolmaster coverage immediately visible, and prefill a full-period primary-pool replacement for new absences that require replacement.

**Architecture:** Keep the existing AbsenceController workflow and replacement persistence format. Add an authenticated endpoint scoped to an absence the viewer may update, return poolmaster assignments only for that absence user's pools, refresh the data when its period changes, and render the existing form fields in Bootstrap sections without tabs. Preserve TopNav actions, role checks, approval handling, and replacement range editing.

**Tech Stack:** Laravel/Inertia, Vue 3 Options API, Bootstrap, PHPUnit and Vitest.

**Spec:** GitHub issue [#423](https://github.com/pfarr-tools/pfarrplaner/issues/423) and its agreed design in the issue description.

## Global Constraints

- Keep Bootstrap conventions and actions in the TopNav.
- Preserve existing role-, permission-, workflow-, and read-only behavior.
- The first groupable pool is the primary pool and appears first.
- New replacement-required absences default to one full-period replacement using that primary pool when available.
- Existing replacement records, including people, pools, and partial periods, must remain editable and persist correctly.
- Show poolmaster names and covered dates for each pool over the selected absence period.
- Run project quality and test commands only through `./planer` Docker wrappers.

## Review Focus

- New absence without a groupable pool still has a usable replacement flow and no false pool selection.
- Existing mixed pool/person rows render without losing either assignment on save.
- Date-range changes refresh coverage and maintain replacement period semantics.
- Poolmaster entries covering only part of the range are distinguishable from full coverage and no coverage.
- Read-only and approval workflow roles see the same status and notes behavior as before.

---

### Task 1: Poolmaster period data

**Files:**
- Modify: `src/app/Http/Controllers/Api/PoolController.php`
- Modify: `src/routes/api/Pool.php`
- Test: API feature coverage for poolmaster assignments by pool and date range

**Interfaces:**
- Consumes: an editable absence id and an inclusive Berlin calendar date range.
- Produces: a period query returning each matching pool id, poolmaster user id/name, and inclusive assignment dates.

- [x] Add a focused API test for full, partial, missing, and adjacent non-overlapping assignments; verify unauthenticated requests are rejected.
- [x] Add a date-range API endpoint that filters poolmaster rows by overlap and returns only the requested pools.
- [x] Run the focused API test through the isolated `./planer dev test` wrapper.

### Task 2: Replacement initialization and ordering

**Files:**
- Modify: `src/resources/js/Pages/Absences/AbsenceEditor.vue`
- Test: `src/tests/js/Pages/Absences/AbsenceEditor.test.js`

**Interfaces:**
- Consumes: `absence.user.needs_replacement`, `absence.user.pools`, and existing replacement rows.
- Produces: an ordered pool list and a new-absence default replacement row whose range follows the absence range.

- [x] Add tests for first groupable pool ordering, automatic full-period prefill, no-groupable-pool behavior, and preservation of existing rows.
- [x] Initialize defaults only for new records; never synthesize or rewrite replacements for persisted absences.
- [x] Keep replacement dates synchronized with the absence range only for the auto-created default row; leave manually edited ranges untouched.
- [x] Run the focused Vitest file through the project Docker wrapper.

### Task 3: Bootstrap editor layout and coverage cards

**Files:**
- Modify: `src/resources/js/Pages/Absences/AbsenceEditor.vue`
- Test: `src/tests/js/Pages/Absences/AbsenceEditor.test.js`

**Interfaces:**
- Consumes: ordered pools, replacement rows, and refreshed poolmaster-period data from Task 1.
- Produces: Bootstrap section layout without tabs, one visibly selected replacement choice per row, selectable pool cards followed by individual replacement, and coverage status by date range.

- [x] Add tests for changing a row between pool and individual replacement without stale values, retaining mixed legacy rows, and showing full/partial/empty poolmaster coverage.
- [x] Replace the four-tab layout with stacked Bootstrap sections; keep Beerdigungen and Dateien available in compact collapsible sections.
- [x] Keep all existing NavButton/SaveButton role-specific actions and workflow alert/notes behavior unchanged.
- [x] Run focused Vue tests, lint, formatting check, and relevant type/docs checks via `./planer`.

### Task 4: User documentation and final review

**Files:**
- Modify: `docs/manual/benutzerhandbuch/urlaubsplan.md`
- Modify: `docs/manual/technikhandbuch/api-endpunkte.md`
- Modify: `docs/superpowers/plans/2026-12-15-absence-editor-ui.md`

- [x] Update the user handbook to describe automatic primary-pool preselection and poolmaster coverage indicators.
- [x] Run `git diff --check` and the relevant Docker quality/test commands required by the repository guide.
- [x] Read back the issue comments, record implementation and verification in issue #423, then close it after all checks pass.

## Execution Notes

- Ruling: Stay on `main` as Christoph explicitly requested — the normal Codex work-branch convention is overridden for this task — this increases the risk of leaving uncommitted changes on the shared default branch.
- Ruling: Authorize poolmaster lookup through the existing `update` permission for the associated absence — a general pool index policy would deny some legitimate absence editors — the endpoint must never accept arbitrary user or pool ids.

