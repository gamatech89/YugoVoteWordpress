<?php
/**
 * Brojači u post meta (igranja, deljenja) i sortiranje po njima.
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Atomski +1 na brojaču u post meta (dva istovremena zahteva ne gube glas). Vraća novu vrednost.
 */
function ygv_bump_post_counter(int $post_id, string $key): int {
    global $wpdb;
    $sql = $wpdb->prepare(
        "UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
        $post_id, $key
    );
    if (!$wpdb->query($sql)) {
        // Prvi put: unique add; ako je drugi zahtev upravo dodao red, ponovi UPDATE.
        if (!add_post_meta($post_id, $key, 1, true)) {
            $wpdb->query($sql);
        }
    }
    wp_cache_delete($post_id, 'post_meta');
    return (int) get_post_meta($post_id, $key, true);
}

/**
 * Sortiranje po brojaču iz post meta: WP_Query sa 'ygv_count_key' => ključ, 'ygv_count_dir' => 'DESC'|'ASC'.
 * LEFT JOIN baš tog ključa, objava bez brojača = 0. (meta_query sa OR/NOT EXISTS bi objave bez ključa
 * sortirao po nekom drugom meta polju.) Koriste ga admin lista kvizova i arhive (liste, stavke).
 */
add_filter('posts_clauses', function (array $clauses, WP_Query $q): array {
    $key = $q->get('ygv_count_key');
    if (!$key) {
        return $clauses;
    }
    global $wpdb;
    $dir = $q->get('ygv_count_dir') === 'ASC' ? 'ASC' : 'DESC';
    $clauses['join']   .= $wpdb->prepare(" LEFT JOIN {$wpdb->postmeta} ygvc ON (ygvc.post_id = {$wpdb->posts}.ID AND ygvc.meta_key = %s)", $key);
    $clauses['orderby'] = "CAST(COALESCE(ygvc.meta_value, '0') AS UNSIGNED) {$dir}, {$wpdb->posts}.post_date DESC";
    return $clauses;
}, 10, 2);
