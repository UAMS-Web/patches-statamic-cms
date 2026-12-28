<?php

namespace Tests\Patches;

use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\User;
use Statamic\Query\Scopes\Scope;
use Tests\PreventSavingStacheItemsToDisk;
use Tests\TestCase;

/**
 * Regression test for statamic-asset-folder-count-query-scopes.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class AssetFolderCountQueryScopesTest extends TestCase
{
    use PreventSavingStacheItemsToDisk;

    private string $directory;

    public function setUp(): void
    {
        parent::setUp();

        config(['filesystems.disks.test' => [
            'driver' => 'local',
            'root' => $this->directory = sys_get_temp_dir().'/patches-statamic-cms-'.uniqid(),
        ]]);

        OnlyPdfs::$applied = 0;
        OnlyPdfs::register();

        $container = AssetContainer::make('test')->disk('test')->save();

        // Seven files in the folder, three of them PDFs, and one subfolder.
        foreach (['a.pdf', 'b.txt', 'c.pdf', 'd.txt', 'e.txt', 'f.pdf', 'g.txt', 'nested/h.pdf'] as $path) {
            $container->makeAsset($path)->upload(UploadedFile::fake()->create(basename($path)));
        }
    }

    public function tearDown(): void
    {
        app('files')->deleteDirectory($this->directory);

        parent::tearDown();
    }

    private function folderPage(int $page, array $params = []): array
    {
        $query = http_build_query(['page' => $page, 'perPage' => 2, 'sort' => 'basename', 'order' => 'asc', ...$params]);

        return $this
            ->actingAs(tap(User::make()->id('test-user')->email('test@example.com')->makeSuper())->save())
            ->getJson('/cp/assets/browse/folders/test?'.$query)
            ->assertSuccessful()
            ->json();
    }

    private function listedOnEveryPage(array $params = []): array
    {
        $lastPage = $this->folderPage(1, $params)['meta']['last_page'];

        return collect(range(1, $lastPage))
            ->map(fn ($page) => collect($this->folderPage($page, $params)['data'])->pluck('id')->all())
            ->all();
    }

    #[Test]
    public function the_folder_count_includes_only_the_assets_the_query_scopes_allow()
    {
        $meta = $this->folderPage(1, ['queryScopes' => [OnlyPdfs::handle()]])['meta'];

        // Three PDFs and the subfolder, two to a page.
        $this->assertSame(4, $meta['total']);
        $this->assertSame(2, $meta['last_page']);
        $this->assertCount(1, $meta['folder']['folders']);
        $this->assertSame(1, OnlyPdfs::$applied, 'The query scope was not applied exactly once.');
    }

    #[Test]
    public function every_page_of_a_scoped_folder_is_filled()
    {
        $this->assertSame([
            ['test::a.pdf'],
            ['test::c.pdf', 'test::f.pdf'],
        ], $this->listedOnEveryPage(['queryScopes' => [OnlyPdfs::handle()]]));
    }

    #[Test]
    public function the_folder_count_is_unchanged_without_query_scopes()
    {
        $meta = $this->folderPage(1)['meta'];

        // Seven files and the subfolder, two to a page.
        $this->assertSame(8, $meta['total']);
        $this->assertSame(4, $meta['last_page']);
        $this->assertSame(0, OnlyPdfs::$applied);

        $this->assertSame([
            ['test::a.pdf'],
            ['test::b.txt', 'test::c.pdf'],
            ['test::d.txt', 'test::e.txt'],
            ['test::f.pdf', 'test::g.txt'],
        ], $this->listedOnEveryPage());
    }
}

class OnlyPdfs extends Scope
{
    public static int $applied = 0;

    public function apply($query, $values)
    {
        static::$applied++;

        $query->where('extension', 'pdf');
    }
}
