<?php
/**
 * Database schema and table management for Skill Percentage Manager.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SPM_Database {

    /**
     * Get table name for categories.
     */
    public static function categories_table() {
        global $wpdb;
        return $wpdb->prefix . 'skill_categories';
    }

    /**
     * Get table name for user skills.
     */
    public static function skills_table() {
        global $wpdb;
        return $wpdb->prefix . 'user_skills';
    }

    /**
     * Create or update database tables using dbDelta().
     */
    public static function create_tables() {
        global $wpdb;

        $table_categories = self::categories_table();
        $table_skills     = self::skills_table();
        $charset_collate  = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql_categories = "CREATE TABLE {$table_categories} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  color_hex varchar(7) NOT NULL DEFAULT '#6366f1',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY name_idx (name)
) {$charset_collate};";

        $sql_skills = "CREATE TABLE {$table_skills} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  category_id bigint(20) unsigned NOT NULL,
  skill_name varchar(120) NOT NULL,
  percentage tinyint(3) unsigned NOT NULL DEFAULT 0,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY category_id_idx (category_id),
  KEY skill_name_idx (skill_name)
) {$charset_collate};";

        dbDelta( $sql_categories );
        dbDelta( $sql_skills );
    }

    /**
     * Provision the front page and shortcode automatically.
     */
    public static function setup_front_page() {
        $page_title   = 'Skill Dashboard';
        $page_content = '[skill_manager_app]';

        $existing_page = get_page_by_title( $page_title );

        if ( ! $existing_page ) {
            $page_id = wp_insert_post( [
                'post_title'     => $page_title,
                'post_name'      => 'skill-dashboard',
                'post_content'   => $page_content,
                'post_status'    => 'publish',
                'post_type'      => 'page',
                'comment_status' => 'closed',
            ] );
        } else {
            $page_id = $existing_page->ID;
            if ( $existing_page->post_status !== 'publish' ) {
                wp_update_post( [
                    'ID'          => $page_id,
                    'post_status' => 'publish',
                ] );
            }
        }

        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $page_id );
        }
    }
}
