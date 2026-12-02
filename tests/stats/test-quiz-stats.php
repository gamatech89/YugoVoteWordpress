<?php
// Brojač igranja kviza + „Sledeći kviz“ (2.12.).
// U kontejneru:
//   docker compose cp tests/stats/test-quiz-stats.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-quiz-stats.php
$GLOBALS['ygv_test_done'] = false;
register_shutdown_function(function () {
    if (empty($GLOBALS['ygv_test_done'])) {
        $e = error_get_last();
        echo "FAIL  test se nije završio: " . ($e['message'] ?? 'nepoznato') . "\n";
    }
});
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

$fails = 0;
function t(string $name, $got, $want): void {
    global $fails;
    if ($got === $want) { echo "PASS  $name\n"; return; }
    $fails++;
    echo "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true) . "\n";
}

$keys = [YGV_PLAY_COUNT_META, YGV_FINISH_COUNT_META, YGV_SHARE_COUNT_META];
$guest_quiz = (int) (get_posts(['post_type' => 'quiz', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids',
    'meta_query' => [['key' => '_allow_guest_play', 'value' => '1']]])[0] ?? 0);
$locked_quiz = (int) (get_posts(['post_type' => 'quiz', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids',
    'meta_query' => ['relation' => 'OR', ['key' => '_allow_guest_play', 'compare' => 'NOT EXISTS'], ['key' => '_allow_guest_play', 'value' => '1', 'compare' => '!=']]])[0] ?? 0);
if (!$guest_quiz || !$locked_quiz) { echo "FAIL  treba kviz za goste i kviz samo za prijavljene\n"; $GLOBALS['ygv_test_done'] = true; exit(1); }

// Sačuvaj i vrati brojače (lokalna baza)
$saved = [];
foreach ([$guest_quiz, $locked_quiz] as $q) foreach ($keys as $k) $saved[$q][$k] = get_post_meta($q, $k, true);
register_shutdown_function(function () use ($saved) {
    foreach ($saved as $q => $vals) foreach ($vals as $k => $v) {
        delete_post_meta($q, $k);
        if ($v !== '') add_post_meta($q, $k, $v, true);
    }
});
foreach ([$guest_quiz, $locked_quiz] as $q) foreach ($keys as $k) delete_post_meta($q, $k);

// ---------- atomski brojač ----------
t('brojač: prvi put 1', ygv_bump_post_counter($guest_quiz, YGV_PLAY_COUNT_META), 1);
t('brojač: drugi put 2', ygv_bump_post_counter($guest_quiz, YGV_PLAY_COUNT_META), 2);
global $wpdb;
t('brojač: jedan red u bazi', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $guest_quiz, YGV_PLAY_COUNT_META)), 1);
delete_post_meta($guest_quiz, YGV_PLAY_COUNT_META);

// ---------- start / submit kao gost ----------
wp_set_current_user(0);
$req = new WP_REST_Request('POST', "/yugovote/v1/quiz/{$guest_quiz}/start");
$res = rest_do_request($req);
t('start (gost): uspeh', $res->get_status(), 200);
t('start (gost): +1 igranje', ygv_quiz_play_count($guest_quiz), 1);
t('start: ne dira „do kraja“', ygv_quiz_finish_count($guest_quiz), 0);

$req = new WP_REST_Request('POST', "/yugovote/v1/quiz/{$guest_quiz}/submit");
$req->set_header('content-type', 'application/json');
$req->set_body(wp_json_encode(['attempt_id' => 1, 'correct' => 2, 'total' => 3]));
$res = rest_do_request($req);
t('submit (gost): uspeh', $res->get_status(), 200);
t('submit (gost): +1 do kraja', ygv_quiz_finish_count($guest_quiz), 1);

$res = rest_do_request(new WP_REST_Request('POST', "/yugovote/v1/quiz/{$locked_quiz}/start"));
t('start zaključanog kviza (gost): odbijen', $res->get_status(), 401);
t('odbijen start se ne broji', ygv_quiz_play_count($locked_quiz), 0);

// deljenje sada ide kroz isti atomski brojač
$res = rest_do_request(new WP_REST_Request('POST', "/yugovote/v1/quiz/{$guest_quiz}/share"));
t('deljenje: +1', [$res->get_status(), $res->get_data()['shares'] ?? null], [200, 1]);

// ---------- sledeći kviz ----------
$next = ygv_quiz_next_ids($guest_quiz);
t('sledeći: najviše 8', count($next) <= 8 && count($next) > 0, true);
t('sledeći: bez trenutnog', in_array($guest_quiz, $next, true), false);
t('sledeći: bez duplikata', count($next), count(array_unique($next)));
$cat = get_the_terms($guest_quiz, 'quiz_category');
$cat_id = $cat ? (int) $cat[0]->term_id : 0;
$same = get_posts(['post_type' => 'quiz', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'post__not_in' => [$guest_quiz],
    'tax_query' => [['taxonomy' => 'quiz_category', 'field' => 'term_id', 'terms' => $cat_id]]]);
$expect_same = min(8, count($same));
$first = array_slice($next, 0, $expect_same);
t('sledeći: prvo ista kategorija', count(array_filter($first, fn($id) => has_term($cat_id, 'quiz_category', $id))), $expect_same);
$guest_flags = array_map(fn($id) => get_post_meta($id, '_allow_guest_play', true) === '1', $first);
$sorted = $guest_flags; rsort($sorted);
t('sledeći: u kategoriji prvo kvizovi za goste', $guest_flags, $sorted);

// najigraniji ide napred (među istim „za goste“ statusom)
$peers = array_values(array_filter($same, fn($id) => (get_post_meta($id, '_allow_guest_play', true) === '1') === $guest_flags[0]));
if (count($peers) >= 2) {
    $pop = (int) end($peers);
    $old = get_post_meta($pop, YGV_PLAY_COUNT_META, true);
    update_post_meta($pop, YGV_PLAY_COUNT_META, 999999);
    t('sledeći: najigraniji prvi', ygv_quiz_next_ids($guest_quiz)[0], $pop);
    delete_post_meta($pop, YGV_PLAY_COUNT_META);
    if ($old !== '') add_post_meta($pop, YGV_PLAY_COUNT_META, $old, true);
}

$payload = ygv_quiz_next_payload($guest_quiz);
$p0 = $payload[0] ?? [];
t('payload: polja', array_keys($p0), ['id', 'title', 'permalink', 'image', 'category_name', 'category_color', 'guest_ok', 'questions']);
t('payload: tipovi', [is_int($p0['id']), is_bool($p0['guest_ok']), is_int($p0['questions']), strpos($p0['permalink'], '/quiz/') !== false], [true, true, true, true]);

$api = rest_do_request(new WP_REST_Request('GET', "/yugovote/v1/quiz/{$guest_quiz}"));
t('API kviza: polje next', array_column($api->get_data()['next'] ?? [], 'id'), array_column($payload, 'id'));

// ---------- admin kolone i sortiranje ----------
$cols = apply_filters('manage_quiz_posts_columns', []);
t('admin: kolone Odigrano / Do kraja / Deljenja', [$cols['ygv_plays'] ?? '', $cols['ygv_finishes'] ?? '', $cols['ygv_shares'] ?? ''], ['Odigrano', 'Do kraja', 'Deljenja']);
$sort = apply_filters('manage_edit-quiz_sortable_columns', []);
t('admin: sortiranje', [isset($sort['ygv_plays']), isset($sort['ygv_finishes']), isset($sort['ygv_shares'])], [true, true, true]);

ob_start(); do_action('manage_quiz_posts_custom_column', 'ygv_finishes', $guest_quiz); $cell = ob_get_clean();
t('admin: „Do kraja“ sa procentom', trim(strip_tags($cell)), '1 (100%)');

// pre_get_posts + posts_clauses (simulacija admin liste)
set_current_screen('edit-quiz');
update_post_meta($locked_quiz, YGV_PLAY_COUNT_META, 7);
$q = new WP_Query();
add_filter('ygv_test_main', '__return_true');
$GLOBALS['wp_the_query'] = $q;
$ids = $q->query(['post_type' => 'quiz', 'orderby' => 'ygv_plays', 'order' => 'DESC', 'posts_per_page' => 3, 'fields' => 'ids', 'post_status' => 'publish']);
t('admin sort: najviše igranja prvi', (int) ($ids[0] ?? 0), $locked_quiz);
t('admin sort: kvizovi bez brojača ostaju', $q->found_posts, (int) wp_count_posts('quiz')->publish);
$q2 = new WP_Query();
$GLOBALS['wp_the_query'] = $q2;
$asc = $q2->query(['post_type' => 'quiz', 'orderby' => 'ygv_plays', 'order' => 'ASC', 'posts_per_page' => -1, 'fields' => 'ids', 'post_status' => 'publish']);
t('admin sort: rastuće — najigraniji poslednji', (int) end($asc), $locked_quiz);

// ---------- JS / CSS ----------
$js = file_get_contents(get_stylesheet_directory() . '/js/quizzes/main.js');
t('JS: čuva next iz API-ja', strpos($js, 'this.quizNext = Array.isArray(data.next) ? data.next : [];') !== false, true);
t('JS: ekran rezultata crta preporuke', (bool) preg_match('/ygvMarkPlayed\(this\.quiz\.quizId\);\s*ygvRenderNext\(this\.container, this\.quiz\.quizNext, this\.quiz\.isGuest\);/', $js), true);
t('JS: preporuke pre poziva za nalog', strpos($js, 'data-ygv-next hidden') < strpos($js, 'ygv-guest-cta-text'), true);
t('JS: naslovi se escape-uju', strpos($js, "ygvEsc(q.title)") !== false, true);
$css = file_get_contents(get_stylesheet_directory() . '/css/quizzes.css');
t('CSS: skrol prozora na telefonu', (bool) preg_match('/@media \(max-width: 768px\) \{\s*\/\*[^*]*\*\/\s*\.cs-quiz-wrapper \{\s*overflow-y: auto;/', $css), true);

$GLOBALS['ygv_test_done'] = true;
echo $fails ? "\n$fails FAIL\n" : "\nSVE PASS\n";
exit($fails ? 1 : 0);
