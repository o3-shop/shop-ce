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
 * latest_tag is the highest semver tag reachable from the release branch
 * (of the release line for a line-versioned package, see ReleaseLine).
 * Tags cut on another branch, e.g. a newer line's v2.0.0-beta3 seen from
 * b-1.7, never describe this branch (o3-shop/o3-shop#308).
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
        $tags = $this->repos->tags($package);
        $linePrefix = ReleaseLine::tagPrefix($package, $packageRef);
        if ($linePrefix !== null) {
            // A line-versioned package's latest tag is the latest of its line,
            // not of the repo: other lines' tags never describe this branch.
            $tags = array_filter(
                $tags,
                static fn (string $tag): bool => str_starts_with($tag, $linePrefix),
                ARRAY_FILTER_USE_KEY
            );
        }
        $branchSha = $this->repos->refCommit($package, $packageRef);
        $latestTag = $this->highestTagOnBranch($package, $tags, $branchSha);

        if ($latestTag === null) {
            $note = $linePrefix === null
                ? sprintf('no semver tags found on %s; Step 4 cuts the first tag', $packageRef)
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
     * Highest semver tag whose commit is on the branch. Without a branch
     * head there is nothing to check against: the highest tag wins.
     *
     * @param array<string,string> $tags tag-name => SHA
     */
    private function highestTagOnBranch(string $package, array $tags, ?string $branchSha): ?string
    {
        $semverTags = array_filter(
            array_keys($tags),
            static fn (string $t): bool => (bool) preg_match(self::SEMVER_TAG_PATTERN, $t)
        );
        // Sort by semver, descending. Comparator handles RC vs final.
        usort($semverTags, fn (string $a, string $b): int => Comparator::greaterThan($a, $b) ? -1 : (Comparator::greaterThan($b, $a) ? 1 : 0));
        foreach ($semverTags as $tag) {
            if (
                $branchSha === null
                || $tags[$tag] === $branchSha
                || $this->repos->isAncestor($package, $tags[$tag], $branchSha)
            ) {
                return $tag;
            }
        }
        return null;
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
