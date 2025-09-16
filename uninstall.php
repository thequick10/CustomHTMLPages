<?php
/**
 * Uninstall Custom HTML Pages Creator
 *
 * This file is called when the plugin is uninstalled via WordPress admin.
 * It removes all plugin data from the database.
 */

// Prevent direct access
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Drop the custom table
global $wpdb;
$table_name = $wpdb->prefix . 'custom_html_pages';
$wpdb->query("DROP TABLE IF EXISTS {$table_name}");

// Flush rewrite rules to clean up custom routes
flush_rewrite_rules();
