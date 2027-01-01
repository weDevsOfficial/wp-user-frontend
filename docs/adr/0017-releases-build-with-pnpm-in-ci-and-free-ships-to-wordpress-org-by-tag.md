---
id: wpuf-adr-0017
title: "Releases build with pnpm in CI and free ships to wordpress.org by tag"
status: "Accepted (amended 2026-12-09 for the fork dry run and the e2e workflow)"
version: 5.0.0
as_of: "free 98f02fd2"
scope: free
ui: both
areas: [build, release, ci, i18n]
related: [wpuf-adr-0008, wpuf-adr-0010, wpuf-adr-0013]
supersedes: []
superseded_by: []
code_paths:
  - wp-user-frontend/package.json
  - wp-user-frontend/bin/
  - wp-user-frontend/.github/workflows/deploy-org.yml
  - wp-user-frontend/.github/workflows/e2e-wpuf.yml
  - wp-user-frontend/.distignore
last_verified: 2026-12-07
---

# Releases build with pnpm in CI and free ships to wordpress.org by tag

Status: Accepted (amended 2026-12-09 for the fork dry run and the e2e workflow)

## Summary

Free builds with pnpm from source in CI on a `v*` tag: `deploy-org.yml` builds, zips and deploys to wordpress.org through the 10up action. 4.x used npm, Grunt and Vite and committed some built files; 5.0.0 keeps generated assets out of git and verifies them before zipping. The Pro add-on is built and shipped separately.

## Context

- Built bundles in git caused conflicts and stale releases, and a 4.x release once shipped without a built bundle.

## Rule

- **[Free]** Toolchain: pnpm (`packageManager` in `free:package.json`), Node from `.nvmrc`, `@wordpress/scripts` webpack for admin and frontend, `tools/admin-css` for Tailwind 4, Grunt only for the two Tailwind 3 classic sheets and the POT step.
- **[Free]** Scripts: `release` (install, clean, build, i18n, zip) and `build` (tailwind, admin, frontend, admin-css, user-directory, blocks, sanitize, verify). Helpers in `bin/`: `build-outputs.mjs`, `verify-build.mjs`, `sanitize-dist.mjs` (no remote assets), `prune-chunks.mjs`, `make-pot.mjs`, `version-replace.mjs` (stamps `WPUF_SINCE`; `--check` fails on unstamped placeholders), `zip.mjs` (refuses source folders such as `docs/`), `build.sh --legacy=<ref>` (classic copy).
- **[Free]** A tag `v*` on the organisation repository runs `.github/workflows/deploy-org.yml`: placeholder check, pnpm build, POT, Composer without dev packages, `verify-build.mjs --release`, `zip.mjs`, GitHub Release, deploy to wordpress.org SVN.
- **[Free]** The same tag on a fork is a dry run: the zip is uploaded as the `plugin-zip` workflow artifact, no GitHub Release is made, and the 10up step runs with `dry-run` and placeholder SVN credentials, so nothing reaches wordpress.org.
- **[Free]** e2e (`.github/workflows/e2e-wpuf.yml`, Pro has `e2e-wpuf-pro.yml`) runs only on forks, on push, pull request or by hand (no schedule). One `build` job builds both plugins once, including Pro's User Directory module (its Composer autoloader and webpack build, as the Pro release builds them), and caches the generated files keyed by the build inputs. Ten named groups then each start their own wp-env, activate the plugins with `wp --skip-plugins` and fail if one stays inactive.
- **[Free]** Docs never ship: `.distignore` drops `/docs`, `.gitattributes` has `/docs export-ignore`, and `zip.mjs` refuses `docs/`.
- **[Free] both UIs.** Both UIs ship in the same zip; the classic copy's built files are committed under `assets/legacy/` because the 4.x build cannot run in CI.

## Settings that change it

None. The rule holds on every site.

## Worked example

- A release tag `v5.0.0` with an unstamped `WPUF_SINCE` fails at the placeholder check, before any build.

## Edge cases

- A new build output missing from `bin/build-outputs.mjs` fails `verify-build.mjs`.
- A change to the e2e build steps alone does not change the asset cache key (it hashes the plugin files, not `.github`): bump the key's version (`e2e-assets-v3`) so an old cache is not reused.

## Why

- Reproducible releases from a clean clone; a missing asset fails CI instead of shipping.

## Consequences and risks

- Every new output must be listed in `bin/build-outputs.mjs`.

## Recommendations

- None for 5.0.0.

## Known gaps

- None found while verifying.

## Rules for agents

- Do run `node bin/version-replace.mjs` before tagging.
- Do use pnpm only.
- Do not commit generated assets (except `assets/legacy/`).
- Do not release from a fork: a fork tag is only a dry run (artifact zip, no GitHub Release, 10up dry run).
- Do not commit a `package-lock.json` in the plugin root.

## Related

- ADR 0008, ADR 0010, ADR 0013, [reference/build-release-and-testing.md](reference/build-release-and-testing.md).

_Verified against free `6f5b6dec` (WP User Frontend 5.0.0 release candidate) on 2026-12-07; checks are listed in [verification-5.0.0.md](reference/verification-5.0.0.md)._
