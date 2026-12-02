<?php
// Deljenje rezultata kviza: parametar, ukupno, kartica, kontekst <head>-a, traka, API. U kontejneru:
//   docker compose cp tests/share/test-share.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-share.php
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

// ---------- privremeni podaci (brišu se na kraju, i posle fatalne greške) ----------
$made = ['posts' => [], 'files' => []];
register_shutdown_function(function () use (&$made) {
    foreach ($made['files'] as $f) { @unlink($f); }
    foreach ($made['posts'] as $id) {
        foreach ((array) glob(ygv_quiz_share_dir()['path'] . "/quiz-$id-*.jpg") as $f) { @unlink($f); }
        wp_delete_post($id, true);
    }
});
function mk_post(string $type, string $title, array $meta = []): int {
    global $made;
    $id = wp_insert_post(['post_type' => $type, 'post_status' => 'publish', 'post_title' => $title]);
    foreach ($meta as $k => $v) { update_post_meta($id, $k, $v); }
    $made['posts'][] = $id;
    return $id;
}
function go_quiz(int $id, ?string $rezultat): void {
    global $wp_query, $wp_the_query, $post;
    if ($rezultat === null) { unset($_GET['rezultat']); } else { $_GET['rezultat'] = $rezultat; }
    $wp_query = $wp_the_query = new WP_Query(['p' => $id, 'post_type' => 'quiz']);
    $post = get_post($id);
}

wp_set_current_user(0);

$q1 = [];
for ($i = 0; $i < 4; $i++) { $q1[] = mk_post('question', "Pitanje $i"); }
$MANUAL = mk_post('quiz', 'Test kviz za deljenje', ['_quiz_type' => 'manual', '_num_questions' => 10, '_quiz_questions' => $q1, '_allow_guest_play' => '1']);
$JSON   = mk_post('quiz', 'Kviz sa JSON pitanjima', ['_quiz_type' => 'manual', '_num_questions' => 2, '_quiz_questions' => wp_json_encode($q1)]);
$AUTO   = mk_post('quiz', 'Automatski kviz');

// ---------- ukupno ----------
t('ukupno: ručni, manje pitanja od _num_questions', ygv_quiz_share_total($MANUAL), 4);
t('ukupno: ručni, pitanja kao JSON tekst', ygv_quiz_share_total($JSON), 2);
t('ukupno: automatski bez meta = 3 (kao API)', ygv_quiz_share_total($AUTO), 3);

// ---------- parametar ----------
t('parse: 3-4', ygv_quiz_share_parse($MANUAL, '3-4'), ['score' => 3, 'total' => 4]);
t('parse: 0-4', ygv_quiz_share_parse($MANUAL, '0-4'), ['score' => 0, 'total' => 4]);
t('parse: 4-4', ygv_quiz_share_parse($MANUAL, '4-4'), ['score' => 4, 'total' => 4]);
t('parse: ručni, pogrešno ukupno', ygv_quiz_share_parse($MANUAL, '3-10'), null);
t('parse: poen veći od ukupno', ygv_quiz_share_parse($MANUAL, '5-4'), null);
t('parse: automatski, ukupno manje od max je ok', ygv_quiz_share_parse($AUTO, '1-2'), ['score' => 1, 'total' => 2]);
t('parse: automatski, ukupno veće od max', ygv_quiz_share_parse($AUTO, '1-4'), null);
t('parse: 0-0', ygv_quiz_share_parse($AUTO, '0-0'), null);
foreach (['abc', '3-4x', ' 3-4', '3/4', '-1-4', '003-4', '', '3-'] as $bad) {
    t("parse: odbija '$bad'", ygv_quiz_share_parse($MANUAL, $bad), null);
}
t('parse: niz', ygv_quiz_share_parse($MANUAL, ['3-4']), null);

// ---------- tekstovi i link ----------
t('izazov: nije sve tačno', ygv_quiz_share_challenge(3, 4), 'Možeš li bolje?');
t('izazov: sve tačno', ygv_quiz_share_challenge(4, 4), 'Možeš li i ti?');
t('link: ?rezultat=3-4', ygv_quiz_share_url($MANUAL, 3, 4), add_query_arg('rezultat', '3-4', get_permalink($MANUAL)));

// ---------- pomoćne za crtanje ----------
t('rgb: #4456A6', ygv_share_rgb('#4456A6'), [0x44, 0x56, 0xA6]);
t('rgb: #fff', ygv_share_rgb('#fff'), [255, 255, 255]);
t('rgb: neispravno → teget', ygv_share_rgb('rgb(1,2,3)'), [0x44, 0x56, 0xA6]);
t('svetla: žuta (Culture Club)', ygv_share_is_light([0xE9, 0xE3, 0x3A]), true);
t('svetla: teget (Biznis)', ygv_share_is_light([0x44, 0x57, 0xA5]), false);
$wrap = ygv_share_wrap('jedan dva tri četiri', function ($s) { return mb_strlen($s); }, 9);
t('wrap: reči do širine', $wrap, ['jedan dva', 'tri', 'četiri']);

// ---------- kartica ----------
$img = ygv_quiz_share_image($MANUAL, 3, 4);
t('kartica: nastala', is_array($img) && file_exists($img['path']), true);
if ($img) {
    $size = getimagesize($img['path']);
    t('kartica: 1200×630 JPEG', [$size[0], $size[1], $size['mime']], [1200, 630, 'image/jpeg']);
    t('kartica: URL u uploads/ygv-share', (bool) preg_match('#/uploads/ygv-share/quiz-' . $MANUAL . '-3-4-[a-f0-9]{10}\.jpg$#', $img['url']), true);
    $mtime = filemtime($img['path']);
    $again = ygv_quiz_share_image($MANUAL, 3, 4);
    t('kartica: drugi put ista (ne crta ponovo)', [$again['path'], filemtime($again['path'])], [$img['path'], $mtime]);

    wp_update_post(['ID' => $MANUAL, 'post_title' => 'Promenjen naslov kviza']);
    $new = ygv_quiz_share_image($MANUAL, 3, 4);
    t('kartica: novi naslov → nova kartica', $new['path'] !== $img['path'] && file_exists($new['path']), true);
    t('kartica: stara ostaje dok traje keš stranica', file_exists($img['path']), true);

    touch($img['path'], time() - 9 * DAY_IN_SECONDS);
    wp_update_post(['ID' => $MANUAL, 'post_title' => 'Promenjen naslov kviza']); // isti naslov, nova kartica ne treba
    @unlink($new['path']);                                                      // ...osim ako je nestala
    $again2 = ygv_quiz_share_image($MANUAL, 3, 4);
    t('kartica: stara (9 dana) obrisana pri sledećem crtanju', [file_exists($img['path']), file_exists($again2['path'])], [false, true]);
}
$dir = ygv_quiz_share_dir()['path'];
t('kartica: index.php u folderu', file_exists("$dir/index.php"), true);

// Dug naslov i ćirilica/dijakritika ne ruše crtanje
$LONG = mk_post('quiz', 'Čuveni spomenici, arhitektonski podvizi i zaboravljene građevine širom bivše Jugoslavije od Đerdapa do Triglava', ['_quiz_type' => 'manual', '_num_questions' => 4, '_quiz_questions' => $q1]);
$limg = ygv_quiz_share_image($LONG, 4, 4);
t('kartica: dug naslov', is_array($limg) && filesize($limg['path']) > 10000, true);

// ---------- kontekst <head>-a ----------
// ygv_seo_context ima statički keš, pa filter proveravamo direktno
$base = ['title' => 'X | YugoVote', 'desc' => 'opis', 'url' => get_permalink($MANUAL), 'type' => 'article', 'image' => ygv_seo_default_image(), 'noindex' => false, 'og_url' => ''];
go_quiz($MANUAL, '3-4');
$ctx = apply_filters('ygv_seo_context', $base);
t('kontekst: naslov', $ctx['title'], 'Moj rezultat: 3/4 na kvizu „Promenjen naslov kviza“' . YGV_SEO_SUFFIX);
t('kontekst: opis (gost može)', $ctx['desc'], 'Možeš li bolje? Igraj odmah, bez registracije, i uporedi rezultat.');
t('kontekst: og_url sa rezultatom', $ctx['og_url'], ygv_quiz_share_url($MANUAL, 3, 4));
t('kontekst: url (canonical) netaknut', $ctx['url'], get_permalink($MANUAL));
t('kontekst: slika je kartica', (bool) preg_match('#/ygv-share/quiz-' . $MANUAL . '-3-4-#', $ctx['image']['url']), true);
t('kontekst: bez putanje fajla', array_key_exists('path', $ctx['image']), false);

go_quiz($MANUAL, '3-10');
t('kontekst: neispravan rezultat → bez izmene', apply_filters('ygv_seo_context', $base), $base);
go_quiz($MANUAL, null);
t('kontekst: bez parametra → bez izmene', apply_filters('ygv_seo_context', $base), $base);

wp_update_post(['ID' => $MANUAL, 'post_status' => 'draft']);
go_quiz($MANUAL, '3-4');
t('kontekst: neobjavljen kviz → bez izmene', apply_filters('ygv_seo_context', $base), $base);
wp_update_post(['ID' => $MANUAL, 'post_status' => 'publish']);

// ---------- traka na stranici kviza ----------
function render_quiz(int $id): string {
    global $post;
    setup_postdata($post);
    ob_start();
    include get_stylesheet_directory() . '/single-quiz.php';
    $html = ob_get_clean();
    wp_reset_postdata();
    return $html;
}
ob_start(); get_header(); ob_end_clean(); // get_header se učitava jednom
go_quiz($MANUAL, '4-4');
$html = render_quiz($MANUAL);
t('traka: postoji', (bool) preg_match('#class="ygv-landing-challenge"#', $html), true);
t('traka: tekst', (bool) preg_match('#Izazov: <strong>4/4</strong>\. Možeš li i ti\?#u', $html), true);
go_quiz($MANUAL, '9-9');
t('traka: neispravan rezultat → nema trake', strpos(render_quiz($MANUAL), 'ygv-landing-challenge'), false);
go_quiz($MANUAL, null);
t('traka: bez parametra → nema trake', strpos(render_quiz($MANUAL), 'ygv-landing-challenge'), false);

// ---------- API ----------
$server = rest_get_server();
$res = $server->dispatch(new WP_REST_Request('GET', "/yugovote/v1/quiz/$MANUAL"));
t('API kviza: permalink', $res->get_data()['permalink'] ?? null, get_permalink($MANUAL));

t('brojač: na početku 0', ygv_quiz_share_count($MANUAL), 0);
$res = $server->dispatch(new WP_REST_Request('POST', "/yugovote/v1/quiz/$MANUAL/share"));
t('brojač: gost može', [$res->get_status(), $res->get_data()['shares'] ?? null], [200, 1]);
$server->dispatch(new WP_REST_Request('POST', "/yugovote/v1/quiz/$MANUAL/share"));
t('brojač: 2', ygv_quiz_share_count($MANUAL), 2);
$res = $server->dispatch(new WP_REST_Request('POST', '/yugovote/v1/quiz/' . $q1[0] . '/share'));
t('brojač: nije kviz → 404', $res->get_status(), 404);

// ---------- admin kolona ----------
$cols = apply_filters('manage_quiz_posts_columns', ['title' => 'Naslov']);
t('admin: kolona Deljenja', $cols['ygv_shares'] ?? null, 'Deljenja');
ob_start(); do_action('manage_quiz_posts_custom_column', 'ygv_shares', $MANUAL); $cell = ob_get_clean();
t('admin: broj u koloni', $cell, '2');

$GLOBALS['ygv_test_done'] = true;
echo $fails ? "\n$fails FAIL\n" : "\nSVE PASS\n";
exit($fails ? 1 : 0);
