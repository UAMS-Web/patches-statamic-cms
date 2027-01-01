<?php

namespace Tests\Patches;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Parse;
use Tests\TestCase;

/**
 * Regression test for statamic-placeholder-app-keys.patch.
 *
 * Run it from a statamic/cms 6.43.2 checkout: it fails on stock and passes once the patches are applied.
 */
class PlaceholderAppKeysTest extends TestCase
{
    #[Test]
    public function other_env_and_config_placeholders_are_still_replaced()
    {
        $_SERVER['STATAMIC_PARSE_TEST'] = 'bar';
        config(['foo.bar' => 'baz']);

        try {
            $this->assertSame('foo bar baz', Parse::env('foo {env:STATAMIC_PARSE_TEST} baz'));
            $this->assertSame('baz', Parse::config('{{ config:foo:bar }}'));
        } finally {
            unset($_SERVER['STATAMIC_PARSE_TEST']);
        }
    }

    public static function configPlaceholders(): array
    {
        return [
            ['{{ config:app:key }}'],
            ['{{ config:app:previous_keys:0 }}'],
            ['{{ config.app.previous_keys.1 }}'],
            ['{{ config:APP:PREVIOUS_KEYS:0 }}'],
            ['{{ config:app:previous_keys }}'],
        ];
    }

    #[Test]
    #[DataProvider('configPlaceholders')]
    public function application_keys_are_left_out_of_config_placeholders(string $placeholder)
    {
        config(['app.key' => 'secret', 'app.previous_keys' => ['old-secret', 'older-secret']]);

        $this->assertSame('prefix  suffix', Parse::config("prefix {$placeholder} suffix"));
    }

    public static function envPlaceholders(): array
    {
        return [
            ['{env:APP_KEY}', 'APP_KEY'],
            ['{env:app_key}', 'app_key'],
            ['{env: APP_KEY}', ' APP_KEY'],
            ['{env:APP_KEY }', 'APP_KEY '],
            ['{env:APP_PREVIOUS_KEYS}', 'APP_PREVIOUS_KEYS'],
            ['{env: App_Previous_Keys }', ' App_Previous_Keys '],
        ];
    }

    #[Test]
    #[DataProvider('envPlaceholders')]
    public function application_keys_are_left_out_of_env_placeholders(string $placeholder, string $name)
    {
        $_SERVER[$name] = 'secret';

        try {
            $this->assertSame('prefix  suffix', Parse::env("prefix {$placeholder} suffix"));
        } finally {
            unset($_SERVER[$name]);
        }
    }

    public static function envPlaceholdersWithEqualsSign(): array
    {
        return [
            ['{env:APP_KEY=}', 'APP_KEY'],
            ['{env:APP_KEY=x}', 'APP_KEY'],
            ['{env:APP_PREVIOUS_KEYS=}', 'APP_PREVIOUS_KEYS'],
        ];
    }

    #[Test]
    #[DataProvider('envPlaceholdersWithEqualsSign')]
    public function an_equals_sign_after_the_name_does_not_get_past(string $placeholder, string $name)
    {
        $original = getenv($name);
        putenv("{$name}=secret");

        try {
            $this->assertSame('prefix  suffix', Parse::env("prefix {$placeholder} suffix"));
        } finally {
            putenv($original === false ? $name : "{$name}={$original}");
        }
    }
}
