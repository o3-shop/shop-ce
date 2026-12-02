<?php

declare(strict_types=1);

namespace OxidEsales\EshopCommunity\Tests\Integration\Internal\Container\Fixtures\Project;

class LegacyFactory
{
    public function create(): DummyExecutor
    {
        return new DummyExecutor();
    }

    public function configure(DummyExecutor $executor): void
    {
    }
}
