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

use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessOutcome;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\GitLsRemoteRepoIntrospector;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\ReleaseTooling\Flow\FakeProcessExecutor;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class GitLsRemoteRepoIntrospectorTest extends TestCase
{
    private const COMPARE = 'gh api repos/o3-shop/shop-facts/compare/tag-sha...branch-sha --jq .status';

    /**
     * @dataProvider compareStatusProvider
     */
    public function testIsAncestorFollowsTheCompareStatus(string $status, bool $expected): void
    {
        $exec = new FakeProcessExecutor([self::COMPARE => new ProcessOutcome(0, $status . "\n", '')]);
        $repos = new GitLsRemoteRepoIntrospector($exec);

        $this->assertSame($expected, $repos->isAncestor('o3-shop/shop-facts', 'tag-sha', 'branch-sha'));
        $repos->isAncestor('o3-shop/shop-facts', 'tag-sha', 'branch-sha');
        $this->assertCount(1, $exec->calls, 'The answer is cached per package and SHA pair.');
    }

    public function compareStatusProvider(): array
    {
        return [
            'tag is the branch head' => ['identical', true],
            'branch moved on from the tag' => ['ahead', true],
            'tag of a newer line' => ['behind', false],
            'tag of a diverged line' => ['diverged', false],
        ];
    }

    public function testIsAncestorFailsLoudWhenTheCompareFails(): void
    {
        $exec = new FakeProcessExecutor([self::COMPARE => new ProcessOutcome(1, '', 'HTTP 404')]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 404');
        (new GitLsRemoteRepoIntrospector($exec))->isAncestor('o3-shop/shop-facts', 'tag-sha', 'branch-sha');
    }
}
