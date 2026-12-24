DESCRIPTION: WPUF build, lint, and test commands.
Read when setting up the dev loop or before running CI-equivalent checks locally.

# Build & Test

## Frontend (wp-scripts + Tailwind CLI)

```bash
pnpm build                           # Production build (all entry points), ends with bin/verify-build.mjs
pnpm run build:admin                 # React admin apps in one wp-scripts build (webpack.admin.config.js)
WPUF_ENTRY=form-builder pnpm run build:admin  # one admin entry, see the list below
pnpm run build:frontend              # React frontend apps (webpack.frontend.config.js), then prune-chunks, account-sections, frontend-css check
WPUF_ENTRY=forms pnpm run build:frontend      # one frontend entry, see the list below
pnpm run build:form-builder          # alias of WPUF_ENTRY=form-builder (admin)
pnpm run build:forms-list-screen     # alias of WPUF_ENTRY=forms-list-screen (admin)
pnpm run build:subscriptions         # alias of WPUF_ENTRY=subscriptions (admin JS only, not the sheet)
pnpm run build:settings-screen       # WPUF_ENTRY=settings-screen + its Tailwind 4 sheet
pnpm run build:ai-form-builder       # WPUF_ENTRY=ai-form-builder + its Tailwind 4 sheet
pnpm run build:admin-css             # every Tailwind 4 admin sheet (tools/admin-css); one: node tools/admin-css/build.mjs <settings|subscriptions|forms|forms-list|onboarding|pages|ai-form-builder>
pnpm run build:blocks                # Gutenberg blocks (webpack.config.js)
pnpm run build:user-directory        # Build user directory module (npm inside modules/user-directory)
pnpm run build:css                   # Tailwind 3 via Grunt: frontend/account.css + frontend-subscriptions.min.css
WPUF_ENTRY=form-builder pnpm run dev:admin    # watch one admin entry
WPUF_ENTRY=account-page pnpm run dev:frontend # watch one frontend entry
pnpm run dev:user-directory          # Dev mode for user directory module
```

`WPUF_ENTRY` names (an unknown name throws and lists the valid ones):
- `webpack.admin.config.js`: apps `form-builder`, `forms-list-screen`, `subscriptions`, `settings-screen`, `ai-form-builder`, `admin-app` (the app shell), `registration-promo`, `onboarding`, `welcome`, `help`, `tools`, `transactions`, `user-directories`, `coupons-promo`, `modules-preview`, `premium`, `dashboard`; shared layer `admin-runtime`, `admin-ui`. Output `assets/js/screens/<name>.js` + `.asset.php` (+ lazy chunks). Admin entries import no CSS: screen sheets come only from `tools/admin-css`.
- `webpack.frontend.config.js`: apps `forms`, `account-page`, `login`, `plans`, `checkout`, `dashboard`, `user-directory`; shared `runtime` (the kit). Output `assets/js/frontend/<name>.js` + `.asset.php` and `assets/css/frontend/<name>.css` + `-rtl.css`.

## Jest

```bash
pnpm run test:shared                 # src/admin/shared (filters contract, store contract, api, ui helpers)
pnpm run test:stores                 # admin app stores (src/admin/apps/stores.jest.config.js)
pnpm run test:form-builder           # form builder
pnpm run test:ai-form-builder        # AI form builder
pnpm run test:frontend               # src/frontend (kit, form store, payload, account store)
```

## Release

```bash
pnpm release                         # install, clean, build once, POT, zip + zip checks (bin/zip.mjs)
pnpm zip                             # zip + checks only, on the current build
pnpm run i18n                        # POT only (bin/make-pot.mjs, needs WP-CLI)
pnpm version:stamp                   # bin/version-replace.mjs: WPUF_SINCE -> WPUF_VERSION from wpuf.php (or --version x.y.z)
pnpm version:check                   # list files that still carry WPUF_SINCE (deploy-org.yml fails the tag on any)
```

Full steps: the `wpuf-release` skill.

### Local build traps

- **POT on a machine whose default `php` is old.** `bin/make-pot.mjs` runs `wp` (or the path in `$WP_CLI`). WP-CLI must run on PHP 8.x with no memory limit: parsing the built bundles peaks near 1 GB. Point `WP_CLI` at a small wrapper script, for example one that runs `exec /path/to/php8x -d memory_limit=-1 /path/to/wp-cli.phar "$@"`.
- **Composer on an old default `php`.** The lock file targets PHP 8.0+, so `composer install` under PHP 7.4 fails with "Your lock file does not contain a compatible set of packages". Run Composer through a PHP 8.x binary. Pro's `grunt zip-*` tasks call plain `composer`, so for a local Pro `pnpm release` put a `php` shim for PHP 8.x first on `PATH`.
- **User Directory module (Pro).** `modules/user-directory` has no `composer.lock`, and its dev tools are pinned to stable ranges (a `dev-master` pin once broke fresh installs). Its npm build is separate (`pnpm run build:user-directory`).
- **Build only your entry while developing**, the full `pnpm build` once before handoff and for every release package.
- **Test packages from a fresh clone of the pushed branch**, never from a working checkout (local leftovers hide missing or untracked files).

## PHP

```bash
composer phpcs                       # PHP CodeSniffer
composer phpcbf                      # Auto-fix PHP code style
```

## Testing

- **Playwright** for E2E tests in `tests/e2e/`: one `playwright.config.ts` with projects
  `setup`, `e2e` (sharded with `--shard=i/n`), `api` and `parity`. See `tests/e2e/CLAUDE.md`.
- **Parity suite** (`--project=parity`, local gate): compares a develop site with a branch
  site. Needs `PARITY_DEVELOP_URL/_PATH` and `PARITY_BRANCH_URL/_PATH` in `tests/e2e/.env`
  (WP-CLI runs with `--path`). Seeds identical stored forms (`parity/wp/seed-form.php`),
  dumps storage with PHP types (`parity/wp/dump-form.php`), compares.
  ```bash
  cd tests/e2e && npx playwright test --project=parity
  ```
  Specs: `seed` (PAR0001), `noopSave` (PAR0002, untouched save byte-identical), `fieldFill`
  (PAR0004, slow: ~35 min), `builderShapes` (PAR0005-PAR0014), `settings` (SET0001-SET0006),
  `security` (SEC0001-SEC0006), `health` (HLT0001-HLT0005), `templatePicker` (TPL0001-TPL0002:
  the React form template picker, its screenshots and scrolling preview), `contracts` (CTR0001: live develop +
  branch crawl with the recorder mu-plugin, diff, `CONTRACT_ALLOW=<allow.tsv>` for accepted losses). Run one parity command at a time:
  both sites are shared, parallel runs flake. Pro-off checks use
  `wp eval-file ... --skip-plugins=wpuf-pro`; settings helpers need
  `--exec='define("WP_ADMIN",true);'` or pro sections are not registered.
- **Contract snapshots** (`tests/contracts/`, see its README): static hook call sites,
  REST/AJAX/admin pages, per-screen runtime hooks/handles/globals, and a develop vs branch
  diff. A missing JS file 301s to an HTML 404 with status 200, so crawls check the script
  content type, not only 4xx.
- **PHPUnit 9.6** (`phpunit/phpunit` 9.6.37 + `yoast/phpunit-polyfills`): `tests/php/tests/*Test.php`,
  bootstrap `tests/php/bootstrap.php`, config `phpunit.xml.dist`. Runs on PHP 8.x against a WordPress
  test library given by `WP_TESTS_DIR` (default `/tmp/wpuf-tests-lib`) and a WordPress core in
  `WP_CORE_DIR` (default `/tmp/wpuf-wordpress`). Create them once with your own scratch database:
  `tests/php/bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]`
  (`composer test:install` is the same with root and no password). Never point it at a site's
  database or at a database another run is using: it is dropped and recreated.
  Run the tests related to your change, not the whole suite, while iterating:
  ```bash
  WP_TESTS_DIR=/tmp/wpuf-tests-lib WP_CORE_DIR=/tmp/wpuf-wordpress php vendor/bin/phpunit -c phpunit.xml.dist --filter FormsRestTest
  WPUF_TESTS_WITH_PRO=1 WP_TESTS_DIR=/tmp/wpuf-tests-lib WP_CORE_DIR=/tmp/wpuf-wordpress php vendor/bin/phpunit -c phpunit.xml.dist --filter PlatformRestTest   # loads the sibling wpuf-pro too
  ```
  Use a PHP 8.x binary for `php` (8.2 is what the team runs locally). Pro has no PHPUnit suite of its
  own: Pro behaviour is tested from here with `WPUF_TESTS_WITH_PRO=1`.

## Package manager

pnpm only (like FlyHR): `pnpm install --frozen-lockfile && pnpm build`, with the pnpm version
pinned in `packageManager` and Node from `.nvmrc` (`engines.node`). Never `npm install` in the root
and never commit a `package-lock.json` there. `pnpm build` ends with `bin/verify-build.mjs`
(fails on a missing/empty generated asset, a React `.asset.php` without deps, or an unresolved
import). `pnpm build` runs, in order: `build:tailwind`, `build:admin`, `build:frontend`,
`build:tailwind-minify`, `build:admin-css`, `build:user-directory`, `build:blocks`, `build:sanitize`,
`build:verify`. Sheet inputs are sources, not build order: the Tailwind 4 admin sheets read
`@source` paths under `src/admin`, and `tailwind.config.js` (Tailwind 3) excludes the admin,
block and User Directory bundles; its `./assets/**/*.js` glob still matches the generated
`assets/js/frontend/` bundles, which made no difference when measured (2026-10-16: identical
`account.css` and `frontend-subscriptions.min.css` with and without them).
**Build only your entry while working** anyway: a full build rewrites every generated output
(all sheets, the shared `admin-runtime` / `admin-ui` / `runtime` bundles, blocks, User Directory),
which hides what your change did. A single entry touches only its own files:
`WPUF_ENTRY=<app> pnpm run build:admin` writes `assets/js/screens/<app>.js` + `.asset.php` (+ chunks)
and no CSS; `WPUF_ENTRY=<app> pnpm run build:frontend` writes that app's JS, `.asset.php`, CSS and
RTL CSS (then prunes stale frontend chunks and runs the CSS check). A changed class in an admin
screen needs its sheet rebuilt too (`node tools/admin-css/build.mjs <entry>`). Generated assets
are gitignored (`/assets/*`), so none of this reaches a commit. Run the full `pnpm build` once
before handoff.
`modules/user-directory` keeps npm (`build:user-directory` runs `npm ci` there).

## Translations (React admin)
- The React admin bundles build to `assets/js/screens/<name>.js` (+ `.asset.php`),
  minified but **not** named `.min.js`: `wp i18n make-pot` and translate.wordpress.org
  skip `*.min.js`, and WordPress loads a script's JSON translations by the md5 of the
  enqueued file's path, so the bundle must be both extracted and enqueued under that name.
- `node bin/make-pot.mjs` (run by `pnpm run i18n`, needs WP-CLI) writes
  `languages/wp-user-frontend.pot` from the PHP, `src/admin` and those bundles.
- Every React handle calls `wp_set_script_translations( $handle, 'wp-user-frontend', WPUF_ROOT . '/languages' )`
  so JSON shipped in the plugin's `languages/` loads too, not only `WP_LANG_DIR`.
- Wrap every user-facing string in `__()` (also `title`, `alt`, `aria-label`, `placeholder`).
- Pro: `node tools/make-pot.mjs` links each React string to its bundle (`assets/js/<bundle>.js`;
  core reads `.min.js` as `.js` for translations).

## Classic and new UI build (`bin/build.sh`)

The site-wide switch (ADR 0010) serves either the new UI or the classic one: develop's code, copied under `includes/Legacy`, with develop's built files committed under `assets/legacy`. One script builds both, each on its own toolchain:

| Command | What it does |
|---|---|
| `pnpm build` | New UI only (the classic files are committed). |
| `pnpm run build:all` | Classic stage from `upstream/develop`, then the new UI. |
| `pnpm run build:legacy` | Classic stage only. |
| `bin/build.sh --legacy=v4.3.16` | Classic stage from a release tag (any git ref). |

The classic stage builds `<ref>` in a temporary worktree on develop's Node (its `.nvmrc`, via nvm: `~/.nvm` or Herd's) with npm, refreshes every file under `assets/legacy` from that build, and prints the develop PHP files the `includes/Legacy` copies come from that changed since `includes/Legacy/DEVELOP_REF`. Re-sync those by hand: the copies carry marked changes ("Added to / Changed in develop's copy"), so the script never overwrites PHP. It then moves `DEVELOP_REF` to `<ref>`. This was run after every 4.x release until 5.0.0; 4.3.16 / 4.2.21 were the last 4.x releases and shipped inside 5.0.0, so it is only needed again if another 4.x release is ever cut. Pro has the same script, `wpuf-pro/tools/build.sh` (`pnpm run build:all` / `build:legacy` there), for its `assets/legacy`, `includes/Legacy` and `includes/Legacy/modules`; its classic stage also checks out the free plugin at `--free-ref=<ref>` (default `upstream/develop`) next to it, since develop's Pro forms list imports free's Vue components. Both scripts install the pnpm version `packageManager` pins when the active Node has none (Node 25+ ships no corepack).

## Release build check (local)

Generated assets are gitignored, so a release only works if CI builds every React part. Check it locally before tagging:

1. Fresh clones of the pushed free and Pro branches (siblings). Free: `pnpm release` (the steps of `deploy-org.yml`: one build, POT, then `bin/zip.mjs`, which copies through `.distignore` like the deploy, installs production Composer packages in the copy and checks the unpacked zip: versions agree, one folder, every generated asset, no sources / dev files / maps / dot-files / dev Composer packages, every PHP file lints). The zip is in `dist/`.
2. Pro: `pnpm release` (build, user-directory build, POT, `zip:all`, `verify:zips`), or one plan with `pnpm run zip:plan -- professional`. `tools/verify-zips.mjs` checks the unpacked zips: versions agree, one folder, plan header / `$plan` / Appsero key, exactly the plan's modules, built assets, POT, autoloaders, no sources / lockfiles / maps / dev files / dev Composer packages, PHP lint (4 known user-directory layout files are reported as warnings).
3. Install the free zip, then the Pro plan zip, on a test site (a fresh one, and one updated from the last release). Uploading the free zip can pause an older Pro (version guard): re-activate Pro after its zip is in. Then put the AI mock (`tests/e2e/wp/wpuf-ai-mock.php`) in mu-plugins and run, with Pro on and off:
   `QA_BASE_URL=http://site.test WPUF_E2E_WP_PATH=/path/to/site npx playwright test tests/releaseSmokeTest.spec.ts tests/aiFormBuilderTest.spec.ts --project=e2e`
   `releaseSmokeTest` (RS0002, RS0005, RS0007, RS0008) fails when a React screen does not mount, logs a JS error or a plugin asset returns 4xx/5xx.

## Before Committing
1. `composer phpcs` on changed PHP files (CI lints whole changed files on PHP 8.0).
2. Build only the touched entry (`WPUF_ENTRY=<entry> pnpm run build:admin` / `build:frontend`, plus `node tools/admin-css/build.mjs <entry>` for admin CSS) and run the related jest suites and PHPUnit tests; full `pnpm build` once before handoff.
3. Verify Playwright tests still pass for affected features.
