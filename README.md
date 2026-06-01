# scriptor-sitemap

Drop-in `sitemap.xml` for [Scriptor](https://github.com/bigin/Scriptor) 2.x.

Install it and `/sitemap.xml` starts serving a [sitemaps.org](https://www.sitemaps.org/protocol.html) `<urlset>` listing every public URL on the site, each with a `<lastmod>`. No template edits, no theme code: the plugin hooks Scriptor's routing directly.

Two URL sources are merged:

- **CMS pages** — every active page from the Pages category. Nested pages get their full parent-chain path; the empty-slug home page becomes `/`. `lastmod` is the page's last-updated timestamp.
- **[scriptor-markdown-pages](https://github.com/bigin/scriptor-markdown-pages) URLs** — *if* that plugin is installed (≥ 0.1.9). The dependency is soft: on a site without it, the sitemap is simply pages-only. `lastmod` is the markdown file's mtime.

## Installation

```bash
composer require bigins/scriptor-sitemap
```

The plugin is auto-discovered (composer type `scriptor-plugin`); there is nothing to register.

> Installing from a non-Packagist checkout? Add the VCS repository first:
>
> ```bash
> composer config repositories.scriptor-sitemap vcs https://github.com/bigin/scriptor-sitemap
> composer require bigins/scriptor-sitemap:^0.1
> ```

## How it works

`sitemap.xml` is not a page — it returns `application/xml`, not HTML. So the plugin does not try to resolve it as one. It subscribes to `RouteNotFound`, the last-chance event Scriptor dispatches before rendering its 404. When the request path matches the configured sitemap path, the plugin emits the XML and ends the request; everything else falls through to the normal 404 untouched.

This is the batteries-included version of the [*Generate sitemap.xml from PageRepository*](https://scriptor-cms.dev/developer-guide/cookbook/sitemap-xml/) cookbook recipe — same short-circuit pattern, plus markdown-pages composition and configuration.

## Configuration

All keys are optional, read from `$config['plugins']['sitemap']`:

```php
'plugins' => [
    'sitemap' => [
        // Serve at a different path (default '/sitemap.xml').
        'path' => '/sitemap.xml',

        // Pin a canonical absolute base for <loc>. When omitted the
        // base is derived from the live request (scheme + Host,
        // honouring a TLS-terminating proxy's X-Forwarded-Proto).
        'base_url' => 'https://example.com',

        // Drop CMS pages by template / pagetype / id / slug.
        'exclude_templates' => ['search', 'thanks'],
        'exclude_pagetypes' => ['redirect'],
        'exclude_ids'       => [42],
        'exclude_slugs'     => ['drafts'],

        // Drop URL paths (CMS *and* markdown). An entry matches the
        // exact path or anything beneath it: '/private' removes
        // '/private/' and all children, but not '/privacy/'.
        'exclude_paths' => ['/private'],

        // Turn the route off entirely.
        'enabled' => true,
    ],
],
```

### Defaults

Out of the box, with no configuration, the plugin serves `/sitemap.xml` listing every active CMS page plus every markdown-pages URL, using the requested host for `<loc>`. That is the right behaviour for most sites.

## Robots

Point crawlers at the sitemap from your `robots.txt`:

```
Sitemap: https://example.com/sitemap.xml
```

## Requirements

- PHP 8.2+
- Scriptor 2.x (provides the `RouteNotFound` event and `PageRepository`)
- Optional: `bigins/scriptor-markdown-pages` ≥ 0.1.9 to include markdown URLs

## License

MIT — see [LICENSE](LICENSE).
