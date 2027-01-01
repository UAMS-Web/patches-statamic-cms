# uams-web/patches-statamic-cms

Patches that UAMS-Web repositories apply to [`statamic/cms`](https://github.com/statamic/cms) with [`cweagans/composer-patches`](https://github.com/cweagans/composer-patches) 2.x. One package replaces the copies each repository carried, so a patch is changed once and retires everywhere in one release.

This package pins `statamic/cms` to exactly `6.43.2`. Every patch is written against that release.

The [wiki](https://github.com/UAMS-Web/patches-statamic-cms/wiki) holds the reference and the guides: what each patch changes, adopting a new release, troubleshooting, and how a patch retires.

## Install

This package is on [Packagist](https://packagist.org/packages/uams-web/patches-statamic-cms), so a consumer needs no `repositories` entry for it.

An application requires it in `require` (the plugin applies a dependency's patches only from `packages` in `composer.lock`):

```bash
composer require --no-plugins uams-web/patches-statamic-cms:^1.0
```

A package that another repository installs requires it with `--dev` and lists the patch files in its own root `patches.json`. The full procedure, including `composer patches-relock` and `composer patches-repatch`, is the `upstream-patch-lifecycle` skill's *Moving a consumer to the package*.

Patch paths are relative to the consumer's root and start `vendor/uams-web/patches-statamic-cms/patches/`, so a consumer with a non-default `vendor-dir` is not covered.

## Patches

Applied in this order, which is the order in `composer.json`. A later patch is cut against the output of the earlier ones, so none is reordered without re-cutting those after it.

- **`statamic-collection-create-label-blueprint.patch`**: Add blueprint-aware collection create labels
- **`statamic-taxonomy-create-label-blueprint.patch`**: Add blueprint-aware taxonomy create labels
- **`statamic-blueprint-namespace-slash.patch`**: Resolve a collection blueprint served from an add-on directory by normalizing the namespace in makeBlueprintFromFile() (temporary; see UAMS-Web/uams-statamic#281; upstream: statamic/cms#15880, statamic/cms#15881)
- **`statamic-stache-clear-file-items.patch`**: Reset the Stache store's cached file items at the start of warm() so a warm after a query outside a warm does not index from a stale collection (temporary; see UAMS-Web/aether-wordpress-importer#618)
- **`statamic-antlers-trace-pairing.patch`**: Pair every Antlers runtime tracer enter with one exit by tracking open entries in TraceManager and closing the entered node in NodeProcessor::reduce() (temporary; see UAMS-Web/uams-statamic#2145)
- **`statamic-query-scopes-control-panel-only.patch`**: Build the query_scopes option list of the Assets, Entries, Terms, Users and Form fieldtypes only on a Control Panel request, so Scope::all() does not create every registered scope on a front-end request (temporary; see UAMS-Web/uams-statamic#2152)
- **`statamic-fieldset-field-reuse.patch`**: Keep the fields a fieldset builds for field() for the rest of the request, so a field referenced from a fieldset does not build the whole fieldset again (temporary; see UAMS-Web/patches-statamic-cms#78)
- **`statamic-asset-folder-count-query-scopes.patch`**: Apply a field's query scopes before the asset browser counts a folder, so the total and page count of the folder view leave out the assets the scopes exclude (temporary; see UAMS-Web/aether-fieldtypes#391)
- **`statamic-static-cache-flashed-data.patch`**: Do not statically cache a page rendered with flashed session data, and escape values in form field views (backport of statamic/cms#16227, released in 6.44.3; retire when statamic/cms is upgraded)
- **`statamic-placeholder-app-keys.patch`**: Leave the application keys out of env and config placeholders (backport of statamic/cms#16221, released in 6.44.3; retire when statamic/cms is upgraded)

Each description names the ticket that tracks the upstream fix, where there is one.

What each patch changes, grouped by area, is on the wiki's [Patches](https://github.com/UAMS-Web/patches-statamic-cms/wiki/Patches) page.

## Versioning

Each release pins exactly one `statamic/cms` version, and the kind of change decides whether it is a patch, minor or major release. The table, and what the exact pin means for a consumer, are on the wiki's [Versioning](https://github.com/UAMS-Web/patches-statamic-cms/wiki/Versioning) page.

## Verifying the set

`bash tests/check.sh` does all of the steps below against the pinned release, and the `Patches` workflow runs it on every pull request, every push to `main` and weekly. It needs `git`, `php`, `composer` and network access.

Apply the 10 patches in order to the `v6.43.2` tag of `statamic/cms` with `git apply -p1`. Applying the first patch a second time must fail.

`tests/CollectionBlueprintNamespaceTest.php` is the regression test for `statamic-blueprint-namespace-slash.patch`. Copy it into the `tests/` directory of that checkout and run it with `vendor/bin/phpunit`: it fails on stock `statamic/cms` 6.43.2 (`Undefined array key 0`) and passes once the patches are applied.

`tests/StacheClearFileItemsTest.php` is the regression test for `statamic-stache-clear-file-items.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (a term written after an empty query is not in the `title` index after `clear()` and `warm()`, after `Stache::refresh()`, or after the between-jobs reset and a `warm()`) and passes once the patches are applied.

`tests/AntlersTracerPairingTest.php` is the regression test for `statamic-antlers-trace-pairing.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (a counting tracer sees unequal enters and exits for the same node, in an `if` chain, a recursive structure and an escaped or literal region) and passes once the patches are applied.

`tests/QueryScopesControlPanelOnlyTest.php` is the regression test for `statamic-query-scopes-control-panel-only.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (reading the config of an Assets, Entries, Terms, Users or Form field outside the Control Panel creates every registered scope) and passes once the patches are applied.

`tests/FieldsetFieldReuseTest.php` is the regression test for `statamic-fieldset-field-reuse.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (a fieldset builds its fields on every `field()` call) and passes once the patches are applied. The tests also check that references reflect changes to field settings, replacement contents and deferred fields before a save. Loading an unrelated fieldset must preserve reuse.

`tests/AssetFolderCountQueryScopesTest.php` is the regression test for `statamic-asset-folder-count-query-scopes.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (the folder view counts assets the field's query scopes exclude) and passes once the patches are applied.

`tests/StaticCacheFlashedDataTest.php` is the regression test for `statamic-static-cache-flashed-data.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (a page rendered with flashed errors, old input or a success message is cached, form field views print the sent value as it is, and `sanitize` rejects an array) and passes once the patches are applied.

`tests/PlaceholderAppKeysTest.php` is the regression test for `statamic-placeholder-app-keys.patch`. Copy it into the `tests/` directory of the same checkout and run it the same way: it fails on stock `statamic/cms` 6.43.2 (an env placeholder, or a config placeholder for `app.previous_keys`, returns an application key) and passes once the patches are applied.

## License

The added lines in the patches are UAMS-Web's. Their removed and context lines are `statamic/cms` code, which is licensed by Statamic LLC under terms this repository does not change, and no license is granted here for that code.
