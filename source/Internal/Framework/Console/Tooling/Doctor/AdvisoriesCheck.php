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
 * @copyright  Copyright (c) 2022 OXID eSales AG (https://www.oxid-esales.com)
 * @copyright  Copyright (c) 2022 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */
declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Doctor;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Composer;
use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use Symfony\Component\Process\Process;

/**
 * Known security advisories of the locked packages (`composer audit`). Never fails, needs no database.
 */
final class AdvisoriesCheck implements DoctorCheck
{
    private const TIMEOUT_SECONDS = 5;

    /** @param \Closure(): ?string|null $audit returns the JSON of `composer audit`, null when it could not run (test seam) */
    public function __construct(private readonly ProjectPaths $paths, private readonly ?\Closure $audit = null)
    {
    }

    public function name(): string
    {
        return 'Security advisories';
    }

    public function run(): CheckResult
    {
        $json = ($this->audit ?? $this->composerAudit(...))();
        $data = $json === null ? null : json_decode($json, true);
        if (!is_array($data)) {
            return CheckResult::warn('Could not run `composer audit` (offline, timeout or Composer missing).');
        }
        $advisories = is_array($data['advisories'] ?? null) ? $data['advisories'] : [];
        if ($advisories === []) {
            return CheckResult::ok('No known advisories in the installed packages.');
        }
        $lines = [];
        foreach ($advisories as $package => $list) {
            $ids = array_map(static fn ($a): string => (string) ($a['cve'] ?? $a['advisoryId'] ?? '?'), (array) $list);
            $lines[] = $package . ' (' . implode(', ', $ids) . ')';
        }

        return CheckResult::warn(sprintf(
            '%d known advisories: %s. Run `composer audit` for details.',
            array_sum(array_map('count', $advisories)),
            implode('; ', $lines)
        ));
    }

    private function composerAudit(): ?string
    {
        try {
            $process = new Process(
                [...Composer::command($this->paths->root()), 'audit', '--locked', '--format=json', '--no-interaction'],
                $this->paths->root(),
                null,
                null,
                self::TIMEOUT_SECONDS
            );
            // exit 1 means "advisories found", the JSON is still on stdout
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        return $process->getOutput();
    }
}
