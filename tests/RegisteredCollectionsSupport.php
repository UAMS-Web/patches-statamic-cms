<?php

namespace Tests\Patches;

use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Contracts\Entries\Collection as CollectionContract;
use Statamic\Contracts\Entries\CollectionRepository as RepositoryContract;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Stache;
use Statamic\Facades\User;
use Statamic\Stache\Repositories\CollectionRepository;
use Statamic\Stache\Stores\CollectionsStore;
use Tests\FakesRoles;
use Tests\TestCase;

/**
 * Research prototype for UAMS-Web/patches-statamic-cms#47. No patch ships from this file.
 *
 * Run the three `*Test.php` files from a statamic/cms 6.43.1 checkout (copy all four files into `tests/`). The `Stock` test fails there
 * (a collection with no YAML file does not resolve); the two arm tests pass.
 */
class RegisteredCollections
{
    /** @var array<string, callable> handle => callable receiving a new Collection and returning it configured */
    public static array $definitions = [];

    public static function register(string $handle, callable $definition): void
    {
        static::$definitions[$handle] = $definition;
    }

    public static function has(string $handle): bool
    {
        return isset(static::$definitions[$handle]);
    }

    public static function make(string $handle): CollectionContract
    {
        return (static::$definitions[$handle])(Collection::make($handle));
    }

    public static function reset(): void
    {
        static::$definitions = [];
    }
}

/**
 * Arm A: a repository that serves registered collections that have no YAML file. A file on disk wins.
 */
class DecoratedCollectionRepository extends CollectionRepository
{
    protected array $registeredInstances = [];

    public function all(): IlluminateCollection
    {
        $fromDisk = parent::all();

        $extra = collect(array_keys(RegisteredCollections::$definitions))
            ->reject(fn ($handle) => $fromDisk->contains(fn ($c) => $c->handle() === $handle))
            ->map(fn ($handle) => $this->registered($handle));

        return $fromDisk->merge($extra)->values();
    }

    public function findByHandle($handle): ?CollectionContract
    {
        return parent::findByHandle($handle)
            ?? (RegisteredCollections::has($handle) ? $this->registered($handle) : null);
    }

    protected function registered(string $handle): CollectionContract
    {
        return $this->registeredInstances[$handle] ??= RegisteredCollections::make($handle);
    }
}

/**
 * Arm B: the collections store serves registered collections from virtual paths. A file on disk wins.
 */
class RegisteringCollectionsStore extends CollectionsStore
{
    public function paths()
    {
        $paths = parent::paths();

        foreach (array_keys(RegisteredCollections::$definitions) as $handle) {
            if (! $paths->has($handle)) {
                $paths->put($handle, rtrim($this->directory, '/').'/'.$handle.'.yaml');
            }
        }

        return $paths;
    }

    public function getItem($key)
    {
        if (RegisteredCollections::has($key) && ! is_file(rtrim($this->directory, '/').'/'.$key.'.yaml')) {
            if ($item = $this->getCachedItem($key)) {
                return $item;
            }

            $item = RegisteredCollections::make($key);
            $this->cacheItem($item);

            return $item;
        }

        return parent::getItem($key);
    }
}

abstract class RegisteredCollectionsTestCase extends TestCase
{
    use FakesRoles;

    protected string $dir;

    /** Install the arm under test. Stock installs nothing. */
    abstract protected function installArm(): void;

    public function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/registered-collections-'.uniqid();
        mkdir($this->dir.'/people', 0777, true);

        Stache::store('collections')->directory($this->dir);
        Stache::store('entries')->directory($this->dir);
        Stache::store('collection-trees')->directory($this->dir.'/trees');

        RegisteredCollections::reset();
        RegisteredCollections::register('people', fn ($c) => $c->title('People')->routes('/people/{slug}')->dated(false));

        $this->installArm();
        Blink::flush();
    }

    public function tearDown(): void
    {
        RegisteredCollections::reset();
        $this->removeDirectory($this->dir);

        parent::tearDown();
    }

    protected function useRepository(string $class): void
    {
        app()->singleton(RepositoryContract::class, fn () => new $class(app('stache')));
        app()->forgetInstance(RepositoryContract::class);
        Facade::clearResolvedInstance(RepositoryContract::class);
    }

    protected function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        foreach (scandir($directory) as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            is_dir("$directory/$file") ? $this->removeDirectory("$directory/$file") : @unlink("$directory/$file");
        }

        @rmdir($directory);
    }

    protected function writeEntry(string $id, string $slug): void
    {
        file_put_contents($this->dir."/people/$slug.md", "---\nid: $id\ntitle: $slug\n---\n");
    }

    protected function cpUser()
    {
        $this->setTestRoles(['test' => ['access cp', 'configure collections']]);

        return tap(User::make()->assignRole('test'))->save();
    }

    protected function cpUpdate(array $params = [])
    {
        return $this->actingAs($this->cpUser())->patch(cp_route('collections.update', 'people'), array_merge([
            'title' => 'People From CP',
            'dated' => false,
            'past_date_behavior' => 'public',
            'future_date_behavior' => 'public',
            'template' => 'x',
            'layout' => 'y',
            'default_publish_state' => true,
            'sort_direction' => 'asc',
            'routes' => '/staff/{slug}',
        ], $params));
    }

    #[Test]
    public function a_registered_collection_resolves_without_a_yaml_file()
    {
        $this->assertFileDoesNotExist($this->dir.'/people.yaml');

        $this->assertSame('people', Collection::findByHandle('people')?->handle());
        $this->assertTrue(Collection::handleExists('people'));
        $this->assertSame(['people'], Collection::all()->map->handle()->all());
        $this->assertSame(['people'], Collection::handles()->all());
        $this->assertNull(Collection::findByHandle('missing'));
        $this->assertSame('People', Collection::findByHandle('people')->title());
    }

    #[Test]
    public function entries_on_disk_are_discovered_for_a_registered_collection()
    {
        $this->writeEntry('e1', 'ada');
        $this->writeEntry('e2', 'grace');
        Stache::clear();
        Blink::flush();

        $this->assertSame(['ada', 'grace'], Entry::query()->where('collection', 'people')->get()->map->slug()->sort()->values()->all());
        $this->assertSame('people', Entry::find('e1')->collectionHandle());
        $this->assertSame('/people/ada', Entry::find('e1')->uri());
    }

    #[Test]
    public function a_registered_collection_with_no_entries_queries_empty_and_warms()
    {
        $this->assertSame(0, Entry::query()->where('collection', 'people')->count());

        Stache::warm();

        $this->assertSame('people', Collection::findByHandle('people')?->handle());
    }
}
