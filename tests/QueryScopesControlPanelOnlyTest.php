<?php

namespace Tests\Patches;

use Facades\Statamic\Fields\FieldtypeRepository;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blink;
use Statamic\Query\Scopes\Scope;
use Tests\TestCase;

/**
 * Regression test for statamic-query-scopes-control-panel-only.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class QueryScopesControlPanelOnlyTest extends TestCase
{
    public static function fieldtypes(): array
    {
        return [
            'assets' => ['assets'],
            'entries' => ['entries'],
            'terms' => ['terms'],
            'users' => ['users'],
            'form' => ['form'],
        ];
    }

    public function setUp(): void
    {
        parent::setUp();

        CountingQueryScope::$made = 0;
        CountingQueryScope::register();
    }

    private function queryScopeOptions(string $fieldtype, string $path): array
    {
        $this->app->instance('request', Request::create($path));

        // The config field list is kept per fieldtype for the rest of the request.
        Blink::flush();

        return FieldtypeRepository::find($fieldtype)
            ->configFields()
            ->get('query_scopes')
            ->config()['options'];
    }

    #[Test]
    #[DataProvider('fieldtypes')]
    public function the_option_list_is_not_built_outside_the_control_panel(string $fieldtype)
    {
        $options = $this->queryScopeOptions($fieldtype, '/blog/some-entry');

        $this->assertSame([], $options);
        $this->assertSame(0, CountingQueryScope::$made, 'Scope::all() created the registered scopes.');
    }

    #[Test]
    #[DataProvider('fieldtypes')]
    public function the_option_list_is_unchanged_in_the_control_panel(string $fieldtype)
    {
        $options = $this->queryScopeOptions($fieldtype, '/cp/collections');

        $this->assertContains(CountingQueryScope::handle(), $options);
        $this->assertGreaterThan(0, CountingQueryScope::$made);
    }
}

class CountingQueryScope extends Scope
{
    public static int $made = 0;

    public function __construct()
    {
        static::$made++;
    }

    public function apply($query, $values)
    {
    }
}
