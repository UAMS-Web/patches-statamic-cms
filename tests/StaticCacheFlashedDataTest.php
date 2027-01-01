<?php

namespace Tests\Patches;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Statamic\Facades\Parse;
use Statamic\Facades\StaticCache;
use Statamic\Modifiers\Modify;
use Tests\FakesContent;
use Tests\FakesViews;
use Tests\PreventSavingStacheItemsToDisk;
use Tests\TestCase;

/**
 * Regression test for statamic-static-cache-flashed-data.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class StaticCacheFlashedDataTest extends TestCase
{
    use FakesContent;
    use FakesViews;
    use PreventSavingStacheItemsToDisk;

    public function setUp(): void
    {
        parent::setUp();

        // The file cache outlives a run, so start with no cached page and no rate limit count.
        Cache::flush();
        StaticCache::cacheStore()->flush();
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('cache.default', 'file');
        $app['config']->set('statamic.static_caching.strategy', 'half');
    }

    public static function flashedSessionData(): array
    {
        return [
            'errors' => [['errors' => new ViewErrorBag]],
            'old input' => [['_old_input' => ['name' => 'Bob']]],
            'success message' => [['form.contact.success' => 'Sent.', '_flash' => ['old' => ['form.contact.success'], 'new' => []]]],
        ];
    }

    #[Test]
    #[DataProvider('flashedSessionData')]
    public function a_page_rendered_with_flashed_data_is_not_cached(array $session)
    {
        $this->withStandardFakeViews();
        $this->viewShouldReturnRaw('default', '<h1>{{ title }}</h1>');
        $page = $this->createPage('about', ['with' => ['title' => 'First']]);

        $this->withSession($session)->get('/about')->assertOk()->assertSee('<h1>First</h1>', false);

        $page->set('title', 'Second')->saveQuietly();

        $this->flushSession()->get('/about')->assertOk()->assertSee('<h1>Second</h1>', false);
    }

    #[Test]
    public function a_page_that_flashes_data_while_rendering_is_still_cached()
    {
        $this->withStandardFakeViews();
        $this->viewShouldReturnRaw('default', '{{ session:flash foo="bar" }}{{ /session:flash }}<h1>{{ title }}</h1>');
        $page = $this->createPage('about', ['with' => ['title' => 'First']]);

        $this->get('/about')->assertOk()->assertSee('<h1>First</h1>', false);

        $page->set('title', 'Second')->saveQuietly();

        $this->get('/about')->assertOk()->assertSee('<h1>First</h1>', false);
    }

    #[Test]
    public function sanitize_accepts_an_array()
    {
        $this->assertSame(['&lt;b&gt;', ['&quot;x&quot;']], Modify::value(['<b>', ['"x"']])->sanitize()->fetch());
    }

    public static function fieldTypes(): array
    {
        return [
            'text' => ['text'],
            'textarea' => ['textarea'],
            'integer' => ['integer'],
            'hidden' => ['hidden'],
            'default' => ['markdown'],
        ];
    }

    #[Test]
    #[DataProvider('fieldTypes')]
    public function a_form_field_escapes_the_value_sent_back_to_it(string $type)
    {
        $blueprint = Blueprint::make()->setContents(['fields' => [
            ['handle' => 'required_one', 'field' => ['type' => 'text', 'validate' => ['required']]],
            ['handle' => 'comment', 'field' => ['type' => $type]],
        ]]);
        Blueprint::shouldReceive('find')->with('forms.patched')->andReturn($blueprint);
        Blueprint::makePartial();
        $form = Form::make('patched')->store(false);
        Form::partialMock()->shouldReceive('find')->with('patched')->andReturn($form);

        $value = ['comment' => '"><b>Hey</b>'];
        $this->post('/!/forms/patched', $value)->assertSessionHasErrors(['required_one'], null, 'form.patched');

        $output = Parse::template('{{ form:patched }}{{ form:fields }}{{ field }}{{ /form:fields }}{{ /form:patched }}', $value, trusted: true);

        $this->assertStringContainsString('&quot;&gt;&lt;b&gt;Hey&lt;/b&gt;', (string) $output);
        $this->assertStringNotContainsString('<b>Hey</b>', (string) $output);
    }
}
