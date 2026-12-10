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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProcessRunner;
use Symfony\Component\Console\Output\OutputInterface;

final class FakeProcessRunner implements ProcessRunner
{
    /** @var list<list<string>> */
    public array $calls = [];

    /** called on every run, e.g. to assert state while a step runs */
    public ?\Closure $onRun = null;

    /** @param array<string, int> $exitCodes keyed by the argv joined with spaces; default 0 */
    public function __construct(private readonly array $exitCodes = [])
    {
    }

    public function run(array $command, string $cwd, OutputInterface $output): int
    {
        $this->calls[] = $command;
        if ($this->onRun !== null) {
            ($this->onRun)($command);
        }

        return $this->exitCodes[implode(' ', $command)] ?? 0;
    }
}
