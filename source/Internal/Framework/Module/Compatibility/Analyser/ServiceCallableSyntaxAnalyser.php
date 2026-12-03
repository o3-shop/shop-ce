<?php

/**
 * This file is part of O3-Shop.
 *
 * O3-Shop is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, version 3.
 *
 * O3-Shop is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
 * General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with O3-Shop.  If not, see <http://www.gnu.org/licenses/>
 *
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser;

use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Finding;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ModuleSource;

/**
 * services.yaml factories/configurators in the Symfony 3.4 'service:method' notation.
 * The DI ContainerBuilder still rewrites them, but deprecated; '@service:method' is
 * rejected by Symfony 5.4 and stops the container from building.
 */
class ServiceCallableSyntaxAnalyser implements ModuleCompatibilityAnalyserInterface
{
    public function analyse(ModuleSource $module): array
    {
        $file = $module->path . '/services.yaml';
        if (!is_file($file)) {
            return [];
        }

        $findings = [];
        foreach ((array)file($file) as $index => $line) {
            // same notation ContainerBuilder::normaliseLegacyCallables() rewrites, plus the '@' variant
            if (!preg_match('/^\s*(factory|configurator)\s*:\s*([\'"]?)(@?)([^:@\'"\s]+):([^:\'"\s]+)\2\s*(#.*)?$/', (string)$line, $match)) {
                continue;
            }
            [, $kind, , $at, $serviceId, $method] = $match;
            $replacement = sprintf("%s: ['@%s', '%s']", $kind, $serviceId, $method);
            $findings[] = $at === ''
                ? new Finding(
                    Finding::WARNING,
                    'services.yaml',
                    $index + 1,
                    sprintf("The '%s:%s' notation for a %s is deprecated.", $serviceId, $method, $kind),
                    sprintf('Use %s.', $replacement)
                )
                : new Finding(
                    Finding::ERROR,
                    'services.yaml',
                    $index + 1,
                    sprintf("Symfony 5.4 rejects the '@%s:%s' notation for a %s.", $serviceId, $method, $kind),
                    sprintf('Use %s.', $replacement)
                );
        }

        return $findings;
    }
}
