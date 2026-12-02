<?php
/**
 * Showdown Database Schema
 * Creates the showdown_sessions table
 */

if (!defined('ABSPATH'))
    exit;

// v2: kolona guest_token (gost se prepoznaje po kolačiću, ne po IP-u)
// v3: UNIQUE (showdown_id, user_id) — prijavljen glasa jednom i kad dva zahteva stignu istovremeno.
//     Gosti (user_id NULL) nisu obuhvaćeni: MySQL dozvoljava više NULL-ova u UNIQUE ključu.
define('YUV_SHOWDOWN_DB_VERSION', 3);

function yuv_showdown_create_tables()
{
    global $wpdb;

    $table_name = $wpdb->prefix . 'yuv_showdown_sessions';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        showdown_id BIGINT(20) UNSIGNED NOT NULL,
        user_id BIGINT(20) UNSIGNED DEFAULT NULL,
        ip_address VARCHAR(100) NOT NULL DEFAULT '',
        guest_token CHAR(32) NOT NULL DEFAULT '',
        results_json LONGTEXT NOT NULL,
        winner_item_id BIGINT(20) UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY showdown_id (showdown_id),
        KEY user_id (user_id),
        UNIQUE KEY uniq_showdown_user (showdown_id, user_id),
        KEY showdown_ip (showdown_id, ip_address),
        KEY guest_showdown (guest_token, showdown_id)
    ) $charset_collate;";

    // v3: pre UNIQUE ključa uklanjamo duplikate prijavljenih (ostaje najstariji red), inače ALTER pada
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_name)) === $table_name) {
        yuv_showdown_remove_user_duplicates($table_name);
    }

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // dbDelta ne briše indekse: stari običan ključ je sada višak (UNIQUE pokriva iste kolone)
    if (yuv_showdown_has_index($table_name, 'uniq_showdown_user') && yuv_showdown_has_index($table_name, 'showdown_user')) {
        $wpdb->query("ALTER TABLE $table_name DROP INDEX showdown_user");
    }

    // Verziju podižemo tek kad šema stvarno postoji (npr. bez ALTER prava pokušaće ponovo sledeći put)
    $has_column = (bool) $wpdb->get_var("SHOW COLUMNS FROM $table_name LIKE 'guest_token'");
    if ($has_column && yuv_showdown_has_index($table_name, 'uniq_showdown_user')) {
        update_option('yuv_showdown_db_version', YUV_SHOWDOWN_DB_VERSION, true); // autoload: bez upita po zahtevu
    }
}

function yuv_showdown_has_index(string $table, string $index): bool
{
    global $wpdb;
    return (bool) $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM $table WHERE Key_name = %s", $index));
}

/**
 * Briše duple glasove istog prijavljenog korisnika u istom dvoboju; zadržava najstariji (najmanji id).
 * Vraća broj obrisanih redova.
 */
function yuv_showdown_remove_user_duplicates(string $table): int
{
    global $wpdb;
    $deleted = $wpdb->query(
        "DELETE s FROM $table s
         JOIN $table k ON k.showdown_id = s.showdown_id AND k.user_id = s.user_id AND k.id < s.id
         WHERE s.user_id IS NOT NULL"
    );
    return (int) $deleted;
}

// Run on theme switch / activation
add_action('after_switch_theme', 'yuv_showdown_create_tables');

// Also run once if table doesn't exist, or when the schema version changes (v2: guest_token)
add_action('init', function () {
    if ((int) get_option('yuv_showdown_db_version', 1) >= YUV_SHOWDOWN_DB_VERSION) {
        return;
    }
    yuv_showdown_create_tables();
}, 1);