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

namespace OxidEsales\EshopCommunity\Internal\Framework\DIContainer\Service;

use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;

class FilesystemContainerCache implements ContainerCacheInterface
{
    /**
     * @var BasicContextInterface
     */
    private $context;

    /** @var string|null Composer's installed.php, rewritten on every composer install/update */
    private $composerInstalledFile;

    public function __construct(BasicContextInterface $context, ?string $composerInstalledFile = null)
    {
        $this->context = $context;
        $this->composerInstalledFile = $composerInstalledFile ?? self::locateComposerInstalledFile();
    }

    public function put(ContainerBuilder $container): void
    {
        $dumper = new PhpDumper($container);
        $cacheFile = $this->context->getContainerCacheFilePath();
        // Atomic replace: concurrent requests include the cache file while it is rebuilt.
        $tmpFile = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmpFile, $dumper->dump());
        rename($tmpFile, $cacheFile);
    }

    public function get(): ContainerInterface
    {
        include_once $this->context->getContainerCacheFilePath();
        return new \ProjectServiceContainer();
    }

    /**
     * A cache older than the last composer install/update is stale: it may wire
     * services with constructor signatures of the previous package versions.
     */
    public function exists(): bool
    {
        $cacheFile = $this->context->getContainerCacheFilePath();
        if (!file_exists($cacheFile)) {
            return false;
        }

        return $this->composerInstalledFile === null
            || !file_exists($this->composerInstalledFile)
            || filemtime($cacheFile) >= filemtime($this->composerInstalledFile);
    }

    public function invalidate(): void
    {
        if (file_exists($this->context->getContainerCacheFilePath())) {
            unlink($this->context->getContainerCacheFilePath());
        }
    }

    private static function locateComposerInstalledFile(): ?string
    {
        if (!class_exists(\Composer\Autoload\ClassLoader::class)) {
            return null;
        }
        $file = dirname((new \ReflectionClass(\Composer\Autoload\ClassLoader::class))->getFileName()) . '/installed.php';

        return file_exists($file) ? $file : null;
    }
}
