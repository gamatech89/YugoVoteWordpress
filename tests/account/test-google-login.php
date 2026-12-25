<?php
// Google prijava: provera ID tokena (potpis, aud, iss, rok), povezivanje i pravljenje naloga. Ključevi su probni, Google se ne zove.
//   docker compose cp tests/account/test-google-login.php wordpress:/tmp/ && docker compose exec -T wordpress php /tmp/test-google-login.php
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
define('DOING_AJAX', true);
ob_start();
require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

$fails = 0; $out = [];
function t(string $name, $got, $want): void {
    global $fails, $out;
    if ($got === $want) { $out[] = "PASS  $name"; return; }
    $fails++;
    $out[] = "FAIL  $name\n      got:  " . var_export($got, true) . "\n      want: " . var_export($want, true);
}
class YgvDie extends Exception {}
add_filter('wp_die_ajax_handler', fn() => function () { throw new YgvDie(); });
add_filter('send_auth_cookies', '__return_false');

function keypair(): array {
    $k = openssl_pkey_new(['private_key_bits' => 2048]);
    return [$k, openssl_pkey_get_details($k)['key']];
}
[$key, $pub] = keypair();
[$evil]      = keypair();
$http = 0;
add_filter('pre_http_request', function ($r, $a, $url) use ($pub, &$http) {
    if (strpos($url, 'oauth2/v1/certs') === false) return $r;
    $http++;
    return ['response' => ['code' => 200, 'message' => 'OK'], 'headers' => ['cache-control' => 'max-age=600'], 'body' => json_encode(['k1' => $pub]), 'cookies' => []];
}, 10, 3);
delete_transient('ygv_google_certs'); delete_transient('ygv_google_certs_retry');

$b64 = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$run = 'ygvtest' . wp_rand();
function jwt(array $over = [], $signer = null, array $head = []): string {
    global $b64, $key, $run;
    $c = array_filter($over + ['iss' => 'https://accounts.google.com', 'aud' => YGV_GOOGLE_CLIENT_ID, 'sub' => $run, 'email' => "$run@gmail.com",
        'email_verified' => true, 'given_name' => 'Đorđe Ž', 'iat' => time(), 'exp' => time() + 3600], fn($v) => $v !== null);
    $s = $b64(json_encode($head + ['alg' => 'RS256', 'kid' => 'k1'])) . '.' . $b64(json_encode($c));
    openssl_sign($s, $sig, $signer ?: $key, OPENSSL_ALGO_SHA256);
    return $s . '.' . $b64($sig);
}
$code = fn($j) => is_wp_error($r = ygv_google_verify_token($j)) ? $r->get_error_code() : 'ok';

function call(array $post): array {
    wp_set_current_user(0);
    $_POST = $_REQUEST = wp_slash($post + ['nonce' => wp_create_nonce('ygv_google_login')]);
    ob_start();
    try { ygv_google_login_handler(); } catch (YgvDie $e) {}
    return json_decode(ob_get_clean(), true) ?: [];
}

$made = [];
try {
    t('ispravan token', $code(jwt()), 'ok');
    t('ključevi iz keša', [$code(jwt()), $http], ['ok', 1]);
    t('tuđ potpis', $code(jwt([], $evil)), 'google_token');
    $p = explode('.', jwt()); $p[1] = explode('.', jwt(['email' => 'admin@gmail.com']))[1];
    t('izmenjen sadržaj', $code(implode('.', $p)), 'google_token');
    t('alg none', $code(jwt([], null, ['alg' => 'none'])), 'google_token');
    t('alg HS256', $code(jwt([], null, ['alg' => 'HS256'])), 'google_token');
    t('nepoznat kid', $code(jwt([], null, ['kid' => 'x'])), 'google_token');
    t('druga aplikacija', $code(jwt(['aud' => 'drugi'])), 'google_token');
    t('pogrešan izdavalac', $code(jwt(['iss' => 'https://evil.example'])), 'google_token');
    t('istekao', $code(jwt(['exp' => time() - 10])), 'google_token');
    t('bez sub', $code(jwt(['sub' => null])), 'google_token');
    t('nepotvrđen email', $code(jwt(['email_verified' => false])), 'google_email');
    t('smeće', $code('abc'), 'google_token');

    $r = call(['credential' => jwt()]);
    $u = get_user_by('email', "$run@gmail.com"); if ($u) $made[] = $u->ID;
    t('nov nalog: na dopunu profila', $r['data']['redirect'] ?? $r, home_url('/kompletiranje-naloga/?new_registration=true'));
    t('nov nalog: prijavljen', $u && get_current_user_id() === $u->ID, true);
    t('nov nalog: samo pretplatnik', $u ? array_values($u->roles) : null, [get_option('default_role')]);
    t('nov nalog: ime', $u->display_name ?? null, 'Đorđe Ž');
    t('nov nalog: email nije u korisničkom imenu', $u && strpos($u->user_login, $run) === false && strlen($u->user_login) >= 3, true);

    $r = call(['credential' => jwt(['email' => "novi$run@gmail.com"]), 'redirect_to' => home_url('/kvizovi/')]);
    t('isti sub, nov email: isti nalog', [get_current_user_id(), $r['data']['redirect'] ?? null], [$u->ID, home_url('/kvizovi/')]);
    $r = call(['credential' => jwt(), 'redirect_to' => 'https://evil.example/']);
    t('strani redirect odbijen', $r['data']['redirect'] ?? null, home_url('/moj-nalog/'));

    $made[] = $a = wp_create_user("a$run", 'x', "a$run@gmail.com");
    call(['credential' => jwt(['sub' => "a$run", 'email' => "a$run@gmail.com"])]);
    t('postojeći gmail nalog se povezuje', [get_current_user_id(), get_user_meta($a, YGV_GOOGLE_SUB_META, true)], [$a, "a$run"]);
    $r = call(['credential' => jwt(['sub' => "drugi$run", 'email' => "a$run@gmail.com"])]);
    t('drugi Google na već povezan nalog', [get_current_user_id(), $r['data']['code'] ?? null], [0, 'google_link']);

    $made[] = $b = wp_create_user("b$run", 'x', "b$run@example.com");
    $r = call(['credential' => jwt(['sub' => "b$run", 'email' => "b$run@example.com"])]);
    t('postojeći nalog, email van Google-a: traži lozinku', [get_current_user_id(), $r['data']['code'] ?? null], [0, 'google_link']);

    $r = call(['credential' => jwt(), 'nonce' => 'los']);
    t('loš nonce', [get_current_user_id(), $r['success'] ?? null], [0, false]);
    $r = call(['credential' => ['niz']]);
    t('credential kao niz', $r['success'] ?? null, false);
} finally {
    foreach ($made as $id) wp_delete_user($id);
    delete_transient('ygv_google_certs'); delete_transient('ygv_google_certs_retry');
}
while (ob_get_level()) ob_end_clean();
echo implode("\n", $out), "\n", $fails ? "\n$fails palo\n" : "\nSve prolazi\n";
exit($fails ? 1 : 0);
