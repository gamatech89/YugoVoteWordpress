<?php
/**
 * Brzina (2.12., merenje Lighthouse-om na produkciji):
 *  - CSS koji su šabloni/šortkodovi dodavali posle get_header() išao je na kraj <body>: zaglavlje je
 *    skakalo (CLS 0,8 na početnoj) i ~1.000 dugmića za glasanje je pokretalo tranzicije (TBT 10 s na listi).
 *    Ovde ih stavljamo u <head>; kasniji wp_enqueue_style sa istim imenom ne radi ništa.
 *  - Remix ikonice ne blokiraju prvi prikaz (koriste se tek u prozoru kviza i dvoboju).
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('wp_enqueue_scripts', function () {
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();

    // Zaglavlje sajta i većina šablona koriste templates.css
    wp_enqueue_style('ygv-templates', $uri . '/css/templates.css', [], HELLO_ELEMENTOR_CHILD_VERSION);

    if (is_singular('voting_list')) {
        wp_enqueue_style('voting-fullpage-css', $uri . '/css/voting-fullpage.css', [], (string) filemtime($dir . '/css/voting-fullpage.css'));
    }

    if (is_front_page()) {
        // Šortkodovi na početnoj (slajder lista, slajder kvizova)
        wp_enqueue_style('ygv-spotlight-slider', $uri . '/css/spotlight-slider.css', [], HELLO_ELEMENTOR_CHILD_VERSION);
        wp_enqueue_style('ygv-quiz-slider', $uri . '/css/quiz-slider.css', ['ygv-templates'], HELLO_ELEMENTOR_CHILD_VERSION);
    }
}, 5);

/**
 * Remix ikonice: media="print" pa onload → all (ne blokira prikaz); <noscript> za bez JS-a.
 */
add_filter('style_loader_tag', function (string $tag, string $handle): string {
    if (!in_array($handle, ['remixicon', 'yuv-remixicon'], true) || is_admin()) {
        return $tag;
    }
    $async = preg_replace("/media=(['\"])all\\1/", "media=\"print\" onload=\"this.media='all'\"", $tag, 1);
    return ($async && $async !== $tag) ? $async . '<noscript>' . trim($tag) . "</noscript>\n" : $tag;
}, 10, 2);
