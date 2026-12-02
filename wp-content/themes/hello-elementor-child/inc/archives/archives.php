<?php
/**
 * Arhive koje su bile sirove Hello stranice: /liste/, /vip-osobe/, /quiz-category/<x>/, /voting-item-category/<x>/.
 *
 * Šabloni (archive-voting_list.php, archive-vip_person.php, taxonomy-quiz_category.php,
 * taxonomy-voting_item_category.php) koriste isti izgled kao stranice kategorija lista i /kvizovi/:
 * hero (.ygv-cat-hero), čipovi kategorija, kartice i straničenje. Ovde su zajednički delovi,
 * redosled glavnog upita (pre_get_posts) i stilovi.
 */

if (!defined('ABSPATH')) {
    exit;
}

const YGV_ARCHIVE_SORT_PARAM = 'redosled';

/**
 * Koja od ovih arhiva je trenutni zahtev: 'voting_list' | 'vip_person' | 'quiz_category' | 'voting_item_category' | ''.
 */
function ygv_archive_context(): string {
    if (function_exists('ygv_seo_h1_archive_context')) {
        return ygv_seo_h1_archive_context();
    }
    if (is_post_type_archive('voting_list')) return 'voting_list';
    if (is_post_type_archive('vip_person')) return 'vip_person';
    if (is_tax('quiz_category')) return 'quiz_category';
    if (is_tax('voting_item_category')) return 'voting_item_category';
    return '';
}

/**
 * Izabrani redosled iz ?redosled= (samo dozvoljene vrednosti; prva je podrazumevana).
 */
function ygv_archive_sort(array $allowed): string {
    $v = isset($_GET[YGV_ARCHIVE_SORT_PARAM]) ? sanitize_key(wp_unslash($_GET[YGV_ARCHIVE_SORT_PARAM])) : '';
    return in_array($v, $allowed, true) ? $v : $allowed[0];
}

/* -------------------------------------------------------------------------
 * Glavni upit: broj po strani i redosled
 * ---------------------------------------------------------------------- */

add_action('pre_get_posts', function (WP_Query $q) {
    if (is_admin() || !$q->is_main_query()) {
        return;
    }
    if ($q->is_post_type_archive('voting_list')) {
        $q->set('posts_per_page', 24);
        $q->set('meta_query', [['key' => '_is_tournament_match', 'compare' => 'NOT EXISTS']]); // kao na stranicama kategorija
        if (ygv_archive_sort(['popularne', 'najnovije']) === 'popularne') {
            $q->set('ygv_count_key', '_list_vote_score_cache');
            $q->set('ygv_count_dir', 'DESC');
        } else {
            $q->set('orderby', 'date');
            $q->set('order', 'DESC');
        }
    } elseif ($q->is_post_type_archive('vip_person')) {
        $q->set('posts_per_page', 24);
        $q->set('orderby', ['menu_order' => 'ASC', 'title' => 'ASC']);
    } elseif ($q->is_tax('quiz_category')) {
        $q->set('post_type', 'quiz');
        $q->set('posts_per_page', 24);
        $q->set('orderby', 'date');
        $q->set('order', 'DESC');
    } elseif ($q->is_tax('voting_item_category')) {
        $q->set('post_type', 'voting_items');
        $q->set('posts_per_page', 36);
        if (ygv_archive_sort(['popularne', 'abeceda']) === 'popularne') {
            $q->set('ygv_count_key', '_vote_score_cache');
            $q->set('ygv_count_dir', 'DESC');
        } else {
            $q->set('orderby', 'title');
            $q->set('order', 'ASC');
        }
    }
});

/* -------------------------------------------------------------------------
 * Stilovi
 * ---------------------------------------------------------------------- */

add_action('wp_enqueue_scripts', function () {
    if (ygv_archive_context() === '') {
        return;
    }
    $dir = get_stylesheet_directory();
    $uri = get_stylesheet_directory_uri();
    wp_enqueue_style('ygv-templates', $uri . '/css/templates.css', [], HELLO_ELEMENTOR_CHILD_VERSION);
    wp_enqueue_style('ygv-archives', $uri . '/css/archives.css', ['ygv-templates'], (string) filemtime($dir . '/css/archives.css'));
});

/* -------------------------------------------------------------------------
 * Podaci
 * ---------------------------------------------------------------------- */

/**
 * Top N stavki liste po glasovima u toj listi. Isti rezultat kao raniji ygv_get_top_items_for_list
 * (redosled iz _voting_items kod nerešenog, stavke bez glasova sa 0), ali jedan upit po listi
 * umesto jednog po stavci.
 *
 * @return array<int, array{id:mixed, score:int, title:string}>
 */
function ygv_list_top_items(int $list_id, int $count = 3): array {
    $item_ids = get_post_meta($list_id, '_voting_items', true);
    if (empty($item_ids) || !is_array($item_ids)) {
        return [];
    }
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT voting_item_id, SUM(vote_value) AS s FROM {$wpdb->prefix}voting_list_votes WHERE voting_list_id = %d GROUP BY voting_item_id",
        $list_id
    ));
    $scores = [];
    foreach ($rows as $r) {
        $scores[(int) $r->voting_item_id] = (int) $r->s;
    }
    $items = [];
    foreach ($item_ids as $item_id) {
        $items[] = ['id' => $item_id, 'score' => $scores[(int) $item_id] ?? 0];
    }
    usort($items, fn($a, $b) => $b['score'] - $a['score']); // stabilno (PHP 8): nerešeno ostaje po redu iz liste
    $items = array_slice($items, 0, $count);
    foreach ($items as &$it) {
        $it['title'] = get_the_title($it['id']);
    }
    return $items;
}

// Šablon kategorija lista definiše svoju sporiju verziju samo ako ova ne postoji.
if (!function_exists('ygv_get_top_items_for_list')) {
    function ygv_get_top_items_for_list($list_id, $count = 3) {
        return ygv_list_top_items((int) $list_id, (int) $count);
    }
}

/**
 * Zbir keširanih brojača (meta) za objave datog tipa, opciono samo u jednom terminu (sa podterminima).
 */
function ygv_archive_meta_sum(string $post_type, string $meta_key, ?WP_Term $term = null, bool $skip_tournaments = false): int {
    global $wpdb;
    $join  = '';
    $where = $wpdb->prepare("p.post_type = %s AND p.post_status = 'publish'", $post_type);
    if ($term) {
        $ids = array_merge([(int) $term->term_taxonomy_id], array_map(function ($id) use ($term) {
            $t = get_term((int) $id, $term->taxonomy);
            return $t instanceof WP_Term ? (int) $t->term_taxonomy_id : 0;
        }, get_term_children($term->term_id, $term->taxonomy) ?: []));
        $ids   = implode(',', array_filter(array_map('intval', $ids)));
        $join .= " JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID AND tr.term_taxonomy_id IN ($ids)";
    }
    if ($skip_tournaments) {
        $where .= " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} t WHERE t.post_id = p.ID AND t.meta_key = '_is_tournament_match')";
    }
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(CAST(m.meta_value AS UNSIGNED)), 0) FROM (SELECT DISTINCT p.ID FROM {$wpdb->posts} p $join WHERE $where) x
         JOIN {$wpdb->postmeta} m ON m.post_id = x.ID AND m.meta_key = %s",
        $meta_key
    ));
}

/** Broj u srpskom formatu: 128.402 */
function ygv_archive_num(int $n): string {
    return number_format($n, 0, ',', '.');
}

/* -------------------------------------------------------------------------
 * Delovi stranice
 * ---------------------------------------------------------------------- */

/**
 * Hero kao na stranicama kategorija lista.
 *
 * @param array{title:string, desc?:string, color?:string, logo?:string, bg?:string,
 *              crumbs?:array<int, array{0:string,1:string}>, stats?:array<int, array{0:string,1:string}>} $a
 */
function ygv_archive_hero(array $a): void {
    $style = '--ygv-cat-color:' . ($a['color'] ?? '#4456A6') . ';';
    if (!empty($a['bg'])) {
        $style .= "--hero-bg:url('" . esc_url($a['bg']) . "');";
    }
    ?>
    <section class="ygv-cat-hero ygv-arch-hero" style="<?php echo esc_attr($style); ?>">
        <div class="ygv-cat-hero__inner">
            <?php if (!empty($a['logo'])): ?>
                <div class="ygv-cat-hero__logo"><img src="<?php echo esc_url($a['logo']); ?>" alt="" width="180" height="180"></div>
            <?php endif; ?>
            <div class="ygv-cat-hero__content">
                <?php if (!empty($a['crumbs'])): ?>
                    <nav class="ygv-cat-hero__breadcrumb" aria-label="Putanja">
                        <a href="<?php echo esc_url(home_url('/')); ?>">Početna</a>
                        <?php foreach ($a['crumbs'] as $i => [$label, $url]): ?>
                            <span aria-hidden="true">›</span>
                            <?php if ($url !== '' && $i < count($a['crumbs']) - 1): ?>
                                <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
                            <?php else: ?>
                                <span aria-current="page"><?php echo esc_html($label); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                <?php endif; ?>
                <h1 class="ygv-cat-hero__title"><?php echo esc_html($a['title']); ?></h1>
                <?php if (!empty($a['desc'])): ?>
                    <p class="ygv-cat-hero__desc"><?php echo esc_html($a['desc']); ?></p>
                <?php endif; ?>
                <?php if (!empty($a['stats'])): ?>
                    <div class="ygv-cat-hero__stats">
                        <?php foreach ($a['stats'] as [$value, $label]): ?>
                            <div class="ygv-cat-hero__stat-box">
                                <span class="ygv-cat-hero__stat-value"><?php echo esc_html($value); ?></span>
                                <span class="ygv-cat-hero__stat-label"><?php echo esc_html($label); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
}

/**
 * Red čipova (linkovi ka kategorijama) + opciono izbor redosleda desno.
 *
 * @param array<int, array{label:string, url:string, color?:string, count?:int, active?:bool}> $chips
 * @param array<string, string> $sorts  vrednost => natpis; prva je podrazumevana
 */
function ygv_archive_toolbar(array $chips, array $sorts = [], string $aria = 'Kategorije'): void {
    if (!$chips && !$sorts) {
        return;
    }
    $current = $sorts ? ygv_archive_sort(array_keys($sorts)) : '';
    ?>
    <div class="ygv-arch-toolbar">
        <div class="ygv-container ygv-arch-toolbar__inner">
            <?php if ($chips): ?>
                <nav class="ygv-arch-chips" aria-label="<?php echo esc_attr($aria); ?>">
                    <?php foreach ($chips as $c): ?>
                        <a href="<?php echo esc_url($c['url']); ?>"
                           class="ygv-arch-chip<?php echo !empty($c['active']) ? ' is-active' : ''; ?>"
                           <?php echo !empty($c['active']) ? 'aria-current="page"' : ''; ?>
                           style="--chip-color:<?php echo esc_attr($c['color'] ?? '#4456A6'); ?>;">
                            <?php echo esc_html($c['label']); ?>
                            <?php if (isset($c['count'])): ?><span class="ygv-arch-chip__count"><?php echo (int) $c['count']; ?></span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?php if ($sorts): ?>
                <div class="ygv-arch-sort" role="group" aria-label="Redosled">
                    <?php $first = array_key_first($sorts); foreach ($sorts as $value => $label):
                        // Straničenje kreće od početka kad se promeni redosled.
                        $url = remove_query_arg([YGV_ARCHIVE_SORT_PARAM], get_pagenum_link(1, false));
                        if ($value !== $first) {
                            $url = add_query_arg(YGV_ARCHIVE_SORT_PARAM, $value, $url);
                        }
                        ?>
                        <a href="<?php echo esc_url($url); ?>" class="ygv-arch-sort__btn<?php echo $value === $current ? ' is-active' : ''; ?>"
                           <?php echo $value === $current ? 'aria-current="true"' : ''; ?><?php echo $value !== $first ? ' rel="nofollow"' : ''; ?>>
                            <?php echo esc_html($label); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * Kartica liste — isti HTML kao na stranici potkategorije lista (.ygv-child-list-card).
 */
function ygv_render_list_card(int $list_id, ?int $votes = null): void {
    if ($votes === null) {
        $votes = function_exists('get_total_score_for_voting_list') ? (int) get_total_score_for_voting_list($list_id) : 0;
    }
    $thumbnail = get_the_post_thumbnail_url($list_id, 'medium_large');
    $top_items = ygv_list_top_items($list_id, 3);
    $title     = get_the_title($list_id);
    ?>
    <a href="<?php echo esc_url(get_permalink($list_id)); ?>" class="ygv-child-list-card">
        <div class="ygv-child-list-card__media">
            <?php if ($thumbnail): ?>
                <img src="<?php echo esc_url($thumbnail); ?>" alt="<?php echo esc_attr($title); ?>" loading="lazy" decoding="async">
            <?php else: ?>
                <div class="ygv-child-list-card__placeholder"></div>
            <?php endif; ?>
        </div>
        <div class="ygv-child-list-card__content">
            <h2 class="ygv-child-list-card__title"><?php echo esc_html($title); ?></h2>
            <?php if (!empty($top_items)): ?>
                <div class="ygv-child-list-card__top3">
                    <?php foreach ($top_items as $rank => $top_item): ?>
                        <div class="ygv-top-item">
                            <span class="ygv-top-item__rank"><?php echo $rank + 1; ?></span>
                            <span class="ygv-top-item__name"><?php echo esc_html($top_item['title']); ?></span>
                            <span class="ygv-top-item__score"><?php echo esc_html(ygv_archive_num((int) $top_item['score'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <span class="ygv-child-list-card__votes"><strong><?php echo esc_html(ygv_archive_num($votes)); ?></strong> GLASOVA</span>
        </div>
    </a>
    <?php
}

/**
 * Straničenje glavnog upita (zadržava ?redosled=).
 */
function ygv_archive_pagination(): void {
    global $wp_query;
    if ((int) $wp_query->max_num_pages < 2) {
        return;
    }
    $links = paginate_links([
        'total'     => (int) $wp_query->max_num_pages,
        'current'   => max(1, (int) get_query_var('paged')),
        'mid_size'  => 1,
        'prev_text' => '<span aria-hidden="true">←</span><span class="screen-reader-text">Prethodna</span>',
        'next_text' => '<span class="screen-reader-text">Sledeća</span><span aria-hidden="true">→</span>',
        'type'      => 'list',
    ]);
    if ($links) {
        echo '<nav class="ygv-pagination ygv-arch-pagination" aria-label="Strane">' . $links . '</nav>';
    }
}

/**
 * Prazno stanje (npr. kategorija bez objava).
 */
function ygv_archive_empty(string $title, string $text): void {
    ?>
    <div class="ygv-arch-empty">
        <h2><?php echo esc_html($title); ?></h2>
        <p><?php echo esc_html($text); ?></p>
    </div>
    <?php
}
