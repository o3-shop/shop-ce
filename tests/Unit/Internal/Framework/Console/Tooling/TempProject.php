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

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\ProjectPaths;
use Symfony\Component\Filesystem\Filesystem;

/** A throwaway legacy-layout project with a root composer.json. */
final class TempProject
{
    public readonly string $root;

    public function __construct(array $composer = ['name' => 'acme/shop', 'require' => new \stdClass()])
    {
        $this->root = sys_get_temp_dir() . '/o3project-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/source', 0777, true);
        file_put_contents($this->root . '/composer.json', json_encode($composer, JSON_PRETTY_PRINT));
    }

    public function paths(): ProjectPaths
    {
        return new ProjectPaths($this->root);
    }

    public function composerJson(): array
    {
        return json_decode((string) file_get_contents($this->root . '/composer.json'), true);
    }

    public function remove(): void
    {
        (new Filesystem())->remove($this->root);
    }
}
