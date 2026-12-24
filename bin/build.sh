#!/usr/bin/env bash
#
# Builds both user interfaces of the plugin (ADR 0010, classic vs new UI).
#
#   1. Classic UI (only with --legacy): develop's code built on develop's own
#      toolchain (Node from develop's .nvmrc, npm), in a temporary git worktree
#      of <ref> (default upstream/develop). Every file under assets/legacy is
#      refreshed from that build, then the develop PHP files the classic copies
#      come from (includes/Legacy) that changed since includes/Legacy/DEVELOP_REF
#      are listed: that list is the hand re-sync checklist (the copies carry
#      marked changes, so they are never overwritten). DEVELOP_REF moves to <ref>.
#   2. New UI: Node from .nvmrc, `pnpm install --frozen-lockfile`, `pnpm build`
#      (ends with bin/verify-build.mjs, so a half-built bundle fails here).
#
# Run the classic stage after every 4.x release before 5.0.0 (re-sync duty),
# with the release tag as <ref>; the assets/legacy files are committed, so a
# normal build needs only stage 2.
#
# Usage: bin/build.sh [--legacy[=<ref>]] [--skip-new]
#   pnpm run build:all       both stages, <ref> = upstream/develop
#   pnpm run build:legacy    classic stage only

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LEGACY_REF=''
BUILD_NEW=1

for arg in "$@"; do
	case "$arg" in
		--legacy) LEGACY_REF='upstream/develop' ;;
		--legacy=*) LEGACY_REF="${arg#--legacy=}" ;;
		--skip-new) BUILD_NEW=0 ;;
		*) echo "build: unknown option $arg" >&2; exit 1 ;;
	esac
done

# nvm: the team's, else Herd's. nvm refuses to load while npm_config_prefix is
# set (Homebrew's npm sets it), so clear it first.
unset npm_config_prefix
for dir in "${NVM_DIR:-}" "$HOME/.nvm" "$HOME/Library/Application Support/Herd/config/nvm"; do
	if [ -n "$dir" ] && [ -s "$dir/nvm.sh" ]; then
		export NVM_DIR="$dir"
		# shellcheck disable=SC1091
		. "$NVM_DIR/nvm.sh"
		break
	fi
done

# Switch to the Node line a project's .nvmrc names (no-op without nvm).
use_node() {
	local want
	want="$(tr -d '[:space:]' < "$1/.nvmrc")"

	if command -v nvm >/dev/null 2>&1; then
		nvm use "$want" >/dev/null 2>&1 || nvm install "$want" >/dev/null
	fi

	if [ "$(node -v | sed 's/^v\([0-9]*\).*/\1/')" != "${want%%.*}" ]; then
		echo "build: $1 expects Node $want, found $(node -v)." >&2
		exit 1
	fi
}

# ── Stage 1: classic UI from develop ────────────────────────────────────────
if [ -n "$LEGACY_REF" ]; then
	git -C "$ROOT" fetch --quiet upstream
	SHA="$(git -C "$ROOT" rev-parse --verify "$LEGACY_REF^{commit}")"
	WT="$(mktemp -d)/wp-user-frontend"

	cleanup() { git -C "$ROOT" worktree remove --force "$WT" >/dev/null 2>&1 || true; }
	trap cleanup EXIT

	git -C "$ROOT" worktree add --quiet --detach "$WT" "$SHA"
	echo "build: classic UI from $LEGACY_REF (${SHA:0:8})"

	use_node "$WT"
	( cd "$WT" && npm ci --no-audit --no-fund >/dev/null && npm run build >/dev/null )

	updated=0 same=0 missing=()

	while IFS= read -r file; do
		source="$WT/assets/${file#assets/legacy/}"

		if [ ! -f "$source" ]; then
			missing+=( "$file" )
		elif cmp -s "$source" "$ROOT/$file"; then
			same=$(( same + 1 ))
		else
			cp "$source" "$ROOT/$file"
			updated=$(( updated + 1 ))
			echo "  updated $file"
		fi
	done < <( git -C "$ROOT" ls-files assets/legacy )

	echo "build: assets/legacy: $updated updated, $same unchanged, ${#missing[@]} not in develop's build."
	for file in ${missing[@]+"${missing[@]}"}; do echo "  not in develop: $file"; done

	BASE="$(tr -d '[:space:]' < "$ROOT/includes/Legacy/DEVELOP_REF")"

	# develop's paths named in the copies' header lines ("develop's <path>"), and
	# the template / view folders includes/Legacy/root and views mirror.
	changed="$(
		{
			grep -rhoE "develop's [A-Za-z0-9_./-]+\.php" "$ROOT/includes/Legacy" | sed "s/^develop's //"
			git -C "$WT" diff --name-only "$BASE" "$SHA" -- templates admin/form-builder/views admin/html assets/js-templates includes/Admin/views includes/Admin/template-parts
		} | sort -u \
			| while IFS= read -r path; do
				if ! git -C "$WT" diff --quiet "$BASE" "$SHA" -- "$path" 2>/dev/null; then
					echo "$path"
				fi
			done
	)"

	if [ -n "$changed" ]; then
		echo "build: develop PHP changed since ${BASE:0:8}; re-sync these into includes/Legacy by hand:"
		echo "$changed" | sed 's/^/  /'
	else
		echo "build: no develop PHP the classic copies come from changed since ${BASE:0:8}."
	fi

	echo "$SHA" > "$ROOT/includes/Legacy/DEVELOP_REF"
fi

# pnpm for the active Node: the version package.json pins (packageManager), installed
# into that Node when missing (Node 25+ ships no corepack).
ensure_pnpm() {
	local want
	want="$(sed -n 's/.*"packageManager": *"pnpm@\([^"+]*\).*/\1/p' "$1/package.json")"

	if ! command -v pnpm >/dev/null 2>&1 || { [ -n "$want" ] && [ "$(pnpm -v)" != "$want" ]; }; then
		npm install --global --no-audit --no-fund "pnpm@${want:-latest}" >/dev/null
	fi
}

# ── Stage 2: new UI ─────────────────────────────────────────────────────────
if [ "$BUILD_NEW" -eq 1 ]; then
	use_node "$ROOT"
	echo "build: new UI on $(node -v)"
	ensure_pnpm "$ROOT"
	( cd "$ROOT" && pnpm install --frozen-lockfile && pnpm build )
fi

echo "build: done."
