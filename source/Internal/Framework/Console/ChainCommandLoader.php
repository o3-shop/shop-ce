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

namespace OxidEsales\EshopCommunity\Internal\Framework\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\Exception\CommandNotFoundException;

/**
 * Asks several loaders in order; the first one that has the name wins.
 */
final class ChainCommandLoader implements CommandLoaderInterface
{
    /** @var CommandLoaderInterface[] */
    private array $loaders;

    public function __construct(CommandLoaderInterface ...$loaders)
    {
        $this->loaders = $loaders;
    }

    public function has(string $name): bool
    {
        foreach ($this->loaders as $loader) {
            if ($loader->has($name)) {
                return true;
            }
        }

        return false;
    }

    public function get(string $name): Command
    {
        foreach ($this->loaders as $loader) {
            if ($loader->has($name)) {
                return $loader->get($name);
            }
        }

        throw new CommandNotFoundException(sprintf('Command "%s" does not exist.', $name));
    }

    public function getNames(): array
    {
        return array_values(array_unique(array_merge(...array_map(
            static fn (CommandLoaderInterface $loader): array => $loader->getNames(),
            $this->loaders
        ))));
    }
}
