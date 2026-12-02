<?php
/**
 * /quiz-category/<kategorija>/ — kvizovi jedne kategorije (ranije sirova Hello arhiva).
 * Kartice su iste kao na /kvizovi/ (ygv_render_quiz_card); klik otvara kviz u prozoru.
 */

if (!defined('ABSPATH')) {
    exit;
}

$term  = get_queried_object();
$color = function_exists('ygv_get_unified_category_color') ? ygv_get_unified_category_color($term->term_id) : '#4456A6';
$desc  = trim((string) $term->description) ?: (string) get_term_meta($term->term_id, '_ygv_seo_desc', true);
$user  = get_current_user_id();

global $wp_query;
$guest_count = (int) count(get_posts([
    'post_type' => 'quiz', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1, 'no_found_rows' => true,
    'tax_query'  => [['taxonomy' => 'quiz_category', 'field' => 'term_id', 'terms' => $term->term_id]],
    'meta_query' => [['key' => '_allow_guest_play', 'value' => '1']],
]));

$archive = get_post_type_archive_link('quiz') ?: home_url('/kvizovi/');
$chips   = [['label' => 'Svi kvizovi', 'url' => $archive, 'color' => '#4456A6']];
$cats    = get_terms(['taxonomy' => 'quiz_category', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC']);
foreach (is_wp_error($cats) ? [] : $cats as $cat) {
    $chips[] = [
        'label'  => $cat->name,
        'url'    => get_term_link($cat),
        'color'  => function_exists('ygv_get_unified_category_color') ? ygv_get_unified_category_color($cat->term_id) : '#4456A6',
        'count'  => (int) $cat->count,
        'active' => (int) $cat->term_id === (int) $term->term_id,
    ];
}

$stats = [[ygv_archive_num((int) $wp_query->found_posts), 'Kvizova']];
if ($guest_count > 0) {
    $stats[] = [ygv_archive_num($guest_count), 'Bez registracije'];
}

get_header();
?>
<div class="ygv-page ygv-category-page ygv-arch ygv-arch--quiz">
    <?php
    ygv_archive_hero([
        'title'  => single_term_title('', false),
        'desc'   => $desc,
        'color'  => $color,
        'logo'   => get_stylesheet_directory_uri() . '/assets/images/share-logo.png',
        'crumbs' => [['Kvizovi', $archive], [single_term_title('', false), '']],
        'stats'  => $stats,
    ]);
    ygv_archive_toolbar($chips, [], 'Kategorije kvizova');
    ?>
    <section class="ygv-quiz-section ygv-arch-section">
        <div class="ygv-container">
            <?php if (have_posts()): ?>
                <div class="ygv-quiz-grid">
                    <?php while (have_posts()): the_post();
                        ygv_render_quiz_card(get_the_ID(), $user);
                    endwhile; ?>
                </div>
                <?php ygv_archive_pagination(); ?>
            <?php else: ?>
                <?php ygv_archive_empty('Nema kvizova', 'U ovoj kategoriji još nema kvizova.'); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
get_footer();
