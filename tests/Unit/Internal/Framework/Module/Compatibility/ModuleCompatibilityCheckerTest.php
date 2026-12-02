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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\Framework\Module\Compatibility;

use OxidEsales\Eshop\Application\Model\Article;
use OxidEsales\Eshop\Core\Email;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser\IncompatibleOverrideAnalyser;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser\LegacySmartyAccessAnalyser;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser\MissingClassAnalyser;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Analyser\ServiceCallableSyntaxAnalyser;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ClassLocator;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\Finding;
use OxidEsales\EshopCommunity\Internal\Framework\Module\Compatibility\ModuleCompatibilityChecker;
use PHPUnit\Framework\TestCase;

final class ModuleCompatibilityCheckerTest extends TestCase
{
    public static function checker(): ModuleCompatibilityChecker
    {
        $classLocator = new ClassLocator();

        return new ModuleCompatibilityChecker([
            new IncompatibleOverrideAnalyser($classLocator),
            new ServiceCallableSyntaxAnalyser(),
            new MissingClassAnalyser($classLocator),
            new LegacySmartyAccessAnalyser(),
        ]);
    }

    /**
     * @param array<string, string> $classExtensions
     *
     * @return array{path: string, classExtensions: array<string, string>}
     */
    public static function fixture(string $name, array $classExtensions = []): array
    {
        return ['path' => __DIR__ . '/Fixtures/' . $name, 'classExtensions' => $classExtensions];
    }

    public function testCleanModuleHasNoFindings(): void
    {
        $this->assertSame([], $this->findings('clean', [Article::class => 'CompatFixture\Clean\Model\Article']));
    }

    public function testIncompatibleOverridesAreErrors(): void
    {
        $findings = $this->findings('incompatible-override', [
            Article::class => 'CompatFixture\Override\Article',
            Email::class => 'CompatFixture\Override\Email',
        ]);

        $this->assertSame([
            ['error', 'Article.php:7', 'the visibility is narrower than the parent\'s'],
            ['error', 'Article.php:7', 'it takes 1 parameter(s), the parent 2'],
            ['error', 'Article.php:7', 'the type of parameter #1 is narrower than the parent\'s mixed (none)'],
            ['error', 'ArticleEvent.php:7', 'the return type bool is missing'],
            ['error', 'Email.php:7', 'the parent property is static'],
            ['error', 'Email.php:9', 'the parent method is static'],
        ], array_map(
            static fn (Finding $finding): array => [
                $finding->severity,
                $finding->file . ':' . $finding->line,
                preg_replace('/^.*\): |^.*::\$\w+: |\.$/', '', $finding->message),
            ],
            $findings
        ));
        $this->assertStringContainsString(
            'public static function setLanguage($langcode = \'en\', $lang_path = \'\')',
            $findings[5]->hint
        );
    }

    public function testLegacyServiceCallables(): void
    {
        $this->assertSame([
            ['warning', 'services.yaml', 3, "factory: ['@CompatFixture\\Services\\MailerFactory', 'create']"],
            ['error', 'services.yaml', 5, "configurator: ['@CompatFixture\\Services\\LoggerConfigurator', 'configure']"],
        ], array_map(
            static fn (Finding $finding): array => [$finding->severity, $finding->file, $finding->line, substr($finding->hint, 4, -1)],
            $this->findings('legacy-services')
        ));
    }

    public function testMissingAndAliasedClasses(): void
    {
        $this->assertSame([
            ['error', 'Listener.php', 8, "Class 'Symfony\\Component\\Debug\\ExceptionHandler' does not exist in O3-Shop 2.0."],
            ['warning', 'Listener.php', 10, "Class 'Symfony\\Component\\EventDispatcher\\Event' was removed from its library; "
                . "O3-Shop 2.0 only keeps a deprecated alias of 'Symfony\\Contracts\\EventDispatcher\\Event'."],
        ], array_map(
            static fn (Finding $finding): array => [$finding->severity, $finding->file, $finding->line, $finding->message],
            $this->findings('missing-class')
        ));
    }

    public function testSmartyAccessViaTemplateEngine(): void
    {
        $this->assertSame([
            ['warning', 'Renderer.php:9'],
            ['warning', 'Renderer.php:10'],
        ], array_map(
            static fn (Finding $finding): array => [$finding->severity, $finding->file . ':' . $finding->line],
            $this->findings('legacy-smarty')
        ));
    }

    public function testMissingModuleDirectoryIsAnError(): void
    {
        $findings = $this->findings('does-not-exist');

        $this->assertCount(1, $findings);
        $this->assertTrue($findings[0]->isError());
    }

    public function testOnlyTheRequestedModuleIsChecked(): void
    {
        $results = self::checker()->check(
            ['smarty' => self::fixture('legacy-smarty'), 'clean' => self::fixture('clean')],
            'clean'
        );

        $this->assertSame(['clean'], array_keys($results));
    }

    /**
     * @param array<string, string> $classExtensions
     *
     * @return Finding[]
     */
    private function findings(string $name, array $classExtensions = []): array
    {
        return self::checker()->check([$name => self::fixture($name, $classExtensions)])[$name];
    }
}
