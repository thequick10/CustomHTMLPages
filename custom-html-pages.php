<?php
/**
 * Plugin Name: Custom Pages For Meta Refresh
 * Plugin URI: https://github.com/rupeshkmrshah
 * Description: Allows users to create and edit custom HTML pages with frontend interface and admin dashboard integration
 * Version: 1.1.0
 * Author: Rupesh Shah
 * Author URI: https://github.com/rupeshkmrshah
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: custom-html-pages
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Requires WP: 5.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class CustomHtmlPagesPlugin {
    
    private $table_name;
    
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'custom_html_pages';
        
        // Hook into WordPress
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_save_html_page', array($this, 'save_html_page'));
        add_action('wp_ajax_nopriv_save_html_page', array($this, 'save_html_page'));
        add_action('wp_ajax_load_html_page', array($this, 'load_html_page'));
        add_action('wp_ajax_nopriv_load_html_page', array($this, 'load_html_page'));
        add_action('wp_ajax_delete_html_page', array($this, 'delete_html_page'));
        add_action('wp_ajax_nopriv_delete_html_page', array($this, 'delete_html_page'));
        add_action('wp_ajax_get_user_pages', array($this, 'get_user_pages'));
        add_action('wp_ajax_nopriv_get_user_pages', array($this, 'get_user_pages'));
        add_action('template_redirect', array($this, 'serve_custom_page'));
        
        // Activation hook
        register_activation_hook(__FILE__, array($this, 'create_table'));
        
        // Add shortcode for frontend interface
        add_shortcode('html_page_editor', array($this, 'render_frontend_interface'));

        // Add admin enqueue scripts
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));

        // Add custom rewrite rules
        add_action('init', array($this, 'add_rewrite_rules'));
        add_filter('query_vars', array($this, 'add_query_vars'));
    }
    
    public function init() {
        // Allow subscribers to use this functionality
        $role = get_role('subscriber');
        if ($role) {
            $role->add_cap('create_html_pages');
        }
        
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('create_html_pages');
        }
    }
    
    public function create_table() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE {$this->table_name} (
            id int(11) NOT NULL AUTO_INCREMENT,
            page_slug varchar(255) NOT NULL UNIQUE,
            page_title varchar(255) NOT NULL,
            html_content longtext NOT NULL,
            created_by int(11) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            INDEX idx_slug (page_slug),
            INDEX idx_created_by (created_by)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    public function add_rewrite_rules() {
        add_rewrite_rule('^custom-page/([^/]+)/?$', 'index.php?custom_html_page=$matches[1]', 'top');
    }
    
    public function add_query_vars($vars) {
        $vars[] = 'custom_html_page';
        return $vars;
    }
    
    public function serve_custom_page() {
        $page_slug = get_query_var('custom_html_page');
        
        if (!empty($page_slug)) {
            global $wpdb;
            
            $page = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$this->table_name} WHERE page_slug = %s",
                $page_slug
            ));
            
            if ($page) {
                // Set proper headers
                header('Content-Type: text/html; charset=UTF-8');
                
                // Output the HTML content
                echo $page->html_content;
                exit;
            } else {
                // Page not found
                wp_die('Page not found', '404 Not Found', array('response' => 404));
            }
        }
    }
    
    public function enqueue_scripts() {
        if (is_user_logged_in() && current_user_can('create_html_pages')) {
            wp_enqueue_script('html-page-editor', plugin_dir_url(__FILE__) . 'assets/js/html-page-editor.js', array('jquery'), '1.0.0', true);
            wp_enqueue_style('html-page-editor', plugin_dir_url(__FILE__) . 'assets/css/html-page-editor.css', array(), '1.0.0');

            wp_localize_script('html-page-editor', 'htmlPageEditor', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('html_page_nonce'),
                'site_url' => home_url()
            ));
        }
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook === 'custom-html-pages_page_custom-html-pages-editor') {
            wp_enqueue_script('html-page-editor', plugin_dir_url(__FILE__) . 'assets/js/html-page-editor.js', array('jquery'), '1.0.0', true);
            wp_enqueue_style('html-page-editor', plugin_dir_url(__FILE__) . 'assets/css/html-page-editor.css', array(), '1.0.0');

            wp_localize_script('html-page-editor', 'htmlPageEditor', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('html_page_nonce'),
                'site_url' => home_url()
            ));
        }
    }
    
    public function render_frontend_interface() {
        if (!is_user_logged_in() || !current_user_can('create_html_pages')) {
            return '<p>You need to be logged in with proper permissions to use this feature.</p>';
        }
        
        ob_start();
        ?>
        <div id="html-page-editor-container">
            <div class="editor-header">
                <h3>HTML Page Creator & Editor</h3>
                <div class="editor-controls">
                    <input type="text" id="page-slug" placeholder="page-slug" />
                    <input type="text" id="page-title" placeholder="Page Title" />
                    <button id="load-page">Load Page</button>
                    <button id="save-page">Save Page</button>
                    <button id="delete-page">Delete Page</button>
                    <button id="preview-page">Preview</button>
                </div>
            </div>
            
            <div class="editor-content">
                <textarea id="html-content" rows="20" cols="80" placeholder="Enter your HTML content here..."></textarea>
            </div>
            
            <div class="page-list">
                <h4>Your Pages:</h4>
                <ul id="user-pages-list"></ul>
            </div>
            
            <div id="editor-messages"></div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    public function save_html_page() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'html_page_nonce')) {
            wp_die('Security check failed');
        }
        
        // Check user permissions
        if (!current_user_can('create_html_pages')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $page_slug = sanitize_title($_POST['page_slug']);
        $page_title = sanitize_text_field($_POST['page_title']);

        // Allow meta tags for redirects, etc.
        $allowed_html = wp_kses_allowed_html('post');
        $allowed_html['meta'] = array(
            'charset' => array(),
            'content' => array(),
            'http-equiv' => array(),
            'name' => array(),
        );
        $html_content = wp_kses($_POST['html_content'], $allowed_html);
        
        if (empty($page_slug) || empty($page_title) || empty($html_content)) {
            wp_send_json_error('All fields are required');
        }
        
        global $wpdb;
        $user_id = get_current_user_id();
        
        // Check if page exists
        $existing_page = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table_name} WHERE page_slug = %s",
            $page_slug
        ));
        
        if ($existing_page) {
            // Update existing page (only if user owns it or is admin)
            if ($existing_page->created_by == $user_id || current_user_can('manage_options')) {
                $result = $wpdb->update(
                    $this->table_name,
                    array(
                        'page_title' => $page_title,
                        'html_content' => $html_content,
                        'updated_at' => current_time('mysql')
                    ),
                    array('page_slug' => $page_slug),
                    array('%s', '%s', '%s'),
                    array('%s')
                );
                
                if ($result !== false) {
                    wp_send_json_success('Page updated successfully');
                } else {
                    wp_send_json_error('Failed to update page');
                }
            } else {
                wp_send_json_error('You can only edit your own pages');
            }
        } else {
            // Create new page
            $result = $wpdb->insert(
                $this->table_name,
                array(
                    'page_slug' => $page_slug,
                    'page_title' => $page_title,
                    'html_content' => $html_content,
                    'created_by' => $user_id
                ),
                array('%s', '%s', '%s', '%d')
            );
            
            if ($result) {
                // Flush rewrite rules to ensure the new page is accessible
                flush_rewrite_rules();
                wp_send_json_success('Page created successfully');
            } else {
                wp_send_json_error('Failed to create page');
            }
        }
    }
    
    public function load_html_page() {
        if (!wp_verify_nonce($_POST['nonce'], 'html_page_nonce')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('create_html_pages')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $page_slug = sanitize_title($_POST['page_slug']);
        
        global $wpdb;
        $page = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table_name} WHERE page_slug = %s",
            $page_slug
        ));
        
        if ($page) {
            wp_send_json_success(array(
                'page_title' => $page->page_title,
                'html_content' => $page->html_content,
                'created_by' => $page->created_by,
                'can_edit' => ($page->created_by == get_current_user_id() || current_user_can('manage_options'))
            ));
        } else {
            wp_send_json_error('Page not found');
        }
    }
    
    public function delete_html_page() {
        if (!wp_verify_nonce($_POST['nonce'], 'html_page_nonce')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('create_html_pages')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $page_slug = sanitize_title($_POST['page_slug']);
        
        global $wpdb;
        $page = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->table_name} WHERE page_slug = %s",
            $page_slug
        ));
        
        if (!$page) {
            wp_send_json_error('Page not found');
        }
        
        // Check permissions
        if ($page->created_by != get_current_user_id() && !current_user_can('manage_options')) {
            wp_send_json_error('You can only delete your own pages');
        }
        
        $result = $wpdb->delete(
            $this->table_name,
            array('page_slug' => $page_slug),
            array('%s')
        );
        
        if ($result) {
            flush_rewrite_rules();
            wp_send_json_success('Page deleted successfully');
        } else {
            wp_send_json_error('Failed to delete page');
        }
    }
    
    public function get_user_pages() {
        if (!wp_verify_nonce($_POST['nonce'], 'html_page_nonce')) {
            wp_die('Security check failed');
        }
        
        if (!current_user_can('create_html_pages')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        global $wpdb;
        $user_id = get_current_user_id();
        
        // Get pages created by current user or all pages if admin
        if (current_user_can('manage_options')) {
            $pages = $wpdb->get_results(
                "SELECT p.*, u.display_name as author_name 
                 FROM {$this->table_name} p 
                 LEFT JOIN {$wpdb->users} u ON p.created_by = u.ID 
                 ORDER BY p.created_at DESC"
            );
        } else {
            $pages = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$this->table_name} WHERE created_by = %d ORDER BY created_at DESC",
                $user_id
            ));
        }
        
        wp_send_json_success($pages);
    }
    
    public function delete_html_page_admin() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        if (!wp_verify_nonce($_POST['_wpnonce'], 'delete_page_admin')) {
            wp_send_json_error('Security check failed');
        }
        
        $page_slug = sanitize_title($_POST['page_slug']);
        
        global $wpdb;
        $result = $wpdb->delete(
            $this->table_name,
            array('page_slug' => $page_slug),
            array('%s')
        );
        
        if ($result) {
            flush_rewrite_rules();
            wp_send_json_success('Page deleted successfully');
        } else {
            wp_send_json_error('Failed to delete page');
        }
    }
}

// Initialize the plugin
new CustomHtmlPagesPlugin();

// Add admin menu for managing pages
add_action('admin_menu', 'html_pages_admin_menu');
function html_pages_admin_menu() {
    add_menu_page(
        'Custom HTML Pages',
        'Custom HTML Pages',
        'manage_options',
        'custom-html-pages',
        'html_pages_admin_page',
        'dashicons-editor-code'
    );

    add_submenu_page(
        'custom-html-pages',
        'All Pages',
        'All Pages',
        'manage_options',
        'custom-html-pages',
        'html_pages_admin_page'
    );

    add_submenu_page(
        'custom-html-pages',
        'Create/Edit Page',
        'Create/Edit Page',
        'manage_options',
        'custom-html-pages-editor',
        'html_pages_editor_page'
    );
}

function html_pages_admin_page() {
    // Handle delete action
    if (isset($_POST['action']) && $_POST['action'] === 'delete_html_page_admin') {
        if (!wp_verify_nonce($_POST['_wpnonce'], 'delete_page_admin')) {
            wp_die('Security check failed');
        }

        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }

        $page_slug = sanitize_title($_POST['page_slug']);

        global $wpdb;
        $table_name = $wpdb->prefix . 'custom_html_pages';
        $result = $wpdb->delete($table_name, array('page_slug' => $page_slug), array('%s'));

        if ($result) {
            flush_rewrite_rules();
            echo '<div class="notice notice-success"><p>Page deleted successfully.</p></div>';
        } else {
            echo '<div class="notice notice-error"><p>Failed to delete page.</p></div>';
        }
    }

    global $wpdb;
    $table_name = $wpdb->prefix . 'custom_html_pages';
    $pages = $wpdb->get_results("SELECT * FROM {$table_name} ORDER BY created_at DESC");

    echo '<div class="wrap">';
    echo '<h1>Custom HTML Pages</h1>';
    echo '<p>Use the shortcode <code>[html_page_editor]</code> on any page to display the frontend editor.</p>';
    
    if ($pages) {
        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr><th>Title</th><th>Slug</th><th>Created By</th><th>Created</th><th>Actions</th></tr></thead>';
        echo '<tbody>';
        foreach ($pages as $page) {
            $user = get_user_by('id', $page->created_by);
            $username = $user ? $user->display_name : 'Unknown';
            echo '<tr>';
            echo '<td>' . esc_html($page->page_title) . '</td>';
            echo '<td>' . esc_html($page->page_slug) . '</td>';
            echo '<td>' . esc_html($username) . '</td>';
            echo '<td>' . esc_html($page->created_at) . '</td>';
            echo '<td>';
            echo '<a href="' . home_url('/custom-page/' . $page->page_slug) . '" target="_blank">View</a>';
            echo ' | ';
            echo '<form method="post" style="display:inline;">';
            wp_nonce_field('delete_page_admin');
            echo '<input type="hidden" name="page_slug" value="' . esc_attr($page->page_slug) . '">';
            echo '<input type="hidden" name="action" value="delete_html_page_admin">';
            echo '<button type="submit" onclick="return confirm(\'Are you sure you want to delete this page?\')">Delete</button>';
            echo '</form>';
            echo '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p>No pages created yet.</p>';
    }
    echo '</div>';
	echo '<div style="margin-top: 40px; text-align: center; color: #999; font-size: 13px;">
			&copy; ' . date('Y') . ' <a href="https://github.com/rupeshkmrshah" target="_blank">Rupesh Shah</a>. All rights reserved.
		</div>';
}

function html_pages_editor_page() {
    echo '<div class="wrap">';
    echo '<h1>Create/Edit HTML Page</h1>';
    echo '<p>Use this form to create or edit custom HTML pages.</p>';

    // Output the editor form HTML (similar to render_frontend_interface but without permission check)
    ?>
    <div id="html-page-editor-container">
        <div class="editor-header">
            <h3>HTML Page Creator & Editor</h3>
            <div class="editor-controls">
                <input type="text" id="page-slug" placeholder="page-slug" />
                <input type="text" id="page-title" placeholder="Page Title" />
                <button id="load-page">Load Page</button>
                <button id="save-page">Save Page</button>
                <button id="delete-page">Delete Page</button>
                <button id="preview-page">Preview</button>
            </div>
        </div>

        <div class="editor-content">
            <textarea id="html-content" rows="20" cols="80" placeholder="Enter your HTML content here..."></textarea>
        </div>

        <div class="page-list">
            <h4>Your Pages:</h4>
            <ul id="user-pages-list"></ul>
        </div>

        <div id="editor-messages"></div>
    </div>
    <?php
    echo '</div>';
	echo '<div style="margin-top: 40px; text-align: center; color: #999; font-size: 13px;">
        &copy; ' . date('Y') . ' <a href="https://github.com/rupeshkmrshah" target="_blank">Rupesh Shah</a>. All rights reserved.
      </div>';
}
?>