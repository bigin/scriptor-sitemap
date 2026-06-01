<?php

declare(strict_types=1);

namespace Bigins\ScriptorSitemap;

use Scriptor\Boot\Events\Frontend\RouteNotFound;
use Scriptor\Boot\Plugin\Plugin as ScriptorPlugin;
use Scriptor\Boot\Plugin\PluginContext;

/**
 * Serves `sitemap.xml` for a Scriptor 2.x site.
 *
 * `sitemap.xml` is not page-shaped (it returns `application/xml`, not
 * HTML), so this does not claim a resolution slot. It subscribes to
 * {@see RouteNotFound} — the last-chance event before Scriptor renders
 * its 404 — recognises the configured path, emits the XML, and `exit`s.
 * The request is over before `throw404()` would run, and the resolution
 * slot stays null. Any other unresolved path falls through to the normal
 * 404 untouched.
 *
 * Subscribing to RouteNotFound (rather than a theme hook) keeps the
 * plugin theme-agnostic: it works on any Scriptor install the moment
 * composer discovers it, with no template edits.
 *
 * Configuration lives under `$config['plugins']['sitemap']`; see
 * {@see SitemapConfig}.
 */
final class Plugin implements ScriptorPlugin
{
    public function name(): string
    {
        return 'bigins/scriptor-sitemap';
    }

    public function version(): string
    {
        return '0.1.0';
    }

    public function register(PluginContext $context): void
    {
        $container = $context->container();
        $config    = SitemapConfig::fromContainer($container);

        if (! $config->enabled) {
            return;
        }

        $context->subscribe(RouteNotFound::class, static function (RouteNotFound $event) use ($container, $config): void {
            if (self::requestPath() !== $config->path) {
                return;
            }

            $xml = (new SitemapBuilder($container, $config))->build();

            if (! headers_sent()) {
                header('Content-Type: application/xml; charset=utf-8');
            }
            echo $xml;
            exit;
        });
    }

    /**
     * The current request path without query string. Read from
     * `$_SERVER` rather than the event's UrlSegments so a configured
     * `path` like `/sitemap.xml` compares against exactly what the
     * browser asked for, including the leading slash.
     */
    private static function requestPath(): string
    {
        $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, \PHP_URL_PATH);
        return is_string($path) ? $path : '/';
    }
}
