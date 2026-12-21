<?php

namespace Tests\Patches;

use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Field;
use Statamic\Facades\Fieldset as FieldsetFacade;
use Statamic\Fields\Fields;
use Statamic\Fields\Fieldset;
use Tests\TestCase;

/**
 * Regression test for statamic-fieldset-field-reuse.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class FieldsetFieldReuseTest extends TestCase
{
    private string $directory;

    private $originalDirectory;

    public function setUp(): void
    {
        parent::setUp();

        $this->originalDirectory = FieldsetFacade::directory();
        $this->directory = sys_get_temp_dir().'/patches-statamic-cms-'.uniqid();
        mkdir($this->directory, 0777, true);

        FieldsetFacade::setDirectory($this->directory);
    }

    public function tearDown(): void
    {
        foreach (glob($this->directory.'/*.yaml') as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);

        FieldsetFacade::setDirectory($this->originalDirectory);

        parent::tearDown();
    }

    private function saveFieldset(string $handle, array $fields): Fieldset
    {
        return tap(FieldsetFacade::make($handle)->setContents(['fields' => $fields]))->save();
    }

    #[Test]
    public function a_fieldset_builds_its_fields_once_for_repeated_lookups()
    {
        $fieldset = new class extends Fieldset
        {
            public int $builds = 0;

            public function fields(): Fields
            {
                $this->builds++;

                return parent::fields();
            }
        };

        $fieldset->setHandle('counted')->setContents(['fields' => [
            ['handle' => 'one', 'field' => ['type' => 'text']],
            ['handle' => 'two', 'field' => ['type' => 'text']],
        ]]);

        $fieldset->field('one');
        (new Fieldset)->setHandle('unrelated')->setContents(['fields' => []]);
        $fieldset->field('two');
        $fieldset->field('one');

        $this->assertSame(1, $fieldset->builds);
    }

    #[Test]
    public function a_fieldset_builds_its_fields_again_after_its_contents_change()
    {
        $this->saveFieldset('contents', [['handle' => 'one', 'field' => ['type' => 'text', 'display' => 'First']]]);

        $fieldset = FieldsetFacade::find('contents');

        $this->assertSame('First', $fieldset->field('one')->config()['display']);

        $fieldset->setContents(['fields' => [['handle' => 'one', 'field' => ['type' => 'text', 'display' => 'Second']]]]);

        $this->assertSame('Second', $fieldset->field('one')->config()['display']);
    }

    #[Test]
    public function a_saved_fieldset_is_reflected_in_a_field_that_references_it()
    {
        $this->saveFieldset('source', [['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Before']]]);
        $this->saveFieldset('holder', [['handle' => 'heading', 'field' => 'source.title']]);

        $this->assertSame('Before', Field::find('holder.heading')->config()['display']);

        $this->saveFieldset('source', [['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'After']]]);

        $this->assertSame('After', Field::find('holder.heading')->config()['display']);
    }

    #[Test]
    public function changing_a_field_config_updates_references_before_save()
    {
        $source = $this->saveFieldset('source', [['handle' => 'title', 'field' => ['type' => 'text']]]);
        $this->saveFieldset('holder', [['handle' => 'heading', 'field' => 'source.title']]);
        $this->saveFieldset('page', [['handle' => 'label', 'field' => 'holder.heading']]);

        $this->assertSame('visible', Field::find('page.label')->visibility());

        $source->ensureFieldHasConfig('title', ['visibility' => 'read_only']);

        $this->assertSame('read_only', Field::find('source.title')->visibility());
        $this->assertSame('read_only', Field::find('holder.heading')->visibility());
        $this->assertSame('read_only', Field::find('page.label')->visibility());
    }

    #[Test]
    public function replacing_fieldset_contents_updates_references_before_save()
    {
        $source = $this->saveFieldset('source', [['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Before']]]);
        $this->saveFieldset('holder', [['handle' => 'heading', 'field' => 'source.title']]);

        $this->assertSame('Before', Field::find('holder.heading')->display());

        $source->setContents(['fields' => [['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'After']]]]);

        $this->assertSame('After', Field::find('source.title')->display());
        $this->assertSame('After', Field::find('holder.heading')->display());
    }

    #[Test]
    public function changing_the_config_of_a_deferred_field_updates_references_before_save()
    {
        $source = $this->saveFieldset('source', []);
        $source->ensureField('subtitle', ['type' => 'text', 'display' => 'Subtitle']);
        $this->saveFieldset('holder', [['handle' => 'sub', 'field' => 'source.subtitle']]);

        $this->assertSame('Subtitle', Field::find('holder.sub')->display());

        $source->ensureFieldHasConfig('subtitle', ['display' => 'Replacement']);

        $this->assertSame('Replacement', Field::find('source.subtitle')->display());
        $this->assertSame('Replacement', Field::find('holder.sub')->display());
    }

    #[Test]
    public function changing_a_field_does_not_change_the_next_lookup()
    {
        $this->saveFieldset('shared', [['handle' => 'title', 'field' => ['type' => 'text', 'display' => 'Original']]]);

        $first = Field::find('shared.title');
        $first->setConfig(array_merge($first->config(), ['display' => 'Changed']))->setHandle('renamed');

        $second = Field::find('shared.title');

        $this->assertSame('Original', $second->config()['display']);
        $this->assertSame('title', $second->handle());
    }
}
