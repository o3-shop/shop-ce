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

namespace OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility;

/**
 * One problem a compatibility analyser found in a module.
 */
final class Finding
{
    public const ERROR = 'error';
    public const WARNING = 'warning';

    /**
     * @param string      $file      path relative to the module directory
     * @param string|null $className the missing class a warning is about; dropped when an error on the
     *                               same line already names it
     */
    public function __construct(
        public readonly string $severity,
        public readonly string $file,
        public readonly int $line,
        public readonly string $message,
        public readonly string $hint,
        public readonly ?string $className = null
    ) {
    }

    public function isError(): bool
    {
        return $this->severity === self::ERROR;
    }

    /**
     * @return array{severity: string, file: string, line: int, message: string, hint: string}
     */
    public function toArray(): array
    {
        return [
            'severity' => $this->severity,
            'file' => $this->file,
            'line' => $this->line,
            'message' => $this->message,
            'hint' => $this->hint,
        ];
    }
}
