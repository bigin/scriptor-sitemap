<?php

declare(strict_types=1);

namespace Bigins\ScriptorSitemap;

use League\Container\Container;

/**
 * Resolved configuration for the sitemap, read once at boot from
 * `$config['plugins']['sitemap']`. Every key is optional:
 *
 *   enabled            bool    Register the route at all. Default true.
 *   path               string  URL the sitemap is served at. Default
 *                              `/sitemap.xml`. Leading slash optional.
 *   base_url           string  Canonical absolute base for `<loc>` (no
 *                              trailing slash needed), e.g.
 *                              `https://example.com`. When omitted the
 *                              base is derived from the live request
 *                              (scheme + Host, honouring a TLS-
 *                              terminating proxy's X-Forwarded-Proto).
 *   exclude_templates  list    Page template names to drop, e.g.
 *                              `['search', 'thanks']`. CMS pages only.
 *   exclude_pagetypes  list    Page `pagetype` values to drop. CMS
 *                              pages only.
 *   exclude_ids        list    Page ids to drop. CMS pages only.
 *   exclude_slugs      list    Page slugs (the page's own segment, not
 *                              the full path) to drop. CMS pages only.
 *   exclude_paths      list    URL paths to drop. An entry matches the
 *                              exact path or any path beneath it, so
 *                              `/private/` removes `/private/` and
 *                              everything under it. Applies to BOTH CMS
 *                              and markdown URLs. Default none.
 *
 * All `exclude_*` keys default to an empty list (nothing excluded).
 */
final class SitemapConfig
{
    /**
     * @param list<string> $excludeTemplates
     * @param list<string> $excludePagetypes
     * @param list<int>    $excludeIds
     * @param list<string> $excludeSlugs
     * @param list<string> $excludePaths
     */
    public function __construct(
        public readonly bool $enabled,
        public readonly string $path,
        public readonly ?string $baseUrl,
        public readonly array $excludeTemplates,
        public readonly array $excludePagetypes,
        public readonly array $excludeIds,
        public readonly array $excludeSlugs,
        public readonly array $excludePaths,
    ) {}

    public static function fromContainer(Container $container): self
    {
        /** @var array<string, mixed> $config */
        $config  = (array) $container->get('scriptor.config');
        $plugins = (array) ($config['plugins'] ?? []);
        $own     = $plugins['sitemap'] ?? [];
        $own     = is_array($own) ? $own : [];

        $base = isset($own['base_url']) && is_string($own['base_url']) && $own['base_url'] !== ''
            ? rtrim($own['base_url'], '/')
            : null;

        return new self(
            enabled:          (bool) ($own['enabled'] ?? true),
            path:             '/' . ltrim((string) ($own['path'] ?? '/sitemap.xml'), '/'),
            baseUrl:          $base,
            excludeTemplates: array_values(array_map('strval', (array) ($own['exclude_templates'] ?? []))),
            excludePagetypes: array_values(array_map('strval', (array) ($own['exclude_pagetypes'] ?? []))),
            excludeIds:       array_values(array_map('intval', (array) ($own['exclude_ids'] ?? []))),
            excludeSlugs:     array_values(array_map('strval', (array) ($own['exclude_slugs'] ?? []))),
            excludePaths:     array_values(array_map('strval', (array) ($own['exclude_paths'] ?? []))),
        );
    }

    /**
     * Should this CMS page be left out, by id / template / pagetype /
     * slug? Primitive args (not a Page) so the rule stays free of any
     * Scriptor type and unit-tests on its own. Path-based exclusion is
     * separate ({@see isExcludedPath()}) because it also applies to
     * markdown URLs, which have no id/template/pagetype.
     */
    public function isExcludedPage(int $id, string $template, string $pagetype, string $slug): bool
    {
        return in_array($id, $this->excludeIds, true)
            || in_array($template, $this->excludeTemplates, true)
            || in_array($pagetype, $this->excludePagetypes, true)
            || in_array($slug, $this->excludeSlugs, true);
    }

    /**
     * Should this URL path be left out of the sitemap? Matches an
     * `exclude_paths` entry exactly or as a path prefix (segment-aware,
     * so `/private` won't accidentally swallow `/privacy/`).
     */
    public function isExcludedPath(string $path): bool
    {
        foreach ($this->excludePaths as $raw) {
            $needle = '/' . trim($raw, '/');
            if ($needle === '/') {
                continue;
            }
            if ($path === $needle || $path === $needle . '/') {
                return true;
            }
            if (str_starts_with($path, $needle . '/')) {
                return true;
            }
        }
        return false;
    }
}
