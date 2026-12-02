<?php
/**
 * Deljenje rezultata kviza.
 *
 * Link `/quiz/<slug>/?rezultat=8-10` je obična stranica kviza; u četu se prikazuje generisana
 * kartica rezultata (og:image), a posetilac iznad dugmeta vidi „Izazov: 8/10“.
 * Canonical ostaje čista stranica kviza (core), pa Google ne vidi duplikate.
 *
 * Spec: docs/superpowers/specs/2026-12-02-kviz-deljenje-design.md
 */

if (!defined('ABSPATH')) {
    exit;
}

// Podići kad se promeni izgled kartice: sve kartice se crtaju ponovo pri sledećem prikazu.
const YGV_SHARE_CARD_VERSION = 1;
const YGV_SHARE_PARAM        = 'rezultat';
const YGV_SHARE_COUNT_META   = '_ygv_share_count';
const YGV_SHARE_KEEP_OLD     = 8 * DAY_IN_SECONDS; // duže od javnog keša (7 dana)

/* -------------------------------------------------------------------------
 * Rezultat iz linka
 * ---------------------------------------------------------------------- */

/**
 * Koliko pitanja kviz zaista daje (isto pravilo kao GET /quiz/{id}: podrazumevano 3).
 * Ručni kviz: ne više od broja izabranih pitanja.
 */
function ygv_quiz_share_total(int $quiz_id): int {
    $num  = (int) (get_post_meta($quiz_id, '_num_questions', true) ?: 3);
    $type = get_post_meta($quiz_id, '_quiz_type', true) ?: 'automatic';
    if ($type === 'manual') {
        $sel = get_post_meta($quiz_id, '_quiz_questions', true) ?: [];
        if (is_string($sel)) {
            $sel = json_decode($sel, true) ?: [];
        }
        $num = min($num, count((array) $sel));
    }
    return max(0, $num);
}

/**
 * Proverava „8-10“ za dati kviz. Ručni kviz: ukupno tačno koliko kviz daje.
 * Automatski (skup pitanja se menja): ukupno 1..koliko kviz daje. Vraća null za sve ostalo.
 *
 * @return array{score:int,total:int}|null
 */
function ygv_quiz_share_parse(int $quiz_id, $raw): ?array {
    if (!is_string($raw) || !preg_match('/^(\d{1,2})-(\d{1,2})$/', $raw, $m)) {
        return null;
    }
    $score = (int) $m[1];
    $total = (int) $m[2];
    $max   = ygv_quiz_share_total($quiz_id);
    $manual = (get_post_meta($quiz_id, '_quiz_type', true) ?: 'automatic') === 'manual';

    if ($max < 1 || $total < 1 || $score > $total) {
        return null;
    }
    if ($manual ? $total !== $max : $total > $max) {
        return null;
    }
    return ['score' => $score, 'total' => $total];
}

/**
 * Rezultat iz trenutnog zahteva — samo na stranici objavljenog kviza.
 *
 * @return array{quiz_id:int,score:int,total:int}|null
 */
function ygv_quiz_share_request(): ?array {
    if (!isset($_GET[YGV_SHARE_PARAM]) || !is_singular('quiz')) {
        return null;
    }
    $quiz_id = (int) get_queried_object_id();
    if ($quiz_id <= 0 || get_post_status($quiz_id) !== 'publish') {
        return null;
    }
    $r = ygv_quiz_share_parse($quiz_id, wp_unslash($_GET[YGV_SHARE_PARAM]));
    return $r ? ['quiz_id' => $quiz_id] + $r : null;
}

function ygv_quiz_share_url(int $quiz_id, int $score, int $total): string {
    return add_query_arg(YGV_SHARE_PARAM, $score . '-' . $total, get_permalink($quiz_id));
}

/** „Možeš li bolje?“, a za sve tačno „Možeš li i ti?“. */
function ygv_quiz_share_challenge(int $score, int $total): string {
    return $score >= $total ? 'Možeš li i ti?' : 'Možeš li bolje?';
}

/* -------------------------------------------------------------------------
 * Kartica (1200×630 JPEG u uploads/ygv-share/)
 * ---------------------------------------------------------------------- */

/**
 * Podaci od kojih zavisi izgled kartice; heš ovih podataka je deo imena fajla.
 */
function ygv_quiz_share_card_data(int $quiz_id, int $score, int $total): array {
    $terms = get_the_terms($quiz_id, 'quiz_category');
    $cat   = ($terms && !is_wp_error($terms)) ? $terms[0]->name : '';
    $color = function_exists('ygv_get_quiz_category_color') ? ygv_get_quiz_category_color($quiz_id, '#4456A6') : '#4456A6';
    $thumb = (int) get_post_thumbnail_id($quiz_id);

    return [
        'score'     => $score,
        'total'     => $total,
        'title'     => function_exists('ygv_landing_title') ? ygv_landing_title($quiz_id) : get_the_title($quiz_id),
        'category'  => $cat,
        'color'     => $color,
        'thumb_id'  => $thumb,
        'challenge' => ygv_quiz_share_challenge($score, $total),
    ];
}

function ygv_quiz_share_dir(): array {
    $up = wp_upload_dir(null, false);
    return [
        'path' => trailingslashit($up['basedir']) . 'ygv-share',
        'url'  => trailingslashit($up['baseurl']) . 'ygv-share',
    ];
}

/**
 * Kartica rezultata; crta se pri prvom pozivu i posle čuva. Null ako crtanje ne uspe.
 *
 * @return array{url:string,width:int,height:int,path:string}|null
 */
function ygv_quiz_share_image(int $quiz_id, int $score, int $total): ?array {
    $data = ygv_quiz_share_card_data($quiz_id, $score, $total);
    return ygv_share_cached_card("quiz-{$quiz_id}-{$score}-{$total}", $data, function () use ($data) {
        return ygv_quiz_share_thumb_path($data['thumb_id']);
    });
}

/**
 * Kartica za deljenje (kviz, lista): crta se pri prvom pozivu i posle čuva u uploads/ygv-share/.
 * Ime: <base>-<heš>.jpg; heš = verzija izgleda + podaci kartice, pa promena naslova/slike/boje pravi novu.
 *
 * @param callable():string $image_path putanja slike za levi panel (zove se samo kad se crta)
 * @return array{url:string,width:int,height:int,path:string}|null
 */
function ygv_share_cached_card(string $base, array $data, callable $image_path): ?array {
    $hash = substr(md5(YGV_SHARE_CARD_VERSION . '|' . wp_json_encode($data)), 0, 10);
    $dir  = ygv_quiz_share_dir();
    $file = "{$base}-{$hash}.jpg";
    $path = $dir['path'] . '/' . $file;

    if (!file_exists($path)) {
        if (!wp_mkdir_p($dir['path'])) {
            return null;
        }
        if (!file_exists($dir['path'] . '/index.php')) {
            @file_put_contents($dir['path'] . '/index.php', "<?php // Silence is golden.\n");
        }
        $data['image_path'] = (string) $image_path();
        $tmp = $path . '.' . wp_generate_password(6, false) . '.tmp';
        if (!ygv_share_card_render($data, $tmp)) {
            @unlink($tmp);
            return null;
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return null;
        }
        // Stare verzije iste kombinacije (promenjen naslov, slika, boja ili izgled) brišemo tek kad
        // istekne javni keš (LiteSpeed 7 dana): keširana stranica još može da pokazuje na staru karticu,
        // npr. posle promene boje kategorije, koja ne čisti keš stranica kvizova.
        foreach ((array) glob($dir['path'] . '/' . $base . '-*.jpg') as $old) {
            if ($old !== $path && @filemtime($old) < time() - YGV_SHARE_KEEP_OLD) {
                @unlink($old);
            }
        }
    }

    // home/siteurl u bazi su http; WP slike priloga prebacuje na https (set_url_scheme), wp_upload_dir ne —
    // bez ovoga og:image ide preko 301, a Viber/WhatsApp ne moraju da prate preusmerenje.
    return ['url' => set_url_scheme($dir['url'] . '/' . $file), 'width' => 1200, 'height' => 630, 'path' => $path];
}

/** Putanja do „large“ verzije slike kviza (manje memorije od originala), inače original. */
function ygv_quiz_share_thumb_path(int $thumb_id): string {
    if ($thumb_id <= 0) {
        return '';
    }
    $large = image_get_intermediate_size($thumb_id, 'large');
    if ($large && !empty($large['path'])) {
        $p = trailingslashit(wp_upload_dir(null, false)['basedir']) . $large['path'];
        if (is_readable($p)) {
            return $p;
        }
    }
    $full = get_attached_file($thumb_id);
    return ($full && is_readable($full)) ? $full : '';
}

/* ---------- crtanje (GD) ---------- */

/** '#4456A6' / '4456a6' / '#fff' → [r,g,b]; sve ostalo → teget. */
function ygv_share_rgb(string $hex): array {
    $h = ltrim(trim($hex), '#');
    if (preg_match('/^[0-9a-f]{3}$/i', $h)) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (!preg_match('/^[0-9a-f]{6}$/i', $h)) {
        return [0x44, 0x56, 0xA6];
    }
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
}

/** Da li je boja svetla (tamni tekst na njoj). */
function ygv_share_is_light(array $rgb): bool {
    $lin = array_map(function ($c) {
        $c /= 255;
        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }, $rgb);
    $lum = 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    return $lum > 0.36;
}

/**
 * Crta karticu u $dest (JPEG). Crta se na 2× pa smanjuje — glatke ivice krugova i zaobljenja.
 */
function ygv_share_card_render(array $d, string $dest): bool {
    if (!function_exists('imagettftext') || !function_exists('imagecreatetruecolor')) {
        return false;
    }
    $fonts = get_stylesheet_directory() . '/assets/fonts/';
    $BOLD  = $fonts . 'Oswald-Bold.ttf';
    $MED   = $fonts . 'Oswald-Medium.ttf';
    if (!is_readable($BOLD) || !is_readable($MED)) {
        return false;
    }

    $S = 2;
    $W = 1200; $H = 630;
    $im = imagecreatetruecolor($W * $S, $H * $S);
    if (!$im) {
        return false;
    }
    imagealphablending($im, true);

    $col = function (array $rgb, int $alpha = 0) use ($im) {
        return imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], $alpha);
    };
    $CREAM  = [0xFF, 0xF9, 0xF0];
    $NAVY   = [0x44, 0x56, 0xA6];
    $NAVY_L = [0xA9, 0xB2, 0xDC];
    $CORAL  = [0xFE, 0x65, 0x55];
    $YELLOW = [0xFF, 0xCB, 0x05];
    $ORANGE = [0xFA, 0xA7, 0x4A];
    $WHITE  = [0xFF, 0xFF, 0xFF];
    $CAT    = ygv_share_rgb((string) $d['color']);

    // px na kartici → GD tačke (GD računa 96 dpi), već pomnoženo sa $S
    $pt = function (float $px) use ($S) {
        return $px * $S * 0.75;
    };
    $text_w = function (string $font, float $px, string $txt) use ($pt) {
        $b = imagettfbbox($pt($px), 0, $font, $txt);
        return $b ? ($b[2] - $b[0]) : 0;
    };
    // Tekst sa razmakom između slova (za kratke natpise velikim slovima)
    $spaced = function (int $x, int $y, string $font, float $px, array $rgb, string $txt, float $gap) use ($im, $pt, $col, $S, $text_w) {
        foreach (preg_split('//u', $txt, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            imagettftext($im, $pt($px), 0, $x, $y, $col($rgb), $font, $ch);
            $x += $text_w($font, $px, $ch) + (int) round($gap * $S);
        }
        return $x;
    };
    $spaced_w = function (string $font, float $px, string $txt, float $gap) use ($text_w, $S) {
        $w = 0;
        $chars = preg_split('//u', $txt, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($chars as $ch) {
            $w += $text_w($font, $px, $ch) + (int) round($gap * $S);
        }
        return $w - (int) round($gap * $S);
    };
    $rounded = function (int $x1, int $y1, int $x2, int $y2, int $r, array $rgb) use ($im, $col) {
        $c = $col($rgb);
        $r = min($r, (int) floor(($x2 - $x1) / 2), (int) floor(($y2 - $y1) / 2));
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $c);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $c);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $c);
        }
    };

    // Pozadina + traka u bojama logoa
    imagefilledrectangle($im, 0, 0, $W * $S, $H * $S, $col($CREAM));
    $band = 22 * $S;
    foreach ([$NAVY, $CORAL, $YELLOW, $ORANGE] as $i => $c) {
        imagefilledrectangle($im, (int) ($i * $W * $S / 4), $H * $S - $band, (int) (($i + 1) * $W * $S / 4), $H * $S, $col($c));
    }

    // ---------- levo: slika kviza ----------
    $px1 = 48 * $S; $py1 = 48 * $S; $pw = 456 * $S; $ph = 512 * $S;
    $pr  = 28 * $S;
    $src = null;
    if (!empty($d['image_path'])) {
        $bytes = @file_get_contents($d['image_path']);
        $src   = $bytes !== false ? @imagecreatefromstring($bytes) : null;
    }
    $has_img = (bool) $src;
    if ($src) {
        $sw = imagesx($src); $sh = imagesy($src);
        $scale = max($pw / $sw, $ph / $sh);
        $cw = (int) round($pw / $scale); $ch = (int) round($ph / $scale);
        $cx = (int) max(0, ($sw - $cw) / 2); $cy = (int) max(0, ($sh - $ch) / 2);
        imagecopyresampled($im, $src, $px1, $py1, $cx, $cy, $pw, $ph, $cw, $ch);
        imagedestroy($src);
    } else {
        // Bez slike: boja kategorije i logo u sredini
        imagefilledrectangle($im, $px1, $py1, $px1 + $pw - 1, $py1 + $ph - 1, $col($CAT));
        $logo = @imagecreatefrompng(get_stylesheet_directory() . '/assets/images/share-logo.png');
        if ($logo) {
            $lw = 230 * $S; $lh = (int) round($lw * imagesy($logo) / imagesx($logo));
            imagecopyresampled($im, $logo, $px1 + (int) (($pw - $lw) / 2), $py1 + (int) (($ph - $lh) / 2), 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }
    }
    // Zaobljeni uglovi: piksele van luka bojimo pozadinom
    $bg = $col($CREAM);
    foreach ([[$px1, $py1, 1, 1], [$px1 + $pw - 1, $py1, -1, 1], [$px1, $py1 + $ph - 1, 1, -1], [$px1 + $pw - 1, $py1 + $ph - 1, -1, -1]] as [$ox, $oy, $dx, $dy]) {
        for ($i = 0; $i < $pr; $i++) {
            for ($j = 0; $j < $pr; $j++) {
                $ddx = $pr - $i - 0.5; $ddy = $pr - $j - 0.5;
                if ($ddx * $ddx + $ddy * $ddy > $pr * $pr) {
                    imagesetpixel($im, $ox + $dx * $i, $oy + $dy * $j, $bg);
                }
            }
        }
    }
    // Oznaka kategorije na slici
    if ($d['category'] !== '') {
        $label = mb_strtoupper($d['category'], 'UTF-8');
        $lpx   = 22;
        $lw    = $spaced_w($BOLD, $lpx, $label, 1.5);
        $lx1   = $px1 + 22 * $S; $ly1 = $py1 + 22 * $S;
        $lx2   = $lx1 + $lw + 36 * $S; $ly2 = $ly1 + 44 * $S;
        // Na slici: oznaka u boji kategorije. Bez slike je pozadina već te boje, pa bela oznaka.
        $pill = $has_img ? $CAT : $WHITE;
        $ink  = ($has_img && !ygv_share_is_light($CAT)) ? $WHITE : [0x1E, 0x2A, 0x5E];
        $rounded($lx1, $ly1, $lx2, $ly2, 22 * $S, $pill);
        $spaced($lx1 + 18 * $S, $ly1 + 32 * $S, $BOLD, $lpx, $ink, $label, 1.5);
    }

    // ---------- desno ----------
    $x  = 556 * $S;
    $mw = (1200 - 556 - 56) * $S;

    // Logo + YugoVote
    $logo = @imagecreatefrompng(get_stylesheet_directory() . '/assets/images/share-logo.png');
    if ($logo) {
        $lw = 58 * $S; $lh = (int) round($lw * imagesy($logo) / imagesx($logo));
        imagecopyresampled($im, $logo, $x, 46 * $S, 0, 0, $lw, $lh, imagesx($logo), imagesy($logo));
        imagedestroy($logo);
    }
    imagettftext($im, $pt(46), 0, $x + 72 * $S, 96 * $S, $col($NAVY), $BOLD, 'YugoVote');

    // Tekst u najviše $max redova: prvi font koji staje, inače poslednji sa „…“
    $fit = function (string $text, string $font, array $sizes, int $max) use ($text_w, $mw): array {
        $lines = [];
        foreach ($sizes as $size) {
            $lines = ygv_share_wrap($text, function ($s) use ($text_w, $font, $size) { return $text_w($font, $size, $s); }, $mw);
            if (count($lines) <= $max) {
                return [$lines, $size];
            }
        }
        $lines = array_slice($lines, 0, $max);
        $last  = $lines[$max - 1];
        while ($last !== '' && $text_w($font, $size, $last . '…') > $mw) {
            $last = rtrim(mb_substr($last, 0, -1, 'UTF-8'));
        }
        $lines[$max - 1] = rtrim($last, " ,;:–-") . '…';
        return [$lines, $size];
    };

    if (($d['kind'] ?? 'quiz') === 'pick') {
        // Lista: MOJ BROJ 1 / ime stavke (krupno) / na listi „…“ — centrirano između loga i dugmeta.
        // Oswald: verzal ≈ 0.78 em, mala slova sa x-visinom ≈ 0.8 em reda.
        [$names, $npx] = $fit(trim((string) $d['name']), $BOLD, [96, 84, 72, 62], 2);
        [$subs, $spx]  = $fit('na listi „' . trim((string) $d['title']) . '“', $MED, [36, 32, 30], 2);
        $name_step = (int) round($npx * 1.1);
        $sub_step  = (int) round($spx * 1.3);
        $block = 20 + 30 + (int) round($npx * 0.78) + (count($names) - 1) * $name_step + 30 + (int) round($spx * 0.8) + (count($subs) - 1) * $sub_step;
        $top     = 120 + (int) max(0, (350 - $block) / 2);
        $label_y = $top + 20;
        $y       = $label_y + 30 + (int) round($npx * 0.78);
        $spaced($x + 2 * $S, $label_y * $S, $MED, 26, $CORAL, (string) ($d['label'] ?? 'MOJ BROJ 1'), 4);
        foreach ($names as $line) {
            imagettftext($im, $pt($npx), 0, $x - 2 * $S, $y * $S, $col($NAVY), $BOLD, $line);
            $y += $name_step;
        }
        $y += 30 - $name_step + (int) round($spx * 0.8);
        foreach ($subs as $line) {
            imagettftext($im, $pt($spx), 0, $x, $y * $S, $col([0x5B, 0x67, 0x9E]), $MED, $line);
            $y += $sub_step;
        }
    } else {
        // Naslov kviza: do 2 reda, manji font ako ne staje, pa „…“
        $title = trim((string) $d['title']);
        $lines = [];
        foreach ([42, 38, 34] as $tpx) {
            $lines = ygv_share_wrap($title, function ($s) use ($text_w, $MED, $tpx) { return $text_w($MED, $tpx, $s); }, $mw);
            if (count($lines) <= 2) {
                break;
            }
        }
        if (count($lines) > 2) {
            $lines = array_slice($lines, 0, 2);
            $last  = $lines[1];
            while ($last !== '' && $text_w($MED, $tpx, $last . '…') > $mw) {
                $last = rtrim(mb_substr($last, 0, -1, 'UTF-8'));
            }
            $lines[1] = rtrim($last, " ,;:–-") . '…';
        }

        // Srednji blok (natpis, rezultat, naslov) centriran između loga (y 120) i dugmeta (y 470).
        // Visine su izmerene za Oswald: verzal 26px ≈ 20, cifre 196px ≈ 153, red naslova ≈ 0.8 em.
        $line_step = (int) round($tpx * 1.28);
        $block = 20 + 26 + 153 + 34 + (int) round($tpx * 0.8) + (count($lines) - 1) * $line_step;
        $top   = 120 + (int) max(0, (350 - $block) / 2);
        $label_y = $top + 20;
        $score_y = $label_y + 26 + 153;
        $title_y = $score_y + 34 + (int) round($tpx * 0.8);

        // MOJ REZULTAT
        $spaced($x + 2 * $S, $label_y * $S, $MED, 26, $CORAL, 'MOJ REZULTAT', 4);

        // 8/10
        $score = (string) (int) $d['score'];
        $total = '/' . (int) $d['total'];
        imagettftext($im, $pt(196), 0, $x - 4 * $S, $score_y * $S, $col($NAVY), $BOLD, $score);
        $sw = $text_w($BOLD, 196, $score);
        imagettftext($im, $pt(112), 0, $x - 4 * $S + $sw + 10 * $S, $score_y * $S, $col($NAVY_L), $BOLD, $total);

        foreach ($lines as $line) {
            imagettftext($im, $pt($tpx), 0, $x, $title_y * $S, $col($NAVY), $MED, $line);
            $title_y += $line_step;
        }
    }

    // Dugme „Možeš li bolje?“ — dno poravnato sa slikom
    $cta = mb_strtoupper((string) $d['challenge'], 'UTF-8');
    $cpx = 30;
    $cw  = $spaced_w($BOLD, $cpx, $cta, 1.5);
    $by2 = $py1 + $ph; $by1 = $by2 - 64 * $S;
    $rounded($x, $by1, $x + $cw + 64 * $S, $by2, 32 * $S, $CORAL);
    $spaced($x + 32 * $S, $by1 + 44 * $S, $BOLD, $cpx, $WHITE, $cta, 1.5);

    // Smanjenje na 1200×630
    $out = imagecreatetruecolor($W, $H);
    imagecopyresampled($out, $im, 0, 0, 0, 0, $W, $H, $W * $S, $H * $S);
    imagedestroy($im);
    imageinterlace($out, true);
    $ok = imagejpeg($out, $dest, 86);
    imagedestroy($out);
    return $ok && filesize($dest) > 0;
}

/**
 * Deli tekst na redove do $max širine (reči se ne seku, osim reči duže od reda).
 *
 * @param callable(string):int $width
 * @return list<string>
 */
function ygv_share_wrap(string $text, callable $width, int $max): array {
    $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
    $lines = [];
    $cur   = '';
    foreach ($words as $w) {
        $try = $cur === '' ? $w : $cur . ' ' . $w;
        if ($cur !== '' && $width($try) > $max) {
            $lines[] = $cur;
            $cur = $w;
        } else {
            $cur = $try;
        }
    }
    if ($cur !== '') {
        $lines[] = $cur;
    }
    return $lines;
}

/* -------------------------------------------------------------------------
 * <head>: naslov, opis, slika i og:url za link sa rezultatom
 * ---------------------------------------------------------------------- */

add_filter('ygv_seo_context', function (array $ctx): array {
    $r = ygv_quiz_share_request();
    if (!$r) {
        return $ctx;
    }
    $quiz_id = $r['quiz_id'];
    $title   = function_exists('ygv_landing_title') ? ygv_landing_title($quiz_id) : get_the_title($quiz_id);
    $guest   = get_post_meta($quiz_id, '_allow_guest_play', true) === '1';

    $ctx['title'] = 'Moj rezultat: ' . $r['score'] . '/' . $r['total'] . ' na kvizu „' . $title . '“' . YGV_SEO_SUFFIX;
    $ctx['desc']  = ygv_quiz_share_challenge($r['score'], $r['total'])
        . ($guest ? ' Igraj odmah, bez registracije, i uporedi rezultat.' : ' Odigraj kviz na YugoVote-u i uporedi rezultat.');
    $ctx['og_url'] = ygv_quiz_share_url($quiz_id, $r['score'], $r['total']);

    $img = ygv_quiz_share_image($quiz_id, $r['score'], $r['total']);
    if ($img) {
        unset($img['path']);
        $ctx['image'] = $img;
    }
    return $ctx;
});

/* -------------------------------------------------------------------------
 * Brojač deljenja: POST /yugovote/v1/quiz/{id}/share
 * ---------------------------------------------------------------------- */

function ygv_quiz_share_count(int $quiz_id): int {
    return (int) get_post_meta($quiz_id, YGV_SHARE_COUNT_META, true);
}

add_action('rest_api_init', function () {
    register_rest_route('yugovote/v1', '/quiz/(?P<id>\d+)/share', [
        'methods'             => 'POST',
        'permission_callback' => '__return_true', // gosti dele najviše; zloupotreba samo naduvava broj
        'callback'            => function (WP_REST_Request $req) {
            $id = (int) $req['id'];
            if (get_post_type($id) !== 'quiz' || get_post_status($id) !== 'publish') {
                return new WP_Error('invalid_quiz', 'Kviz ne postoji.', ['status' => 404]);
            }
            $n = ygv_bump_post_counter($id, YGV_SHARE_COUNT_META);
            return rest_ensure_response(['shares' => $n]);
        },
    ]);
});

/* -------------------------------------------------------------------------
 * Admin: kolona „Deljenja“ u listi kvizova
 * ---------------------------------------------------------------------- */

add_filter('manage_quiz_posts_columns', function (array $cols): array {
    $cols['ygv_shares'] = 'Deljenja';
    return $cols;
});

add_action('manage_quiz_posts_custom_column', function ($col, $post_id) {
    if ($col === 'ygv_shares') {
        echo (int) ygv_quiz_share_count((int) $post_id);
    }
}, 10, 2);
