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

final class PhpCheck implements DoctorCheck
{
    private const MIN_VERSION = '8.2.0';
    private const EXTENSIONS = ['pdo_mysql', 'gd', 'intl', 'mbstring', 'json', 'curl'];

    /** @param \Closure(string): bool|null $extensionLoaded test seam */
    public function __construct(
        private readonly string $version = PHP_VERSION,
        private readonly ?\Closure $extensionLoaded = null
    ) {
    }

    public function name(): string
    {
        return 'PHP';
    }

    public function run(): CheckResult
    {
        if (version_compare($this->version, self::MIN_VERSION, '<')) {
            return CheckResult::fail("PHP {$this->version} is too old; 8.2 or newer is required.");
        }
        $loaded = $this->extensionLoaded ?? extension_loaded(...);
        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $ext) => !$loaded($ext)));

        return $missing === []
            ? CheckResult::ok("PHP {$this->version}")
            : CheckResult::fail('Missing PHP extensions: ' . implode(', ', $missing) . '.');
    }
}
