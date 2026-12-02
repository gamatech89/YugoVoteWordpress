<?php
/**
 * Global Helpers Initializer
 *
 * Loads all global helper functions used across modules.
 * These are utility functions not tied to a specific module.
 *
 * @package YugoVote
 */

if (!defined('ABSPATH')) {
    exit();
}

$base = __DIR__ . '/';

// Icons helper
if (file_exists($base . 'icons.php')) {
    require_once $base . 'icons.php';
}

// Category color generator
if (file_exists($base . 'category-color-generator.php')) {
    require_once $base . 'category-color-generator.php';
}

// Category color helper functions
if (file_exists($base . 'category-colors-helper.php')) {
    require_once $base . 'category-colors-helper.php';
}

// Utility functions
if (file_exists($base . 'utilities.php')) {
    require_once $base . 'utilities.php';
}

// Nonce za javne (gost) akcije + stranice sa formama van keša
if (file_exists($base . 'public-nonce.php')) {
    require_once $base . 'public-nonce.php';
}

// Live search AJAX handler
if (file_exists($base . 'live-search.php')) {
    require_once $base . 'live-search.php';
}

// Brojači u post meta + sortiranje po njima (kvizovi, arhive)
require_once $base . 'post-counters.php';
