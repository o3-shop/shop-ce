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
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\Console\Exception\CommandNotFoundException;

/**
 * Shop commands for O3Application. Boots the shop (bootstrap + DI container) on first use only
 * and never constructs a command just to list it: core commands come as LazyCommand.
 */
final class ShopCommandLoader implements CommandLoaderInterface
{
    private ?CommandLoaderInterface $inner = null;
    private ?\Throwable $bootError = null;
    private bool $booted = false;
    /** @var array<string, Command|null> null = not available in this shop */
    private array $resolved = [];

    /**
     * @param \Closure(): CommandLoaderInterface $boot
     */
    public function __construct(private readonly \Closure $boot, private readonly string $console = 'php o3')
    {
    }

    public function bootError(): ?\Throwable
    {
        $this->inner();

        return $this->bootError;
    }

    public function has(string $name): bool
    {
        return $this->resolve($name) !== null;
    }

    public function getNames(): array
    {
        return $this->inner()?->getNames() ?? [];
    }

    public function get(string $name): Command
    {
        return $this->resolve($name)
            ?? throw new CommandNotFoundException(sprintf('Command "%s" does not exist.', $name));
    }

    private function resolve(string $name): ?Command
    {
        if (array_key_exists($name, $this->resolved)) {
            return $this->resolved[$name];
        }
        $inner = $this->inner();
        if ($inner === null || !$inner->has($name)) {
            return $this->resolved[$name] = null;
        }
        try {
            $command = $inner->get($name);
            $command = $command instanceof LazyCommand
                ? new LazyCommand(
                    $command->getName(),
                    $command->getAliases(),
                    $command->getDescription(),
                    $command->isHidden(),
                    function () use ($command, $name): Command {
                        try {
                            return $this->prepare($command->getCommand())
                                ?? throw new CommandNotFoundException(sprintf('Command "%s" is not active in this shop.', $name));
                        } catch (\Throwable $e) {
                            return new UnavailableCommand($name, $e->getMessage(), $this->console);
                        }
                    }
                )
                : $this->prepare($command);
        } catch (\Throwable $e) {
            $command = new UnavailableCommand($name, $e->getMessage(), $this->console);
        }

        return $this->resolved[$name] = $command;
    }

    private function prepare(Command $command): ?Command
    {
        if ($command instanceof AbstractShopAwareCommand && !$command->isActive()) {
            return null;
        }

        return CommandExitCodeShim::wrap($command);
    }

    private function inner(): ?CommandLoaderInterface
    {
        if (!$this->booted) {
            $this->booted = true;
            try {
                $this->inner = ($this->boot)();
            } catch (\Throwable $e) {
                $this->bootError = $e;
            }
        }

        return $this->inner;
    }
}
