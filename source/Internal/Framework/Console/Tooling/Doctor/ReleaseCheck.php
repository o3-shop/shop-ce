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

/**
 * Asks the same endpoint as the admin update check whether a newer shop release exists. Never fails, needs no database.
 */
final class ReleaseCheck implements DoctorCheck
{
    private const ENDPOINT = 'https://updates.o3-shop.com/check/v1';

    /**
     * @param array<string, string>|null $env
     * @param \Closure(string, string): ?array<string, mixed>|null $fetch (shop version, shop url) to decoded response, null on failure (test seam)
     */
    public function __construct(private readonly string $version, private readonly ?array $env, private readonly ?\Closure $fetch = null)
    {
    }

    public function name(): string
    {
        return 'Shop release';
    }

    public function run(): CheckResult
    {
        $installed = ltrim($this->version, 'vV');
        if (!ctype_digit($installed[0] ?? '')) {
            return CheckResult::warn("Skipped: version '{$this->version}' is not a release.");
        }
        $response = ($this->fetch ?? $this->post(...))($installed, $this->env['O3SHOP_CONF_SHOPURL'] ?? 'http://localhost');
        $latest = ltrim((string) ($response['actual_version'] ?? ''), 'vV');
        if ($latest === '') {
            return CheckResult::warn('Could not check for a newer release (offline or timeout).');
        }
        // compared here, not via core_not_actual: the endpoint only knows the 1.x line and must not push a 2.0 beta back
        if (version_compare($installed, $latest, '<')) {
            return CheckResult::warn("Version $latest is available, installed is $installed. " . ($response['update_link'] ?? ''));
        }

        return CheckResult::ok("$installed is up to date.");
    }

    /** @return array<string, mixed>|null */
    private function post(string $version, string $domain): ?array
    {
        $body = @file_get_contents(self::ENDPOINT, false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json",
            'content' => json_encode(['shop_version' => $version, 'domain' => $domain, 'modules' => new \stdClass()]),
            'timeout' => 5,
            'ignore_errors' => false,
        ]]));
        $data = $body === false ? null : json_decode($body, true);

        return is_array($data) ? $data : null;
    }
}
