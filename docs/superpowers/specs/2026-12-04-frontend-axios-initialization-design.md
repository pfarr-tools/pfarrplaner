# Frontend Axios Initialization Design

## Intent

Prevent Vue components from capturing `window.axios` before the Inertia entry module initializes it. The initial Vite chunk graph evaluates shared chunks before the entry module body, so a module-scope snapshot can remain `undefined` for the whole page lifetime.

## Goals and limits

- Replace module-scope `window.axios` snapshots in frontend modules with call-time access to the configured browser client.
- Add a regression test that imports `BibleReference` before the browser global is initialized and verifies it can still load a Bible reference after mount.
- Preserve existing request behavior and the configured Axios defaults.
- Do not change the CSP, API endpoints, request semantics, or user workflows.

## Approach

Read `window.axios` at the point each request is made instead of capturing it at module scope. This avoids module evaluation order dependence and preserves the configured runtime client used by the app and component tests. Importing the Axios package directly bypassed those runtime clients; moving global initialization into a bootstrap script would leave modules coupled to script ordering.

## Verification

Run the focused Vitest regression first and confirm it fails against the current module-scope snapshot. Then run the JavaScript suite, formatting and quality checks, and rebuild the frontend assets to confirm no generated chunk captures `window.axios` at module scope.
