---
id: wpuf-ref-build-release-and-testing
title: "Build, release and testing"
status: Accepted
version: 5.0.0
as_of: "free 98f02fd2"
scope: free
ui: both
areas: [build, release, testing]
related: [wpuf-adr-0017, wpuf-adr-0014]
code_paths:
  - wp-user-frontend/package.json bin/ .github/workflows/ tests/
last_verified: 2026-12-09
---

# Build, release and testing

## 1. Purpose and ownership
**[Free]** How the plugin is built, released and tested (ADR 0017).

## 2. Entry points and bootstrap
`pnpm run build`, `pnpm run release`, `.github/workflows/deploy-org.yml` on a `v*` tag.

## 3. Key classes
`bin/build-outputs.mjs`, `verify-build.mjs`, `sanitize-dist.mjs`, `prune-chunks.mjs`, `make-pot.mjs`, `version-replace.mjs`, `zip.mjs`, `build.sh`; `webpack.admin.config.js`, `webpack.frontend.config.js`, `tools/admin-css/`.

## 4. Execution flow
`build` runs tailwind, admin, frontend, tailwind-minify, admin-css, user-directory, blocks, sanitize and verify (`free:package.json`, script `build`). The release workflow checks placeholders, builds, makes the POT, installs Composer without dev packages, verifies, zips, publishes a GitHub Release and deploys to wordpress.org.

## 5. Hooks
Not applicable.

## 6. Data storage
Built files are git-ignored except `assets/legacy/`.

## 7. REST and AJAX endpoints
Not applicable.

## 8. Permissions
Releases run only from the organisation repository; a tag on a fork is a dry run (zip artifact, no GitHub Release, 10up dry run). e2e CI runs only on forks.

## 9. Classic UI
`bin/build.sh --legacy=<ref>` rebuilds the classic copy; its assets are committed.

## 10. Dependencies
pnpm, Node from `.nvmrc`, Composer, PHP 8.0 platform.

## 11. Extension points
Not applicable.

## Testing
| Suite | Where | Run |
|---|---|---|
| PHPUnit 9.6 (WordPress test library), including `QueryCount*Test` | `tests/php` | `php vendor/bin/phpunit --filter <Test>` with `WP_TESTS_DIR` and `WP_CORE_DIR` |
| Jest | `src/admin/**`, `src/frontend` | `pnpm run test:shared`, `test:stores`, `test:form-builder`, `test:ai-form-builder`, `test:frontend` |
| Playwright | `tests/e2e` (`playwright.config.ts`: setup, e2e, api, parity projects) | `--project <name>`; e2e is sharded |
| Contracts | `tests/contracts` | `static-hooks.php`, `endpoints.php`, `runtime-recorder.php`, `diff.php` |
| CI | `.github/workflows/` | `main.yml`, `phpcs.yml`, `e2e-wpuf.yml` (forks only: one build job, cached by build inputs, then ten wp-env groups), `guard-build-untracked.yml`, `deploy-org.yml` |

## Known gaps
None found.

_Verified against free `6f5b6dec` on 2026-12-07, CI and release rows against `98f02fd2` on 2026-12-09; checks are listed in [verification-5.0.0.md](verification-5.0.0.md)._
