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

final class CommandExitCodeShim
{
    /**
     * Symfony 5 throws a TypeError when Command::execute() returns no int, while
     * Symfony 3.4 treated a missing return value as exit code 0. OXID 6.4-era module
     * commands often end execute() without a return, so such commands run through
     * setCode(), which Symfony 5.4 still allows to return null (and maps to 0).
     */
    public static function wrap(Command $command): Command
    {
        $execute = new \ReflectionMethod($command, 'execute');
        $returnType = $execute->getReturnType();
        $isOverridden = $execute->getDeclaringClass()->getName() !== Command::class;
        $declaresInt = $returnType instanceof \ReflectionNamedType && $returnType->getName() === 'int';

        if ($isOverridden && !$declaresInt) {
            $command->setCode($execute->getClosure($command));
        }

        return $command;
    }
}
