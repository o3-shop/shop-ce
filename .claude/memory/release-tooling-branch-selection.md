---
name: release-tooling-branch-selection
description: bin/release picks branches only from DefaultBranchResolver, runs pre-flight last, and fires live with no confirmation
type: reference
---

# `bin/release` — branch selection and execution gotchas

Learned opening the `b-1.7` line (2026-07-27). All of these cost real
debugging time and none are visible from the CLI help.

## `--to` does not choose the branch

`DefaultBranchResolver::PACKAGE_TO_BRANCH` is the **only** input to branch
selection. `--to=1.7.0-RC1` has zero influence — passing a 1.7 version while
the map still says `b-1.6` aborts on `BranchGate` with
`expected 'b-1.6' (release branch for this repo)`. There is no CLI override;
the map must be edited.

The nine shop-line repos (`o3-shop`, `shop-ce`, `shop-metapackage-ce`,
`testing-library`, `shop-facts`, `shop-ide-helper`,
`shop-unified-namespace-generator`, `shop-doctrine-migration-wrapper`,
`shop-demodata-installer`) branch per shop minor and move as a group. The
`b-1.0` / `b-7.0.x` / `b-6.5.x` / `support/2.6` / `main` groups version
independently and never move with the shop line.

## Pre-flight runs LAST, so a missing branch is not a gate error

Pre-flight is the final step inside `ReleasePlanner::plan()`, after the
dep-tree walk. Bumping the map before the branches exist on the remote means
`DepTreeWalker`'s raw `composer.json` fetch 404s first — you get
`Plan failed: ...` and **no gate ever runs**. Cut the branches, then bump the
map. `BranchGate` only covers the opposite case: a local checkout sitting on
the wrong branch.

## Live mode executes with no confirmation prompt

Omitting `--dry-run` means: gates pass → `LiveExecutor::execute()` runs
immediately. Tags are cut, PRs opened, draft releases created. There is no
"are you sure".

To exercise the gates *without* state changes, use `--dry-run` **plus**
explicit `--repo-path <pkg>=<abs path>` for each package. `--dry-run` alone
returns an empty repo-path map and therefore **skips pre-flight entirely** —
a clean dry run proves nothing about the gates.

## `UpToDateGate` mutates your local clones

It is not read-only. A behind-only branch is fast-forwarded
(`git merge --ff-only`) during the run, including runs that go on to abort.
The `WARN ... fast-forwarded to match` lines are edits that already happened.

## Merge-backs whose head is the release branch

Before o3-shop/o3-shop#241, `b-1.6` was the head branch of
`Merge v1.6.x release into main` (hand-opened merge-backs may still be). If
`delete_branch_on_merge` were `true`, merging it deletes the maintenance
line. Keep it `false` on every release repo; `DeleteBranchOnMergeGate`
enforces this and fails closed. That gate is scoped to repos whose release
branch is not `main` — a `main`-line repo cannot have a merge-back PR at all,
so auto-delete there is harmless feature-branch hygiene and must not block
the release.

See also [[release-tooling-intermediate-node-retag-gap]].

## The auto-opened merge-back PR goes stale (2026-10-04)

Before o3-shop/o3-shop#241, `bin/release` opened `Merge vX.Y.Z release into
main` with head = the moving release branch (`b-1.7`), not the tag. If it sat
unmerged, the release branch moved on and the PR silently dragged unreleased
commits into `main` (v1.7.1: #234 had 10 post-release commits). Meanwhile
`MergeBackPrGate` blocked the next release. Fix used: close the stale PR, push
a branch pointing exactly at the tag (`git push origin
'vX.Y.Z^{commit}:refs/heads/merge-back-vX.Y.Z'`), open a PR with the same
title (the gate matches `MergeBackPrTitlePattern`), merge it with a merge
commit (never rebase — the tag must become an ancestor of `main`). Check with
`git merge-tree --write-tree origin/main vX.Y.Z` + `git diff` that the result
equals the tag. Lasting fix: open merge-backs from the tag.

Implemented in o3-shop/o3-shop#241: `PerRepoActions::openMergeBackPr()` pushes
`merge-back-<package tag>` at the tag and opens the PR from it; repos released
from `main` get no merge-back; `MergeBackPrGate` matches by title only
(`--search '"release into main" in:title'`), no `--head` filter. A failed
merge-back no longer stops the others: the run reports all failures at the
end. `MergeBackPolicy::BASE_BRANCH` holds "main" for the skip and the PR base;
the title pattern and the gate's search string still spell it out.

## A new package missing from the map silently releases from `main` (2026-11-05)

`DefaultBranchResolver` falls back to `main` for any package not in the map, and
the map is keyed by **package name**, not GitHub repo. When PayPal Checkout became
a default package (shop-ce 32cbabd3), two packages fell through:
`o3-shop/paypal-checkout` (map had the repo name `o3-shop/paypal-module`) → 404 on
a missing `main`; and `o3-shop/paypal-client`, whose real line is `b-7.0.x` but
which has a stale 2022 `main` (96 commits behind `v1.0.0`) → the dry-run planned
to cut `v1.0.1` from that stale `main`. Whenever a package joins the tree, add it
to the map in the same PR, and in the dry-run check every new package's branch
against its repo's default branch and its latest tag. Both PayPal entries were
fixed in o3-shop/o3-shop#275; see [[module-versioning-convention]].

## A final on an older line re-plans the leaves from the newer line's tags (2026-12-10)

Between v1.7.4-RC4 and the final, the 2.0 betas were tagged in the shared leaf
repos (shop-facts, testing-library, themes, …). `CandidateVersionResolver` takes
the repo-wide highest tag (only `ReleaseLine::LINE_VERSIONED_PACKAGES` are
filtered), so the v1.7.4 dry-run planned `v2.0.1` cuts in 13 leaves from `b-1.7`
/ `main` and pinned them into shop-ce and the metapackage. v1.7.4 was promoted
from RC4 by hand instead: shop-ce tagged on the RC4 commit, one pin commit
(`-RC4` → final) plus tag in shop-metapackage-ce and o3-shop, drafts with
`gh release create --draft --verify-tag`, merge-backs pushed at the tag. Issue:
o3-shop/o3-shop#308. Until it is fixed, stop on any plan row whose note names
another line's tag or whose cut changes the major.

Also: docs.o3-shop.com versions come from tags in `o3-documentation`; v1.7.1 to
v1.7.3 were never tagged (so `stable` stayed on v1.7.0) and were tagged
afterwards. The `/release` skill now has gate H for that tag.

**Fixed on b-1.7 (308-release-plan-1-7):** non-line-versioned leaves now take
`latest_tag` from the tags in their release branch's history (one commits-only
`git clone --bare --filter=tree:0` per package), skipping newer-major
pre-releases (`v2.0.0-beta1` sits on the same commit as shop-facts v1.0.6 /
db-views-generator v1.0.2 heads). Planning fails if a tag to cut exists on
another branch. Gotchas when dry-running inside a worktree container: run with
`docker exec -w /tmp … php /var/www/html/bin/release` (the worktree's `.git`
file points at a host path, so git in `/var/www/html` dies with "not a git
repository"); `gh` is missing there, so notes come back as stubs.
