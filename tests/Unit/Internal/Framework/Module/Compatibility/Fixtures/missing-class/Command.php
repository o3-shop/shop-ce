<?php

namespace CompatFixture\Missing;

class Command extends \Symfony\Component\Console\Command\Command
{
    public function setApplication(\Some\Removed\Application $application = null)
    {
    }
}
