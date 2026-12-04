# Frontend Axios Initialization Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Prevent Vue chunks from retaining an undefined global Axios client when Vite evaluates them before the Inertia entry module.

**Architecture:** Each frontend request reads the configured `window.axios` client instead of snapshotting it at module scope. A Vitest regression imports `BibleReference` before the global is initialized, then installs a runtime client and verifies the mounted request uses it.

**Tech Stack:** Vue 3, Axios, Vite, Vitest.

**Spec:** `docs/superpowers/specs/2026-12-04-frontend-axios-initialization-design.md`

## Global Constraints

- Keep current endpoints, request payloads, and configured Axios defaults unchanged.
- Do not alter the CSP or introduce any new dependency.
- JavaScript/Vue declarations must follow the repository's JSDoc and Prettier rules.

## Review Focus

- Module imported before `window.axios` exists: test `BibleReference` with a delayed global initialization.
- Home page Bible-reference requests: assert mounted component calls the configured Axios client with the existing route.
- Other pages using module-scope Axios snapshots: replace all source occurrences and confirm no `const axios = window.axios` remains.
- Existing Axios defaults and request methods: run the full JavaScript suite and quality gate.
- Production asset chunk ordering: rebuild and inspect generated output for module-scope global captures.

---

### Task 1: Regression coverage for early chunk evaluation

**Files:**
- Create: `src/tests/js/components/LiturgyEditor/Elements/BibleReference.test.js`
- Modify: `src/resources/js/components/LiturgyEditor/Elements/BibleReference.vue`
- Modify: `src/package.json` so the canonical formatter includes the new test file.

**Interfaces:**
- Consumes: the component's existing `perikope` prop and `route('bible.text', { reference })` request.
- Produces: no new public interface; test proves requests work when the component module loads before `window.axios` is available.

- [ ] Write a test that leaves `window.axios` undefined while dynamically importing `BibleReference`, then installs a mocked Axios client and mounts the component with a Bible reference.
- [ ] Run only that test and verify the current implementation fails because the module captured `undefined`.
- [ ] Replace the module-scope global snapshot with `window.axios` access at request time.
- [ ] Rerun the focused test and verify the request is made with the expected route.

### Task 2: Remove other early global snapshots

**Files:**
- Modify every JavaScript/Vue source file matching `const axios = window.axios` under `src/resources/js`.

**Interfaces:**
- Consumes: the configured browser Axios client and all current request call sites.
- Produces: source modules no longer depend on `window.axios` existing during module evaluation, while requests keep using the runtime-configured client.

- [ ] Remove each module-scope snapshot and change its existing request call sites to access `window.axios` at runtime.
- [ ] Confirm `rg -n 'const axios = window\.axios' src/resources/js` returns no matches.
- [ ] Run the complete JavaScript test suite.

### Task 3: Verify formatting, quality, and built assets

**Files:**
- Verify: all changed JavaScript/Vue files and generated Vite build output.

- [ ] Run `./planer dev format:check` with the changed file list if the container detector misses working-tree files.
- [ ] Run `./planer dev quality` and the required test command `./planer dev test --no-browser --no-js`.
- [ ] Rebuild frontend assets and confirm the generated `Chunk-Calendar` no longer assigns `window.axios` to a module-scope local.
- [ ] Run `git diff --check` and inspect the final diff.
- [ ] Commit the fix with a German Conventional Commit message referencing the GitHub issue.
