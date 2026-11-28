# Strict Type Checking for Vue Components — Design

## Intent

Establish a useful, mandatory type check for all 340 Vue single-file components as the next frontend-quality step in #168. The repository currently has no TypeScript source, no `tsconfig`, and no JSDoc `@ts-check` markers, so checking only TypeScript files would provide no meaningful coverage.

## Goals

- Type-check every Vue component's template and script with strict TypeScript diagnostics.
- Keep the existing JavaScript source format initially and use JSDoc where types are needed.
- Make the check reproducible in Docker and part of the existing PR quality workflow.
- Fix real findings without broad `any`, `@ts-ignore`, baseline, or file-exclusion workarounds.

## Non-goals

- Mass-convert Vue components or all JavaScript files to TypeScript syntax.
- Type-check tests, Vite configuration, and unrelated build scripts in this first gate.
- Change runtime behavior or introduce a frontend framework migration.

## Approaches Considered

1. **Strict `vue-tsc` with `allowJs` and `checkJs` — selected.** Vue SFC templates and their existing JavaScript scripts are checked while preserving `.vue` and `.js` files. JSDoc supplies explicit contracts incrementally. This fulfills the requested all-components coverage without a mass syntax rewrite.
2. **Convert all component scripts to TypeScript first.** This makes the language boundary explicit, but would create broad mechanical churn before the type findings are known and would still require typing shared JavaScript modules.
3. **Run `vue-tsc` only on TypeScript script blocks.** There are currently no `lang="ts"` blocks or TypeScript source files, so this would produce a nominal command without checking the existing component code.

## Design

- Add `typescript` and `vue-tsc` as direct development dependencies.
- Add a `tsconfig.json` whose project covers `resources/js/**/*.vue` and its JavaScript modules. Enable `strict`, `allowJs`, `checkJs`, and `noEmit`; skip checking third-party declaration internals. Exclude tests and root build configuration.
- Add `npm run typecheck` as the stable entry point.
- Add that command to `./planer dev quality`. The existing GitHub PR workflow already invokes this quality command, so it will enforce the new gate without a separate workflow.
- Resolve diagnostics with correct JSDoc, explicit component props/emits, and accurate types at module boundaries. Do not suppress errors broadly.
- Update `QUALITY.md` and #168 with the verified gate and counts after the check is clean.

## Risks and Acceptance

`checkJs` may expose substantial existing typing debt in Vue scripts and imported application modules. Measure the full diagnostic set before remediation; if the work separates naturally into large areas, split implementation into linked issues while keeping the required full check disabled until it passes cleanly. Acceptance requires zero type-check diagnostics across all Vue components, plus passing typecheck, format check, production build, JavaScript tests, and `./planer dev quality`.

## Issue

Implementation is tracked by [#176](https://github.com/pfarr-tools/pfarrplaner/issues/176), under the umbrella issue #168.
