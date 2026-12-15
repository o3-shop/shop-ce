<?php

namespace CompatFixture\Clean\Tests;

use Symfony\Component\Debug\Debug;

class ArticleCheck extends \PHPUnit\Framework\TestCase
{
    public function testNothing(): void
    {
        Debug::enable();
    }
}
