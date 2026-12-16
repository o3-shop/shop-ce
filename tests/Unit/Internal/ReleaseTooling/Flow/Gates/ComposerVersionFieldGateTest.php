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

namespace OxidEsales\EshopCommunity\Tests\Unit\Internal\ReleaseTooling\Flow\Gates;

use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\Gates\ComposerVersionFieldGate;
use OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\ProcessOutcome;
use OxidEsales\EshopCommunity\Tests\Unit\Internal\ReleaseTooling\Flow\FakeProcessExecutor;
use PHPUnit\Framework\TestCase;

class ComposerVersionFieldGateTest extends TestCase
{
    private function evaluate(string $stdout, string $tag, int $code = 0): \OxidEsales\EshopCommunity\Internal\ReleaseTooling\Flow\GateOutcome
    {
        $exec = new FakeProcessExecutor(['git show HEAD:composer.json' => new ProcessOutcome($code, $stdout, '')]);
        return (new ComposerVersionFieldGate($exec))->evaluateForTag('/repo', 'b-2.0', 'o3-shop/shop-ce', $tag);
    }

    public function testMissingVersionFieldPasses(): void
    {
        $this->assertTrue($this->evaluate('{"name":"o3-shop/shop-ce"}', 'v2.0.0')->isPassed());
    }

    public function testMatchingVersionPassesWithOrWithoutV(): void
    {
        $this->assertTrue($this->evaluate('{"version":"2.0.0"}', 'v2.0.0')->isPassed());
        $this->assertTrue($this->evaluate('{"version":"v2.0.0"}', 'v2.0.0')->isPassed());
    }

    public function testVersionsAreComparedNormalised(): void
    {
        $this->assertTrue($this->evaluate('{"version":"2.0"}', 'v2.0.0')->isPassed());
        $this->assertTrue($this->evaluate('{"version":"2.0.0-rc1"}', 'v2.0.0-RC1')->isPassed());
    }

    public function testNonStringVersionAborts(): void
    {
        $this->assertTrue($this->evaluate('{"version":["2.0.0"]}', 'v2.0.0')->aborts());
    }

    public function testMismatchingVersionAbortsNamingRepoValueAndTag(): void
    {
        $outcome = $this->evaluate('{"version":"dev-b-1.7"}', 'v2.0.0');
        $this->assertTrue($outcome->aborts());
        $message = $outcome->messages()[0];
        foreach (['o3-shop/shop-ce', 'dev-b-1.7', 'v2.0.0'] as $part) {
            $this->assertStringContainsString($part, $message);
        }
    }

    public function testFailsClosedWhenComposerJsonUnreadable(): void
    {
        $this->assertTrue($this->evaluate('', 'v2.0.0', 128)->aborts());
        $this->assertTrue($this->evaluate('not json', 'v2.0.0')->aborts());
    }

    public function testWithoutTagItPasses(): void
    {
        $gate = new ComposerVersionFieldGate(new FakeProcessExecutor([]));
        $this->assertTrue($gate->evaluate('/repo', 'b-2.0', 'o3-shop/shop-ce')->isPassed());
    }
}
