#!/usr/bin/env bash
# build + publish a versioned release; public downloads remain token-free.
set -euo pipefail
cd "$(dirname "$0")"
V="${1:?Usage: ./release.sh VERSION [--dry-run]}"
python3 tools/build-release.py "$V"
[ "${2:-}" = "--dry-run" ] && exit 0
REPO="GenexMarketingGit/gx-scroll-motion"; SOURCE="GenexMarketingGit/gx-scroll-motion"; SLUG="gx-scroll-motion"
die() { printf 'release.sh: %s\n' "$*" >&2; exit 1; }
[ -z "$(git status --porcelain)" ] || die "commit changes first"
BRANCH="$(git branch --show-current)"; [ "$BRANCH" = "main" ] || die "release only from main"
git fetch -q origin "$BRANCH"
[ "$(git rev-parse HEAD)" = "$(git rev-parse "origin/$BRANCH")" ] || die "push or pull first"
[ "$(gh api "repos/$REPO" --jq .permissions.push 2>/dev/null)" = true ] || die "no permission on release repository"
gh release view "v$V" -R "$REPO" > /dev/null 2>&1 && die "release already exists"
git tag -a "v$V" -m "Version $V" 2>/dev/null || [ "$(git rev-parse "v$V^{commit}")" = "$(git rev-parse HEAD)" ] || die "tag exists at another commit"
git push -q origin "v$V"
# Draft first so read-only update endpoints never see an incomplete release.
gh release create "v$V" -R "$REPO" --draft --title "$V" --notes-file dist/notes.md "dist/$SLUG.zip" dist/update.json >/dev/null
gh release edit "v$V" -R "$REPO" --draft=false --latest >/dev/null
echo "Published https://github.com/$REPO/releases/tag/v$V"
