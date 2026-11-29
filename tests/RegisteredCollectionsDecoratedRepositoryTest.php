<?php

namespace Tests\Patches;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Stache;
use Statamic\Stache\Repositories\CollectionRepository;

require_once __DIR__.'/RegisteredCollectionsSupport.php';

class RegisteredCollectionsDecoratedRepositoryTest extends RegisteredCollectionsTestCase
{
    protected function installArm(): void
    {
        $this->useRepository(DecoratedCollectionRepository::class);
    }

    #[Test]
    public function a_yaml_file_on_disk_wins_over_the_registration()
    {
        file_put_contents($this->dir.'/people.yaml', "title: 'Host Title'\nroute: '/host/{slug}'\n");
        Stache::clear();
        Blink::flush();

        $this->assertSame('Host Title', Collection::findByHandle('people')->title());
        $this->assertSame(['en' => '/host/{slug}'], Collection::findByHandle('people')->routes()->all());
        $this->assertSame(['people'], Collection::all()->map->handle()->all());
    }

    #[Test]
    public function a_control_panel_settings_save_writes_a_host_yaml_that_then_overrides_the_registration()
    {
        $this->cpUpdate()->assertOk();

        $this->assertFileExists($this->dir.'/people.yaml');

        RegisteredCollections::register('people', fn ($c) => $c->title('People Changed By The Add-on')->routes('/changed/{slug}'));
        Stache::clear();
        Blink::flush();
        app()->forgetInstance(RepositoryContract::class);
        $this->useRepository(DecoratedCollectionRepository::class);

        $this->assertSame('People From CP', Collection::findByHandle('people')->title());
        $this->assertSame(['en' => '/staff/{slug}'], Collection::findByHandle('people')->routes()->all());
    }

    #[Test]
    public function a_control_panel_delete_removes_the_entries_directory_and_the_collection_still_resolves()
    {
        $this->writeEntry('e1', 'ada');

        $this->actingAs($this->cpUser())->delete(cp_route('collections.destroy', 'people'))->assertOk();
        Blink::flush();

        $this->assertDirectoryDoesNotExist($this->dir.'/people');
        $this->assertSame('people', Collection::findByHandle('people')?->handle());
    }

    #[Test]
    public function an_unregistered_collection_is_gone_without_a_stache_clear()
    {
        Collection::all();
        Stache::warm();
        RegisteredCollections::reset();
        Blink::flush();

        $this->assertSame([], Collection::handles()->all());
        $this->assertNull(Collection::findByHandle('people'));
    }
}
