<?php
/**
 * /voting-item-category/<kategorija>/ — stavke za glasanje (pesme, glumci, sportisti…), ranije sirova Hello arhiva.
 * Redosled: najviše glasova (podrazumevano) ili po abecedi; inc/archives/archives.php (pre_get_posts).
 */

if (!defined('ABSPATH')) {
    exit;
}

$term   = get_queried_object();
$parent = $term->parent ? get_term($term->parent, 'voting_item_category') : null;
$parent = $parent instanceof WP_Term ? $parent : null;
$desc   = trim((string) $term->description);
if ($desc === '' && function_exists('ygv_seo_manual')) {
    $desc = (string) ygv_seo_manual('term', $term->term_id, 'desc');
}
if ($desc === '' && function_exists('ygv_seo_auto_desc_term')) {
    $desc = (string) ygv_seo_auto_desc_term($term);
}

global $wp_query;
$sort        = ygv_archive_sort(['popularne', 'abeceda']);
$total_votes = ygv_archive_meta_sum('voting_items', '_vote_score_cache', $term);
$offset      = (max(1, (int) get_query_var('paged')) - 1) * (int) $wp_query->get('posts_per_page');

// Čipovi: podkategorije (za glavnu) ili „braća“ + glavna (za podkategoriju)
$group = $parent ?: $term;
$kids  = get_terms(['taxonomy' => 'voting_item_category', 'parent' => $group->term_id, 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC']);
$chips = [];
if (!is_wp_error($kids) && $kids) {
    $chips[] = ['label' => 'Sve: ' . $group->name, 'url' => get_term_link($group), 'active' => !$parent];
    foreach ($kids as $k) {
        $chips[] = ['label' => $k->name, 'url' => get_term_link($k), 'count' => (int) $k->count, 'active' => (int) $k->term_id === (int) $term->term_id];
    }
}

$crumbs = [];
if ($parent) {
    $crumbs[] = [$parent->name, get_term_link($parent)];
}
$crumbs[] = [single_term_title('', false), ''];

get_header();
?>
<div class="ygv-page ygv-category-page ygv-arch ygv-arch--items">
    <?php
    ygv_archive_hero([
        'title'  => single_term_title('', false),
        'desc'   => $desc,
        'color'  => '#4456A6',
        'logo'   => get_stylesheet_directory_uri() . '/assets/images/share-logo.png',
        'crumbs' => $crumbs,
        'stats'  => [
            [ygv_archive_num((int) $wp_query->found_posts), 'Za glasanje'],
            [ygv_archive_num($total_votes), 'Glasova'],
        ],
    ]);
    ygv_archive_toolbar($chips, ['popularne' => 'Najviše glasova', 'abeceda' => 'Po abecedi'], 'Podkategorije');
    ?>
    <section class="ygv-arch-section">
        <div class="ygv-container">
            <?php if (have_posts()): ?>
                <div class="ygv-item-grid">
                    <?php $i = 0; while (have_posts()): the_post();
                        $id    = get_the_ID();
                        $img   = get_the_post_thumbnail_url($id, 'medium');
                        $votes = (int) get_post_meta($id, '_vote_score_cache', true);
                        $name  = get_the_title();
                        $rank  = $offset + (++$i);
                        ?>
                        <a class="ygv-item-card" href="<?php the_permalink(); ?>">
                            <span class="ygv-item-card__media">
                                <?php if ($img): ?>
                                    <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($name); ?>" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span class="ygv-item-card__ph" aria-hidden="true"><?php echo esc_html(mb_strtoupper(mb_substr($name, 0, 1))); ?></span>
                                <?php endif; ?>
                                <?php if ($sort === 'popularne' && $votes > 0): ?>
                                    <span class="ygv-item-card__rank<?php echo $rank <= 3 ? ' ygv-item-card__rank--top' . $rank : ''; ?>">#<?php echo (int) $rank; ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="ygv-item-card__body">
                                <h2 class="ygv-item-card__title"><?php echo esc_html($name); ?></h2>
                                <span class="ygv-item-card__meta"><strong><?php echo esc_html(ygv_archive_num($votes)); ?></strong> glasova</span>
                            </span>
                        </a>
                    <?php endwhile; ?>
                </div>
                <?php ygv_archive_pagination(); ?>
            <?php else: ?>
                <?php ygv_archive_empty('Prazno', 'U ovoj kategoriji još nema stavki za glasanje.'); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
get_footer();
