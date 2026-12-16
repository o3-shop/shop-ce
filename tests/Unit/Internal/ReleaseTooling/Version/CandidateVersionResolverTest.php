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
    private function resolverWith(array $tags, ?string $branchHead = null, string $branchName = 'b-1.6'): CandidateVersionResolver
    {
        $repos = new InMemoryRepoIntrospector([
            'o3-shop/shop-facts' => [
                'tags' => $tags,
                'branches' => [$branchName => $branchHead],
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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.0.4', $resolution->chosenVersion());
    }

    public function testCaseUnchangedWhenFromPinIsCaretAndLatestSatisfiesNoNewCommits(): void
    {
        $resolver = $this->resolverWith(
            ['v1.4.0' => 'sha'],
            'sha',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', '^v1.4.0', 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', $fromPin, 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', $fromPin, 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertNull($resolution->chosenVersion());
    }

    public function testCaseNeedsNewTagWhenRepoHasNoSemverTagsYet(): void
    {
        $resolver = $this->resolverWith(
            [],
            'sha-initial',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.7.0', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
    }

    public function testRcShopReleaseAcceptsPreReleaseDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0-RC3' => 'sha-rc'],
            'sha-rc',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.7.0-RC4', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0-RC3', $resolution->chosenVersion());
    }

    public function testRcShopReleaseAcceptsFinalDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0' => 'sha-final'],
            'sha-final',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.7.0-RC4', 'b-1.6');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.1.0', $resolution->chosenVersion());
    }

    public function testFinalShopReleaseAcceptsFinalDepTag(): void
    {
        $resolver = $this->resolverWith(
            ['v1.0.4' => 'sha-old', 'v1.1.0' => 'sha-final'],
            'sha-final',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.7.0', 'b-1.6');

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
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.4', 'v1.6.1-RC1', 'b-1.6');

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

    public function testPackageNotOptedInKeepsTheHighestTagOfTheRepo(): void
    {
        // Shop-line repos branch b-1.7 but tag their own versions (v1.2.x);
        // scoping them to v1.7.* would find no tag at all.
        $resolver = $this->resolverWith(
            ['v1.2.5' => 'sha-125', 'v1.2.6' => 'sha-126'],
            'sha-126',
            'b-1.7',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.2.6', 'v1.7.3', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.2.6', $resolution->latestTag());
    }

    /* ---------- Tags of another line in the same repo (o3-shop/o3-shop#308) ---------- */

    /**
     * @param array<string,string> $tags      every tag of the repo
     * @param list<string>         $offBranch tags not reachable from $branch
     */
    private function branchResolverWith(string $package, array $tags, array $offBranch, string $branch, string $head): CandidateVersionResolver
    {
        return new CandidateVersionResolver(new InMemoryRepoIntrospector([
            $package => ['tags' => $tags, 'branches' => [$branch => $head], 'off_branch' => $offBranch],
        ]));
    }

    /**
     * shop-facts as of 2026-12: v2.0.0-beta1 was tagged on the b-1.7 head
     * (the same commit as v1.0.6), beta2/beta3 live on b-2.0 only.
     */
    private const SHOP_FACTS_TAGS = [
        'v1.0.5' => 'sha-105',
        'v1.0.6' => 'sha-106',
        'v2.0.0-beta1' => 'sha-106',
        'v2.0.0-beta2' => 'sha-beta2',
        'v2.0.0-beta3' => 'sha-beta3',
    ];

    public function testLeafOnTheOlderLineIgnoresTheNewerLinesTags(): void
    {
        $resolver = $this->branchResolverWith(
            'o3-shop/shop-facts',
            self::SHOP_FACTS_TAGS,
            ['v2.0.0-beta2', 'v2.0.0-beta3'],
            'b-1.7',
            'sha-106',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.6', 'v1.7.5', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_UNCHANGED, $resolution->case());
        $this->assertSame('v1.0.6', $resolution->chosenVersion());
        $this->assertSame('v1.0.6', $resolution->latestTag());
    }

    public function testLeafWithNewCommitsOnTheOlderLineBumpsFromItsOwnLatestTag(): void
    {
        $resolver = $this->branchResolverWith(
            'o3-shop/shop-facts',
            self::SHOP_FACTS_TAGS,
            ['v2.0.0-beta2', 'v2.0.0-beta3'],
            'b-1.7',
            'sha-security-fix',
        );
        $resolution = $resolver->resolve('o3-shop/shop-facts', 'v1.0.6', 'v1.7.5', 'b-1.7');

        $this->assertSame(VersionResolution::CASE_NEEDS_NEW_TAG, $resolution->case());
        $this->assertSame('v1.0.6', $resolution->latestTag());
    }

    /**
     * testing-library: v2.0.0/v2.0.1 were released from b-1.7 (shipped
     * with shop 1.7.4), v2.0.2/v2.0.3 from b-2.0. A major filter alone
     * would keep v2.0.3; only the branch history tells them apart.
     */
    public function testLeafKeepsANewerMajorReleasedFromItsOwnBranch(): void
    {
        $tags = ['v1.2.7' => 'sha-127', 'v2.0.0' => 'sha-201', 'v2.0.1' => 'sha-201', 'v2.0.2' => 'sha-202', 'v2.0.3' => 'sha-203'];
        $resolver = $this->branchResolverWith('o3-shop/testing-library', $tags, ['v2.0.2', 'v2.0.3'], 'b-1.7', 'sha-201');

        $from174 = $resolver->resolve('o3-shop/testing-library', '^v2.0.1', 'v1.7.5', 'b-1.7');
        $this->assertSame(VersionResolution::CASE_UNCHANGED, $from174->case());
        $this->assertSame('v2.0.1', $from174->latestTag());

        // --from v1.7.3 pinned ^1.2.0; v2.0.1 was the 1.7 line's next version.
        // The planner then refuses the new major unless --bump names testing-library.
        $from173 = $resolver->resolve('o3-shop/testing-library', '^1.2.0', 'v1.7.4', 'b-1.7');
        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $from173->case());
        $this->assertSame('v2.0.1', $from173->chosenVersion());
    }

    public function testLeafReleasedFromMainIgnoresTheNewerLinesBranchTags(): void
    {
        $resolver = $this->branchResolverWith(
            'o3-shop/o3-theme',
            ['v1.6.9' => 'sha-169', 'v1.6.10' => 'sha-1610', 'v2.0.0-beta1' => 'sha-beta1'],
            ['v2.0.0-beta1'],
            'main',
            'sha-1610',
        );
        $resolution = $resolver->resolve('o3-shop/o3-theme', '^v1.6.0', 'v1.7.5', 'main');

        $this->assertSame(VersionResolution::CASE_USABLE_TAG, $resolution->case());
        $this->assertSame('v1.6.10', $resolution->chosenVersion());
    }

    /**
     * @dataProvider existingTagProvider
     */
    public function testAssertTagFreeFailsForAnyExistingTag(string $tag): void
    {
        // v2.0.2 is b-2.0's; v2.0.1 sits on b-1.7 but not at its head (an explicit
        // --bump testing-library=v2.0.1). b-1.7's live run would fail at `git tag -a`.
        $resolver = $this->branchResolverWith(
            'o3-shop/testing-library',
            ['v2.0.1' => 'sha-201', 'v2.0.2' => 'sha-202'],
            ['v2.0.2'],
            'b-1.7',
            'sha-fix',
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($tag . ' already exists in o3-shop/testing-library (release branch b-1.7)');
        $resolver->assertTagFree('o3-shop/testing-library', $tag, 'b-1.7');
    }

    public function existingTagProvider(): array
    {
        return ['tag of another branch' => ['v2.0.2'], 'older tag on the branch' => ['v2.0.1']];
    }

    public function testAssertTagFreeAcceptsANewTag(): void
    {
        $resolver = $this->branchResolverWith('o3-shop/testing-library', ['v2.0.1' => 'sha-201'], [], 'b-1.7', 'sha-fix');

        $resolver->assertTagFree('o3-shop/testing-library', 'v2.0.2', 'b-1.7');
        $this->addToAssertionCount(1);
    }

    /**
     * @dataProvider majorKeptProvider
     */
    public function testAssertMajorKeptAcceptsTheFromPinMajor(string $fromPin, string $version): void
    {
        CandidateVersionResolver::assertMajorKept('o3-shop/o3-theme', $fromPin, $version);
        $this->addToAssertionCount(1);
    }

    public function majorKeptProvider(): array
    {
        return [
            'same major' => ['^v1.3.0', 'v1.6.11'],
            'testing-library on its 1.7 pin' => ['^v2.0.1', 'v2.0.2'],
            'no from-pin (new dependency)' => ['', 'v2.0.0'],
        ];
    }

    public function testAssertMajorKeptRefusesANewerMajor(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('o3-shop/o3-theme would move from ^v1.3.0 to v2.0.1, a new major.');
        CandidateVersionResolver::assertMajorKept('o3-shop/o3-theme', '^v1.3.0', 'v2.0.1');
    }
}

/**
 * In-memory test double for RemoteRepoIntrospector.
 *
 * Fixture shape:
 *   [
 *     'o3-shop/shop-facts' => [
 *       'tags'     => ['v1.0.4' => 'sha-a', 'v1.0.5' => 'sha-b'],
 *       'branches' => ['b-1.6' => 'sha-b'],
 *     ],
 *   ]
 */
final class InMemoryRepoIntrospector implements RemoteRepoIntrospector
{
    /** @var array<string,array{tags:array<string,string>,branches:array<string,string|null>,off_branch?:list<string>}> */
    private array $fixtures;

    public function __construct(array $fixtures)
    {
        $this->fixtures = $fixtures;
    }

    public function tags(string $package): array
    {
        return $this->fixtures[$package]['tags'] ?? [];
    }

    public function tagsOnBranch(string $package, string $branch): array
    {
        $offBranch = $this->fixtures[$package]['off_branch'] ?? [];
        return array_diff_key($this->tags($package), array_flip($offBranch));
    }

    public function refCommit(string $package, string $ref): ?string
    {
        $tags = $this->fixtures[$package]['tags'] ?? [];
        if (isset($tags[$ref])) {
            return $tags[$ref];
        }
        return $this->fixtures[$package]['branches'][$ref] ?? null;
    }
}
