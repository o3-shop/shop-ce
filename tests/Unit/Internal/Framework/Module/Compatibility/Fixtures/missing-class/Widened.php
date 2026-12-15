<?php

namespace CompatFixture\Missing;

class Widened extends \Symfony\Component\Console\Command\Command
{
    public function setApplication(\Symfony\Component\Console\Application|\Gone\Application|null $application = null)
    {
    }
}
