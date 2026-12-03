<?php

namespace CompatFixture\Missing\Controller\Test;

class Probe
{
    public function run(): void
    {
        \Symfony\Component\Debug\Debug::enable();
    }
}
