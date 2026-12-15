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

use Composer\Autoload\ClassLoader;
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
        // metadata "extend" keys may be 1.x aliases
        $this->assertSame([], $this->findings('clean', [
            'oxarticle' => 'CompatFixture\Clean\Model\Article',
            'oxorder' => 'CompatFixture\Clean\Model\Order',
        ]));
    }

    public function testIncompatibleOverridesAreErrors(): void
    {
        $findings = $this->findings('incompatible-override', [
            'oxarticle' => 'CompatFixture\Override\Article',
            Email::class => 'CompatFixture\Override\Email',
        ]);

        $this->assertSame([
            ['error', 'Article.php:7', 'the visibility is narrower than the parent\'s'],
            ['error', 'Article.php:7', 'it takes 1 parameter(s), the parent 2'],
            ['error', 'Article.php:7', 'the type of parameter #1 is narrower than the parent\'s mixed (none)'],
            ['error', 'Article.php:12', 'parameter #1 differs in pass-by-reference'],
            ['error', 'ArticleEvent.php:7', 'the return type bool is missing'],
            ['error', 'Email.php:7', 'the parent property is static'],
            ['error', 'Email.php:9', 'the parent method is static'],
            ['error', 'StoppableEvent.php:7', 'the return type bool is missing'],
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
            $findings[6]->hint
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
        $missing = static fn (string $class, string $consequence = ''): string
            => "Class '$class' does not exist in O3-Shop 2.0" . ($consequence === '' ? '.' : "; $consequence.");
        $fatal = static fn (string $method, string $parent, string $class): string => sprintf(
            "%s() is incompatible with %s(): class '%s' does not exist, so PHP cannot check the compatibility (fatal).",
            $method,
            $parent,
            $class
        );
        $this->assertSame([
            // a missing class in an override's signature: PHP cannot check the override (compile-time fatal);
            // the missing-class warning for the same line is dropped
            ['error', 'Command.php', 7, $fatal(
                'CompatFixture\Missing\Command::setApplication',
                'Symfony\Component\Console\Command\Command::setApplication',
                'Some\Removed\Application'
            )],
            // return type against a parent's "object", parameter against a parent's "iterable"
            ['error', 'Dispatcher.php', 7, $fatal(
                'CompatFixture\Missing\Dispatcher::dispatch',
                'OxidEsales\EshopCommunity\Internal\Framework\Event\ShopAwareEventDispatcher::dispatch',
                'Gone\Event'
            )],
            ['error', 'Dispatcher.php', 11, $fatal(
                'CompatFixture\Missing\Dispatcher::callListeners',
                'OxidEsales\EshopCommunity\Internal\Framework\Event\ShopAwareEventDispatcher::callListeners',
                'Gone\Listeners'
            )],
            ['error', 'RolesList.php', 7, $fatal(
                'CompatFixture\Missing\RolesList::getQueryBuilder',
                'OxidEsales\EshopCommunity\Application\Model\RightsRolesElementsList::getQueryBuilder',
                'Gone\QueryBuilder'
            )],
            // only test directories in the module root are skipped
            ['error', 'Controller/Test/Probe.php', 9, $missing('Symfony\Component\Debug\Debug')],
            // the fatal "new" wins over the return type on the same line
            ['error', 'Factory.php', 7, $missing('Gone\Thing')],
            ['error', 'Listener.php', 8, $missing('Symfony\Component\Debug\ExceptionHandler')],
            ['warning', 'Listener.php', 10, "Class 'Symfony\Component\EventDispatcher\Event' was removed from its library; "
                . "O3-Shop 2.0 only keeps a deprecated alias of 'Symfony\Contracts\EventDispatcher\Event'."],
            ['warning', 'Listener.php', 13, $missing('Some\Removed\Event', 'this instanceof check never matches')],
            ['warning', 'Listener.php', 14, $missing('Some\Removed\Exception', 'this catch block never runs')],
            // a parameter widened by a missing class compiles: the parent's class is named in the union
            ['warning', 'Widened.php', 7, $missing('Gone\Application', 'values of this class can never be passed or returned here')],
        ], array_map(
            static fn (Finding $finding): array => [$finding->severity, $finding->file, $finding->line, $finding->message],
            $this->findings('missing-class')
        ));
    }

    public function testVendorAstsAreNotKept(): void
    {
        $vendor = sys_get_temp_dir() . '/o3-compat-vendor-' . uniqid();
        mkdir($vendor . '/vendor/acme', 0777, true);
        // 40 small vendor files: keeping all their syntax trees costs over 100 MB
        $code = "<?php\nnamespace Acme;\nclass Big%d { public function f() { return [" . str_repeat('1, ', 2000) . "]; } }\n";
        for ($i = 0; $i < 40; $i++) {
            file_put_contents("$vendor/vendor/acme/Big$i.php", sprintf($code, $i));
        }
        file_put_contents("$vendor/Uses.php", "<?php\nnew \\Acme\\Big7();\n");

        try {
            // warm up: php-parser and the analysers load their classes on the first check
            self::checker()->check(['warm-up' => self::fixture('clean')]);
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $findings = self::checker()->check(['vendor' => ['path' => $vendor, 'classExtensions' => []]])['vendor'];
            $retained = memory_get_usage() - $before;
            $peak = memory_get_peak_usage();
        } finally {
            array_map('unlink', glob("$vendor/vendor/acme/*.php") ?: []);
            unlink("$vendor/Uses.php");
            rmdir("$vendor/vendor/acme");
            rmdir("$vendor/vendor");
            rmdir($vendor);
        }

        $this->assertSame([], $findings, 'bundled vendor classes are known');
        $this->assertLessThan(32_000_000, $peak - $before);
        $this->assertLessThan(1_000_000, $retained);
    }

    public function testSmartyAccessViaTemplateEngine(): void
    {
        $this->assertSame([
            ['warning', 'Renderer.php:12'],
            ['warning', 'Renderer.php:13'],
        ], array_map(
            static fn (Finding $finding): array => [$finding->severity, $finding->file . ':' . $finding->line],
            $this->findings('legacy-smarty')
        ));
    }

    public function testClassOfAnotherModuleIsNeverLoaded(): void
    {
        // the other module's classes are autoloadable, as with a composer-installed module
        $loader = new ClassLoader(__DIR__ . '/Fixtures/other-module/fake-vendor');
        $loader->addPsr4('CompatFixture\\Other\\', __DIR__ . '/Fixtures/other-module');
        $loader->register(true);
        try {
            $results = self::checker()->check([
                'other-module' => self::fixture('other-module'),
                'extends-other' => self::fixture('extends-other', ['CompatFixture\Other\Base' => 'CompatFixture\ExtendsOther\Child']),
            ]);
        } finally {
            $loader->unregister();
        }

        $this->assertFalse(class_exists('CompatFixture\Other\Base', false));
        $this->assertSame([], $results['extends-other']);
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
