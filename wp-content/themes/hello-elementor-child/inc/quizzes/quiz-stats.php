<?php
/**
 * Brojanje igranja kviza (gosti i prijavljeni) + „Sledeći kviz“ na ekranu rezultata.
 *
 * Brojači su u post meta jer je 97% igrača gost, a tabela pokušaja (ygv_quiz_attempts) se ne puni:
 *  - _ygv_play_count   uvećava POST /quiz/{id}/start (uspešan početak),
 *  - _ygv_finish_count uvećava POST /quiz/{id}/submit (kviz odigran do kraja).
 * Zloupotreba (ručni POST-ovi) samo naduvava broj, kao kod brojača deljenja.
 */

if (!defined('ABSPATH')) {
    exit;
}

const YGV_PLAY_COUNT_META   = '_ygv_play_count';
const YGV_FINISH_COUNT_META = '_ygv_finish_count';

function ygv_quiz_play_count(int $quiz_id): int {
    return (int) get_post_meta($quiz_id, YGV_PLAY_COUNT_META, true);
}

function ygv_quiz_finish_count(int $quiz_id): int {
    return (int) get_post_meta($quiz_id, YGV_FINISH_COUNT_META, true);
}

/* -------------------------------------------------------------------------
 * Sledeći kviz
 * ---------------------------------------------------------------------- */

/**
 * Kandidati za „Sledeći kviz“: ista kategorija, pa dopuna sa celog sajta; bez trenutnog.
 * Redosled: kvizovi koje gost može da igra, pa najigraniji, pa najnoviji.
 * Vraća više od 3 da JS može da preskoči kvizove odigrane u ovoj poseti.
 *
 * @return int[]
 */
function ygv_quiz_next_ids(int $quiz_id, int $limit = 8): array {
    $base = [
        'post_type'        => 'quiz',
        'post_status'      => 'publish',
        'fields'           => 'ids',
        'no_found_rows'    => true,
        'suppress_filters' => true,
        'posts_per_page'   => 40,
    ];
    $pick = function (array $args) use ($base): array {
        $ids = array_map('intval', get_posts($base + $args));
        update_meta_cache('post', $ids);
        usort($ids, function (int $a, int $b): int {
            $ga = get_post_meta($a, '_allow_guest_play', true) === '1';
            $gb = get_post_meta($b, '_allow_guest_play', true) === '1';
            if ($ga !== $gb) {
                return $ga ? -1 : 1;
            }
            $pa = ygv_quiz_play_count($a);
            $pb = ygv_quiz_play_count($b);
            if ($pa !== $pb) {
                return $pb <=> $pa;
            }
            return strcmp(get_post_field('post_date', $b), get_post_field('post_date', $a)) ?: ($b <=> $a);
        });
        return $ids;
    };

    $ids   = [];
    $terms = get_the_terms($quiz_id, 'quiz_category');
    if ($terms && !is_wp_error($terms)) {
        $ids = $pick([
            'post__not_in' => [$quiz_id],
            'tax_query'    => [['taxonomy' => 'quiz_category', 'field' => 'term_id', 'terms' => (int) $terms[0]->term_id]],
        ]);
    }
    if (count($ids) < $limit) {
        $ids = array_merge($ids, $pick(['post__not_in' => array_merge([$quiz_id], $ids)]));
    }
    return array_slice(array_values(array_unique($ids)), 0, $limit);
}

/**
 * Podaci kartica „Sledeći kviz“ za API kviza.
 *
 * @return array<int, array{id:int,title:string,permalink:string,image:string,category_name:string,category_color:string,guest_ok:bool,questions:int}>
 */
function ygv_quiz_next_payload(int $quiz_id): array {
    $out = [];
    foreach (ygv_quiz_next_ids($quiz_id) as $id) {
        $terms = get_the_terms($id, 'quiz_category');
        $out[] = [
            'id'             => $id,
            'title'          => trim((string) preg_replace('/\s+/u', ' ', get_the_title($id))),
            'permalink'      => get_permalink($id),
            'image'          => (string) (get_the_post_thumbnail_url($id, 'medium') ?: ''),
            'category_name'  => ($terms && !is_wp_error($terms)) ? $terms[0]->name : '',
            'category_color' => function_exists('ygv_get_quiz_category_color') ? ygv_get_quiz_category_color($id) : '#4456A6',
            'guest_ok'       => get_post_meta($id, '_allow_guest_play', true) === '1',
            'questions'      => function_exists('ygv_quiz_share_total') ? ygv_quiz_share_total($id) : (int) (get_post_meta($id, '_num_questions', true) ?: 3),
        ];
    }
    return $out;
}

/* -------------------------------------------------------------------------
 * Admin: kolone „Odigrano“ i „Do kraja“ u listi kvizova (sortiranje po igranju)
 * ---------------------------------------------------------------------- */

add_filter('manage_quiz_posts_columns', function (array $cols): array {
    $cols['ygv_plays']    = 'Odigrano';
    $cols['ygv_finishes'] = 'Do kraja';
    return $cols;
});

add_action('manage_quiz_posts_custom_column', function ($col, $post_id) {
    if ($col === 'ygv_plays') {
        echo (int) ygv_quiz_play_count((int) $post_id);
    } elseif ($col === 'ygv_finishes') {
        $plays = ygv_quiz_play_count((int) $post_id);
        $done  = ygv_quiz_finish_count((int) $post_id);
        echo (int) $done;
        if ($plays > 0) {
            echo ' <span style="color:#646970">(' . (int) round(min(100, $done / $plays * 100)) . '%)</span>';
        }
    }
}, 10, 2);

add_filter('manage_edit-quiz_sortable_columns', function (array $cols): array {
    $cols['ygv_plays']    = 'ygv_plays';
    $cols['ygv_finishes'] = 'ygv_finishes';
    if (defined('YGV_SHARE_COUNT_META')) {
        $cols['ygv_shares'] = 'ygv_shares';
    }
    return $cols;
});

add_action('pre_get_posts', function (WP_Query $q) {
    if (!is_admin() || !$q->is_main_query() || $q->get('post_type') !== 'quiz') {
        return;
    }
    $keys = ['ygv_plays' => YGV_PLAY_COUNT_META, 'ygv_finishes' => YGV_FINISH_COUNT_META];
    if (defined('YGV_SHARE_COUNT_META')) {
        $keys['ygv_shares'] = YGV_SHARE_COUNT_META;
    }
    $by = $q->get('orderby');
    if (!is_string($by) || !isset($keys[$by])) {
        return;
    }
    $q->set('ygv_count_key', $keys[$by]);
    $q->set('ygv_count_dir', strtoupper((string) $q->get('order')) === 'ASC' ? 'ASC' : 'DESC');
    $q->set('orderby', 'date');
});
