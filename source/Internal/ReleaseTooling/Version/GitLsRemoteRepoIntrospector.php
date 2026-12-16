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

use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Composer\PackageRepoSlug;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessExecutor;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Reference impl: shells `git ls-remote --tags --heads
 * https://github.com/<package>` and parses the
 *   <sha>\trefs/(tags|heads)/<name>
 * lines.
 *
 * Tag lines that include `^{}` (peeled annotated tags) are unified
 * with their unpeeled counterparts so the reported SHA is the
 * commit the tag actually points at, not the tag object itself.
 */
class GitLsRemoteRepoIntrospector implements RemoteRepoIntrospector
{
    public const GITHUB_BASE = 'https://github.com';

    private ProcessExecutor $exec;

    /** @var array<string,array{tags:array<string,string>,heads:array<string,string>}> */
    private array $cache = [];

    /** @var array<string,array<string,int>> "<package>@<branch>" => set of the commit SHAs in the branch history */
    private array $branchCommits = [];

    public function __construct(ProcessExecutor $exec)
    {
        $this->exec = $exec;
    }

    /**
     * @return array<string,string>
     */
    public function tags(string $package): array
    {
        return $this->snapshot($package)['tags'];
    }

    /**
     * Clones only the commits of $branch (no trees, blobs or tags) into a
     * temp dir and keeps the tags whose commit is in that history.
     *
     * @return array<string,string>
     */
    public function tagsOnBranch(string $package, string $branch): array
    {
        $key = $package . '@' . $branch;
        if (!isset($this->branchCommits[$key])) {
            $this->branchCommits[$key] = array_flip($this->branchHistory($package, $branch));
        }
        $commits = $this->branchCommits[$key];
        return array_filter($this->tags($package), static fn (string $sha): bool => isset($commits[$sha]));
    }

    /**
     * @return list<string> commit SHAs
     */
    private function branchHistory(string $package, string $branch): array
    {
        $url = self::GITHUB_BASE . '/' . PackageRepoSlug::resolve($package);
        $dir = sys_get_temp_dir() . '/o3-release-' . bin2hex(random_bytes(6)) . '.git';
        try {
            $clone = $this->exec->execute(
                ['git', 'clone', '--quiet', '--bare', '--filter=tree:0', '--no-tags', '--single-branch', '--branch', $branch, $url, $dir],
                null,
                300
            );
            $revList = $clone->isSuccess()
                ? $this->exec->execute(['git', '--git-dir', $dir, 'rev-list', $branch], null, 60)
                : $clone;
        } finally {
            (new Filesystem())->remove($dir);
        }
        if (!$revList->isSuccess()) {
            throw new RuntimeException(sprintf(
                'Reading the history of %s in %s failed: %s',
                $branch,
                $url,
                trim($revList->stderr())
            ));
        }
        return preg_split('/\s+/', trim($revList->stdout()), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function refCommit(string $package, string $ref): ?string
    {
        $snapshot = $this->snapshot($package);
        return $snapshot['tags'][$ref] ?? $snapshot['heads'][$ref] ?? null;
    }

    /**
     * @return array{tags:array<string,string>,heads:array<string,string>}
     */
    private function snapshot(string $package): array
    {
        if (isset($this->cache[$package])) {
            return $this->cache[$package];
        }
        $url = self::GITHUB_BASE . '/' . PackageRepoSlug::resolve($package);
        $outcome = $this->exec->execute(['git', 'ls-remote', '--tags', '--heads', $url], null, 60);
        if (!$outcome->isSuccess()) {
            throw new RuntimeException(sprintf(
                'git ls-remote failed for %s: %s',
                $url,
                trim($outcome->stderr())
            ));
        }
        $tags = [];
        $heads = [];
        $peeled = []; // peeled annotated tag commits keyed by tag name
        foreach (explode("\n", $outcome->stdout()) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([0-9a-f]+)\s+refs\/tags\/(.+?)(\^\{\})?$/', $line, $m) === 1) {
                $sha = $m[1];
                $name = $m[2];
                if (isset($m[3]) && $m[3] === '^{}') {
                    $peeled[$name] = $sha;
                } else {
                    $tags[$name] = $sha;
                }
                continue;
            }
            if (preg_match('/^([0-9a-f]+)\s+refs\/heads\/(.+)$/', $line, $m) === 1) {
                $heads[$m[2]] = $m[1];
            }
        }
        // Prefer peeled SHAs where available — they point at the commit, not the tag object.
        foreach ($peeled as $name => $sha) {
            $tags[$name] = $sha;
        }
        return $this->cache[$package] = ['tags' => $tags, 'heads' => $heads];
    }
}
