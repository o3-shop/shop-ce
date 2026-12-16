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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\ReleaseTooling\Version;

use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\CandidateVersionResolver;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\RemoteRepoIntrospector;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\VersionResolution;
use PHPUnit\Framework\TestCase;

class CandidateVersionResolverTest extends TestCase
{
    /**
     * @param list<string> $offBranchShas tag commits that are not ancestors of the branch head
     */
    private function resolverWith(
        array $tags,
        ?string $branchHead = null,
        string $branchName = 'b-1.6',
        array $offBranchShas = []
    ): CandidateVersionResolver {
        $repos = new InMemoryRepoIntrospector([
            'o3-shop/usercentrics' => [
                'tags' => $tags,
                'branches' => [$branchName => $branchHead],
                'offBranch' => $offBranchShas,
            ],
        ]);
        return new CandidateVersionResolver($repos);
    }

    /* ---------- Case 1 — Unchanged-since-from ---------- */

    public function testCaseUnchangedWhenLatestTagEqualsFromPinAndBranchPointsAtThatTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-pinned'],
            'sha-pinned',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.0.4', $resolution->chosenVersion());
    }

    public function testCaseUnchangedWhenFromPinIsCaretAndLatestSatisfiesNoNewCommits(): void
    {
        $resolver = $this->resolverWith(
            ['v1.4.0' => 'sha'],
            'sha',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', '^v1.4.0', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('^v1.4.0', $resolution->chosenVersion());
    }

    /* ---------- Case 2 — Changed-with-usable-tag ---------- */

    public function testCaseUsableTagWhenLatestTagIsNewerThanFromPinAndBranchAtThatTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.0.5' => 'sha-new'],
            'sha-new',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.0.5', $resolution->chosenVersion());
    }

    public function testCaseUsableTagPicksHighestSemverTagAcrossOutOfOrderListing(): void
    {
        $resolver = $this->resolverWith(
            [
                'v1.0.4' => 'sha-old',
                'v1.1.0' => 'sha-newer',
                'v1.0.5' => 'sha-mid',
            ],
            'sha-newer',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0', $resolution->chosenVersion());
    }

    /**
     * o3-shop/o3-shop#301: the tags carry a `v`, the pin at --from doesn't.
     *
     * @dataProvider bareFromPinOlderThanLatestTagProvider
     */
    public function testCaseUsableTagWhenFromPinWithoutVPrefixIsOlderThanLatestTag(
        string $fromPin,
        string $latestTag
    ): void {
        $resolver = $this->resolverWith([$latestTag => 'sha-latest'], 'sha-latest');
        $resolution = $resolver->resolve('o3-shop/usercentrics', $fromPin, 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame($latestTag, $resolution->chosenVersion());
    }

    public function bareFromPinOlderThanLatestTagProvider(): array
    {
        return [
            'caret, new major' => ['^1.2.0', 'v2.0.1'],
            'caret, new patch' => ['^1.0.0', 'v1.0.2'],
            'two-part caret' => ['^1.0', 'v1.0.2'],
            'tilde' => ['~2.6.34', 'v2.6.37'],
            'exact' => ['1.0.4', 'v1.0.5'],
        ];
    }

    /**
     * @dataProvider fromPinEqualToLatestTagProvider
     */
    public function testCaseUnchangedWhenFromPinEqualsLatestTagWithOrWithoutVPrefix(string $fromPin): void
    {
        $resolver = $this->resolverWith(['v1.0.0' => 'sha'], 'sha');
        $resolution = $resolver->resolve('o3-shop/usercentrics', $fromPin, 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame($fromPin, $resolution->chosenVersion());
    }

    public function fromPinEqualToLatestTagProvider(): array
    {
        return [
            'bare caret' => ['^1.0.0'],
            'two-part caret' => ['^1.0'],
            'v-prefixed caret' => ['^v1.0.0'],
            'bare exact' => ['1.0.0'],
        ];
    }

    /* ---------- Case 3 — Changed-without-usable-tag ---------- */

    public function testCaseNeedsNewTagWhenCommitsExistBeyondLatestTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-tagged'],
            'sha-newer-than-tag',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertNull($resolution->chosenVersion());
    }

    public function testCaseNeedsNewTagWhenRepoHasNoSemverTagsYet(): void
    {
        $resolver = $this->resolverWith(
            [],
            'sha-initial',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertNull($resolution->chosenVersion());
    }

    /* ---------- Stability check ---------- */

    public function testFinalShopReleaseRejectsPreReleaseDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0-RC3' => 'sha-rc'],
            'sha-rc',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.7.0', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
    }

    public function testRcShopReleaseAcceptsPreReleaseDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0-RC3' => 'sha-rc'],
            'sha-rc',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.7.0-RC4', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0-RC3', $resolution->chosenVersion());
    }

    public function testRcShopReleaseAcceptsFinalDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0' => 'sha-final'],
            'sha-final',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.7.0-RC4', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0', $resolution->chosenVersion());
    }

    public function testFinalShopReleaseAcceptsFinalDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0' => 'sha-final'],
            'sha-final',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.7.0', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0', $resolution->chosenVersion());
    }

    /* ---------- Stability helper unit ---------- */

    public function testIsPreReleaseDetectsRcAlphaBeta(): void
    {
        $this->assertTrue(CandidateVersionResolver::isPreRelease('v1.0.0-RC1'));
        $this->assertTrue(CandidateVersionResolver::isPreRelease('v1.0.0-alpha.1'));
        $this->assertTrue(CandidateVersionResolver::isPreRelease('v1.0.0-beta.2'));
        $this->assertTrue(CandidateVersionResolver::isPreRelease('v1.0.0-rc.3'));
    }

    public function testIsPreReleaseRejectsFinalTags(): void
    {
        $this->assertFalse(CandidateVersionResolver::isPreRelease('v1.0.0'));
        $this->assertFalse(CandidateVersionResolver::isPreRelease('v1.6.1'));
        $this->assertFalse(CandidateVersionResolver::isPreRelease('v0.0.1'));
    }

    public function testStabilityCompatibleHonorsRcAndFinalContracts(): void
    {
        // Final shop rejects pre-release dep
        $this->assertFalse(
            CandidateVersionResolver::stabilityCompatible('v1.0.0-RC1', 'v1.6.1')
        );
        // Final shop accepts final dep
        $this->assertTrue(
            CandidateVersionResolver::stabilityCompatible('v1.0.0', 'v1.6.1')
        );
        // RC shop accepts either
        $this->assertTrue(
            CandidateVersionResolver::stabilityCompatible('v1.0.0-RC1', 'v1.6.1-RC1')
        );
        $this->assertTrue(
            CandidateVersionResolver::stabilityCompatible('v1.0.0', 'v1.6.1-RC1')
        );
    }

    /* ---------- Tag-list filtering ---------- */

    public function testNonSemverTagsAreSkippedFromHighestSelection(): void
    {
        // Repos sometimes have non-semver tags (e.g. CI markers, lightweight tags).
        // The walker should pick the highest *semver-shaped* tag and ignore the rest.
        $resolver = $this->resolverWith(
            [
                'release-2025-01' => 'sha-noise',
                'v1.0.4' => 'sha-pinned',
                'tip' => 'sha-noise2',
            ],
            'sha-pinned',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.0.4', $resolution->chosenVersion());
    }

    /* ---------- Line-versioned packages (o3-shop/o3-shop#274) ---------- */

    private function lineResolverWith(array $tags, string $branchName, ?string $branchHead): CandidateVersionResolver
    {
        $repos = new InMemoryRepoIntrospector([
            'o3-shop/paypal-checkout' => [
                'tags' => $tags,
                'branches' => [$branchName => $branchHead],
            ],
        ]);
        return new CandidateVersionResolver($repos);
    }

    public function testLineVersionedPackageIgnoresTagsOfOtherLines(): void
    {
        // b-1.7 sits exactly on v1.7.1. The newer line's v2.0.0 must not
        // count, or the branch looks "beyond" it and v2.0.1 gets cut on b-1.7.
        $resolver = $this->lineResolverWith(
            ['v1.7.0' => 'sha-170', 'v1.7.1' => 'sha-171', 'v2.0.0' => 'sha-200'],
            'b-1.7',
            'sha-171',
        );
        $resolution = $resolver->resolve('o3-shop/paypal-checkout', 'v1.7.0', 'v1.7.3', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.7.1', $resolution->chosenVersion());
        $this->assertSame('v1.7.1', $resolution->latestTag());
    }

    public function testLineVersionedPackageOnALineWithoutTagsHasNoLatestTag(): void
    {
        $resolver = $this->lineResolverWith(
            ['v1.7.1' => 'sha-171'],
            'b-2.0',
            'sha-new',
        );
        $resolution = $resolver->resolve('o3-shop/paypal-checkout', 'v1.7.1', 'v2.0.0', 'b-2.0');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertNull($resolution->latestTag());
        $this->assertStringContainsString('--bump paypal-checkout=v2.0.0', implode(' ', $resolution->notes()));
    }

    public function testLineVersionedPackageOnMainIsRefusedNotResolvedRepoWide(): void
    {
        // main is DefaultBranchResolver's fallback for a missing key; resolving
        // there would silently use every line's tags again.
        $resolver = $this->lineResolverWith(
            ['v1.7.1' => 'sha-171', 'v2.0.0' => 'sha-200'],
            'main',
            'sha-200',
        );
        $this->expectException(\LogicException::class);
        $resolver->resolve('o3-shop/paypal-checkout', 'v2.0.0', 'v2.0.1', 'main');
    }

    /**
     * o3-shop/o3-shop#308, the v1.7.4 dry-run: shop-facts on b-1.7 is past
     * v1.0.6, while the 2.0 betas were tagged on b-2.0. A tag that is not on
     * the release branch never describes it, so the cut is v1.0.7, not v2.0.1.
     */
    public function testTagsOfANewerLineThatAreNotOnTheReleaseBranchAreIgnored(): void
    {
        $resolver = $this->resolverWith(
            [
                'v1.0.5' => 'fd4571a',
                'v1.0.6' => '76a68f4',
                'v2.0.0-beta1' => 'd8529aa',
                'v2.0.0-beta2' => '20a5994',
                'v2.0.0-beta3' => '8833e67',
            ],
            'cbf7150',
            'b-1.7',
            ['d8529aa', '20a5994', '8833e67'],
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.6', 'v1.7.4', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertSame('v1.0.6', $resolution->latestTag());
        $this->assertStringContainsString('beyond v1.0.6', implode(' ', $resolution->notes()));
    }

    /**
     * testing-library: v2.0.0/v2.0.1 were released from b-1.7, v2.0.2/v2.0.3
     * only from b-2.0. The line is decided by the branch, not by the major.
     */
    public function testHighestTagOnTheReleaseBranchWinsEvenWithinTheSameMajor(): void
    {
        $resolver = $this->resolverWith(
            [
                'v1.2.7' => '2507ac8',
                'v2.0.0' => 'a4222ac',
                'v2.0.1' => 'a4222ac',
                'v2.0.2' => 'ff00856',
                'v2.0.3' => '68e3cb3',
            ],
            'a4222ac',
            'b-1.7',
            ['ff00856', '68e3cb3'],
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v2.0.1', 'v1.7.5', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v2.0.1', $resolution->chosenVersion());
        $this->assertSame('v2.0.1', $resolution->latestTag());
    }

    public function testMissingReleaseBranchKeepsTheHighestTagWithoutAncestryCheck(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.6' => 'sha-106', 'v2.0.0' => 'sha-200'],
            null,
            'b-1.7',
            ['sha-200'],
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.0.6', 'v1.7.4', 'b-1.7');

        $this->assertSame('v2.0.0', $resolution->latestTag());
    }

    public function testPackageNotOptedInKeepsTheHighestTagOfTheRepo(): void
    {
        // Shop-line repos branch b-1.7 but tag their own versions (v1.2.x);
        // scoping them to v1.7.* would find no tag at all.
        $resolver = $this->resolverWith(
            ['v1.2.5' => 'sha-125', 'v1.2.6' => 'sha-126'],
            'sha-126',
            'b-1.7',
        );
        $resolution = $resolver->resolve('o3-shop/usercentrics', 'v1.2.6', 'v1.7.3', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.2.6', $resolution->latestTag());
    }
}

/**
 * In-memory test double for RemoteRepoIntrospector.
 *
 * Fixture shape:
 *   [
 *     'o3-shop/usercentrics' => [
 *       'tags'     => ['v1.0.4' => 'sha-a', 'v1.0.5' => 'sha-b'],
 *       'branches' => ['b-1.6' => 'sha-b'],
 *     ],
 *   ]
 */
final class InMemoryRepoIntrospector implements RemoteRepoIntrospector
{
    /** @var array<string,array{tags:array<string,string>,branches:array<string,string|null>}> */
    private array $fixtures;

    public function __construct(array $fixtures)
    {
        $this->fixtures = $fixtures;
    }

    public function tags(string $package): array
    {
        return $this->fixtures[$package]['tags'] ?? [];
    }

    public function refCommit(string $package, string $ref): ?string
    {
        $tags = $this->fixtures[$package]['tags'] ?? [];
        if (isset($tags[$ref])) {
            return $tags[$ref];
        }
        return $this->fixtures[$package]['branches'][$ref] ?? null;
    }

    public function isAncestor(string $package, string $ancestorSha, string $descendantSha): bool
    {
        return !in_array($ancestorSha, $this->fixtures[$package]['offBranch'] ?? [], true);
    }
}
