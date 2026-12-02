<?php
// Arhive (2.12.): /liste/, /vip-osobe/, kategorije kvizova i stavki.
// U kontejneru:
//   docker compose cp tests/archives/test-archives.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-archives.php
$GLOBALS['ygv_test_done'] = false;
register_shutdown_function(function () {
    if (empty($GLOBALS['ygv_test_done'])) {
        $e = error_get_last();
        echo "FAIL  test se nije završio: " . ($e['message'] ?? 'nepoznato') . "\n";
    }
});
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
require '/var/www/html/wp-load.php';

$fails = 0;
function t(string $name, $got, $want): void {
    global $fails;
    if ($got === $want) { echo "PASS  $name\n"; return; }
    $fails++;
    echo "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true) . "\n";
}
global $wpdb;

// ---------- top 3 stavke: isto kao stara verzija (upit po stavci) ----------
$old_top = function ($list_id, $count = 3) {
    global $wpdb;
    $item_ids = get_post_meta($list_id, '_voting_items', true);
    if (empty($item_ids) || !is_array($item_ids)) return [];
    $votes_table = $wpdb->prefix . 'voting_list_votes';
    $items = [];
    foreach ($item_ids as $item_id) {
        $score = $wpdb->get_var($wpdb->prepare("SELECT SUM(vote_value) FROM $votes_table WHERE voting_list_id = %d AND voting_item_id = %d", $list_id, $item_id));
        $items[] = ['id' => $item_id, 'score' => (int) $score, 'title' => get_the_title($item_id)];
    }
    usort($items, function ($a, $b) { return $b['score'] - $a['score']; });
    return array_slice($items, 0, $count);
};
$lists = get_posts(['post_type' => 'voting_list', 'post_status' => 'publish', 'numberposts' => 40, 'fields' => 'ids', 'orderby' => 'rand']);
$same = 0;
foreach ($lists as $lid) {
    if ($old_top($lid) === ygv_list_top_items((int) $lid)) $same++;
    else echo "      razlika: lista $lid\n";
}
t('top 3: isti rezultat kao stara verzija (40 nasumičnih lista)', $same, count($lists));
t('top 3: kategorija lista koristi novu (bržu) funkciju', (new ReflectionFunction('ygv_get_top_items_for_list'))->getFileName(), get_stylesheet_directory() . '/inc/archives/archives.php');
t('top 3: lista bez stavki', ygv_list_top_items(0), []);

// ---------- zbir glasova ----------
$naive = 0;
foreach (get_posts(['post_type' => 'voting_list', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
    'meta_query' => [['key' => '_is_tournament_match', 'compare' => 'NOT EXISTS']]]) as $lid) {
    $naive += (int) get_post_meta($lid, '_list_vote_score_cache', true);
}
t('zbir glasova lista = zbir keša po listama (bez turnira)', ygv_archive_meta_sum('voting_list', '_list_vote_score_cache', null, true), $naive);

$parent = null;
foreach (get_terms(['taxonomy' => 'voting_item_category', 'hide_empty' => false, 'parent' => 0]) as $tt) {
    if (get_term_children($tt->term_id, 'voting_item_category')) { $parent = $tt; break; }
}
if ($parent) {
    $ids = get_posts(['post_type' => 'voting_items', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids',
        'tax_query' => [['taxonomy' => 'voting_item_category', 'field' => 'term_id', 'terms' => $parent->term_id, 'include_children' => true]]]);
    $n = 0; foreach ($ids as $i) $n += (int) get_post_meta($i, '_vote_score_cache', true);
    t('zbir glasova stavki u glavnoj kategoriji (sa podkategorijama, bez duplikata)', ygv_archive_meta_sum('voting_items', '_vote_score_cache', $parent), $n);
}

// ---------- redosled iz ?redosled= ----------
$_GET['redosled'] = 'najnovije';
t('redosled: dozvoljena vrednost', ygv_archive_sort(['popularne', 'najnovije']), 'najnovije');
$_GET['redosled'] = '<script>';
t('redosled: nepoznata vrednost → podrazumevana', ygv_archive_sort(['popularne', 'najnovije']), 'popularne');
unset($_GET['redosled']);
t('broj: srpski format', ygv_archive_num(128402), '128.402');

// ---------- šabloni ----------
$dir = get_stylesheet_directory();
foreach (['archive-voting_list.php', 'archive-vip_person.php', 'taxonomy-quiz_category.php', 'taxonomy-voting_item_category.php', 'css/archives.css'] as $f) {
    t("fajl postoji: $f", file_exists("$dir/$f"), true);
}

$GLOBALS['ygv_test_done'] = true;
echo $fails ? "\n$fails FAIL\n" : "\nSVE PASS\n";
exit($fails ? 1 : 0);
