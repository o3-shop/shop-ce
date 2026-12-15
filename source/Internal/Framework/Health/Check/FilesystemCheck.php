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

namespace OxidEsales\EshopCommunity\Internal\Framework\Health\Check;

use OxidEsales\EshopCommunity\Internal\Framework\Health\HealthCheckInterface;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;

class FilesystemCheck implements HealthCheckInterface
{
    public function __construct(private readonly BasicContextInterface $context)
    {
    }

    public function getName(): string
    {
        return 'filesystem';
    }

    public function isCritical(): bool
    {
        return true;
    }

    public function check(): ?string
    {
        $compileDir = (string) $this->context->getCacheDirectory();
        if (!is_dir($compileDir) || !is_writable($compileDir)) {
            throw new \RuntimeException("Compile directory '$compileDir' is not writable");
        }

        return self::OK;
    }
}
