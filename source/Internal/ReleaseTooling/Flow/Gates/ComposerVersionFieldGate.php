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

namespace OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\Gates;

use Composer\Semver\VersionParser;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\GateOutcome;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessExecutor;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\TagAwarePreFlightGate;

/**
 * Packagist skips a tag whose commit's composer.json carries a `version`
 * that differs from the tag. Fails when the composer.json at HEAD (the
 * commit that will be tagged) has such a field. A missing field passes;
 * versions are compared normalised, as Packagist does. Fails CLOSED when unreadable.
 */
class ComposerVersionFieldGate implements TagAwarePreFlightGate
{
    public const NAME = 'composer-version-field';

    private ProcessExecutor $exec;

    public function __construct(ProcessExecutor $exec)
    {
        $this->exec = $exec;
    }

    public function name(): string
    {
        return self::NAME;
    }

    public function evaluate(string $repoPath, string $expectedBranch, string $packageName): GateOutcome
    {
        return GateOutcome::passed(self::NAME); // no tag known, nothing to compare
    }

    public function evaluateForTag(string $repoPath, string $expectedBranch, string $packageName, string $tag): GateOutcome
    {
        $outcome = $this->exec->execute(['git', 'show', 'HEAD:composer.json'], $repoPath, 30);
        $data = $outcome->isSuccess() ? json_decode($outcome->stdout(), true) : null;
        if (!is_array($data)) {
            return GateOutcome::abort(self::NAME, [
                sprintf('Cannot read composer.json of %s at HEAD; cannot verify the version field. Aborting.', $packageName),
            ]);
        }
        if (!isset($data['version'])) {
            return GateOutcome::passed(self::NAME);
        }
        $version = $data['version'];
        if (!is_string($version)) {
            return GateOutcome::abort(self::NAME, [
                sprintf('%s has a composer.json "version" that is not a string; cannot compare it with tag %s. Fix: remove the "version" field.', $packageName, $tag),
            ]);
        }
        if ($this->sameVersion($version, $tag)) {
            return GateOutcome::passed(self::NAME);
        }
        return GateOutcome::abort(self::NAME, [
            sprintf(
                "%s has composer.json version '%s' but the tag being cut is '%s'; Packagist would skip the tag. "
                . 'Fix: remove the "version" field.',
                $packageName,
                $version,
                $tag
            ),
        ]);
    }

    /** Compares like Packagist: normalised versions, so `2.0` equals `v2.0.0` and `RC1` equals `rc1`. */
    private function sameVersion(string $a, string $b): bool
    {
        $parser = new VersionParser();
        try {
            return $parser->normalize($a) === $parser->normalize($b);
        } catch (\UnexpectedValueException $e) {
            return $a === $b; // not a parsable version (e.g. dev-b-1.7): only identical strings match
        }
    }
}
