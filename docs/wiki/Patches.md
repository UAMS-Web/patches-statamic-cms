The package carries 6 patches, all against `statamic/cms` 6.43.2. This page groups them by what they change and says what each group waits on before it can retire. The order they apply in, which matters, is the [README's list](https://github.com/UAMS-Web/patches-statamic-cms#patches), the same order as `extra.patches` in [`composer.json`](https://github.com/UAMS-Web/patches-statamic-cms/blob/main/composer.json). A consumer copying the description keys takes them from the `composer.json` of the release it adopts.

- [Create labels that follow the blueprint](#create-labels-that-follow-the-blueprint)
- [Collection blueprints served from an add-on directory](#collection-blueprints-served-from-an-add-on-directory)
- [A Stache index built from a stale collection](#a-stache-index-built-from-a-stale-collection)
- [Antlers tracer events that never pair](#antlers-tracer-events-that-never-pair)
- [Query scopes built only in the Control Panel](#query-scopes-built-only-in-the-control-panel)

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

## When a patch retires

A patch retires once a `statamic/cms` release carries an equivalent fix. The package then releases without the patch and with its pin moved to that `statamic/cms` version, in one release; see [Project](Project.md#how-a-patch-retires).
