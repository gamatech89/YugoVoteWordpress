<?php
// Reset lozinke: slanje forme mora da pošalje mejl (hook je ranije preusmeravao i POST), a Biznis je poslednji u meniju.
// U kontejneru:
//   docker compose cp tests/account/test-lostpassword.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-lostpassword.php
// Mejl se presreće (pre_wp_mail), ništa se ne šalje. Probni korisnik se na kraju briše.
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$fails = 0;
function t(string $name, $got, $want): void {
    global $fails;
    if ($got === $want) { echo "PASS  $name\n"; return; }
    $fails++;
    echo "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true) . "\n";
}

class YgvRedirect extends Exception {}
$mails   = [];
$mail_ok = true;
add_filter('pre_wp_mail', function ($null, $atts) use (&$mails, &$mail_ok) { $mails[] = $atts; return $mail_ok; }, 10, 2);
add_filter('wp_redirect', function ($to) { throw new YgvRedirect($to); });

function go(string $method, array $post = [], array $get = [], string $action = 'lostpassword'): string {
    global $mails;
    $mails = [];
    $_SERVER['REQUEST_METHOD'] = $method;
    $_POST = $post; $_GET = $get; $_REQUEST = $get + $post;
    try { do_action('login_form_' . $action); } catch (YgvRedirect $e) { return $e->getMessage(); }
    return '(nema preusmerenja)';
}

$page  = home_url('/zaboravljena-lozinka/');
$login = 'ygv_reset_test_' . wp_rand();
$uid   = wp_create_user($login, wp_generate_password(), $login . '@example.com');
if (is_wp_error($uid)) { echo 'FAIL  probni korisnik: ' . $uid->get_error_message() . "\n"; exit(1); }

try {
    foreach (['korisničko ime' => $login, 'email' => $login . '@example.com'] as $kind => $value) {
        t("POST ($kind): potvrda", go('POST', ['user_login' => $value]), $page . '?checkemail=confirm');
        t("POST ($kind): poslat 1 mejl", count($mails), 1);
        t("POST ($kind): na pravu adresu", $mails[0]['to'] ?? null, $login . '@example.com');
        preg_match('/[?&]key=([^&\s]+)/', $mails[0]['message'] ?? '', $m);
        t("POST ($kind): ključ iz mejla važi", check_password_reset_key($m[1] ?? '', $login) instanceof WP_User, true);
    }
    t('POST retrievepassword', go('POST', ['user_login' => $login], [], 'retrievepassword'), $page . '?checkemail=confirm');

    t('POST nepostojeći', go('POST', ['user_login' => 'nema-me-xyz']), $page . '?error=invalidcombo');
    t('POST nepostojeći email', go('POST', ['user_login' => 'nema@example.com']), $page . '?error=invalidcombo');
    t('POST nepostojeći: bez mejla', count($mails), 0);
    t('POST prazno', go('POST', ['user_login' => '']), $page . '?error=empty');
    $mail_ok = false;
    t('POST kad slanje padne', go('POST', ['user_login' => $login]), $page . '?error=failed');
    $mail_ok = true;

    t('GET', go('GET'), $page);
    t('GET: bez mejla', count($mails), 0);
    t('GET istekao link', go('GET', [], ['error' => 'expiredkey']), $page . '?error=expiredkey');
    t('GET nepoznata greška', go('GET', [], ['error' => 'xss']), $page);
} finally {
    wp_delete_user($uid);
}

delete_transient('ygv_mega_menu_html');
preg_match_all('#/([a-z0-9-]+)/?" class="cs-menu-link"#', cs_voting_mega_menu_shortcode(), $m);
$order = $m[1];
echo 'meni: ' . implode(', ', $order) . "\n";
t('Biznis poslednji u meniju', end($order), 'biznis');
t('Trendy odmah ispred', prev($order), 'trendy-lifestyle');
delete_transient('ygv_mega_menu_html');

echo $fails ? "\n$fails palo\n" : "\nSve prolazi\n";
exit($fails ? 1 : 0);
