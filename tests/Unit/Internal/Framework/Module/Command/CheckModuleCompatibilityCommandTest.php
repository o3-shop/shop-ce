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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Module\Command;

use OxidEsales\Eshop\Application\Model\Article;
use OxidEsales\Eshop\Core\Email;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Command\CheckModuleCompatibilityCommand;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\Dao\ProjectConfigurationDaoInterface;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ModuleConfiguration\ClassExtension;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ProjectConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Configuration\DataObject\ShopConfiguration;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Path\ModulePathResolverInterface;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Module\Compatibility\ModuleCompatibilityCheckerTest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class CheckModuleCompatibilityCommandTest extends TestCase
{
    public function testCommandName(): void
    {
        $this->assertSame('oe:module:check-compat', $this->tester(['clean'])[1]->getName());
    }

    public function testCleanModulesExitWithZero(): void
    {
        [$tester] = $this->tester(['clean']);

        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('clean: no problems found', $tester->getDisplay());
        $this->assertStringContainsString('1 module(s) checked: 0 error(s), 0 warning(s).', $tester->getDisplay());
    }

    public function testErrorsExitWithOne(): void
    {
        [$tester] = $this->tester(['clean', 'missing-class']);

        $this->assertSame(1, $tester->execute([]));
        $this->assertStringContainsString('clean: no problems found', $tester->getDisplay());
        $this->assertStringContainsString('Listener.php:8', $tester->getDisplay());
        $this->assertMatchesRegularExpression('/2 module\(s\) checked: [1-9]\d* error\(s\), \d+ warning\(s\)\./', $tester->getDisplay());
    }

    public function testMissingClassInAnOverrideFails(): void
    {
        [$tester] = $this->tester(['override-missing-type']);

        // PHP cannot compile the override, so the module breaks the shop
        $this->assertSame(1, $tester->execute(['--format' => 'json']));
        $finding = $this->findingAt(json_decode($tester->getDisplay(), true), 'override-missing-type', 'RolesList.php', 7);
        $this->assertSame('error', $finding['severity']);
        $this->assertStringContainsString("class 'Gone\\QueryBuilder' does not exist", $finding['message']);
    }

    public function testWarningsFailOnlyWithStrict(): void
    {
        [$tester] = $this->tester(['legacy-smarty']);

        $this->assertSame(0, $tester->execute([]));
        $this->assertSame(1, $tester->execute(['--strict' => true]));
    }

    public function testModuleIdArgumentAndJsonFormat(): void
    {
        [$tester] = $this->tester(['clean', 'missing-class']);

        $this->assertSame(0, $tester->execute(['module-id' => 'clean', '--format' => 'json']));
        $json = json_decode($tester->getDisplay(), true);
        $this->assertSame(['modules' => 1, 'errors' => 0, 'warnings' => 0], $json['summary']);
        $this->assertSame('clean', $json['modules'][0]['id']);
        $this->assertSame([], $json['modules'][0]['findings']);
    }

    public function testJsonListsFindings(): void
    {
        [$tester] = $this->tester(['missing-class']);

        $this->assertSame(1, $tester->execute(['--format' => 'json']));
        $json = json_decode($tester->getDisplay(), true);
        $this->assertSame('error', $this->findingAt($json, 'missing-class', 'Controller/Test/Probe.php', 9)['severity']);
        $this->assertSame(count($json['modules'][0]['findings']), $json['summary']['errors'] + $json['summary']['warnings']);
    }

    public function testJsonSurvivesInvalidUtf8(): void
    {
        [$tester] = $this->tester(['latin1-services']);

        $tester->execute(['--format' => 'json']);
        $json = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString(
            "Caf\u{FFFD}\\MailerFactory",
            $this->findingAt($json, 'latin1-services', 'services.yaml', 3)['message']
        );
    }

    public function testMetadataClassExtensionsAreChecked(): void
    {
        [$tester] = $this->tester(['incompatible-override'], [
            new ClassExtension(Email::class, 'CompatFixture\Override\Email'),
            new ClassExtension(Article::class, 'CompatFixture\Override\Article'),
        ]);

        $this->assertSame(1, $tester->execute(['--format' => 'json']));
        $json = json_decode($tester->getDisplay(), true);
        // both only exist through the metadata "extend" entries (Email_parent, Article_parent)
        $this->assertSame('error', $this->findingAt($json, 'incompatible-override', 'Email.php', 9)['severity']);
        $this->assertSame('error', $this->findingAt($json, 'incompatible-override', 'Article.php', 7)['severity']);
    }

    public function testUnknownModuleAndFormatFail(): void
    {
        [$tester] = $this->tester(['clean']);

        $this->assertSame(1, $tester->execute(['module-id' => 'nope']));
        $this->assertStringContainsString("Module 'nope' is not installed.", $tester->getDisplay());
        $this->assertSame(1, $tester->execute(['--format' => 'xml']));
    }

    /**
     * @param array{modules: array<array{id: string, findings: array<array<string, mixed>>}>} $json
     *
     * @return array<string, mixed> the first finding of the module at file:line
     */
    private function findingAt(array $json, string $moduleId, string $file, int $line): array
    {
        foreach ($json['modules'] as $module) {
            foreach ($module['id'] === $moduleId ? $module['findings'] : [] as $finding) {
                if ($finding['file'] === $file && $finding['line'] === $line) {
                    return $finding;
                }
            }
        }
        $this->fail(sprintf('No finding for %s at %s:%d.', $moduleId, $file, $line));
    }

    /**
     * @param string[]         $fixtures        fixture directories, installed under their own name as module id
     * @param ClassExtension[] $classExtensions metadata extensions of every fixture
     *
     * @return array{CommandTester, CheckModuleCompatibilityCommand}
     */
    private function tester(array $fixtures, array $classExtensions = []): array
    {
        $shop = new ShopConfiguration();
        foreach ($fixtures as $fixture) {
            $module = (new ModuleConfiguration())->setId($fixture)->setPath($fixture);
            foreach ($classExtensions as $classExtension) {
                $module->addClassExtension($classExtension);
            }
            $shop->addModuleConfiguration($module);
        }
        $project = new ProjectConfiguration();
        $project->addShopConfiguration(1, $shop);

        $dao = $this->createMock(ProjectConfigurationDaoInterface::class);
        $dao->method('getConfiguration')->willReturn($project);
        $pathResolver = $this->createMock(ModulePathResolverInterface::class);
        $pathResolver->method('getFullModulePathFromConfiguration')
            ->willReturnCallback(static fn (string $id): string => ModuleCompatibilityCheckerTest::fixture($id)['path']);

        $command = new CheckModuleCompatibilityCommand($dao, $pathResolver, ModuleCompatibilityCheckerTest::checker());

        return [new CommandTester($command), $command];
    }
}
