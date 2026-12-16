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

use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessExecutor;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessOutcome;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Version\GitLsRemoteRepoIntrospector;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class GitLsRemoteRepoIntrospectorTest extends TestCase
{
    private const LS_REMOTE = "aaa\trefs/heads/b-1.7\n"
        . "f106\trefs/tags/v1.0.6\n"
        . "c106\trefs/tags/v1.0.6^{}\n"
        . "c106\trefs/tags/v2.0.0-beta1\n"
        . "cb3\trefs/tags/v2.0.0-beta3\n";

    public function testTagsOnBranchKeepsTheTagsInTheBranchHistory(): void
    {
        $exec = $this->executor(new ProcessOutcome(0, "aaa\nc106\nc105\n", ''));
        $repos = new GitLsRemoteRepoIntrospector($exec);

        $this->assertSame(
            ['v1.0.6' => 'c106', 'v2.0.0-beta1' => 'c106'],
            $repos->tagsOnBranch('o3-shop/shop-facts', 'b-1.7')
        );
        $repos->tagsOnBranch('o3-shop/shop-facts', 'b-1.7');
        $this->assertCount(1, array_filter($exec->calls, static fn (array $c): bool => $c[1] === 'clone'), 'history is cached');
    }

    public function testTagsOnBranchFailsLoudWhenTheHistoryCannotBeRead(): void
    {
        $repos = new GitLsRemoteRepoIntrospector($this->executor(new ProcessOutcome(128, '', 'Remote branch b-9.9 not found')));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Remote branch b-9.9 not found');
        $repos->tagsOnBranch('o3-shop/shop-facts', 'b-9.9');
    }

    private function executor(ProcessOutcome $cloneOutcome): CannedGitExecutor
    {
        return new CannedGitExecutor($cloneOutcome, self::LS_REMOTE);
    }
}

/** Answers ls-remote with the canned listing, clone and rev-list with $clone (stdout = rev-list output). */
final class CannedGitExecutor implements ProcessExecutor
{
    /** @var list<array<int,string>> */
    public array $calls = [];
    private ProcessOutcome $clone;
    private string $lsRemote;

    public function __construct(ProcessOutcome $clone, string $lsRemote)
    {
        $this->clone = $clone;
        $this->lsRemote = $lsRemote;
    }

    public function execute(array $command, ?string $cwd = null, int $timeout = 120): ProcessOutcome
    {
        $this->calls[] = $command;
        return $command[1] === 'ls-remote' ? new ProcessOutcome(0, $this->lsRemote, '') : $this->clone;
    }
}
