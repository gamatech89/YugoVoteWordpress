<?php
/**
 * /vip-osobe/ — poznate ličnosti i njihove liste (ranije sirova Hello arhiva).
 */

if (!defined('ABSPATH')) {
    exit;
}

$copy  = function_exists('ygv_seo_static_copy') ? ygv_seo_static_copy() : [];
$title = $copy['archive_vip_person']['title'] ?? 'VIP liste poznatih ličnosti';
$desc  = $copy['archive_vip_person']['desc'] ?? '';

global $wp_query;
$vips      = $wp_query->posts;
$all_lists = 0;
$lists_by  = [];
foreach ($vips as $vip) {
    $lists_by[$vip->ID] = function_exists('ygv_get_vip_person_lists') ? ygv_get_vip_person_lists($vip->ID) : [];
    $all_lists += count($lists_by[$vip->ID]);
}

/** Inicijali za avatar bez slike: „Novak Đoković“ → „NĐ“ */
$initials = function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out   = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $out;
};

get_header();
?>
<div class="ygv-page ygv-category-page ygv-arch ygv-arch--vip">
    <?php
    ygv_archive_hero([
        'title'  => $title,
        'desc'   => $desc,
        'color'  => '#FE6555',
        'logo'   => get_stylesheet_directory_uri() . '/assets/images/share-logo.png',
        'crumbs' => [['VIP osobe', '']],
        'stats'  => [
            [ygv_archive_num((int) $wp_query->found_posts), 'VIP osoba'],
            [ygv_archive_num($all_lists), 'Lista'],
        ],
    ]);
    ?>
    <section class="ygv-arch-section">
        <div class="ygv-container">
            <?php if ($vips): ?>
                <div class="ygv-vip-grid">
                    <?php foreach ($vips as $i => $vip):
                        $sub   = (string) get_post_meta($vip->ID, '_vip_subtitle', true);
                        $photo = get_the_post_thumbnail_url($vip->ID, 'medium_large');
                        $bio   = wp_trim_words(wp_strip_all_tags((string) $vip->post_content), 26, '…');
                        $lists = $lists_by[$vip->ID] ?? [];
                        $link  = get_permalink($vip);
                        $tones = ['#4456A6', '#FE6555', '#FAA74A', '#2e9e6b'];
                        ?>
                        <article class="ygv-vip-card" style="--vip-color:<?php echo esc_attr($tones[$i % count($tones)]); ?>;">
                            <a class="ygv-vip-card__avatar" href="<?php echo esc_url($link); ?>" tabindex="-1" aria-hidden="true">
                                <?php if ($photo): ?>
                                    <img src="<?php echo esc_url($photo); ?>" alt="" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <span><?php echo esc_html($initials($vip->post_title)); ?></span>
                                <?php endif; ?>
                            </a>
                            <div class="ygv-vip-card__body">
                                <span class="ygv-vip-card__badge">VIP</span>
                                <h2 class="ygv-vip-card__name"><a href="<?php echo esc_url($link); ?>"><?php echo esc_html(get_the_title($vip)); ?></a></h2>
                                <?php if ($sub !== ''): ?><p class="ygv-vip-card__sub"><?php echo esc_html($sub); ?></p><?php endif; ?>
                                <?php if ($bio !== ''): ?><p class="ygv-vip-card__bio"><?php echo esc_html($bio); ?></p><?php endif; ?>
                                <?php if ($lists): ?>
                                    <ul class="ygv-vip-card__lists">
                                        <?php foreach (array_slice($lists, 0, 3) as $l): ?>
                                            <li><a href="<?php echo esc_url(get_permalink($l)); ?>"><?php echo esc_html(get_the_title($l)); ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                                <a class="ygv-vip-card__cta" href="<?php echo esc_url($link); ?>">
                                    <?php echo $lists ? 'Sve liste (' . count($lists) . ')' : 'Pogledaj profil'; ?>
                                    <span aria-hidden="true">→</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php ygv_archive_pagination(); ?>
            <?php else: ?>
                <?php ygv_archive_empty('Još nema VIP osoba', 'Uskoro stižu liste poznatih ličnosti.'); ?>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php
get_footer();
