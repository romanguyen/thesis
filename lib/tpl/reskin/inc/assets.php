<?php

if (!defined('DOKU_INC')) {
    die();
}

/**
 * CESNET: brand tokens and Bootstrap overrides, wiki content, components, home sections; Left adds its sidebar frame.
 * MetaCentrum loads none of them: the design's tokens, Carbon reset and components,
 * then its own layout/native adapter.
 * @param string $frame top|left|metacentrum (reskin_variant_frame())
 */
function reskin_css_paths(string $frame): array
{
    // Bootstrap 5.3.8 and Icons 1.11.3 are vendored unmodified (vendor/README.md); Bootstrap comes first so project CSS overrides it.
    // MetaCentrum keeps Bootstrap for grid and behaviour; its font and icons are the design's.
    if ($frame === 'metacentrum') {
        return [
            'vendor/bootstrap/bootstrap.min.css',
            'vendor/metacentrum/tokens.css',
            'vendor/metacentrum/foundation.css',
            'vendor/metacentrum/components.css',
            'css/layouts/metacentrum.css'
        ];
    }
    $paths = [
        'vendor/bootstrap/bootstrap.min.css',
        'vendor/bootstrap-icons/bootstrap-icons.min.css',
        'css/tokens.css',
        'css/bootstrap-overrides.css',
        'css/dokuwiki.css',
        'css/components.css',
        'css/home.css'
    ];
    return $frame === 'left' ? array_merge($paths, ['css/frames/left.css']) : $paths;
}

/** File path and URL of a template asset; tests can pass their own root and URL base. */
function reskin_local_asset(string $path, ?string $base = null, ?string $root = null): array
{
    $root = $root ?? dirname(__DIR__) . '/';
    $base = $base ?? tpl_basedir();
    $mtime = @filemtime(rtrim($root, '/') . '/' . $path);
    return ['path' => $path, 'url' => rtrim($base, '/') . '/' . $path . '?v=' . ($mtime ?: '1')];
}

function reskin_stylesheet_assets(array $variant): array
{
    return array_map('reskin_local_asset', reskin_css_paths(reskin_variant_frame($variant)));
}

/** Scripts for the style and page features; the hardware drawer loads on every action of the hardware page. */
function reskin_script_paths(array $context, bool $hasToc): array
{
    // MetaCentrum is light only (no theme script), lists every navigation item and shows stories as plain cards.
    $design = $context['variant']['style'] === 'metacentrum';
    $paths = ['vendor/bootstrap/bootstrap.bundle.min.js'];
    $paths = array_merge(
        $paths,
        $design
            ? ['js/variant-links.js', 'js/search.js', 'js/header.js', 'js/design-header.js', 'js/forms.js']
            : ['js/theme.js', 'js/variant-links.js', 'js/search.js', 'js/header.js']
    );
    if ($hasToc) {
        $paths[] = 'js/page-toc.js';
    }
    if (!$design && $context['show']['top_navigation']) {
        $paths[] = 'js/topnav-overflow.js';
    }
    if (!$design && ($context['show']['hero'] || $context['show']['stories_inline'])) {
        $paths[] = 'js/story-slider.js';
    }
    if ($context['hardware']) {
        $paths[] = 'js/hardware-drawer.js';
    }
    return $paths;
}

/** Called at the late native script stage, after TOC availability is known. */
function reskin_script_assets(array $context, bool $hasToc): array
{
    return array_map('reskin_local_asset', reskin_script_paths($context, $hasToc));
}
