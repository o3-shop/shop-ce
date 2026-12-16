<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version;

use Composer\Semver\Comparator;
use Composer\Semver\VersionParser;
use RuntimeException;

/**
 * Algorithm Step 3: per-candidate version resolution.
 *
 * Decision flow (first matching wins):
 *   - if !is_newer_than_from_pin AND !has_commits_beyond_latest_tag
 *       → CASE_UNCHANGED, reuse from_pin
 *   - if has_commits_beyond_latest_tag
 *       → CASE_NEEDS_NEW_TAG (Section 7 cuts)
 *   - if !stability_compatible(latest_tag, shop_to)
 *       → CASE_NEEDS_NEW_TAG (final shop release rejects pre-release dep)
 *   - otherwise (newer + stability OK + tag matches branch HEAD)
 *       → CASE_USABLE_TAG, use latest_tag
 *
 * latest_tag is the highest semver tag of the release line for a
 * line-versioned package (see ReleaseLine). For any other package it is
 * the highest tag in the history of its release branch, so a repo shared
 * by two shop lines never hands the older line the newer line's tags
 * (o3-shop/o3-shop#308). A newer-major pre-release on that history is
 * skipped too: the 2.0 betas were tagged on the 1.7 branch heads of
 * shop-facts and shop-db-views-generator (same commit as v1.0.6/v1.0.2).
 * A final newer major on the branch still becomes latest_tag; the planner
 * then refuses it unless --bump names the package (assertMajorKept).
 *
 * See: openspec/.../release-graph-derivation/spec.md
 */
class CandidateVersionResolver
{
    /**
     * Matches the canonical o3-shop tag shape (vX.Y.Z, vX.Y.Z-RC1, etc.).
     * Tags that don't match are skipped from "highest semver tag" picking.
     */
    public const SEMVER_TAG_PATTERN = '/^v\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?$/';

    private RemoteRepoIntrospector $repos;
    private VersionParser $parser;

    public function __construct(RemoteRepoIntrospector $repos, ?VersionParser $parser = null)
    {
        $this->repos = $repos;
        $this->parser = $parser ?? new VersionParser();
    }

    /**
     * @param string $package    e.g. "o3-shop/shop-facts"
     * @param string $fromPin    constraint string from from_pin[] (exact tag or caret/tilde)
     * @param string $shopTo     the --to value (e.g. "v1.6.1-RC1") — drives stability check
     * @param string $packageRef the release branch on this package (e.g. "b-1.6", "main")
     */
    public function resolve(string $package, string $fromPin, string $shopTo, string $packageRef): VersionResolution
    {
        $linePrefix = ReleaseLine::tagPrefix($package, $packageRef);
        if ($linePrefix !== null) {
            // A line-versioned package's latest tag is the latest of its line,
            // not of the repo: other lines' tags never describe this branch.
            $tags = array_filter(
                $this->repos->tags($package),
                static fn (string $tag): bool => strpos($tag, $linePrefix) === 0,
                ARRAY_FILTER_USE_KEY
            );
        } else {
            $tags = self::withoutNewerMajorPreReleases($this->repos->tagsOnBranch($package, $packageRef), $fromPin);
        }
        $latestTag = $this->highestSemverTag(array_keys($tags));

        if ($latestTag === null) {
            $note = $linePrefix === null
                ? 'no semver tags found; Step 4 cuts the first tag'
                : sprintf(
                    'no %s* tags on release line %s yet; cut its first tag with --bump %s=%s0',
                    $linePrefix,
                    $packageRef,
                    substr($package, strrpos($package, '/') + 1),
                    $linePrefix
                );
            return new VersionResolution(
                $package,
                VersionResolution::CASE_NEEDS_NEW_TAG,
                null,
                [$note],
                null
            );
        }

        $branchSha = $this->repos->refCommit($package, $packageRef);
        $latestTagSha = $tags[$latestTag] ?? null;
        $hasCommitsBeyondLatestTag =
            $branchSha !== null
            && $latestTagSha !== null
            && $branchSha !== $latestTagSha;

        $isNewerThanFromPin = $this->isStrictlyNewer($latestTag, $fromPin);

        if (!$isNewerThanFromPin && !$hasCommitsBeyondLatestTag) {
            return new VersionResolution(
                $package,
                VersionResolution::CASE_UNCHANGED,
                $fromPin,
                ['latest_tag = ' . $latestTag . ', from_pin = ' . $fromPin . '; no new commits.'],
                $latestTag
            );
        }

        if ($hasCommitsBeyondLatestTag) {
            return new VersionResolution(
                $package,
                VersionResolution::CASE_NEEDS_NEW_TAG,
                null,
                [sprintf(
                    'commits exist on %s beyond %s; Step 4 cuts a new tag.',
                    $packageRef,
                    $latestTag
                )],
                $latestTag
            );
        }

        if (!self::stabilityCompatible($latestTag, $shopTo)) {
            return new VersionResolution(
                $package,
                VersionResolution::CASE_NEEDS_NEW_TAG,
                null,
                [sprintf(
                    'latest_tag %s is pre-release; --to %s is final. Step 4 cuts a final tag.',
                    $latestTag,
                    $shopTo
                )],
                $latestTag
            );
        }

        return new VersionResolution(
            $package,
            VersionResolution::CASE_USABLE_TAG,
            $latestTag,
            [sprintf(
                'latest_tag %s is newer than from_pin %s and stability matches %s.',
                $latestTag,
                $fromPin,
                $shopTo
            )],
            $latestTag
        );
    }

    /**
     * Fails the plan when $tag already exists in the repo. b-1.7's live run
     * has no resume: it commits and pushes the pin edits, then `git tag -a`
     * fails on any existing tag and leaves the repo half-released. An
     * existing tag off the branch would also pin the other line's code.
     *
     * @throws RuntimeException
     */
    public function assertTagFree(string $package, string $tag, string $packageRef): void
    {
        if (!isset($this->repos->tags($package)[$tag])) {
            return;
        }
        throw new RuntimeException(sprintf(
            '%s already exists in %s (release branch %s). Pick a free version with --bump %s=v<semver>.',
            $tag,
            $package,
            $packageRef,
            substr($package, strrpos($package, '/') + 1)
        ));
    }

    /**
     * Fails the plan when $version leaves the from-pin's major
     * (o3-shop/o3-shop#308): a newer major on the release branch is the
     * other line's code (the 2.0 merge-back into `main`), so a maintenance
     * release must not adopt or cut it. The caller skips this check when
     * `--bump` names the package. No check without a from-pin (a dependency
     * new since --from) or for a version without a major.
     *
     * @throws RuntimeException
     */
    public static function assertMajorKept(string $package, string $fromPin, string $version): void
    {
        $pinMajor = self::major($fromPin);
        $major = self::major($version);
        if ($pinMajor === null || $major === null || $major <= $pinMajor) {
            return;
        }
        throw new RuntimeException(sprintf(
            '%s would move from %s to %s, a new major. A maintenance release keeps a package on its from-pin major. '
            . 'If its release branch now holds the newer line (e.g. the 2.0 merge-back into main), map the package '
            . 'to a branch of its old line in DefaultBranchResolver; do not --bump it to an old-line version, that '
            . 'would tag the newer code. Only if the major change is intended, pass --bump %s=<patch|minor|major|v<semver>>.',
            $package,
            $fromPin,
            $version,
            substr($package, strrpos($package, '/') + 1)
        ));
    }

    /**
     * Returns true when $shopTo is final (no `-rc`/`-alpha`/`-beta`/...
     * pre-release segment) and $depTag is also final. RC `--to` accepts
     * either; only final `--to` rejects pre-release dep tags.
     */
    public static function stabilityCompatible(string $depTag, string $shopTo): bool
    {
        if (self::isPreRelease($shopTo)) {
            return true; // RC shop accepts either
        }
        return !self::isPreRelease($depTag); // final shop rejects pre-release dep
    }

    /**
     * Final tags are vX.Y.Z (no suffix) or vX.Y.Z-stable; everything
     * containing -rc / -alpha / -beta / -dev / -patch / -p / -pre is a
     * pre-release.
     */
    public static function isPreRelease(string $tag): bool
    {
        $stripped = ltrim($tag, 'v');
        return (new VersionParser())->parseStability($stripped) !== 'stable';
    }

    /**
     * @param array<string,string> $tags tag-name => SHA
     * @return array<string,string>
     */
    private static function withoutNewerMajorPreReleases(array $tags, string $fromPin): array
    {
        $pinMajor = self::major($fromPin);
        if ($pinMajor === null) {
            // A dependency new since --from has no pin and keeps every tag: its own
            // numbering need not follow the shop line, so there is no major to fall back to.
            return $tags;
        }
        return array_filter(
            $tags,
            static fn (string $tag): bool => (self::major($tag) ?? 0) <= $pinMajor || !self::isPreRelease($tag),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Major of a tag or pin (`v2.0.1`, `^v1.3.0`, `~2.6.34`); null when there is none.
     */
    private static function major(string $versionOrPin): ?int
    {
        return preg_match('/^[\^~]?v?(\d+)\./', trim($versionOrPin), $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * @param array<int,string> $tags
     */
    private function highestSemverTag(array $tags): ?string
    {
        $semverTags = array_filter(
            $tags,
            static fn (string $t): bool => (bool) preg_match(self::SEMVER_TAG_PATTERN, $t)
        );
        if ($semverTags === []) {
            return null;
        }
        // Sort by semver, descending. Comparator handles RC vs final.
        usort($semverTags, function (string $a, string $b): int {
            return Comparator::greaterThan($a, $b) ? -1 : (Comparator::greaterThan($b, $a) ? 1 : 0);
        });
        return $semverTags[0];
    }

    /**
     * "Strictly newer" check that tolerates from_pin being a caret/tilde
     * constraint. Strips a leading `^` or `~` and uses the result as a
     * floor; latest_tag is "newer" when greater than the floor.
     *
     * Note: this loses subtlety for caret constraints whose actually-
     * installed version at --from time was newer than the floor. The
     * common case (exact pins) compares exactly; constraint cases over-
     * report "newer" rather than under-report, which only affects the
     * case-1-vs-case-2 split, never correctness of what gets shipped.
     *
     * Both sides are normalized first: Comparator compares the raw strings,
     * and a `v`-prefixed tag is never greater than a bare version
     * (`v2.0.1` vs `1.2.0`, o3-shop/o3-shop#301).
     */
    private function isStrictlyNewer(string $latestTag, string $fromPin): bool
    {
        $floor = ltrim(trim($fromPin), '^~');
        // Bail out if floor isn't parseable; treat as "newer" so the
        // resolver errs on Case 2/3 rather than silently sticking with
        // an unparseable from_pin.
        try {
            return Comparator::greaterThan(
                $this->parser->normalize($latestTag),
                $this->parser->normalize($floor)
            );
        } catch (\Throwable $e) {
            return true;
        }
    }
}
