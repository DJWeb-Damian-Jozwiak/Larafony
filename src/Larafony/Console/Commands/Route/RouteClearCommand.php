<?php

declare(strict_types=1);

namespace Larafony\Framework\Console\Commands\Route;

use Larafony\Framework\Console\Attributes\AsCommand;
use Larafony\Framework\Console\Command;
use Larafony\Framework\Routing\Advanced\Cache\RouteCache;

/**
 * Forgets which controllers were found by attribute route scanning; the next request scans again.
 * Run it on every deploy - cached scans are not compared against the files.
 */
#[AsCommand(name: 'route:clear')]
class RouteClearCommand extends Command
{
    public function run(): int
    {
        $this->container->get(RouteCache::class)->clear();
        $this->output->success('Route cache cleared successfully');

        return 0;
    }
}
