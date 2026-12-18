DESCRIPTION: WPUF coding standards and key design patterns.
Read before writing or reviewing code.

# WPUF Conventions

## Coding Standards
- **PHP**: WordPress Coding Standards (WPCS) via PHPCS. Run `composer phpcs` before committing.
- **PHP version**: the minimum is PHP 8.0 (Composer `config.platform.php` 8.0, `Requires PHP: 8.0`), so code may use PHP 8.0 syntax but nothing newer (no enums, `readonly`, first-class callable syntax or other 8.1+ features). CI lints and releases on PHP 8.0.
- **JS**: `@wordpress/scripts` (webpack) builds, Prettier for formatting, jest for unit tests. The classic jQuery files under `assets/js/` are served as written: keep their existing style and browser-safe syntax.
- **CSS**: React admin screens (builders, forms lists, subscriptions, settings, onboarding, pages, AI form builder): Tailwind 4, plain classes (no prefix), scoped to the screen body class, built by `tools/admin-css` (`pnpm run build:admin-css`). React frontend apps: Tailwind 4 classes in the JSX (plain names, no prefix, every utility scoped under `.wpuf-frontend` by `tools/admin-css/frontend.mjs`), on the kit's UI primitives (`src/frontend/kit/ui/`); the hand-scoped sheets under `.wpuf-frontend` (kit.css and the app sheets) keep what the primitives cannot own, checked by `tools/frontend-css/check.mjs`. See "Frontend UI (Tailwind)" below. Classic sheets: Tailwind CSS 3 with DaisyUI (`wpuf-` prefix) only for `assets/css/frontend/account.css` (Grunt `tailwind`) and `assets/css/frontend-subscriptions.min.css` (Grunt `tailwind-minify`); the other classic jQuery CSS is plain and served as written. No Vue is left.
- **PHP Namespace**: `WeDevs\Wpuf\` for `includes/`, `WeDevs\Wpuf\Lib\` for `Lib/`.

## Key Patterns
- **Singleton pattern** via `WeDevs\WpUtils\SingletonTrait` for main plugin class.
- **Platform container**: services are built by `WeDevs\Wpuf\Platform\Container` (`wpuf()->platform()->get( Class::class )`), registered by service providers in `includes/Platform/Providers/` (Pro adds its providers on `wpuf_platform_loaded`). The legacy keys (`wpuf()->assets`, `wpuf()->subscription`, ...) are kept in the `$container[]` array with magic `__get()` and point at the same instances (`Platform\Providers\PluginServiceProvider::SERVICES`). Data is read and written through the stores (`Platform\Stores\Stores::forms()`, `::settings()`, `::subscriptions()`, ...), not with direct option, meta or SQL calls in screens or controllers.
- **WordPress hooks** extensively used for extensibility (actions & filters). Existing hooks are a public contract: do not change signatures.
- **Overridable templates**: themes can override templates from `templates/` directory. Do not break override paths.
- **Free/Pro split**: `includes/Free/Free_Loader.php` loads free-only features; Pro version detected via `WP_User_Frontend_Pro` class.
- **Form field contract**: all form fields implement `Field_Contract` for consistent rendering.
- **Legacy + modern coexistence**: the classic jQuery frontend (plain JS and CSS) alongside the React admin and frontend. Do not rewrite legacy code without explicit permission.

## Admin platform rules (5.x, see `docs/architecture.md`)
- Stored data shapes are frozen; an untouched save changes nothing.
- WPUF keeps firing every hook it owns on React screens (`docs/hooks/php.md`); retire a hook only through deprecation shims.
- Pro modules and User Directory are not edited to fix a core regression; core provides what they use.
- Admin UI uses `@wedevs/plugin-ui` through WPUF wrappers with the old Vue look; every button is the shared `Button` wrapper (one variant/size table, no local button styles).
- Tracked docs (`docs/`, `CLAUDE.md`, `.claude/skills/`) are committed with the work and kept as built; the planning files stay out of git (`openspec/` is gitignored, `docs/adr/` and `docs/CONTEXT.md` are local).

## Frontend UI (Tailwind)
Full version: `docs/architecture.md`, "Frontend UI (Tailwind)".
- Build screens from the kit primitives (`@wpuf/frontend-kit`: `Button`, `IconButton`, `Badge`, `Avatar`, `Card`, `EmptyState`, `Input`, `Textarea`, `Notice`, `Pagination`, `Skeleton`, `Spinner`, `Tabs`, `Select`, the dialogs) plus layout utilities. No new app CSS for a look a primitive has; a repeated new look becomes a variant in the primitive's map.
- Classes are plain Tailwind names (no prefix), written in full in the source (no string building), joined with `cn()`. `cn` does not merge: a variant map never sets a property another map of the element sets; a caller's `className` adds, it does not override.
- Colours, radius and shadow only through the fe tokens (`bg-fe-primary`, `text-fe-muted`, `border-fe-border`, `rounded-fe-lg`, `shadow-fe`); never a hard-coded colour that Settings > Appearance should drive. Sizes in px (`--spacing` is 4px).
- Keep every `wpuf-` BEM class, `data-*` attribute and id on the element: tests, app sheets, Pro and site CSS use them.
- CSS stays only for the tokens and base, keyframes, markup the server or another app prints as plain classes, HTML the kit does not render, theme-collision resets (`!important`, doubled classes) and overrides of those; each kit.css section says why.
- JS hooks (`wp.hooks` filters and actions) stay where they are when markup moves into a primitive; a primitive that needs one adds `wpuf.frontend.ui.<component>...`, never renames one.

## Two UIs (new and classic)
- The new UI is the default on every site; the classic UI (develop's code frozen under `includes/Legacy/` and `assets/legacy/`) runs only when an admin chose it (`wpuf_general[admin_ui]`, `Admin\Ui_Switch`).
- Fix bugs and build enhancements in the new UI. Touch the classic copies only when the bug is in code both UIs run, or for a security fix.
- A security fix covers every path in the same PR: the new code, the shared classes and the classic copies, in free and in Pro.
- New code never calls into `includes/Legacy/`.

## Scope Discipline
- Do not reformat or restructure code as a side effect of a feature change.
- Do not drop function parameters silently: deprecate instead.
- Build exactly what was asked; note unrelated observations separately.
