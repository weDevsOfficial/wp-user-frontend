---
name: wpuf-release
description: Release WP User Frontend free (5.x) to wp.org through the 10up GitHub Actions pipeline (not Appsero), together with the Pro release of the same version. Merge the release PRs, bump version + changelog + upgrade notice, stamp WPUF_SINCE with bin/version-replace.mjs, check the package locally, then push tag vX.Y.Z to weDevsOfficial/wp-user-frontend where `.github/workflows/deploy-org.yml` builds with pnpm, zips with `bin/zip.mjs`, publishes a GitHub Release and deploys to wp.org SVN (10up). Pro (tag on weDevsOfficial/wpuf-pro, 7 plan zips, Appsero upload) follows the wpuf-pro-release skill in the Pro repo. Trigger on "release wpuf", "ship wpuf X.Y.Z", "publish wpuf", "/wpuf-release". Also covers changelog keyword phrasing for wp.org ranking (frontend post, user directory, membership, user profile, user registration).
---

# WP User Frontend Release (free via 10up, Pro alongside)

Free: pushing tag `vX.Y.Z` to `weDevsOfficial/wp-user-frontend` runs
`.github/workflows/deploy-org.yml`:

1. `node bin/version-replace.mjs --check`: the tag fails if any `WPUF_SINCE` placeholder is left.
2. pnpm (version from `packageManager`), Node from `.nvmrc`, PHP 8.0 with WP-CLI and `memory_limit=-1`.
3. `pnpm install --frozen-lockfile && pnpm build` (once; ends with `bin/verify-build.mjs`, which checks every
   generated asset, the React screens and their lazy chunks).
4. `pnpm run i18n` (POT through `bin/make-pot.mjs`, WP-CLI `make-pot` over PHP, `src/admin` and the built bundles).
5. `composer install --no-dev --optimize-autoloader`, then `node bin/verify-build.mjs --release`.
6. `node bin/zip.mjs --out "$RUNNER_TEMP/release" --skip-verify --keep-vendor` (versions agree, forbidden-file
   and lint checks on the unpacked zip).
7. Changelog extract, **GitHub Release** with the zip, then the **wp.org SVN deploy** (10up, last).

SVN secrets `WPORG_SVN_USERNAME` / `WPORG_SVN_PASS` live on the upstream repo only. Locally the one
release command is `pnpm release` (Grunt has no release task).

## Free and Pro ship together

Since 5.0.0 free and Pro carry the same version and are released together. Each one refuses an older
partner (ADR 0006: free's `includes/Platform/VersionGuard.php`, Pro's `includes/Platform_Guard.php`,
checks on `WPUF_PLATFORM_VERSION` / `WPUF_PRO_PLATFORM_VERSION`): the site shows a notice with an
"Update ... now" button (`admin-post.php?action=wpuf_update_pro_now` / `wpuf_update_free_now`: a fresh
update check, then WordPress's own plugin upgrade). Nothing is force-updated; when WordPress automatic
updates are on for the partner, a `wp_maybe_auto_update` run is scheduled within a minute. Free keeps
working on its own meanwhile; Pro stays off until both match.

So for every release:
- The readme `== Upgrade Notice ==` for the version says what the admin must know (for 5.0.0: needs PHP 8.0,
  update WP User Frontend Pro to 5.0.0 at the same time).
- When a release starts to need something new from its partner, raise the platform constant on the side that
  provides it and `REQUIRED_PRO_PLATFORM` / `REQUIRED_PRO_VERSION` (free) or `REQUIRED_FREE_PLATFORM` /
  `REQUIRED_FREE_VERSION` (Pro) on the side that needs it.
- Keep the window between the free wp.org deploy and the Pro Appsero upload short (see the golden path).

## 10up is the sole publisher (Appsero auto-release is off)

- **Generated assets are untracked (gitignored, `/assets/*` plus the listed outputs)**: built once in CI and
  shipped by the 10up action from the **working tree** minus `.distignore`. `guard-build-untracked.yml` fails
  any PR or push that re-tracks them. Third-party libs, hand-written classic assets and the classic UI's
  committed builds under `assets/legacy/` stay tracked.
- **Never set `BUILD_DIR`** on the 10up action: it would sync only the git-tracked set and strip the untracked,
  CI-built assets. The action runs with `dry-run: false`, `SLUG: wp-user-frontend`.
- `.distignore` controls what ships (root-anchored `/src`, `/bin`, `/tests`, `/tools`, `/docs`, `/.claude`,
  `/openspec`, `/qa-stories`, `/dist`, build configs, lockfiles, `/includes/Legacy/DEVELOP_REF`, `*.map`,
  `CLAUDE.md` anywhere, the user-directory npm project files).
- `bin/zip.mjs` (`pnpm zip`): checks WPUF_VERSION = header `Version` = readme `Stable tag` (= the git tag in
  CI), runs `verify-build --release` unless `--skip-verify`, copies through `.distignore`, installs production
  Composer packages in the copy (unless `--keep-vendor`), writes `wp-user-frontend-v<version>.zip` (default
  `dist/`), then checks the unpacked zip: one folder, every generated asset (`bin/build-outputs.mjs`), no
  sources, dev files, maps, dot-files or dev Composer packages, every PHP file lints.
- `pnpm release` = `pnpm install --frozen-lockfile && pnpm clean && pnpm build && pnpm run i18n && pnpm zip`.

## Golden path

Never tag, release or dry-run in the fork (`arifulhoque7/*`): `deploy-org.yml` and Pro's `release.yml` fire
on any `v*` tag. Tags go to the org repos only.

```bash
# 0. Merge the work. The release PRs (free and Pro) are merged into develop on the org repos after green
#    checks (for 5.0.0: weDevsOfficial/wp-user-frontend#1993 and weDevsOfficial/wpuf-pro#1732). Close the
#    PRs they supersede with a comment that points to the PR carrying the work.

# 1. Draft the changelog to a file (one entry per line, no header, user-facing only).
#    Phrase entries with the wp.org tag keywords where truthful (see below).
cat > /tmp/wpuf-cl.md <<'EOF'
Fix – Tag suggestions not loading in the frontend post form builder.
New – Search and filtering in the user directory.
EOF

# 2. Prepare in a tmp clone (bump + changelog + tag, no push, no build):
rm -rf /tmp/wpuf-rel
git clone --branch develop git@github.com:weDevsOfficial/wp-user-frontend.git /tmp/wpuf-rel
cd /tmp/wpuf-rel
git config user.email hoquea57@gmail.com; git config user.name arifulhoque7
~/wpuf-release.sh X.Y.Z --no-clone --skip-build --skip-push --wp-tested <WP version> --changelog-file /tmp/wpuf-cl.md -y
# --wp-tested is required non-interactively (else it prompts and exits).
# Always --skip-build: the script's build path still runs npm ci + `grunt release`, which no longer exist.

# 3. Finish what the script does not cover, as a new commit, then move the unpushed tag:
pnpm install --frozen-lockfile
pnpm version:stamp            # bin/version-replace.mjs: WPUF_SINCE -> WPUF_VERSION from wpuf.php (or --version X.Y.Z),
                              # in wpuf.php, wpuf-functions.php, uninstall.php, includes, Lib, templates, admin, class, views, src,
                              # assets/js, modules/user-directory; .php, .js, .jsx, .ts, .tsx and .css (the script only stamps includes/)
pnpm version:check            # must list nothing (deploy-org.yml runs the same check and fails the tag)
#   readme.txt: the script writes "= vX.Y.Z (...) =", shipped entries use "= X.Y.Z (...) =": fix it.
#   readme.txt: add "= X.Y.Z =" with the upgrade notice at the top of "== Upgrade Notice ==" when admins must
#               act (PHP floor, update Pro together, a breaking setting).
#   changelog.txt: add "= vX.Y.Z (D Month, YYYY) =" + the same bullets.
#   readme.md: regenerate with `npx grunt readme` (grunt-wp-readme-to-markdown).
git add -u && git commit -m "chore: prepare X.Y.Z: @since stamps, changelog"
git tag -d vX.Y.Z && git tag -a vX.Y.Z -m "release version X.Y.Z"

# 4. Local package check (recommended for every release, required for a major one):
#    run it from a fresh clone of the pushed branch, see "Local build traps" below.
WP_CLI=/path/to/wp-php8-wrapper pnpm release   # zip in dist/; then "Release build check" in docs/build-and-test.md

# 5. Go live, in this order:
git push origin develop && git push origin vX.Y.Z     # free tag before master
gh run watch --repo weDevsOfficial/wp-user-frontend
#    Pro: tag the same version on weDevsOfficial/wpuf-pro (wpuf-pro-release skill). Its GitHub Release reaches
#    no customer until the Appsero upload, so upload the plan zips to Appsero as soon as the free wp.org
#    deploy is green: that keeps the "update the partner" window short.
#    Then merge develop into master; push master only when the merge tree equals the tag tree
#    (main.yml syncs readme.txt to SVN trunk on every master push).

# 6. Post-release verification (below), then sync the fork: git push fork develop master
```

When the release ships through an integration PR instead: merge it
(`gh pr merge --merge --subject "Release X.Y.Z: ... (#N)"`), tag the merge commit with an annotated
`vX.Y.Z`, push the tag, then Pro, then master as above.

`~/wpuf-release.sh` flags: `--no-clone`, `--skip-build`, `--skip-push`, `--wp-tested X.Y`,
`--changelog-file PATH`, `--repo URL`, `--branch`, `--remote`, `-y`.

After the release: close the issues the release fixed (only issues that are both fixed and released), and
update the release issue and QA handoff.

## Local build traps

- **POT**: `bin/make-pot.mjs` runs `wp` or `$WP_CLI`. WP-CLI must run on PHP 8.x with `-d memory_limit=-1`
  (parsing the bundles peaks near 1 GB). If the default `php` is older, point `WP_CLI` at a wrapper script
  that runs `exec /path/to/php8x -d memory_limit=-1 /path/to/wp-cli.phar "$@"`.
- **Composer**: the lock file targets PHP 8.0+. Under PHP 7.4 it fails with "Your lock file does not contain
  a compatible set of packages". Run Composer through PHP 8.x (Pro's grunt zip step calls plain `composer`:
  put a PHP 8.x `php` shim first on `PATH` for a local Pro release).
- **Build**: only your entry while developing; the full `pnpm build` for every package.
- **Fresh clone**: test zips built from a fresh clone of the pushed branch, never from a working checkout.

## Post-release verification (a green workflow is not a working package)

```bash
V=X.Y.Z; P=X.Y.W   # P = previous version
curl -sL "https://downloads.wordpress.org/plugin/wp-user-frontend.$V.zip" -o /tmp/w.zip
unzip -l /tmp/w.zip | grep -c 'assets/js/screens/form-builder.js'   # want >=1 (React admin)
unzip -l /tmp/w.zip | grep -c 'assets/js/frontend/forms.js'         # want >=1 (React frontend)
unzip -l /tmp/w.zip | grep -c 'includes/Legacy/Bootstrap.php'       # want 1 (classic UI)
unzip -l /tmp/w.zip | grep -c '\.claude\|CLAUDE.md\|/src/'          # want 0
curl -s "https://plugins.svn.wordpress.org/wp-user-frontend/trunk/readme.txt" | grep 'Stable tag'   # == $V
curl -sI "https://plugins.svn.wordpress.org/wp-user-frontend/tags/$V/wpuf.php" | head -1            # 200
# no-break proof: unpack $V and $P zips and `diff -rq`; account for every changed CSS/JS file
```

Then install the wp.org zip and one Pro plan zip on a fresh site and on a site updated from the previous
release (check the new UI is on, the Settings "Switch to the classic design" notice, no version notice once
both match), with the AI mock, and run `releaseSmokeTest` + `aiFormBuilderTest` (`docs/build-and-test.md`,
"Release build check").

## Version sync (must equal the tag, no `v`)

`wpuf.php` `Version:` header, `define( 'WPUF_VERSION', ... )`, `package.json` `version`, `readme.txt`
`Stable tag`. The script bumps all four; `bin/zip.mjs` re-checks header / WPUF_VERSION / Stable tag (+ tag in
CI) and fails the workflow on a mismatch. Tag = `vX.Y.Z`, Stable tag = `X.Y.Z`. Every `WPUF_SINCE`
placeholder is stamped (`pnpm version:stamp`, checked by `pnpm version:check` and by the workflow). `Requires
PHP` (8.0) and `Requires at least` (6.6) change only on purpose, together with `WPUF_MIN_PHP` and Composer
`config.platform.php`.

## Changelog (WPUF free format)

`readme.txt` under `== Changelog ==` (wp.org), `changelog.txt` and `readme.md` mirror it:

```text
= X.Y.Z (D Month, YYYY) =        (readme.txt)
= vX.Y.Z (D Month, YYYY) =       (changelog.txt)
* Security – ...
* Fix – ...
* New – ...
```

The workflow takes the first block of `readme.txt` (`/^= v?[0-9]/`) as the GitHub Release body.
**User-facing only: never put dev, chore or refactor commits in the changelog.**

### Keyword phrasing (wp.org ranking)

The changelog ships with every release and feeds wp.org search relevance. Entries carry the plugin's
**5 wp.org tags** verbatim wherever they honestly apply:

```
frontend post · user directory · membership · user profile · user registration
```

(Those 5 are the `Tags:` header in `readme.txt`; only the first 5 count.)

Rules:

- **Name the feature area in full, not the shorthand.** Prefer the tag phrase over the internal term.
- Applies to **small fixes and enhancements too**, as long as it stays accurate.
- **Never fabricate.** The keyword must describe what the change truly touched. A checkbox-styling fix in the
  form builder is a *frontend post form* fix, not a membership fix.
- One natural keyword per entry; don't cram all 5 into one line.
- Chore and dev commits stay out entirely.

| Instead of | Write |
|---|---|
| `Fix – Tags suggestions not loading in form builder` | `Fix – Tag suggestions not loading in the frontend post form builder` |
| `Fix – Checkbox styling in form builder` | `Fix – Checkbox styling in the frontend post form builder` |
| `Fix – Restore edit button for CPT published posts` | `Fix – Restore edit button for custom post type frontend posts in the user dashboard` |
| `Enhance – Directory search` | `Enhance – Search and filtering in the user directory` |
| `Fix – Profile fields not saving` | `Fix – User profile fields not saving from the frontend profile form` |
| `Enhance – Pack assignment` | `Enhance – Membership subscription pack assignment` |
| `Fix – Registration email verification` | `Fix – Email verification during user registration` |

Description and FAQ copy is edited straight on wp.org via the `wporg-readme-svn-push` skill (no release
needed). The changelog can only ship with a release, so land the keywords at draft time (step 1).

## Pro companion release (summary)

Full steps: the `wpuf-pro-release` skill in `wpuf-pro/.claude/skills/`. In short: bump `wpuf-pro.php` header +
`WPUF_PRO_VERSION` + `package.json`, `changelog.txt` block, `node tools/version-replace.mjs` (`WPUF_PRO_SINCE`),
tag `vX.Y.Z` on `weDevsOfficial/wpuf-pro`; `release.yml` builds the 7 plan zips on its own (no free checkout),
checks them with `tools/verify-zips.mjs` and publishes a GitHub Release; then the plan zips are uploaded to
Appsero by hand. Pro counts as released only after that upload.

## Workflow facts

- `deploy-org.yml`: trigger any `v*` tag; steps as in the first section; release notes and zip are written to
  `$RUNNER_TEMP` so nothing extra reaches SVN.
- `main.yml`: on every `master` push, syncs `readme.txt` (+ `.wordpress-org/` assets) to SVN trunk via
  `10up/action-wordpress-plugin-asset-update`. That is why the tag goes first: a master push before the tag
  deploy points wp.org at a missing `tags/X.Y.Z`.
- `phpcs.yml` (PRs, PHP 8.0) lints whole changed PHP files; `e2e-wpuf.yml` skips on the org repos (runs on
  forks); `guard-build-untracked.yml` keeps generated assets out of git.

## Gotchas

- A green workflow does not prove wp.org got a working package; only the post-release block does.
- PolinRider hooks block `--amend`, force and rebase on `develop`: make new commits; re-tag an unpushed tag
  via `git tag -d` + a fresh `git tag -a`.
- `git push -q` through the local pre-push hook can report a failure while the push succeeded; rerun without
  `-q` before assuming a rejection.
- wp.org rate-limits the indexer: avoid more than one release per ~24h.
- Stamping pulls legacy files into the PHPCS scope of the next PR that touches them (CI lints whole changed
  files): budget for `phpcbf` + a few manual fixes.
- After release, sync `develop` and `master` on fork and upstream; delete any release tag that reached the
  fork by mistake (`git push fork :refs/tags/vX.Y.Z`).

## Repo facts

- Repo `weDevsOfficial/wp-user-frontend`, branch `develop`, slug `wp-user-frontend`, fork
  `arifulhoque7/wp-user-frontend`.
- Main file `wpuf.php`, tag `vX.Y.Z`. Build: pnpm (`packageManager`), Node from `.nvmrc`, Composer, PHP 8.0
  (the plugin minimum since 5.0.0); Grunt only for the POT wrapper, the readme regeneration and the Tailwind 3
  classic sheets.
- Generated assets are gitignored (built in CI); `.distignore` controls the package.
