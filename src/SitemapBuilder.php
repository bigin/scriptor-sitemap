<?php

declare(strict_types=1);

namespace Bigins\ScriptorSitemap;

use Bigins\ScriptorMarkdownPages\UrlEnumerator;
use League\Container\Container;
use Scriptor\Boot\Frontend\Page;
use Scriptor\Boot\Frontend\PageRepository;

/**
 * Builds the `<urlset>` document. Two URL sources are merged:
 *
 *  - **CMS pages** via {@see PageRepository::findAll()}. Each active
 *    page contributes one URL; the path is built by walking its parent
 *    chain so nested pages get their full path and the empty-slug home
 *    collapses to `/`. `lastmod` is the page's `updated()` timestamp.
 *  - **scriptor-markdown-pages URLs**, but only when that optional
 *    plugin is installed and has bound its `UrlEnumerator` in the
 *    container. The dependency is soft (class_exists + has): on a site
 *    without markdown-pages the sitemap is simply pages-only.
 *
 * Output is request-free apart from {@see baseUrl()}, which derives the
 * absolute base from `$_SERVER` when no canonical `base_url` is
 * configured. Kept as a separate object from {@see Plugin} so the merge
 * + render logic is testable without the event/exit machinery.
 */
final class SitemapBuilder
{
    public function __construct(
        private readonly Container $container,
        private readonly SitemapConfig $config,
    ) {}

    public function build(): string
    {
        $base = $this->baseUrl();

        // Keyed by loc so a CMS page and a markdown URL can never emit
        // the same location twice; later writer wins on a collision.
        /** @var array<string, int> $urls */
        $urls = [];

        foreach ($this->cmsPages() as $path => $lastmod) {
            if ($this->config->isExcludedPath($path)) {
                continue;
            }
            $urls[$base . $path] = $lastmod;
        }

        foreach ($this->markdownPages() as $path => $lastmod) {
            if ($this->config->isExcludedPath($path)) {
                continue;
            }
            $urls[$base . $path] = $lastmod;
        }

        return $this->render($urls);
    }

    /**
     * @return array<string, int> path => lastmod
     */
    private function cmsPages(): array
    {
        /** @var PageRepository $pages */
        $pages = $this->container->get(PageRepository::class);
        $all   = $pages->findAll();

        /** @var array<int, Page> $byId */
        $byId = [];
        foreach ($all as $page) {
            $byId[$page->id() ?? 0] = $page;
        }

        $out = [];
        foreach ($all as $page) {
            if (! $page->active()) {
                continue;
            }
            if ($this->config->isExcludedPage($page->id() ?? 0, $page->template, $page->pagetype, $page->slug)) {
                continue;
            }
            $out[$this->pagePath($page, $byId)] = $page->updated();
        }
        return $out;
    }

    /**
     * @return array<string, int> path => lastmod
     */
    private function markdownPages(): array
    {
        if (! class_exists(UrlEnumerator::class) || ! $this->container->has(UrlEnumerator::class)) {
            return [];
        }
        /** @var UrlEnumerator $enum */
        $enum = $this->container->get(UrlEnumerator::class);
        $out  = [];
        foreach ($enum->all() as $entry) {
            $out[$entry['path']] = $entry['lastmod'];
        }
        return $out;
    }

    /**
     * Canonical URL path for a page: parent slugs joined with trailing
     * slashes, the empty-slug home collapsing to `/`. Resolved against
     * the pre-fetched `$byId` map so a deep tree costs no extra queries,
     * with a visited-set so a broken parent chain can't loop forever.
     *
     * @param array<int, Page> $byId
     */
    private function pagePath(Page $page, array $byId): string
    {
        $segments = [];
        /** @var array<int, true> $visited */
        $visited = [];
        $current = $page;
        while ($current !== null) {
            $id = $current->id() ?? 0;
            if (isset($visited[$id])) {
                break;
            }
            $visited[$id] = true;
            if ($current->slug !== '') {
                array_unshift($segments, $current->slug);
            }
            $parent = $current->parent;
            if ($parent === 0 || $parent === $id) {
                break;
            }
            $current = $byId[$parent] ?? null;
        }
        return '/' . ($segments === [] ? '' : implode('/', $segments) . '/');
    }

    /**
     * @param array<string, int> $urls loc => lastmod unix timestamp
     */
    private function render(array $urls): string
    {
        ksort($urls);

        $now  = time();
        $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $loc => $lastmod) {
            $xml .= sprintf(
                "  <url><loc>%s</loc><lastmod>%s</lastmod></url>\n",
                htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8'),
                date('c', $lastmod > 0 ? $lastmod : $now),
            );
        }
        $xml .= '</urlset>' . "\n";
        return $xml;
    }

    /**
     * Absolute base for `<loc>` values, without a trailing slash. A
     * configured `base_url` wins (pin this on sites with a canonical
     * host); otherwise it is derived from the live request, honouring a
     * TLS-terminating reverse proxy's `X-Forwarded-Proto`.
     */
    private function baseUrl(): string
    {
        if ($this->config->baseUrl !== null) {
            return $this->config->baseUrl;
        }
        $scheme = self::detectScheme();
        $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $scheme . '://' . $host;
    }

    private static function detectScheme(): string
    {
        $forwarded = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if ($first === 'https' || $first === 'http') {
                return $first;
            }
        }
        return (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
    }
}
