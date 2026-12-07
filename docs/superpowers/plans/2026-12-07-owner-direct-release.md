# Owner-Direktrelease Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add an explicit `--direct` mode that lets a GitHub repository admin push a release commit to `main` and its matching annotated tag, while keeping the PR flow as default.

**Architecture:** Extend the root `scripts/release.sh` argument parser and split release completion into the existing PR route and the new admin-checked direct route. The tag-triggered release workflow remains responsible for running quality gates before publication or deployment.

**Tech Stack:** Bash, Git, GitHub CLI (`gh`), Node/npm release tooling, Markdown documentation.

**Spec:** `docs/superpowers/specs/2026-12-07-owner-direct-release-design.md`

## Global Constraints

- `--direct` must be explicitly supplied; the existing PR route remains the default.
- Direct mode requires an authenticated GitHub user with `admin` permission on the repository.
- Direct mode pushes the release commit to `main` before creating and pushing its annotated version tag.
- Pushes are fast-forward only; never use force-push or a general ruleset bypass.
- Release tags continue to trigger `.github/workflows/release.yml`, whose quality gate precedes all release publication and production deployment jobs.
- Update the README, installation/migration handbook, and technical deployment handbook.

## Review Focus

- Non-admin identity: reject before release files, commits, pushes, or tags change; test in `scripts/tests/release_process_test.sh`.
- Omitted `--direct`: retain the existing branch push and PR creation; test both routes in `scripts/tests/release_process_test.sh`.
- Existing local or remote version tag: abort before pushing `main`; test the preflight ordering in `scripts/tests/release_process_test.sh`.
- Remote `main` advances after the initial fetch: rely on a normal non-forced push and report rejection; test that direct push never uses `--force` in `scripts/tests/release_process_test.sh`.
- Tag push fails after `main` succeeds: report the exact version tag and retry command; verify the message and documented partial-failure recovery in `scripts/tests/release_process_test.sh` and release docs.

---

### Task 1: Add explicit owner-only direct release mode

**Files:**
- Modify: `scripts/release.sh`
- Test: `scripts/tests/release_process_test.sh`
- Modify: `README.md`
- Modify: `docs/admin/installation-und-migration.md`
- Modify: `docs/manual/technikhandbuch/deployment.md`

**Interfaces:**
- CLI: `./planer release [major|minor|patch] [--direct]`
- Direct authorization: `gh repo view --json nameWithOwner`, `gh api user`, and `gh api repos/{owner}/{repo}/collaborators/{login}/permission`; continue only when permission is `admin`.
- Default route: unchanged release branch push and `gh pr create` behavior.
- Direct route: after release commit creation, push the commit to `refs/heads/main` without force, then create and push annotated tag `vVERSION` on that commit.

- [ ] **Step 1: Add failing release-process assertions** for parsing `--direct`, admin permission validation, direct commit-before-tag push order, duplicate-tag preflight, non-forced push, unchanged default PR route, and tag-push recovery output.
- [ ] **Step 2: Run `bash scripts/tests/release_process_test.sh`** and confirm the new direct-mode assertions fail while existing assertions still pass.
- [ ] **Step 3: Implement the direct release route** in `scripts/release.sh`; reject invalid argument combinations and perform the admin check before any working-tree mutation. Keep `publish` PR validation intact.
- [ ] **Step 4: Update all three release guides** with the default PR command, the `--direct` owner command, and partial-failure recovery if the main push succeeds but tag push fails.
- [ ] **Step 5: Run `bash -n scripts/release.sh`, `bash scripts/tests/release_process_test.sh`, and `git diff --check`**; confirm the default route assertions and direct-mode assertions pass.
- [ ] **Step 6: Run required main gates**: `./planer dev format:check`, `./planer dev quality`, and `./planer dev test --no-browser --no-js`.
- [ ] **Step 7: Commit the issue-linked changes** with a Conventional Commit message that closes #401; push `main` only after all required gates pass.
