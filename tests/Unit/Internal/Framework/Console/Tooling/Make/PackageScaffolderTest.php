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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\Make;

use OxidEsales\EshopCommunity\Internal\Framework\Console\Tooling\Make\PackageScaffolder;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\FakeProcessRunner;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Console\Tooling\TempProject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class PackageScaffolderTest extends TestCase
{
    private TempProject $project;
    private FakeProcessRunner $runner;

    protected function setUp(): void
    {
        $this->project = new TempProject();
        $this->runner = new FakeProcessRunner();
    }

    protected function tearDown(): void
    {
        $this->project->remove();
    }

    private function scaffolder(): PackageScaffolder
    {
        return new PackageScaffolder($this->project->paths(), $this->runner, fn () => ['composer']);
    }

    public function testWritesFilesAddsRepositoryAndRequires(): void
    {
        $code = $this->scaffolder()->create('acme/hello', ['a/b.txt' => 'x', 'src/.gitkeep' => ''], true, new BufferedOutput());

        $this->assertSame(0, $code);
        $this->assertSame('x', file_get_contents($this->project->root . '/packages/acme/hello/a/b.txt'));
        $this->assertFileExists($this->project->root . '/packages/acme/hello/src/.gitkeep');
        $this->assertSame([['type' => 'path', 'url' => 'packages/*/*']], $this->project->composerJson()['repositories']);
        $this->assertSame([['composer', 'require', 'acme/hello:@dev']], $this->runner->calls);
    }

    public function testRepositoryIsAddedOnlyOnce(): void
    {
        $this->scaffolder()->create('acme/one', ['x' => ''], false, new BufferedOutput());
        $this->scaffolder()->create('acme/two', ['x' => ''], false, new BufferedOutput());

        $this->assertCount(1, $this->project->composerJson()['repositories']);
        $this->assertSame([], $this->runner->calls);
    }

    public function testExistingRepositoriesStayAfterThePathRepository(): void
    {
        $this->project->remove();
        $this->project = new TempProject(['name' => 'acme/shop', 'repositories' => [['type' => 'vcs', 'url' => 'https://x']]]);

        $this->scaffolder()->create('acme/hello', ['x' => ''], false, new BufferedOutput());

        $this->assertSame('packages/*/*', $this->project->composerJson()['repositories'][0]['url']);
        $this->assertSame('https://x', $this->project->composerJson()['repositories'][1]['url']);
    }

    public function testRefusesExistingDirectory(): void
    {
        mkdir($this->project->root . '/packages/acme/hello', 0777, true);

        $this->expectExceptionMessage('already exists');
        $this->scaffolder()->create('acme/hello', ['x' => ''], false, new BufferedOutput());
    }

    public function testRejectsInvalidPackageName(): void
    {
        $this->expectExceptionMessage('not a valid package name');
        PackageScaffolder::assertPackageName('Acme/Hello World');
    }

    public function testWarnsInLegacyLayout(): void
    {
        $output = new BufferedOutput();
        $this->scaffolder()->create('acme/hello', ['x' => ''], false, $output);

        $this->assertStringContainsString('convert-to-public-layout.php', $output->fetch());
    }

    public function testEmptyObjectsInRootComposerJsonStayObjects(): void
    {
        $this->project->remove();
        $this->project = new TempProject(['name' => 'acme/shop', 'require-dev' => new \stdClass()]);

        $this->scaffolder()->create('acme/hello', ['x' => ''], false, new BufferedOutput());

        $this->assertStringContainsString('"require-dev": {}', (string) file_get_contents($this->project->root . '/composer.json'));
    }

    public function testKeyedRepositoryNamedPackagesIsKept(): void
    {
        $this->project->remove();
        $this->project = new TempProject(['name' => 'acme/shop', 'repositories' => ['packages' => ['type' => 'vcs', 'url' => 'https://x']]]);

        $this->scaffolder()->create('acme/hello', ['x' => ''], false, new BufferedOutput());

        $urls = array_map(
            static fn ($repository) => is_array($repository) ? ($repository['url'] ?? null) : null,
            $this->project->composerJson()['repositories']
        );
        $this->assertSame('packages/*/*', reset($urls));
        $this->assertContains('https://x', $urls);
    }
}
