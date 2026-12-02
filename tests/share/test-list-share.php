<?php
// Deljenje liste (?glas=) + kartica „Moj broj 1“ + brojač (2.12.).
// U kontejneru:
//   docker compose cp tests/share/test-list-share.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-list-share.php
$GLOBALS['ygv_test_done'] = false;
register_shutdown_function(function () {
    if (empty($GLOBALS['ygv_test_done'])) {
        $e = error_get_last();
        echo "FAIL  test se nije završio: " . ($e['message'] ?? 'nepoznato') . "\n";
    }
});
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
$_SERVER['REQUEST_METHOD'] = 'GET';
require '/var/www/html/wp-load.php';

$fails = 0;
function t(string $name, $got, $want): void {
    global $fails;
    if ($got === $want) { echo "PASS  $name\n"; return; }
    $fails++;
    echo "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true) . "\n";
}
function go_list(int $id, ?string $glas): void {
    global $wp_query, $wp_the_query, $post;
    if ($glas === null) { unset($_GET['glas']); } else { $_GET['glas'] = $glas; }
    $wp_query = $wp_the_query = new WP_Query(['p' => $id, 'post_type' => 'voting_list']);
    $post = get_post($id);
}

$list = (int) (get_posts(['post_type' => 'voting_list', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids',
    'meta_query' => [['key' => '_is_tournament_match', 'compare' => 'NOT EXISTS'], ['key' => '_voting_items', 'compare' => 'EXISTS']]])[0] ?? 0);
$items = array_map('intval', (array) get_post_meta($list, '_voting_items', true));
$item  = 0;
foreach ($items as $i) { if (get_post_status($i) === 'publish') { $item = $i; break; } }
$other = (int) (get_posts(['post_type' => 'voting_items', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'post__not_in' => $items])[0] ?? 0);
if (!$list || !$item || !$other) { echo "FAIL  treba lista sa stavkama\n"; $GLOBALS['ygv_test_done'] = true; exit(1); }

$saved_count = get_post_meta($list, '_ygv_share_count', true);
register_shutdown_function(function () use ($list, $saved_count) {
    delete_post_meta($list, '_ygv_share_count');
    if ($saved_count !== '') add_post_meta($list, '_ygv_share_count', $saved_count, true);
});

// ---------- parametar ----------
t('parse: stavka sa liste', ygv_list_share_parse($list, (string) $item), $item);
t('parse: stavka koja nije na listi', ygv_list_share_parse($list, (string) $other), null);
t('parse: nije broj', ygv_list_share_parse($list, '12abc'), null);
t('parse: niz', ygv_list_share_parse($list, ['1']), null);
t('parse: predugačko', ygv_list_share_parse($list, '1234567890'), null);
t('URL', ygv_list_share_url($list, $item), get_permalink($list) . '?glas=' . $item);

// ---------- kontekst stranice (ygv_seo_context ima statički keš, pa filter proveravamo direktno) ----------
$base = ['title' => 'T', 'desc' => 'D', 'url' => get_permalink($list), 'type' => 'article', 'image' => ['url' => 'I'], 'noindex' => false, 'og_url' => ''];
go_list($list, null);
t('bez parametra: kontekst bez izmene', apply_filters('ygv_seo_context', $base), $base);
ob_start(); ygv_list_share_banner(); $b0 = ob_get_clean();
t('bez parametra: nema trake', $b0, '');

go_list($list, (string) $other);
t('stavka van liste: kontekst bez izmene', apply_filters('ygv_seo_context', $base), $base);

go_list($list, (string) $item);
$ctx  = apply_filters('ygv_seo_context', $base);
$name = ygv_list_share_clean(get_the_title($item));
t('naslov: Moj broj 1', $ctx['title'], 'Moj broj 1: ' . $name . ' na listi „' . ygv_list_share_clean(get_the_title($list)) . '“ | YugoVote');
t('opis: poziv na glasanje', $ctx['desc'], 'Ko je tvoj broj 1? Glasaj odmah, bez registracije, i promeni redosled.');
t('og_url: link sa ?glas=', $ctx['og_url'], ygv_list_share_url($list, $item));
t('canonical ostaje čist (url)', $ctx['url'], get_permalink($list));
$img = $ctx['image'] ?? [];
t('slika: kartica 1200×630', [$img['width'] ?? 0, $img['height'] ?? 0, (bool) preg_match('#/ygv-share/list-' . $list . '-' . $item . '-[0-9a-f]{10}\.jpg$#', $img['url'] ?? '')], [1200, 630, true]);
t('slika: bez putanje na disku u kontekstu', isset($img['path']), false);
$path = ygv_quiz_share_dir()['path'] . '/' . basename($img['url'] ?? 'x');
$size = @getimagesize($path);
t('slika: fajl je JPEG 1200×630', [$size[0] ?? 0, $size[1] ?? 0, $size['mime'] ?? ''], [1200, 630, 'image/jpeg']);
t('slika: ista adresa pri drugom pozivu (keš)', ygv_list_share_image($list, $item)['url'], $img['url']);
t('slika: ista šema kao sajt (set_url_scheme)', parse_url($img['url'], PHP_URL_SCHEME), parse_url(set_url_scheme(home_url('/')), PHP_URL_SCHEME));
ob_start(); ygv_list_share_banner(); $b1 = ob_get_clean();
t('traka: ime stavke', strpos($b1, 'Izazov: broj 1 je <strong>' . esc_html($name) . '</strong>. Ko je tvoj?') !== false, true);

$d = ygv_list_share_card_data($list, $item);
t('kartica: podaci', [$d['kind'], $d['label'], $d['challenge']], ['pick', 'MOJ BROJ 1', 'Ko je tvoj broj 1?']);
t('tekst poruke sa izborom', ygv_list_share_text('Lista', 'Stavka'), 'Moj broj 1 na listi „Lista“: Stavka. Ko je tvoj?');
t('tekst poruke bez izbora', ygv_list_share_text('Lista'), 'Glasaj na listi „Lista“. Ko je tvoj broj 1?');

// ---------- dugmad ----------
ob_start(); ygv_list_share_button($list, 'panel'); $btn = ob_get_clean();
t('dugme panela', [strpos($btn, 'Podeli moj broj 1') !== false, strpos($btn, 'data-list-id="' . $list . '"') !== false], [true, true]);
$tpl = file_get_contents(get_stylesheet_directory() . '/inc/voting/templates/voting-list/voting-list-fullpage.php');
t('šablon liste: traka, dugme u heroju i u panelu', [substr_count($tpl, 'ygv_list_share_banner()'), substr_count($tpl, "ygv_list_share_button((int) \$voting_list_id, 'hero')"), substr_count($tpl, "ygv_list_share_button((int) \$voting_list_id, 'panel')")], [1, 1, 1]);

// ---------- brojač ----------
delete_post_meta($list, '_ygv_share_count');
$r = rest_do_request(new WP_REST_Request('POST', "/yugovote/v1/list/{$list}/share"));
t('brojač: +1', [$r->get_status(), $r->get_data()['shares'] ?? null], [200, 1]);
$r = rest_do_request(new WP_REST_Request('POST', "/yugovote/v1/list/{$item}/share"));
t('brojač: nije lista → 404', $r->get_status(), 404);
$cols = apply_filters('manage_voting_list_posts_columns', []);
t('admin: kolona Deljenja', $cols['ygv_shares'] ?? '', 'Deljenja');

// ---------- JS ----------
$js = file_get_contents(get_stylesheet_directory() . '/js/list-share.js');
t('JS: isti tekst kao PHP', strpos($js, '"Moj broj 1 na listi „" + title + "“: " + top.title + ". Ko je tvoj?"') !== false, true);
t('JS: poziv gostu ne za prijavljene', strpos($js, 'document.body.classList.contains("logged-in")') !== false, true);

$GLOBALS['ygv_test_done'] = true;
echo $fails ? "\n$fails FAIL\n" : "\nSVE PASS\n";
exit($fails ? 1 : 0);
