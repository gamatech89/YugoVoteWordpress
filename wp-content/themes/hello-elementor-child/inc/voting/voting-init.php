<?php
/**
 * Voting Feature Initializer
 *
 * Loads all necessary files for the voting functionality.
 *
 * @package HelloElementorChild
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit();
}

// Define the base path for the voting includes for cleaner require_once statements
$voting_inc_path = get_stylesheet_directory() . '/inc/voting/';

// Load Custom Post Types
// Note: Old user_levels CPT removed - replaced by configurable Level Settings in admin
// require_once $voting_inc_path . 'cpts/cpt-user-level.php';
require_once $voting_inc_path . 'cpts/cpt-voting-list.php';
require_once $voting_inc_path . 'cpts/cpt-voting-list-items.php';
require_once $voting_inc_path . 'cpts/cpt-vip-person.php';

// Load Taxonomies
require_once $voting_inc_path . 'cpts/taxonomy-voting-list-category.php';
require_once $voting_inc_path . 'cpts/taxonomy-voting-item-category.php';

// Load Meta Boxes
// Note: Old user_level_meta removed - replaced by configurable Level Settings in admin  
// require_once $voting_inc_path . 'meta/user-level-meta.php';
require_once $voting_inc_path . 'meta/voting-list-meta.php';
require_once $voting_inc_path . 'meta/voting-list-items-meta.php';
require_once $voting_inc_path . 'meta/voting-list-taxonomy-meta.php';
require_once $voting_inc_path . 'meta/vip-person-meta.php';

// Load Shortcodes
require_once $voting_inc_path . 'voting-shortcodes.php';

// Load Hooks
require_once $voting_inc_path . 'voting-hooks.php';

// Load API Endpoints
require_once $voting_inc_path . 'api/voting-endpoints.php';

// Load Admin (columns, filters, quick edit)
if (file_exists($voting_inc_path . 'admin/voting-columns.php')) {
    require_once $voting_inc_path . 'admin/voting-columns.php';
}

// Load Helper Functions & Scripts specific to Voting
// (Your main init.php listed db-schema.php and voting-scripts.php here.
// If you have a general voting helpers.php, include it too.)
if (file_exists($voting_inc_path . 'helpers.php')) { // Optional general helpers file
    require_once $voting_inc_path . 'helpers.php';
}

if (file_exists($voting_inc_path . 'voting-scripts.php')) { // For enqueuing voting-specific scripts/styles
    require_once $voting_inc_path . 'voting-scripts.php';
}

// Load Frontend List Submission
require_once $voting_inc_path . 'frontend-submit.php';

// Deljenje liste: ?glas=, kartica „Moj broj 1“, brojač
require_once $voting_inc_path . 'list-share.php';

// Load Showdown Module (deathmatch voting — replaced legacy Tournament)
if (file_exists($voting_inc_path . 'showdown/showdown-init.php')) {
    require_once $voting_inc_path . 'showdown/showdown-init.php';
}

// Load admin tools (backfill pivot, etc.)
if (is_admin() && file_exists($voting_inc_path . 'tools/backfill-pivot.php')) {
    require_once $voting_inc_path . 'tools/backfill-pivot.php';
}



?>