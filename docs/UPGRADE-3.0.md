# Upgrading to Larafony 3.0

## Inertia.js v3

Larafony ships its own server-side Inertia adapter (`Larafony\Framework\View\Inertia`), so there is no Composer
package to bump — 3.0 brings the adapter in line with the [Inertia v3 protocol](https://inertiajs.com/docs/v3/core-concepts/the-protocol),
which the `@inertiajs/*` 3.x clients expect.

### What changed in the Inertia v3 protocol

| Area | Inertia v1 (what Larafony 2.x implemented) | Inertia v3 |
|------|-----------------|------------|
| Initial page object | `<div id="app" data-page="{…}">` (HTML attribute, entity-encoded) | `<script data-page="app" type="application/json">{…}</script><div id="app"></div>` — the v3 client reads **only** the script tag |
| JSON in the initial page | HTML-entity encoded | Plain JSON, `/` escaped as `\/` so `</script>` cannot close the tag; no HTML entities |
| `clearHistory` / `encryptHistory` | always present (`false`) | only present when `true` |
| Lazy props | `lazy()` | `lazy()` removed (deprecated in v2) — `optional()` |
| Partial reloads | `X-Inertia-Partial-Data` | plus `X-Inertia-Partial-Except` (`only` narrows first, `except` removes from that subset) |
| Prop types | shared, lazy | always, optional, deferred, merge/prepend/deep-merge (v2), once, scroll (v2.x), nested dot-notation paths (v3) — announced through page object metadata (`deferredProps`, `mergeProps`, `onceProps`, `sharedProps`, …) |
| Redirects with `#fragment` | fragment lost | `409` + `X-Inertia-Redirect` (fresh Inertia visit keeping the fragment) |
| Client | axios, `qs`, `lodash-es`, CommonJS | own XHR client, ESM only, Vue 3 / React 19 / Svelte 5; events `invalid` → `httpException`, `exception` → `networkError`; `router.cancel()` → `router.cancelAll()` |

Unchanged: `X-Inertia` / `X-Inertia-Version` request headers, JSON page object (`component`, `props`, `url`, `version`),
`409` + `X-Inertia-Location` for asset version mismatches and external redirects, `302` → `303` after `PUT`/`PATCH`/`DELETE`.

### Changes in Larafony

#### New `@inertia` Blade directive

Render the root element in your Inertia root view (default: `inertia.blade.php`) with the directive instead of
building it by hand:

```blade
<body>
    @inertia            {{-- or @inertia('custom-id') --}}
</body>
```

It outputs the v3 script tag + mount point for the `$page` view variable
(`Larafony\Framework\View\Inertia\RootElement::render()`).

**Required app change** — replace the hand-written v1 element:

```diff
-<div id="app" data-page='<?php echo json_encode($page, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>'></div>
+@inertia
```

#### Protocol fixes

- **Inertia visits no longer trigger full page reloads.** `ResponseFactory` answered every Inertia `GET` whose
  `Accept` header contained `text/html` with `409 X-Inertia-Location`. The Inertia client (v1 and v3) always sends
  `Accept: text/html, application/xhtml+xml`, so every navigation was a hard reload. The check is gone; external
  redirects are an explicit `Inertia::location()` call now.
- **Asset versioning works.** `InertiaMiddleware` compares `X-Inertia-Version` on Inertia `GET` requests with
  `Inertia::getVersion()`; on mismatch it responds `409` with `X-Inertia-Location` (the full request URL) and
  `X-Inertia-Version`. Set the version per deploy, e.g. `$inertia->version($manifestHash)`. Non-`GET` requests are not checked.
- **Shared props reach the page.** `Inertia` was never registered in the container, so the middleware and
  `Controller::inertia()` each got their own autowired instance and everything shared in
  `InertiaMiddleware::getSharedData()` was lost. `ViewServiceProvider` now registers one instance per request
  (it needs `ServerRequestInterface`, so keep `HttpServiceProvider` before `ViewServiceProvider`).
- `url` keeps the query string (`/notes?page=2`, previously `/notes`).
- `props.errors` is always present and always a JSON object (`{}` by default); errors passed by the controller or
  shared win, and `errors` survives partial reloads.
- Partial reloads honour `X-Inertia-Partial-Except` and only apply when `X-Inertia-Partial-Component` matches the
  rendered component. Excluded lazy (callable) props are not evaluated.
- Redirects to a URL with a `#fragment` after an Inertia request become `409` + `X-Inertia-Redirect`
  (except prefetch requests, `Purpose: prefetch`).
- `Vary: X-Inertia` is added to every response passing through `InertiaMiddleware` (existing `Vary` values are kept).

#### New API

- `Inertia::location(string $url)` — `409` + `X-Inertia-Location` for Inertia requests, `302` otherwise.
- `Inertia::getVersion()` is public.
- `InertiaMiddleware::onVersionChange()` — protected hook, override to customise the version mismatch response.

### Inertia v3 prop types

`Larafony\Framework\View\Inertia\Inertia` exposes the v3 prop types as static factories. Props are resolved by
`PropsResolver`, which also emits the page object metadata the client needs (`deferredProps`, `mergeProps`,
`prependProps`, `deepMergeProps`, `matchPropsOn`, `onceProps`, `sharedProps` — each only when non-empty).

```php
use Larafony\Framework\View\Inertia\Inertia;

return $this->inertia('Dashboard', [
    // always included, even on partial reloads that did not ask for it
    'auth' => Inertia::always(fn () => $this->currentUser()),

    // never sent on a full visit, only when requested: router.reload({ only: ['users'] })
    'users' => Inertia::optional(fn () => User::all()),

    // left out of the first response, fetched by the client right after render; same group = one request
    'stats' => Inertia::defer(fn () => $this->stats()),
    'audit' => Inertia::defer(fn () => $this->audit(), 'slow'),

    // merged into the client's data on partial reloads (infinite lists, chat, ...)
    'posts' => Inertia::merge($page->items)->matchOn('id'),
    'messages' => Inertia::merge($messages)->prepend(),
    'feed' => Inertia::merge($feed)->append('data', 'id'),  // merge at a nested path, match on id
    'settings' => Inertia::deepMerge($settings),

    // resolved once, remembered by the client across visits
    'plans' => Inertia::once(fn () => Plan::all())->as('plans')->until(3600),

    // dot-notation keys and nested prop types are supported
    'user.permissions' => $permissions,
]);
```

| Factory | Full visit | Partial reload | Metadata |
|---------|-----------|----------------|----------|
| `always($value)` | included | always included | – |
| `optional(Closure)` | skipped, not announced | only when requested | – |
| `defer(Closure, $group = 'default')` | skipped | only when requested | `deferredProps[group][]` |
| `merge($value)` / `->prepend()` / `->append($path, $matchOn)` / `->matchOn($key)` | included | only when requested | `mergeProps`, `prependProps`, `matchPropsOn` |
| `deepMerge($value)` | included | only when requested | `deepMergeProps` |
| `once(Closure)` / `->as($key)` / `->until($ttl)` / `->fresh()` | included unless the client already has it (`X-Inertia-Except-Once-Props`) | same | `onceProps[key] = {prop, expiresAt}` |

`defer()` and `optional()` can be combined with `->once()`, `defer()` with `->merge()`. Merge metadata is skipped for
props listed in `X-Inertia-Reset`.

History encryption: `$inertia->encryptHistory()` and `$inertia->clearHistory()` add `encryptHistory: true` /
`clearHistory: true` to the page object (omitted otherwise, as v3 expects).

#### Behaviour change: strings are never called

Previously every prop passing `is_callable()` was invoked, so a plain string that happens to name a PHP function was
executed: `'clock' => 'time'` was sent as a timestamp and `'sort' => 'max'` threw `ArgumentCountError`. Only closures,
invokable objects and array callables are resolved now.

#### Not implemented (yet)

Infinite scroll props (`scrollProps`, needs pagination metadata), rescued deferred props (`rescuedProps`), session flash
data (`flash`) and `preserveFragment`, error bags (`X-Inertia-Error-Bag`), Precognition and SSR. The client handles
their absence gracefully.
