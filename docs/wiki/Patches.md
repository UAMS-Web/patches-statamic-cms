The package carries 10 patches, all against `statamic/cms` 6.43.2. This page groups them by what they change and says what each group waits on before it can retire. The order they apply in, which matters, is the [README's list](https://github.com/UAMS-Web/patches-statamic-cms#patches), the same order as `extra.patches` in [`composer.json`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/composer.json). A consumer copying the description keys takes them from the `composer.json` of the release it adopts.

- [Create labels that follow the blueprint](#create-labels-that-follow-the-blueprint)
- [Collection blueprints served from an add-on directory](#collection-blueprints-served-from-an-add-on-directory)
- [A Stache index built from a stale collection](#a-stache-index-built-from-a-stale-collection)
- [Antlers tracer events that never pair](#antlers-tracer-events-that-never-pair)
- [Query scopes built only in the Control Panel](#query-scopes-built-only-in-the-control-panel)
- [Fieldset fields built once per request](#fieldset-fields-built-once-per-request)
- [Asset folder counts that ignore query scopes](#asset-folder-counts-that-ignore-query-scopes)
- [Pages rendered with flashed data, and values in form fields](#pages-rendered-with-flashed-data-and-values-in-form-fields)
- [Application keys in placeholders](#application-keys-in-placeholders)

## Create labels that follow the blueprint

| Patch | Changes |
| --- | --- |
| `statamic-collection-create-label-blueprint.patch` | `Collection::createLabel()` in `src/Entries/Collection.php` |
| `statamic-taxonomy-create-label-blueprint.patch` | `Taxonomy::createLabel()` in `src/Taxonomies/Taxonomy.php` |

Stock 6.43.2 reads the label on a collection's create button from the translation key `messages.<handle>_collection_create_entry`, and a taxonomy's from `messages.<handle>_taxonomy_create_term`. The patches move both keys into the `statamic::` namespace, so the translation is read from `lang/vendor/statamic/<locale>/messages.php` rather than the application's own `lang/<locale>/messages.php`. When the request carries a `blueprint` query parameter, the key with `.<blueprint>` appended is tried first, so each blueprint can have its own label. A translation found under that blueprint key is returned as it is. Otherwise the key without the blueprint is read, and the label falls back to `Create Entry` or `Create Term` where that key has no translation or its translation is not a string.

The collection patch retires through [#4](https://github.com/UAMS-Web/patches-statamic-cms/issues/4) and the taxonomy patch through [#24](https://github.com/UAMS-Web/patches-statamic-cms/issues/24). No upstream request has been filed yet.

## Collection blueprints served from an add-on directory

| Patch | Changes |
| --- | --- |
| `statamic-blueprint-namespace-slash.patch` | `BlueprintRepository::makeBlueprintFromFile()` in `src/Fields/BlueprintRepository.php` |

A collection blueprint that an add-on serves from its own directory arrives with a namespace written with slashes, which stock 6.43.2 does not match against its registered namespaces, and the request fails with `Undefined array key 0`. The patch rewrites the slashes as dots before the lookup.

Written for [`UAMS-Web/uams-statamic#281`](https://github.com/UAMS-Web/uams-statamic/issues/281), and retires through [#8](https://github.com/UAMS-Web/patches-statamic-cms/issues/8). Upstream: the report [`statamic/cms#15880`](https://github.com/statamic/cms/issues/15880) and the pull request [`statamic/cms#15881`](https://github.com/statamic/cms/pull/15881). The regression test is [`tests/CollectionBlueprintNamespaceTest.php`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/tests/CollectionBlueprintNamespaceTest.php); the README's [Verifying the set](https://github.com/UAMS-Web/patches-statamic-cms#verifying-the-set) says how to run it.

## A Stache index built from a stale collection

| Patch | Changes |
| --- | --- |
| `statamic-stache-clear-file-items.patch` | `Store::warm()` in `src/Stache/Stores/Store.php` |

A query outside a warm leaves the collection it read in the store, and nothing dropped it, so the next `warm()` built every index from that collection. Since `statamic/cms` 6.43.0 (`statamic/cms#15897`) that includes the `title` index that term queries read, so a term file written after a query that found nothing was not returned after `clear()` and `warm()`, after `Stache::refresh()`, or after a `warm()` in a queue worker or Octane process, whose between-jobs and between-requests reset clears each store's paths and indexes but not this collection. The patch sets `$this->fileItems = null;` at the start of `warm()`, the only place the collection is read back, so it covers every one of those paths. `clear()` is left alone: it needs no reset of its own.

Written for [`UAMS-Web/aether-wordpress-importer#618`](https://github.com/UAMS-Web/aether-wordpress-importer/issues/618), and retires through [#36](https://github.com/UAMS-Web/patches-statamic-cms/issues/36) once the package's `statamic/cms` pin reaches a release that carries an equivalent fix. Upstream: the report [`statamic/cms#16022`](https://github.com/statamic/cms/issues/16022). The fix, [`statamic/cms#16024`](https://github.com/statamic/cms/pull/16024), is merged and first released in `statamic/cms` v6.44.2, past the version this package pins, so the patch stays.

## Antlers tracer events that never pair

| Patch | Changes |
| --- | --- |
| `statamic-antlers-trace-pairing.patch` | `TraceManager` in `src/View/Antlers/Language/Runtime/Tracing/TraceManager.php` and `NodeProcessor::reduce()` in `src/View/Antlers/Language/Runtime/NodeProcessor.php` |

With `statamic.antlers.tracing` on, `reduce()` calls the tracers' `onEnter()` for every node it visits, but several paths leave the loop body without a matching `onExit()`, and `measureBufferAppend()` reports an exit for a reference node that was never entered, so a tracer cannot pair the two events. The patch has `TraceManager` keep a list of the visits in progress. An exit belongs to the latest visit of its node, and is dropped when that visit has already exited or the node was never entered, so a node that appears again inside itself does not end its outer visit. `reduce()` ends each visit when it moves to the next node or finishes, and a visit that has not exited by then exits with no content. Tracing is on only with `statamic.antlers.tracing`, during an active Antlers debug session, or with the debug bar's Antlers profiler; without one of those, nothing changes. A recursive node with several children exits after its first child, with that child's content. A node whose own exit did not fire now exits when the next node begins, so a tracer that times a node by its enter and exit measures the node alone and not the nodes it contains.

Written for [`UAMS-Web/uams-statamic#2145`](https://github.com/UAMS-Web/uams-statamic/issues/2145), and retires through [#76](https://github.com/UAMS-Web/patches-statamic-cms/issues/76) once a `statamic/cms` release carries the fix. The upstream report is [#74](https://github.com/UAMS-Web/patches-statamic-cms/issues/74) and the pull request [#75](https://github.com/UAMS-Web/patches-statamic-cms/issues/75); neither is filed yet.

## Query scopes built only in the Control Panel

| Patch | Changes |
| --- | --- |
| `statamic-query-scopes-control-panel-only.patch` | The `query_scopes` option in the config fields of the Assets, Entries, Terms, Users and Form fieldtypes |

Reading a fieldtype's config, even for one default, builds the list of its Control Panel settings. The `query_scopes` setting lists every query scope the site registers, and Statamic creates each scope to do so, on front-end requests too, where nothing shows the list. The patch builds that list only on a Control Panel request and returns an empty one otherwise. Code that reads the list outside the Control Panel, such as a command, therefore sees no scopes.

Written for [`UAMS-Web/uams-statamic#2152`](https://github.com/UAMS-Web/uams-statamic/issues/2152), and retires through [#86](https://github.com/UAMS-Web/patches-statamic-cms/issues/86) once a `statamic/cms` release carries the fix. The upstream report is [#84](https://github.com/UAMS-Web/patches-statamic-cms/issues/84) and the pull request [#85](https://github.com/UAMS-Web/patches-statamic-cms/issues/85); neither is filed yet.

## Fieldset fields built once per request

| Patch | Changes |
| --- | --- |
| `statamic-fieldset-field-reuse.patch` | `Fieldset::field()` in `src/Fields/Fieldset.php`, and the methods of `src/Fields/FieldsetRepository.php` that change the fieldsets |

A blueprint field that references a fieldset field is looked up through `Fieldset::field()`, and stock 6.43.2 builds every field of that fieldset for each lookup. The patch keeps the fields a fieldset builds and gives each caller a copy of the one it asked for. The kept fields are dropped when a fieldset in use changes, saved or not, and when any fieldset is saved, deleted or reset.

Written for [#78](https://github.com/UAMS-Web/patches-statamic-cms/issues/78), and retires through [#82](https://github.com/UAMS-Web/patches-statamic-cms/issues/82) once a `statamic/cms` release carries the fix. The upstream report is [#80](https://github.com/UAMS-Web/patches-statamic-cms/issues/80) and the pull request [#81](https://github.com/UAMS-Web/patches-statamic-cms/issues/81); neither is filed yet. The regression test is [`tests/FieldsetFieldReuseTest.php`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/tests/FieldsetFieldReuseTest.php); the README's [Verifying the set](https://github.com/UAMS-Web/patches-statamic-cms#verifying-the-set) says how to run it.

## Asset folder counts that ignore query scopes

| Patch | Changes |
| --- | --- |
| `statamic-asset-folder-count-query-scopes.patch` | `BrowserController::folder()` in `src/Http/Controllers/CP/Assets/BrowserController.php` |

In the folder view of the asset picker, stock 6.43.2 counts the folder's assets before it applies the field's query scopes, so the total and the number of pages include assets the field does not list. The patch applies the scopes before the count, as the search view already does. A scope that also sets an order now takes precedence over the column the list is sorted by; in stock 6.43.2 it only breaks ties.

Written for [`UAMS-Web/aether-fieldtypes#391`](https://github.com/UAMS-Web/aether-fieldtypes/issues/391), and retires through [#117](https://github.com/UAMS-Web/patches-statamic-cms/issues/117) once a `statamic/cms` release carries the fix. The upstream report is [#114](https://github.com/UAMS-Web/patches-statamic-cms/issues/114) and the pull request [#115](https://github.com/UAMS-Web/patches-statamic-cms/issues/115); neither is filed yet. The regression test is [`tests/AssetFolderCountQueryScopesTest.php`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/tests/AssetFolderCountQueryScopesTest.php); the README's [Verifying the set](https://github.com/UAMS-Web/patches-statamic-cms#verifying-the-set) says how to run it.

## Pages rendered with flashed data, and values in form fields

| Patch | Changes |
| --- | --- |
| `statamic-static-cache-flashed-data.patch` | The static cache middleware in `src/StaticCaching/Middleware/Cache.php`, the `sanitize` modifier, and the Antlers form field views for the default, hidden, integer, text and textarea fields |

Stock 6.43.2 can store a page in the static cache while the request carries validation errors, old input or a success message, and later visitors are served that copy. The patch leaves such a page out of the cache; data a page flashes while it renders does not count. It also passes the value those five field views print through `sanitize`, and `sanitize` accepts an array. This is the source change of [`statamic/cms` pull request 16227](https://github.com/statamic/cms/pull/16227), released in v6.44.3. That pull request is written for 5.x, so the view changes are ported to where 6.43.2 keeps those views, and its tests are replaced by this package's own. The Blade form views escape their values already and are not changed.

Written for [#121](https://github.com/UAMS-Web/patches-statamic-cms/issues/121), and retires through [#123](https://github.com/UAMS-Web/patches-statamic-cms/issues/123) once the package's `statamic/cms` pin reaches 6.44.3 or later. The regression test is [`tests/StaticCacheFlashedDataTest.php`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/tests/StaticCacheFlashedDataTest.php); the README's [Verifying the set](https://github.com/UAMS-Web/patches-statamic-cms#verifying-the-set) says how to run it.

## Application keys in placeholders

| Patch | Changes |
| --- | --- |
| `statamic-placeholder-app-keys.patch` | `env()` and `config()` in `src/Facades/Endpoint/Parse.php` |

Stock 6.43.2 replaces an `{env:NAME}` placeholder with any environment variable, and a `{{ config:... }}` placeholder refuses `app.key` only. The patch replaces `{env:APP_KEY}` and `{env:APP_PREVIOUS_KEYS}` with nothing, whatever their case or surrounding space, and does the same for config placeholders for `app.previous_keys`. Other placeholders are replaced as before. This is the source change of [`statamic/cms` pull request 16221](https://github.com/statamic/cms/pull/16221), released in v6.44.3. Its tests are replaced by this package's own, with the same cases.

Written for [#122](https://github.com/UAMS-Web/patches-statamic-cms/issues/122), and retires through [#123](https://github.com/UAMS-Web/patches-statamic-cms/issues/123) once the package's `statamic/cms` pin reaches 6.44.3 or later. The regression test is [`tests/PlaceholderAppKeysTest.php`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/tests/PlaceholderAppKeysTest.php); the README's [Verifying the set](https://github.com/UAMS-Web/patches-statamic-cms#verifying-the-set) says how to run it.

## When a patch retires

A patch retires once a `statamic/cms` release carries an equivalent fix. The package then releases without the patch and with its pin moved to that `statamic/cms` version, in one release; see [Project](Project.md#how-a-patch-retires).
