<?php
// Dvoboji, sitnice 2.12.: UNIQUE (showdown_id, user_id), kolačić gosta posle prijave/odjave, poruka bez JS-a.
// U kontejneru:
//   docker compose cp tests/guest/test-showdown-v3.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-showdown-v3.php
$GLOBALS['ygv_test_done'] = false;
register_shutdown_function(function () {
    if (empty($GLOBALS['ygv_test_done'])) {
        $e = error_get_last();
        echo "FAIL  test se nije završio: " . ($e['message'] ?? 'nepoznato') . "\n";
    }
});
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$fails = 0;
function t(string $name, $got, $want): void {
    global $fails;
    if ($got === $want) { echo "PASS  $name\n"; return; }
    $fails++;
    echo "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true) . "\n";
}

global $wpdb;
$table = $wpdb->prefix . 'yuv_showdown_sessions';
$m     = new YUV_Showdown_Manager();

$sd = null;
foreach (get_posts(['post_type' => 'yuv_showdown', 'numberposts' => 20, 'post_status' => 'publish']) as $p) {
    if (count($m->get_items($p->ID)) >= 2) { $sd = $p; break; }
}
if (!$sd) { echo "FAIL  treba dvoboj u lokalnoj bazi\n"; $GLOBALS['ygv_test_done'] = true; exit(1); }
$names = array_column($m->get_items($sd->ID), 'name');

$uid = wp_insert_user(['user_login' => 'ygvsd3_' . wp_generate_password(6, false), 'user_pass' => wp_generate_password(), 'user_email' => 'ygvsd3_' . wp_generate_password(6, false) . '@example.test']);
$tok = bin2hex(random_bytes(16));
$cleanup = function () use ($uid, $tok, $table) {
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE user_id=%d OR guest_token=%s OR ip_address='203.0.113.9'", $uid, $tok));
    wp_delete_user($uid);
};
register_shutdown_function($cleanup);

// ---------- šema v3 ----------
t('šema: verzija 3', (int) get_option('yuv_showdown_db_version'), 3);
$uniq = $wpdb->get_results("SHOW INDEX FROM $table WHERE Key_name = 'uniq_showdown_user'");
t('šema: UNIQUE (showdown_id, user_id)', [count($uniq), (int) ($uniq[0]->Non_unique ?? 1)], [2, 0]);
t('šema: stari ključ showdown_user uklonjen', yuv_showdown_has_index($table, 'showdown_user'), false);

// ---------- dupli glas prijavljenog ----------
$first = $m->save_session($sd->ID, $uid, '203.0.113.9', $names, end($names));
t('glas prijavljenog: sačuvan', $first['success'] ?? false, true);
$second = $m->save_session($sd->ID, $uid, '203.0.113.9', $names, end($names));
t('glas prijavljenog: drugi put već odigrano', $second['already_played'] ?? false, true);

$wpdb->suppress_errors(true);
$raw = $wpdb->insert($table, ['showdown_id' => $sd->ID, 'user_id' => $uid, 'ip_address' => '203.0.113.9', 'guest_token' => '', 'results_json' => '[]', 'winner_item_id' => 1, 'created_at' => current_time('mysql')]);
$err = $wpdb->last_error;
$wpdb->suppress_errors(false);
t('baza: odbija duplikat istog korisnika (trka dva zahteva)', $raw, false);
t('baza: greška je Duplicate', stripos($err, 'Duplicate') !== false, true);
t('baza: i dalje jedan red', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE showdown_id=%d AND user_id=%d", $sd->ID, $uid)), 1);

// Gosti (user_id NULL) nisu ograničeni ključem: dva različita gosta u istom dvoboju
$g1 = $m->save_session($sd->ID, 0, '203.0.113.9', $names, end($names), $tok);
$g2 = $m->save_session($sd->ID, 0, '203.0.113.9', $names, end($names), bin2hex(random_bytes(16)));
t('gosti: dva različita gosta mogu', [$g1['success'] ?? false, $g2['success'] ?? false], [true, true]);
$wpdb->query("DELETE FROM $table WHERE ip_address='203.0.113.9' AND user_id IS NULL");

// ---------- čišćenje duplikata (migracija) ----------
$wpdb->query("CREATE TEMPORARY TABLE ygv_sd_dupes (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, showdown_id BIGINT UNSIGNED, user_id BIGINT UNSIGNED NULL)");
$wpdb->query("INSERT INTO ygv_sd_dupes (showdown_id, user_id) VALUES (1, 5), (1, 5), (1, 5), (1, 6), (2, 5), (1, NULL), (1, NULL)");
t('migracija: briše duplikate prijavljenih', yuv_showdown_remove_user_duplicates('ygv_sd_dupes'), 2);
t('migracija: ostaje najstariji, gosti netaknuti', $wpdb->get_col("SELECT id FROM ygv_sd_dupes ORDER BY id"), ['1', '4', '5', '6', '7']);
$wpdb->query("DROP TEMPORARY TABLE ygv_sd_dupes");

// ---------- kolačić gosta ----------
$_COOKIE[YUV_SHOWDOWN_GUEST_COOKIE] = $tok;
$wpdb->insert($table, ['showdown_id' => $sd->ID, 'user_id' => null, 'ip_address' => '203.0.113.9', 'guest_token' => $tok, 'results_json' => '[]', 'winner_item_id' => 1, 'created_at' => current_time('mysql')]);
do_action('set_logged_in_cookie', 'x', time() + 3600, time() + 3600, $uid, 'logged_in', 'tok');
t('prijava: kolačić gosta obrisan', isset($_COOKIE[YUV_SHOWDOWN_GUEST_COOKIE]), false);
t('prijava: glas gosta bez oznake (već je glasao kao korisnik → ostaje gostu)', (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE guest_token=%s", $tok)), 1);

$_COOKIE[YUV_SHOWDOWN_GUEST_COOKIE] = $tok;
do_action('wp_logout', $uid);
t('odjava: kolačić gosta obrisan', isset($_COOKIE[YUV_SHOWDOWN_GUEST_COOKIE]), false);

$js = file_get_contents(get_stylesheet_directory() . '/js/showdown.js');
t('JS: ne pravi kolačić za prijavljene', (bool) preg_match('/ensureGuestToken: function \(\) \{\s*\/\/[^\n]*\n\s*if \(document\.body && document\.body\.classList\.contains\("logged-in"\)\) return "";/', $js), true);

// ---------- poruka bez JS-a ----------
$html = do_shortcode('[yuv_showdown id="' . (int) $sd->ID . '"]');
t('arena: poruka ako se JS ne učita', strpos($html, 'Dvoboj se nije učitao') !== false, true);
t('arena: <noscript> poruka', (bool) preg_match('#<noscript>.*Za dvoboj je potreban JavaScript.*</noscript>#s', $html), true);
t('arena: <noscript> otkriva stranicu', (bool) preg_match('#<noscript>\s*<style>[^<]*\.sd-page\.is-checking \{ visibility: visible; \}#', $html), true);
$css = file_get_contents(get_stylesheet_directory() . '/css/showdown.css');
t('CSS: posle 10 s poruka i naslov', (bool) preg_match('/\.sd-page\.is-checking \.showdown-header,\s*\.sd-page\.is-checking \.sd-fallback \{\s*animation: sd-js-timeout 0s linear 10s forwards;/', $css), true);
t('CSS: poruka sakrivena kad JS radi', (bool) preg_match('/\.sd-fallback \{\s*display: none;\s*\}/', $css), true);

$GLOBALS['ygv_test_done'] = true;
echo $fails ? "\n$fails FAIL\n" : "\nSVE PASS\n";
exit($fails ? 1 : 0);
