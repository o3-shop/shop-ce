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
 * @copyright  Copyright (c) 2026 O3-Shop (https://www.o3-shop.com)
 * @license    https://www.gnu.org/licenses/gpl-3.0  GNU General Public License 3 (GPLv3)
 */

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\DIContainer\Service;

use OxidEsales\EshopCommunity\Internal\Framework\DIContainer\Service\FilesystemContainerCache;
use OxidEsales\EshopCommunity\Internal\Transition\Utility\BasicContextInterface;
use PHPUnit\Framework\TestCase;

/**
 * After a composer update the old container cache wired services with the
 * old constructor signatures, and every oe-console call (even
 * oe:cache:clear) died with an ArgumentCountError. A cache older than
 * Composer's installed.php (rewritten on every install/update) is stale.
 */
final class FilesystemContainerCacheStalenessTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/o3-container-cache-' . uniqid('', true);
        mkdir($this->dir);
        parent::setUp();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testCacheWrittenAfterTheLastComposerRunExists(): void
    {
        $this->writeFile('installed.php', time() - 100);
        $this->writeFile('container_cache.php', time());

        $this->assertTrue($this->cache()->exists());
    }

    public function testCacheOlderThanTheLastComposerRunIsStale(): void
    {
        $this->writeFile('container_cache.php', time() - 100);
        $this->writeFile('installed.php', time());

        $this->assertFalse($this->cache()->exists());
    }

    public function testWithoutComposerMetadataOnlyTheCacheFileCounts(): void
    {
        $this->writeFile('container_cache.php', time());

        $this->assertTrue($this->cache()->exists());
    }

    public function testMissingCacheDoesNotExist(): void
    {
        $this->writeFile('installed.php', time());

        $this->assertFalse($this->cache()->exists());
    }

    public function testPutWritesAtomicallyWithoutLeavingTempFiles(): void
    {
        $cacheFile = $this->dir . '/container_cache.php';
        file_put_contents($cacheFile, 'old');
        $inode = fileinode($cacheFile);

        $container = new \Symfony\Component\DependencyInjection\ContainerBuilder();
        $container->compile();
        $this->cache()->put($container);

        $this->assertStringContainsString('class ProjectServiceContainer', file_get_contents($cacheFile));
        $this->assertNotSame($inode, fileinode($cacheFile), 'cache must be replaced via rename, not truncated in place');
        $this->assertSame([$cacheFile], glob($this->dir . '/*'));
    }

    private function cache(): FilesystemContainerCache
    {
        $context = $this->createMock(BasicContextInterface::class);
        $context->method('getContainerCacheFilePath')->willReturn($this->dir . '/container_cache.php');

        return new FilesystemContainerCache($context, $this->dir . '/installed.php');
    }

    private function writeFile(string $name, int $mtime): void
    {
        file_put_contents($this->dir . '/' . $name, '<?php');
        touch($this->dir . '/' . $name, $mtime);
    }
}
