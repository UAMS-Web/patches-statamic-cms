<?php

namespace Tests\Patches;

use Statamic\Stache\Repositories\CollectionRepository;

require_once __DIR__.'/RegisteredCollectionsSupport.php';

/**
 * The shared assertions in RegisteredCollectionsSupport.php, run against stock `statamic/cms` 6.43.1: red.
 */
class RegisteredCollectionsStockTest extends RegisteredCollectionsTestCase
{
    protected function installArm(): void
    {
        $this->useRepository(CollectionRepository::class);
    }
}
