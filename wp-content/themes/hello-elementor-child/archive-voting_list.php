<?php
/**
 * /liste/ — sve rang liste (ranije sirova Hello arhiva).
 * Izgled kao stranica potkategorije lista: hero, čipovi glavnih kategorija, kartice sa top 3, straničenje.
 * Redosled i broj po strani: inc/archives/archives.php (pre_get_posts).
 */

if (!defined('ABSPATH')) {
    exit;
}

$copy  = function_exists('ygv_seo_static_copy') ? ygv_seo_static_copy() : [];
$title = $copy['archive_voting_list']['title'] ?? 'Sve rang liste za glasanje';
$desc  = $copy['archive_voting_list']['desc'] ?? '';

global $wp_query;
$total_votes = ygv_archive_meta_sum('voting_list', '_list_vote_score_cache', null, true);

$chips = [];
$cats  = get_terms(['taxonomy' => 'voting_list_category', 'parent' => 0, 'hide_empty' => true, 'orderby' => 'name']);
foreach (is_wp_error($cats) ? [] : $cats as $cat) {
    $link = get_term_link($cat);
    if (is_wp_error($link)) {
        continue;
    }
    $chips[] = [
        'label' => $cat->name,
        'url'   => $link,
        'color' => get_term_meta($cat->term_id, 'category_color', true) ?: '#4456A6',
    ];
}

get_header();
?>
<div class="ygv-page ygv-category-page ygv-arch ygv-arch--lists">
    <?php
    ygv_archive_hero([
        'title'  => $title,
        'desc'   => $desc,
        'color'  => '#4456A6',
        'logo'   => get_stylesheet_directory_uri() . '/assets/images/share-logo.png',
        'crumbs' => [['Liste', '']],
        'stats'  => [
            [ygv_archive_num((int) $wp_query->found_posts), 'Lista'],
            [ygv_archive_num($total_votes), 'Glasova'],
        ],
    ]);
    ygv_archive_toolbar($chips, ['popularne' => 'Najpopularnije', 'najnovije' => 'Najnovije']);
    ?>
    <section class="ygv-lists-section ygv-arch-section">
        <div class="ygv-container">
            <?php if (have_posts()): ?>
                <div class="ygv-child-lists-scroll ygv-arch-grid">
                    <?php while (have_posts()): the_post();
                        ygv_render_list_card(get_the_ID());
                    endwhile; ?>
                </div>
                <?php ygv_archive_pagination(); ?>
            <?php else: ?>
                <?php ygv_archive_empty('Nema lista', 'Liste će uskoro biti dostupne.'); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
get_footer();
