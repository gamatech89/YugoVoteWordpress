<?php
/**
 * Ispravke sadržaja 2.12.2026 (proverene SELECT-ima na produkciji):
 *  1. Lista 12799 „Najbolja Andrićeva dela“: ukloniti „Tvrđava“ (4258, Selimović) — _voting_items,
 *     red veze 721 i njenih 15 glasova na toj listi; keš poena liste i stavke se preračunava.
 *  2. Stavka 27870 „Blaže Konevski“ → „Blaže Koneski“ (i naslov slike 27871). Slug ostaje (bez 301).
 *  3. Stavka 17101 „Roman o Lodonu“ → „Roman o Londonu“. Slug ostaje.
 * (Luis/Evrovizija na listi 35773 je namerna šala — ne dira se bez odluke vlasnika.)
 *
 * Probno (ništa ne menja):  ssh yugovote 'cd ~/domains/yugovote.com/public_html && wp eval-file -' < scripts/content/fix-2026-12-02.php
 * Primena:                  ssh yugovote 'cd ~/domains/yugovote.com/public_html && wp eval-file - apply' < scripts/content/fix-2026-12-02.php
 * Rezervna kopija (pre primene): ~/backups/content-fix-20261202.json
 */

global $wpdb;
$apply = in_array('apply', (array) ($args ?? []), true);
$p     = $wpdb->prefix;
$ok    = true;
$say   = function (string $m) { echo $m . "\n"; };
$need  = function (bool $cond, string $m) use (&$ok, $say) { $say(($cond ? 'OK    ' : 'STOP  ') . $m); if (!$cond) $ok = false; };

$LIST = 12799; $TVRDJAVA = 4258; $REL = 721;
$KONESKI = 27870; $KONESKI_IMG = 27871; $LONDON = 17101;

// ---------- provere pre izmena ----------
$items = get_post_meta($LIST, '_voting_items', true);
$need(get_the_title($LIST) === 'Najbolja Andrićeva dela', "lista $LIST: " . get_the_title($LIST));
$need(get_the_title($TVRDJAVA) === 'Tvrđava', "stavka $TVRDJAVA: " . get_the_title($TVRDJAVA));
$in_list = is_array($items) && in_array($TVRDJAVA, array_map('intval', $items), true);
$rel = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$p}voting_list_item_relations WHERE id = %d", $REL), ARRAY_A);
$votes = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$p}voting_list_votes WHERE voting_list_id = %d AND voting_item_id = %d", $LIST, $TVRDJAVA), ARRAY_A);
$say("      Tvrđava na listi: " . ($in_list ? 'da' : 'ne (već uklonjena)') . ", red veze 721: " . ($rel ? 'postoji' : 'nema') . ', glasova: ' . count($votes));
if ($rel) {
    $need((int) $rel['voting_list_id'] === $LIST && (int) $rel['voting_item_id'] === $TVRDJAVA, 'red veze 721 je baš lista 12799 + Tvrđava');
}
$t1 = get_the_title($KONESKI);
$need(in_array($t1, ['Blaže Konevski', 'Blaže Koneski'], true), "stavka $KONESKI: $t1");
$t2 = get_the_title($LONDON);
$need(in_array($t2, ['Roman o Lodonu', 'Roman o Londonu'], true), "stavka $LONDON: $t2");
$need(get_post_type($KONESKI) === 'voting_items' && get_post_type($LONDON) === 'voting_items', 'tipovi stavki');

if (!$ok) { $say("\nProvere nisu prošle — ništa nije promenjeno."); return; }
if (!$apply) { $say("\nProbni rad: ništa nije promenjeno. Za primenu dodaj argument apply."); return; }

// ---------- rezervna kopija ----------
$backup = [
    'time'          => current_time('mysql'),
    'list_items'    => $items,
    'list_cache'    => get_post_meta($LIST, '_list_vote_score_cache', true),
    'relation_721'  => $rel,
    'votes'         => $votes,
    'item_4258'     => ['score' => get_post_meta($TVRDJAVA, '_vote_score_cache', true), 'count' => get_post_meta($TVRDJAVA, '_vote_count_cache', true)],
    'titles'        => [$KONESKI => $t1, $KONESKI_IMG => get_the_title($KONESKI_IMG), $LONDON => $t2],
];
$dir = rtrim((string) getenv('HOME'), '/') . '/backups';
if (!is_dir($dir)) mkdir($dir, 0700, true);
$file = $dir . '/content-fix-20261202.json';
if (file_exists($file)) $file = $dir . '/content-fix-20261202-' . time() . '.json';
if (file_put_contents($file, wp_json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) { $say('STOP  rezervna kopija nije zapisana'); return; }
$say("OK    rezervna kopija: $file");

// ---------- 1. Tvrđava sa Andrićeve liste ----------
if ($in_list) {
    $new = array_values(array_filter($items, fn($id) => (int) $id !== $TVRDJAVA));
    update_post_meta($LIST, '_voting_items', $new);
    $say('OK    _voting_items: ' . count($items) . ' → ' . count($new));
}
if ($rel) {
    $wpdb->delete("{$p}voting_list_item_relations", ['id' => $REL], ['%d']);
    $say('OK    obrisan red veze 721');
}
if ($votes) {
    $n = $wpdb->query($wpdb->prepare("DELETE FROM {$p}voting_list_votes WHERE voting_list_id = %d AND voting_item_id = %d", $LIST, $TVRDJAVA));
    $say("OK    obrisano glasova: $n");
}
if (function_exists('ygv_invalidate_list_score_cache')) ygv_invalidate_list_score_cache($LIST); else delete_post_meta($LIST, '_list_vote_score_cache');
if (function_exists('get_total_score_for_voting_list')) $say('OK    novi zbir liste: ' . get_total_score_for_voting_list($LIST));
if (function_exists('update_vote_score_cache')) { update_vote_score_cache($TVRDJAVA); $say('OK    keš stavke Tvrđava preračunat: ' . get_post_meta($TVRDJAVA, '_vote_score_cache', true)); }

// ---------- 2. i 3. naslovi ----------
foreach ([[$KONESKI, 'Blaže Koneski'], [$KONESKI_IMG, 'Blaže Koneski'], [$LONDON, 'Roman o Londonu']] as [$id, $title]) {
    if (get_the_title($id) !== $title) {
        $r = wp_update_post(['ID' => $id, 'post_title' => $title], true);
        $say(is_wp_error($r) ? "STOP  $id: " . $r->get_error_message() : "OK    $id → $title (slug: " . get_post_field('post_name', $id) . ')');
    } else {
        $say("OK    $id već ima naslov $title");
    }
}
foreach ([$LIST, $KONESKI, $LONDON] as $id) clean_post_cache($id);
$say("\nGotovo. Posle ovoga: wp litespeed-purge all");
