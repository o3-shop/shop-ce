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
 * Sends the shop version and shop URL, nothing else.
 */
final class ReleaseCheck implements NetworkCheck
{
    private const ENDPOINT = 'https://updates.o3-shop.com/check/v1';
    private const TIMEOUT_SECONDS = 5;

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
        if (!ctype_digit($installed[0] ?? '') || str_contains($installed, '-dev')) {
            return CheckResult::warn("Skipped: version '{$this->version}' is not a release.");
        }
        $url = trim($this->env['O3SHOP_CONF_SHOPURL'] ?? '');
        if ($url === '' || str_contains($url, '<')) {
            return CheckResult::warn('Skipped: no shop URL configured (O3SHOP_CONF_SHOPURL).');
        }
        $response = ($this->fetch ?? $this->post(...))($installed, $url);
        $latest = self::clean($response['actual_version'] ?? '');
        if ($latest === '') {
            return CheckResult::warn('Could not check for a newer release (offline, timeout or bad answer).');
        }
        $latest = ltrim($latest, 'vV');
        // compared here, not via core_not_actual: the endpoint only knows the 1.x line and must not push a 2.0 beta back
        if (version_compare($installed, $latest, '<')) {
            return CheckResult::warn(trim("Version $latest is available, installed is $installed. " . self::clean($response['update_link'] ?? '')));
        }

        return CheckResult::ok("$installed is up to date.");
    }

    private static function clean(mixed $value): string
    {
        return is_string($value) ? trim((string) preg_replace('/[[:cntrl:]]/', '', $value)) : '';
    }

    /** @return array<string, mixed>|null */
    private function post(string $version, string $url): ?array
    {
        $payload = json_encode(['shop_version' => $version, 'domain' => $url, 'modules' => new \stdClass()]);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if (function_exists('curl_init')) {
            $ch = curl_init(self::ENDPOINT);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
                CURLOPT_FAILONERROR => true,
            ]);
            // libcurl reads only the lowercase variable
            $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY');
            if ($proxy) {
                curl_setopt($ch, CURLOPT_PROXY, $proxy);
            }
            $body = curl_exec($ch);
            curl_close($ch);
        } else {
            // shortcut: no proxy support without ext-curl
            $body = @file_get_contents(self::ENDPOINT, false, stream_context_create(['http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $payload,
                'timeout' => self::TIMEOUT_SECONDS,
                'follow_location' => 0,
            ]]));
        }
        $data = is_string($body) ? json_decode($body, true) : null;

        return is_array($data) ? $data : null;
    }
}
