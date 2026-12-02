<?php
/**
 * Deljenje liste: „Moj broj 1 na listi X je Y. Ko je tvoj?“
 *
 * Link je stranica liste sa ?glas=<ID stavke> (stavka mora biti na toj listi). Za takav link:
 *  - og:image je kartica 1200×630 (isti crtač i keš kao kartica rezultata kviza, izgled „pick“),
 *  - naslov/opis/og:url opisuju izbor; canonical ostaje čista stranica liste,
 *  - na stranici iznad liste traka „Izazov: broj 1 je Y. Ko je tvoj?“.
 * Brojač: POST /yugovote/v1/list/<id>/share → _ygv_share_count, kolona „Deljenja“ u adminu.
 */

if (!defined('ABSPATH')) {
    exit;
}

const YGV_LIST_SHARE_PARAM = 'glas';

/**
 * ID stavke iz parametra ako je ispravan broj i stavka je objavljena i na ovoj listi; inače null.
 */
function ygv_list_share_parse(int $list_id, $raw): ?int {
    if (!is_string($raw) || !preg_match('/^\d{1,9}$/', $raw)) {
        return null;
    }
    $item_id = (int) $raw;
    $ids     = get_post_meta($list_id, '_voting_items', true);
    if (!is_array($ids) || !in_array($item_id, array_map('intval', $ids), true)) {
        return null;
    }
    $item = get_post($item_id);
    return ($item && $item->post_type === 'voting_items' && $item->post_status === 'publish') ? $item_id : null;
}

/**
 * Trenutni zahtev je stranica liste sa ispravnim ?glas= → ['list_id' => …, 'item_id' => …].
 */
function ygv_list_share_request(): ?array {
    if (!is_singular('voting_list')) {
        return null;
    }
    $list = get_queried_object();
    if (!$list instanceof WP_Post || $list->post_status !== 'publish' || get_post_meta($list->ID, '_is_tournament_match', true) === '1') {
        return null;
    }
    $raw     = isset($_GET[YGV_LIST_SHARE_PARAM]) ? wp_unslash($_GET[YGV_LIST_SHARE_PARAM]) : null;
    $item_id = ygv_list_share_parse((int) $list->ID, $raw);
    return $item_id ? ['list_id' => (int) $list->ID, 'item_id' => $item_id] : null;
}

function ygv_list_share_url(int $list_id, int $item_id): string {
    return add_query_arg(YGV_LIST_SHARE_PARAM, $item_id, get_permalink($list_id));
}

function ygv_list_share_clean(string $s): string {
    return trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags($s)));
}

/**
 * Kategorija liste za karticu: najdublja (kao na stranici liste) i njena boja.
 *
 * @return array{name:string, color:string}
 */
function ygv_list_share_category(int $list_id): array {
    $terms = get_the_terms($list_id, 'voting_list_category');
    if (!$terms || is_wp_error($terms)) {
        return ['name' => '', 'color' => '#4456A6'];
    }
    $term = $terms[0];
    foreach ($terms as $t) {
        if ((int) $t->parent !== 0) {
            $term = $t;
            break;
        }
    }
    $color = (string) get_term_meta($term->term_id, 'category_color', true);
    if ($color === '' && $term->parent) {
        $color = (string) get_term_meta($term->parent, 'category_color', true);
    }
    return ['name' => $term->name, 'color' => $color !== '' ? $color : '#4456A6'];
}

function ygv_list_share_card_data(int $list_id, int $item_id): array {
    $cat   = ygv_list_share_category($list_id);
    $thumb = (int) get_post_thumbnail_id($item_id) ?: (int) get_post_thumbnail_id($list_id);
    return [
        'kind'      => 'pick',
        'label'     => 'MOJ BROJ 1',
        'name'      => ygv_list_share_clean(get_the_title($item_id)),
        'title'     => ygv_list_share_clean(get_the_title($list_id)),
        'category'  => $cat['name'],
        'color'     => $cat['color'],
        'thumb_id'  => $thumb,
        'challenge' => 'Ko je tvoj broj 1?',
    ];
}

/**
 * @return array{url:string,width:int,height:int,path:string}|null
 */
function ygv_list_share_image(int $list_id, int $item_id): ?array {
    if (!function_exists('ygv_share_cached_card')) {
        return null;
    }
    $data = ygv_list_share_card_data($list_id, $item_id);
    return ygv_share_cached_card("list-{$list_id}-{$item_id}", $data, function () use ($data) {
        return function_exists('ygv_quiz_share_thumb_path') ? ygv_quiz_share_thumb_path($data['thumb_id']) : '';
    });
}

/**
 * Tekst poruke za deljenje (isti kao u js/list-share.js).
 */
function ygv_list_share_text(string $list_title, string $item_title = ''): string {
    return $item_title !== ''
        ? 'Moj broj 1 na listi „' . $list_title . '“: ' . $item_title . '. Ko je tvoj?'
        : 'Glasaj na listi „' . $list_title . '“. Ko je tvoj broj 1?';
}

/* -------------------------------------------------------------------------
 * <head>
 * ---------------------------------------------------------------------- */

add_filter('ygv_seo_context', function (array $ctx): array {
    $r = ygv_list_share_request();
    if (!$r) {
        return $ctx;
    }
    $list = ygv_list_share_clean(get_the_title($r['list_id']));
    $item = ygv_list_share_clean(get_the_title($r['item_id']));
    $ctx['title']  = 'Moj broj 1: ' . $item . ' na listi „' . $list . '“' . YGV_SEO_SUFFIX;
    $ctx['desc']   = 'Ko je tvoj broj 1? Glasaj odmah, bez registracije, i promeni redosled.';
    $ctx['og_url'] = ygv_list_share_url($r['list_id'], $r['item_id']);
    $img = ygv_list_share_image($r['list_id'], $r['item_id']);
    if ($img) {
        unset($img['path']);
        $ctx['image'] = $img;
    }
    return $ctx;
});

/* -------------------------------------------------------------------------
 * Stranica liste: traka izazova i dugmad (zove ih voting-list-fullpage.php)
 * ---------------------------------------------------------------------- */

/** Traka „Izazov: broj 1 je … Ko je tvoj?“ kad se stranica otvori sa ?glas=. */
function ygv_list_share_banner(): void {
    $r = ygv_list_share_request();
    if (!$r) {
        return;
    }
    $item = ygv_list_share_clean(get_the_title($r['item_id']));
    echo '<p class="vlp-challenge"><span class="vlp-challenge__icon" aria-hidden="true">🏆</span><span>Izazov: broj 1 je <strong>'
        . esc_html($item) . '</strong>. Ko je tvoj?</span></p>';
}

/**
 * Dugme „Podeli“ + rezervni red (računar bez Web Share). $context: 'hero' | 'panel'.
 */
function ygv_list_share_button(int $list_id, string $context = 'hero'): void {
    $label = $context === 'panel' ? 'Podeli moj broj 1' : 'Podeli listu';
    ?>
    <div class="vlp-share vlp-share--<?php echo esc_attr($context); ?>" data-ygv-list-share
         data-list-id="<?php echo (int) $list_id; ?>"
         data-url="<?php echo esc_url(get_permalink($list_id)); ?>"
         data-title="<?php echo esc_attr(ygv_list_share_clean(get_the_title($list_id))); ?>">
        <button type="button" class="vlp-share__btn" data-ygv-list-share-btn aria-expanded="false">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v7a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-7"/><path d="M16 6l-4-4-4 4"/><path d="M12 2v13"/></svg>
            <span><?php echo esc_html($label); ?></span>
        </button>
        <div class="vlp-share__fallback" hidden>
            <button type="button" class="vlp-share__opt" data-ygv-list-share-copy>Kopiraj link</button>
            <a class="vlp-share__opt" data-ygv-list-share-wa target="_blank" rel="noopener">WhatsApp</a>
            <a class="vlp-share__opt" data-ygv-list-share-fb target="_blank" rel="noopener">Facebook</a>
        </div>
        <p class="vlp-share__status" role="status" aria-live="polite"></p>
    </div>
    <?php
}

add_action('wp_enqueue_scripts', function () {
    if (!is_singular('voting_list')) {
        return;
    }
    $path = get_stylesheet_directory() . '/js/list-share.js';
    wp_enqueue_script('ygv-list-share', get_stylesheet_directory_uri() . '/js/list-share.js', [], (string) filemtime($path), true);
    wp_localize_script('ygv-list-share', 'ygvListShare', [
        'api' => esc_url_raw(rest_url('yugovote/v1/list/')),
    ]);
});

/* -------------------------------------------------------------------------
 * Brojač deljenja + admin kolona
 * ---------------------------------------------------------------------- */

add_action('rest_api_init', function () {
    register_rest_route('yugovote/v1', '/list/(?P<id>\d+)/share', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true', // gosti dele najviše; zloupotreba samo naduvava broj
        'callback'            => function (WP_REST_Request $req) {
            $id = (int) $req['id'];
            if (get_post_type($id) !== 'voting_list' || get_post_status($id) !== 'publish') {
                return new WP_Error('invalid_list', 'Lista ne postoji.', ['status' => 404]);
            }
            return rest_ensure_response(['shares' => ygv_bump_post_counter($id, '_ygv_share_count')]);
        },
    ]);
});

add_filter('manage_voting_list_posts_columns', function (array $cols): array {
    $cols['ygv_shares'] = 'Deljenja';
    return $cols;
});

add_action('manage_voting_list_posts_custom_column', function ($col, $post_id) {
    if ($col === 'ygv_shares') {
        echo (int) get_post_meta((int) $post_id, '_ygv_share_count', true);
    }
}, 10, 2);
