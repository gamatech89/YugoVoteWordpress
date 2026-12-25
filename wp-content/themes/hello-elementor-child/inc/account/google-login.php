<?php
/**
 * Prijava i registracija preko Google-a (Google Identity Services).
 *
 * Google dugme u pregledaču vraća potpisan ID token; server proverava potpis, izdavaoca, namenu i rok,
 * pa prijavljuje postojeći ili pravi novi nalog. Tajni ključ (client secret) nije potreban.
 */

if (!defined('ABSPATH')) exit;

// Client ID je javan podatak (vidi se u HTML-u stranice).
defined('YGV_GOOGLE_CLIENT_ID') || define('YGV_GOOGLE_CLIENT_ID', '136205598699-7b53u6rav25e6mogk5qn7gg61pff5dgt.apps.googleusercontent.com');

const YGV_GOOGLE_SUB_META = '_ygv_google_sub';

/** Googleovi javni ključevi (kid => PEM), keširani koliko Google dozvoli. */
function ygv_google_certs(bool $refresh = false): array {
    $certs = $refresh ? false : get_transient('ygv_google_certs');
    if (is_array($certs) && $certs) return $certs;

    $res = wp_remote_get('https://www.googleapis.com/oauth2/v1/certs', ['timeout' => 8]);
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) return [];
    $certs = json_decode(wp_remote_retrieve_body($res), true);
    if (!is_array($certs) || !$certs) return [];

    $ttl = preg_match('/max-age=(\d+)/', (string) wp_remote_retrieve_header($res, 'cache-control'), $m) ? (int) $m[1] : HOUR_IN_SECONDS;
    set_transient('ygv_google_certs', $certs, max(MINUTE_IN_SECONDS, min($ttl, DAY_IN_SECONDS)));
    return $certs;
}

/** Proverava ID token. Vraća podatke iz tokena ili WP_Error. */
function ygv_google_verify_token(string $jwt) {
    $bad = new WP_Error('google_token', 'Google prijava nije uspela. Pokušajte ponovo.');

    $parts = explode('.', $jwt);
    if (count($parts) !== 3) return $bad;
    [$head, $body, $sig] = array_map(fn($p) => base64_decode(strtr($p, '-_', '+/'), true), $parts);
    if ($head === false || $body === false || $sig === false) return $bad;

    $head   = json_decode($head, true);
    $claims = json_decode($body, true);
    if (!is_array($head) || !is_array($claims) || ($head['alg'] ?? '') !== 'RS256' || !is_string($head['kid'] ?? null)) return $bad;

    $certs = ygv_google_certs();
    if (!isset($certs[$head['kid']]) && !get_transient('ygv_google_certs_retry')) {
        // Google je možda zamenio ključeve; najviše jedno vanredno osvežavanje u minuti.
        set_transient('ygv_google_certs_retry', 1, MINUTE_IN_SECONDS);
        $certs = ygv_google_certs(true);
    }
    if (!isset($certs[$head['kid']])) return $bad;
    if (openssl_verify($parts[0] . '.' . $parts[1], $sig, $certs[$head['kid']], OPENSSL_ALGO_SHA256) !== 1) return $bad;

    $now = time();
    if (($claims['aud'] ?? '') !== YGV_GOOGLE_CLIENT_ID) return $bad;
    if (!in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) return $bad;
    if ((int) ($claims['exp'] ?? 0) < $now || (int) ($claims['iat'] ?? 0) > $now + 300) return $bad;
    if (empty($claims['sub']) || !is_string($claims['sub'])) return $bad;
    if (!is_email($claims['email'] ?? '') || !filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
        return new WP_Error('google_email', 'Vaš Google nalog nema potvrđenu email adresu.');
    }
    return $claims;
}

/** Slobodno korisničko ime. Javno je vidljivo, pa se pravi od imena, a ne od email adrese. */
function ygv_google_unique_login(array $claims): string {
    $name = is_string($claims['given_name'] ?? null) ? $claims['given_name'] : (is_string($claims['name'] ?? null) ? $claims['name'] : '');
    $base = strtolower(sanitize_user(remove_accents(str_replace(' ', '', $name)), true));
    $base = substr(preg_replace('/[^a-z0-9_]/', '', $base), 0, 30);
    if (strlen($base) < 3) $base = 'igrac';

    $login = $base;
    while (username_exists($login)) {
        $login = $base . wp_rand(100, 999999);
    }
    return $login;
}

/** Nalog za proverene Google podatke. Vraća [WP_User, bool nov] ili WP_Error. */
function ygv_google_resolve_user(array $claims) {
    $sub   = $claims['sub'];
    $email = sanitize_email($claims['email']);

    $linked = get_users(['meta_key' => YGV_GOOGLE_SUB_META, 'meta_value' => $sub, 'number' => 1]);
    if ($linked) return [$linked[0], false];

    $user = get_user_by('email', $email);
    if ($user) {
        // Google jemči za vlasnika adrese samo kod Gmail-a i Workspace domena (hd); ostale adrese mogle su da promene vlasnika.
        $trusted = !empty($claims['hd']) || (bool) preg_match('/@(gmail|googlemail)\.com$/i', $email);
        if (!$trusted || get_user_meta($user->ID, YGV_GOOGLE_SUB_META, true)) {
            return new WP_Error('google_link', 'Nalog sa ovom email adresom već postoji. Prijavite se lozinkom.');
        }
        update_user_meta($user->ID, YGV_GOOGLE_SUB_META, $sub);
        return [$user, false];
    }

    $login = ygv_google_unique_login($claims);
    $name  = is_string($claims['given_name'] ?? null) ? sanitize_text_field($claims['given_name']) : '';
    $id    = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(32, true, true),
        'user_email'   => $email,
        'display_name' => $name !== '' ? $name : $login,
        'first_name'   => $name,
        'role'         => get_option('default_role', 'subscriber'),
    ]);
    if (is_wp_error($id)) return new WP_Error('google_create', 'Nalog nije napravljen. Pokušajte ponovo.');

    update_user_meta($id, YGV_GOOGLE_SUB_META, $sub);
    return [get_user_by('id', $id), true];
}

function ygv_google_login_handler() {
    if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'] ?? '')), 'ygv_google_login')) {
        wp_send_json_error(['message' => 'Sigurnosna provera nije uspela. Osvežite stranicu i pokušajte ponovo.']);
    }

    $jwt    = is_string($_POST['credential'] ?? null) ? wp_unslash($_POST['credential']) : '';
    $claims = ygv_google_verify_token($jwt);
    $result = is_wp_error($claims) ? $claims : ygv_google_resolve_user($claims);
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => $result->get_error_message(), 'code' => $result->get_error_code()]);
    }

    [$user, $is_new] = $result;
    wp_set_current_user($user->ID, $user->user_login);
    wp_set_auth_cookie($user->ID, true, is_ssl());
    do_action('wp_login', $user->user_login, $user);

    $account = home_url('/' . CUSTOM_ACCOUNT_PAGE_SLUG . '/');
    if ($is_new) {
        $url = home_url('/' . CUSTOM_COMPLETE_PROFILE_PAGE_SLUG . '/?new_registration=true');
    } elseif (user_can($user, 'manage_options')) {
        $url = admin_url();
    } else {
        $want = is_string($_POST['redirect_to'] ?? null) ? esc_url_raw(wp_unslash($_POST['redirect_to'])) : '';
        $url  = wp_validate_redirect($want, $account);
    }
    wp_send_json_success(['redirect' => $url]);
}
add_action('wp_ajax_nopriv_ygv_google_login', 'ygv_google_login_handler');
add_action('wp_ajax_ygv_google_login', 'ygv_google_login_handler');

/** Dugme za stranice prijave i registracije. */
function ygv_google_button(string $context = 'signin'): void {
    ?>
    <div class="ygv-auth-social">
        <div class="ygv-google-btn" data-context="<?php echo esc_attr($context); ?>"></div>
        <div class="ygv-auth-alert ygv-auth-alert--error ygv-google-msg" role="alert" hidden></div>
        <?php if ($context === 'signup') : ?>
            <p class="ygv-google-terms">Nastavkom preko Google-a prihvatate <a href="/uslovi-koriscenja/" target="_blank">uslove korišćenja</a>.</p>
        <?php endif; ?>
    </div>
    <?php
}

add_action('wp_enqueue_scripts', function () {
    if (!is_page([CUSTOM_LOGIN_PAGE_SLUG, CUSTOM_REGISTER_PAGE_SLUG]) || is_user_logged_in()) return;

    wp_enqueue_script('ygv-google-login', get_stylesheet_directory_uri() . '/js/google-login.js', [], '1.0.0', true);
    wp_localize_script('ygv-google-login', 'ygvGoogle', [
        'clientId' => YGV_GOOGLE_CLIENT_ID,
        'ajaxurl'  => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('ygv_google_login'),
    ]);
    wp_enqueue_script('google-gsi', 'https://accounts.google.com/gsi/client?hl=sr-Latn', ['ygv-google-login'], null, true);
});
