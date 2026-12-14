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
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Known security advisories of the installed packages (`composer audit`). Never fails, needs no database.
 */
final class AdvisoriesCheck implements NetworkCheck
{
    private const TIMEOUT_SECONDS = 20;
    private const MAX_PACKAGES = 5;
    private const MAX_IDS = 3;

    /**
     * @param \Closure(): string|null $audit returns the JSON of `composer audit`, throws with the reason when it could not run (test seam)
     * @param \Closure(string): ?string|null $find finds an executable on PATH (test seam)
     */
    public function __construct(
        private readonly ProjectPaths $paths,
        private readonly ?\Closure $audit = null,
        private readonly ?\Closure $find = null
    ) {
    }

    public function name(): string
    {
        return 'Security advisories';
    }

    public function run(): CheckResult
    {
        try {
            $data = json_decode(($this->audit ?? $this->composerAudit(...))(), true);
            if (!is_array($data)) {
                throw new \RuntimeException('output is not JSON');
            }
        } catch (\Throwable $e) {
            return CheckResult::warn('Could not run `composer audit`: ' . $e->getMessage());
        }
        $advisories = is_array($data['advisories'] ?? null) ? $data['advisories'] : [];
        if ($advisories === []) {
            return CheckResult::ok('No known advisories in the installed packages.');
        }
        $lines = [];
        foreach ($advisories as $package => $list) {
            $ids = array_map(static fn ($a): string => (string) ($a['cve'] ?? $a['advisoryId'] ?? '?'), (array) $list);
            $extra = count($ids) > self::MAX_IDS ? ' +' . (count($ids) - self::MAX_IDS) : '';
            $lines[] = $package . ' (' . implode(', ', array_slice($ids, 0, self::MAX_IDS)) . $extra . ')';
        }
        $more = count($lines) > self::MAX_PACKAGES ? ' +' . (count($lines) - self::MAX_PACKAGES) . ' more' : '';

        return CheckResult::warn(sprintf(
            '%d known advisories: %s%s. Run `composer audit` for details.',
            array_sum(array_map('count', $advisories)),
            implode('; ', array_slice($lines, 0, self::MAX_PACKAGES)),
            $more
        ));
    }

    /** The last stderr line is the error; Composer's notices about a missing root version come first and mean nothing. */
    public static function reason(?int $exitCode, string $stderr): string
    {
        $lines = array_filter(
            array_map('trim', explode("\n", $stderr)),
            static fn (string $l): bool => $l !== '' && !str_starts_with($l, 'Composer could not detect the root package')
        );

        return "exit code $exitCode" . ($lines !== [] ? ': ' . end($lines) : '');
    }

    private function composerAudit(): string
    {
        $root = $this->paths->root();
        try {
            $process = new Process(
                [...Composer::command($root, $this->find), 'audit', '--no-plugins', '--format=json', '--no-interaction'],
                $root,
                null,
                null,
                self::TIMEOUT_SECONDS
            );
            // exit 1 means "advisories found", the JSON is still on stdout
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new \RuntimeException('timed out after ' . self::TIMEOUT_SECONDS . ' s');
        }
        if (!str_starts_with(ltrim($process->getOutput()), '{')) {
            throw new \RuntimeException(self::reason($process->getExitCode(), $process->getErrorOutput()));
        }

        return $process->getOutput();
    }
}
