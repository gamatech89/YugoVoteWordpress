<?php
/**
 * Showdown Shortcodes — Redesigned UI
 * [yuv_showdown] - Main voting arena
 * [yuv_showdown_archive] - Past showdowns 
 * [yuv_showdown_widget] - Homepage widget
 */

if (!defined('ABSPATH')) exit;

/**
 * [yuv_showdown] — Main Showdown Arena
 * Shows the active showdown voting experience
 */
function yuv_showdown_shortcode($atts) {
    $atts = shortcode_atts(['id' => 0], $atts);
    $manager = new YUV_Showdown_Manager();

    // Load specific showdown by ID if provided (used by single-yuv_showdown.php)
    $showdown = null;
    if (!empty($atts['id'])) {
        $candidate = get_post(intval($atts['id']));
        if ($candidate && $candidate->post_type === 'yuv_showdown') {
            $showdown = $candidate;
        }
    }

    // Fall back to active → latest completed
    if (!$showdown) {
        $showdown = $manager->get_active_showdown();
    }
    if (!$showdown) {
        $showdown = $manager->get_latest_completed();
        if (!$showdown) {
            return '<div class="showdown-wrap"><div class="sd-empty"><div class="sd-empty__icon"><i class="ri-sword-line"></i></div><h3 class="sd-empty__title">Nema aktivnih dvoboja</h3><p class="sd-empty__desc">Trenutno nema aktivnih takmičenja. Navrati ponovo uskoro!</p></div></div>';
        }
    }

    $showdown_id = $showdown->ID;
    $items = $manager->get_items($showdown_id);
    $status = get_post_meta($showdown_id, '_yuv_showdown_status', true);
    
    if (count($items) < 2) {
        return '<div class="showdown-wrap"><div class="sd-empty"><div class="sd-empty__icon"><i class="ri-error-warning-line"></i></div><h3 class="sd-empty__title">Nedovoljno učesnika</h3><p class="sd-empty__desc">Dvoboj nema dovoljno učesnika za početak.</p></div></div>';
    }

    // Lično stanje (da li je glasao, poredak) NE ide u HTML: LiteSpeed kešira stranicu za sve goste.
    // js/showdown.js ga pita AJAX-om i crta rezultate isto za goste i prijavljene.

    ob_start();
    ?>
    <div class="sd-page is-checking"
         id="yuv-showdown-arena"
         data-showdown-id="<?php echo esc_attr($showdown_id); ?>"
         data-showdown-url="<?php echo esc_url(get_permalink($showdown_id)); ?>"
         data-status="<?php echo esc_attr($status); ?>"
         data-items='<?php echo esc_attr(wp_json_encode($items)); ?>'
         >

        <!-- Header (hidden when showing results) -->
        <header class="showdown-header" id="sd-header">
            <div class="showdown-badge">
                <i class="ri-sword-line"></i>
                Može biti samo jedan
            </div>
            <?php $sd_title_tag = is_singular('yuv_showdown') ? 'h1' : 'h2'; // H1 samo na stranici dvoboja (shortcode je i na početnoj i na /showdown/) ?>
            <<?php echo $sd_title_tag; ?> class="showdown-title"><?php echo esc_html($showdown->post_title); ?></<?php echo $sd_title_tag; ?>>
            <?php if ($showdown->post_content): ?>
                <p class="showdown-subtitle"><?php echo esc_html(wp_trim_words($showdown->post_content, 25)); ?></p>
            <?php else: ?>
                <p class="showdown-subtitle">Biraj svog favorita — gubitnik ispada, novi izazivač ulazi u arenu</p>
            <?php endif; ?>
        </header>

        <!-- Bez JS-a arena ne može da radi: poruka umesto prazne arene (css/showdown.css, .sd-fallback) -->
        <div class="sd-fallback" role="status">
            <div class="sd-empty">
                <div class="sd-empty__icon"><i class="ri-error-warning-line" aria-hidden="true"></i></div>
                <p class="sd-empty__title">Dvoboj se nije učitao</p>
                <p class="sd-empty__desc">Osveži stranicu. Ako se ponovi, probaj u drugom pregledaču.</p>
            </div>
        </div>
        <noscript>
            <style>
                .sd-page.is-checking { visibility: visible; }
                .sd-page.is-checking .sd-progress, .sd-page.is-checking .sd-arena, .sd-page.is-checking .sd-hint,
                .sd-page.is-checking .sd-fallback:not(.sd-fallback--nojs) { display: none; }
            </style>
            <div class="sd-fallback sd-fallback--nojs">
                <div class="sd-empty">
                    <div class="sd-empty__icon"><i class="ri-error-warning-line" aria-hidden="true"></i></div>
                    <p class="sd-empty__title">Za dvoboj je potreban JavaScript</p>
                    <p class="sd-empty__desc">Uključi ga u podešavanjima pregledača i osveži stranicu.</p>
                </div>
            </div>
        </noscript>

        <!-- Progress -->
        <div class="sd-progress" id="sd-progress">
            <div class="sd-progress__info">
                <span class="sd-progress__round" id="sd-progress-round">Runda 1 od <?php echo count($items) - 1; ?></span>
                <span class="sd-progress__remaining">Preostalo: <strong id="sd-progress-remaining"><?php echo count($items); ?></strong> učesnika</span>
            </div>
            <div class="sd-progress__bar">
                <div class="sd-progress__fill" id="sd-progress-fill" style="width: 0%"></div>
            </div>
        </div>

        <!-- Arena (two cards side by side) -->
        <div class="sd-arena" id="sd-arena">
            
            <!-- Fighter A -->
            <div class="sd-fighter" id="sd-fighter-a" data-side="left">
                <div class="sd-fighter__img-wrap">
                    <img class="sd-fighter__img" id="sd-fighter-a-img" src="" alt="">
                    <div class="sd-fighter__img-overlay"></div>
                </div>
                <div class="sd-fighter__content">
                    <h2 class="sd-fighter__name" id="sd-fighter-a-name"></h2>
                    <p class="sd-fighter__desc" id="sd-fighter-a-desc"></p>
                    <button class="sd-fighter__pick" data-side="left">
                        <i class="ri-trophy-line"></i>
                        Izaberi
                    </button>
                </div>
            </div>

            <!-- VS -->
            <div class="sd-vs" id="sd-vs">VS</div>

            <!-- Fighter B -->
            <div class="sd-fighter" id="sd-fighter-b" data-side="right">
                <div class="sd-fighter__img-wrap">
                    <img class="sd-fighter__img" id="sd-fighter-b-img" src="" alt="">
                    <div class="sd-fighter__img-overlay"></div>
                </div>
                <div class="sd-fighter__content">
                    <h2 class="sd-fighter__name" id="sd-fighter-b-name"></h2>
                    <p class="sd-fighter__desc" id="sd-fighter-b-desc"></p>
                    <button class="sd-fighter__pick" data-side="right">
                        <i class="ri-trophy-line"></i>
                        Izaberi
                    </button>
                </div>
            </div>

        </div>

        <!-- Hint -->
        <p class="sd-hint" id="sd-hint">
            <i class="ri-cursor-line"></i>
            Klikni na karticu ili dugme da izabereš pobednika
        </p>

    </div><!-- /.sd-page -->

    <!-- Results Screen: puni ga js/showdown.js (renderLeaderboard) posle AJAX provere -->
    <div id="sd-results" class="sd-results-screen"></div>
    <?php
    return ob_get_clean();
}
add_shortcode('yuv_showdown', 'yuv_showdown_shortcode');


/**
 * [yuv_showdown_archive] — Past Showdowns
 */
function yuv_showdown_archive_shortcode($atts) {
    $atts = shortcode_atts(['count' => 20], $atts);

    $manager = new YUV_Showdown_Manager();
    $archive = $manager->get_archive(intval($atts['count']));

    if (empty($archive)) {
        return '<div class="showdown-wrap"><div class="sd-empty"><div class="sd-empty__icon"><i class="ri-archive-line"></i></div><h3 class="sd-empty__title">Nema prethodnih dvoboja</h3><p class="sd-empty__desc">Još uvek nema završenih takmičenja.</p></div></div>';
    }

    $user_id = get_current_user_id();

    ob_start();
    ?>
    <div class="showdown-wrap sd-dark">
        <!-- Archive Header -->
        <header class="showdown-header sd-archive-header">
            <div class="showdown-badge">
                <i class="ri-archive-line"></i>
                Arhiva
            </div>
            <h2 class="showdown-title">Prethodni dvoboji</h2>
        </header>

        <!-- Grid -->
        <div class="sd-archive-grid">
            <?php foreach ($archive as $item): ?>
                <?php // Bedž samo za prijavljene: stranica gosta je u javnom kešu i bila bi ista za sve goste
                $voted = $user_id > 0 && $manager->has_user_played($item['id'], $user_id); ?>
                <article class="sd-archive-card<?php echo $voted ? ' sd-archive-card--voted' : ''; ?>">
                    <div class="sd-archive-card__top">
                        <span class="sd-archive-card__date"><?php echo esc_html($item['date']); ?></span>
                        <?php if ($voted): ?>
                            <span class="sd-archive-card__voted-badge">
                                <i class="ri-check-line"></i> Glasao si
                            </span>
                        <?php endif; ?>
                    </div>
                    <h3 class="sd-archive-card__title"><?php echo esc_html($item['title']); ?></h3>
                    
                    <?php if (!empty($item['top3'])): ?>
                        <div class="sd-archive-podium">
                            <?php 
                            $podium_map = [1 => '2nd', 0 => '1st', 2 => '3rd'];
                            foreach ($podium_map as $idx => $pos):
                                if (!isset($item['top3'][$idx])) continue;
                                $entry = $item['top3'][$idx];
                            ?>
                                <div class="sd-archive-winner sd-archive-winner--<?php echo $pos; ?>">
                                    <div class="sd-archive-winner__avatar-wrap">
                                        <?php if (!empty($entry['image'])): ?>
                                            <img class="sd-archive-winner__avatar" src="<?php echo esc_url($entry['image']); ?>" alt="">
                                        <?php endif; ?>
                                        <span class="sd-archive-winner__badge"><?php echo $idx + 1; ?></span>
                                    </div>
                                    <span class="sd-archive-winner__name"><?php echo esc_html($entry['name']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="sd-archive-card__footer">
                        <a href="<?php echo esc_url(get_permalink($item['id'])); ?>" class="sd-archive-card__play">
                            Pogledaj <i class="ri-arrow-right-s-line"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('yuv_showdown_archive', 'yuv_showdown_archive_shortcode');


/**
 * [yuv_showdown_widget] — Homepage Widget
 */
function yuv_showdown_widget_shortcode($atts) {
    $manager = new YUV_Showdown_Manager();
    
    $showdown = $manager->get_active_showdown();
    $is_active = ($showdown !== null);
    
    if (!$showdown) {
        $showdown = $manager->get_latest_completed();
    }
    
    if (!$showdown) {
        return '';
    }

    $showdown_id = $showdown->ID;
    $items = $manager->get_items($showdown_id);
    $total_players = $manager->get_session_count($showdown_id);
    
    // Gost: neutralno (stranica je u javnom kešu). Prijavljen: stvarno stanje.
    $user_id = get_current_user_id();
    $has_played = $user_id > 0 && $manager->has_user_played($showdown_id, $user_id);

    ob_start();
    ?>
    <div class="sd-widget sd-dark">
        <div class="sd-widget__badge">
            <i class="<?php echo $is_active ? 'ri-fire-line' : 'ri-flag-line'; ?>"></i>
            <?php echo $is_active ? 'Aktivan dvoboj' : 'Poslednji dvoboj'; ?>
        </div>
        <h3 class="sd-widget__title"><?php echo esc_html($showdown->post_title); ?></h3>
        <p class="sd-widget__desc">
            <?php echo count($items); ?> učesnika · <?php echo $total_players; ?> glasača
        </p>
        <?php if ($is_active && !$has_played): ?>
            <a href="<?php echo get_permalink($showdown_id); ?>" class="sd-widget__cta">
                <i class="ri-sword-line"></i>
                Igraj Sada
            </a>
        <?php elseif ($is_active && $has_played): ?>
            <a href="<?php echo get_permalink($showdown_id); ?>" class="sd-widget__cta">
                <i class="ri-bar-chart-2-line"></i>
                Pogledaj Rezultate
            </a>
        <?php else: ?>
            <a href="<?php echo get_permalink($showdown_id); ?>" class="sd-widget__cta">
                <i class="ri-trophy-line"></i>
                Pogledaj Pobednika
            </a>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('yuv_showdown_widget', 'yuv_showdown_widget_shortcode');
