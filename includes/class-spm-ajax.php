<?php
/**
 * AJAX endpoints and authentication handling for Skill Percentage Manager.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class SPM_Ajax {

    public static function init() {
        // Auth handlers (both nopriv and priv where applicable)
        add_action( 'wp_ajax_nopriv_spm_register', [ __CLASS__, 'handle_register' ] );
        add_action( 'wp_ajax_spm_register',        [ __CLASS__, 'handle_register' ] );

        add_action( 'wp_ajax_nopriv_spm_login',    [ __CLASS__, 'handle_login' ] );
        add_action( 'wp_ajax_spm_login',           [ __CLASS__, 'handle_login' ] );

        add_action( 'wp_ajax_spm_logout',          [ __CLASS__, 'handle_logout' ] );

        // Authenticated Data handlers
        add_action( 'wp_ajax_spm_get_data',          [ __CLASS__, 'handle_get_data' ] );
        add_action( 'wp_ajax_spm_save_category',     [ __CLASS__, 'handle_save_category' ] );
        add_action( 'wp_ajax_spm_delete_category',   [ __CLASS__, 'handle_delete_category' ] );
        add_action( 'wp_ajax_spm_save_skill',        [ __CLASS__, 'handle_save_skill' ] );
        add_action( 'wp_ajax_spm_adjust_percentage', [ __CLASS__, 'handle_adjust_percentage' ] );
        add_action( 'wp_ajax_spm_delete_skill',      [ __CLASS__, 'handle_delete_skill' ] );
    }

    /**
     * Verify security nonce.
     */
    private static function verify_nonce() {
        $nonce = $_POST['nonce'] ?? $_REQUEST['nonce'] ?? '';
        if ( ! wp_verify_nonce( $nonce, 'spm_nonce' ) ) {
            wp_send_json_error( [ 'message' => 'Security check failed. Please refresh the page.' ], 403 );
        }
    }

    /**
     * Ensure user is logged in.
     */
    private static function check_auth() {
        self::verify_nonce();
        if ( ! is_user_logged_in() ) {
            wp_send_json_error( [ 'message' => 'Your session has expired. Please log in again.' ], 401 );
        }
    }

    /**
     * Handle single-user registration.
     */
    public static function handle_register() {
        self::verify_nonce();

        // Single-user check: only allowed if 0 users exist
        $users_count = count_users();
        $total_users = (int) ( $users_count['total_users'] ?? 0 );

        if ( $total_users > 0 ) {
            wp_send_json_error( [ 'message' => 'Registration is closed. An administrator account already exists.' ] );
        }

        $username = sanitize_user( wp_unslash( $_POST['username'] ?? '' ) );
        $password = trim( (string) ( $_POST['password'] ?? '' ) );

        if ( empty( $username ) || strlen( $username ) < 3 ) {
            wp_send_json_error( [ 'message' => 'Username must be at least 3 characters long.' ] );
        }

        if ( empty( $password ) || strlen( $password ) < 6 ) {
            wp_send_json_error( [ 'message' => 'Password must be at least 6 characters long.' ] );
        }

        // Generate internal placeholder email as required
        $clean_user = preg_replace( '/[^a-z0-9_-]/i', '', strtolower( $username ) );
        $placeholder_email = ( $clean_user ? $clean_user : 'admin' ) . '@local.skill';

        $user_id = wp_create_user( $username, $password, $placeholder_email );
        if ( is_wp_error( $user_id ) ) {
            wp_send_json_error( [ 'message' => $user_id->get_error_message() ] );
        }

        // Make this user an administrator
        $user = new WP_User( $user_id );
        $user->set_role( 'administrator' );

        // Automatically sign the user in
        $creds = [
            'user_login'    => $username,
            'user_password' => $password,
            'remember'      => true,
        ];
        $signon = wp_signon( $creds, is_ssl() );

        if ( is_wp_error( $signon ) ) {
            wp_send_json_success( [ 'message' => 'Account created! Please enter your credentials to log in.' ] );
        }

        wp_set_current_user( $signon->ID );
        wp_set_auth_cookie( $signon->ID, true );

        wp_send_json_success( [
            'message'  => 'Account created successfully! Welcome to Skill Manager.',
            'redirect' => home_url( '/' ),
        ] );
    }

    /**
     * Handle user login.
     */
    public static function handle_login() {
        self::verify_nonce();

        $username = sanitize_user( wp_unslash( $_POST['username'] ?? '' ) );
        $password = trim( (string) ( $_POST['password'] ?? '' ) );

        if ( empty( $username ) || empty( $password ) ) {
            wp_send_json_error( [ 'message' => 'Please provide both username and password.' ] );
        }

        $creds = [
            'user_login'    => $username,
            'user_password' => $password,
            'remember'      => true,
        ];

        $user = wp_signon( $creds, is_ssl() );

        if ( is_wp_error( $user ) ) {
            wp_send_json_error( [ 'message' => 'Invalid username or password.' ] );
        }

        wp_set_current_user( $user->ID );
        wp_set_auth_cookie( $user->ID, true );

        wp_send_json_success( [
            'message'  => 'Welcome back, ' . esc_html( $user->display_name ) . '!',
            'redirect' => home_url( '/' ),
        ] );
    }

    /**
     * Handle user logout.
     */
    public static function handle_logout() {
        self::verify_nonce();
        wp_logout();
        wp_send_json_success( [
            'message'  => 'Logged out successfully.',
            'redirect' => home_url( '/' ),
        ] );
    }

    /**
     * Fetch all categories, skills, and stats.
     */
    public static function handle_get_data() {
        self::check_auth();
        global $wpdb;

        $cat_table    = SPM_Database::categories_table();
        $skills_table = SPM_Database::skills_table();

        // Categories with skill count and average percentage
        $categories = $wpdb->get_results(
            "SELECT c.id, c.name, c.color_hex, c.created_at,
                    COUNT(s.id) AS skill_count,
                    COALESCE(ROUND(AVG(s.percentage)), 0) AS avg_percentage
             FROM {$cat_table} c
             LEFT JOIN {$skills_table} s ON c.id = s.category_id
             GROUP BY c.id
             ORDER BY c.name ASC",
            ARRAY_A
        );

        // All skills
        $skills = $wpdb->get_results(
            "SELECT s.id, s.category_id, s.skill_name, s.percentage, s.updated_at,
                    c.name AS category_name, c.color_hex AS category_color
             FROM {$skills_table} s
             JOIN {$cat_table} c ON s.category_id = c.id
             ORDER BY s.percentage DESC, s.skill_name ASC",
            ARRAY_A
        );

        // Global metrics
        $total_skills = count( $skills );
        $total_cats   = count( $categories );
        $overall_avg  = 0;
        $top_skill    = null;

        if ( $total_skills > 0 ) {
            $sum = array_sum( array_column( $skills, 'percentage' ) );
            $overall_avg = (int) round( $sum / $total_skills );
            $top_skill   = $skills[0]; // highest percentage due to ORDER BY
        }

        $current_user = wp_get_current_user();

        wp_send_json_success( [
            'categories' => $categories,
            'skills'     => $skills,
            'stats'      => [
                'total_categories' => $total_cats,
                'total_skills'     => $total_skills,
                'overall_average'  => $overall_avg,
                'top_skill_name'   => $top_skill ? $top_skill['skill_name'] : 'N/A',
                'top_skill_pct'    => $top_skill ? (int) $top_skill['percentage'] : 0,
            ],
            'user'       => [
                'id'           => $current_user->ID,
                'name'         => $current_user->display_name ?: $current_user->user_login,
                'username'     => $current_user->user_login,
            ],
        ] );
    }

    /**
     * Add or update a category.
     */
    public static function handle_save_category() {
        self::check_auth();
        global $wpdb;

        $id        = absint( $_POST['id'] ?? 0 );
        $name      = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $color_hex = sanitize_hex_color( wp_unslash( $_POST['color_hex'] ?? '' ) );

        if ( empty( $name ) ) {
            wp_send_json_error( [ 'message' => 'Category name cannot be empty.' ] );
        }

        if ( empty( $color_hex ) ) {
            $color_hex = '#6366f1';
        }

        $table = SPM_Database::categories_table();

        if ( $id > 0 ) {
            $updated = $wpdb->update(
                $table,
                [ 'name' => $name, 'color_hex' => $color_hex ],
                [ 'id' => $id ],
                [ '%s', '%s' ],
                [ '%d' ]
            );
            if ( false === $updated ) {
                wp_send_json_error( [ 'message' => 'Failed to update category.' ] );
            }
            wp_send_json_success( [ 'message' => 'Category updated successfully!' ] );
        } else {
            // Check for duplicate name
            $exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE name = %s", $name ) );
            if ( $exists ) {
                wp_send_json_error( [ 'message' => 'A category with this name already exists.' ] );
            }

            $inserted = $wpdb->insert(
                $table,
                [
                    'name'       => $name,
                    'color_hex'  => $color_hex,
                    'created_at' => current_time( 'mysql' ),
                ],
                [ '%s', '%s', '%s' ]
            );

            if ( ! $inserted ) {
                wp_send_json_error( [ 'message' => 'Failed to create category.' ] );
            }

            wp_send_json_success( [
                'message' => 'Category created successfully!',
                'id'      => $wpdb->insert_id,
            ] );
        }
    }

    /**
     * Delete a category with safety check for existing skills.
     */
    public static function handle_delete_category() {
        self::check_auth();
        global $wpdb;

        $id           = absint( $_POST['id'] ?? 0 );
        $force_delete = ! empty( $_POST['force_delete'] );

        if ( ! $id ) {
            wp_send_json_error( [ 'message' => 'Invalid category ID.' ] );
        }

        $cat_table    = SPM_Database::categories_table();
        $skills_table = SPM_Database::skills_table();

        $skill_count = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$skills_table} WHERE category_id = %d", $id )
        );

        if ( $skill_count > 0 && ! $force_delete ) {
            wp_send_json_error( [
                'requires_confirmation' => true,
                'skill_count'           => $skill_count,
                'message'               => "This category contains {$skill_count} skill(s). Deleting it will permanently delete all skills within it. Continue?",
            ] );
        }

        // Delete skills inside category first
        if ( $skill_count > 0 ) {
            $wpdb->delete( $skills_table, [ 'category_id' => $id ], [ '%d' ] );
        }

        // Delete the category
        $wpdb->delete( $cat_table, [ 'id' => $id ], [ '%d' ] );

        wp_send_json_success( [ 'message' => 'Category and associated skills deleted.' ] );
    }

    /**
     * Add or update a skill.
     */
    public static function handle_save_skill() {
        self::check_auth();
        global $wpdb;

        $id          = absint( $_POST['id'] ?? 0 );
        $category_id = absint( $_POST['category_id'] ?? 0 );
        $skill_name  = sanitize_text_field( wp_unslash( $_POST['skill_name'] ?? '' ) );
        $percentage  = isset( $_POST['percentage'] ) ? absint( $_POST['percentage'] ) : 0;
        $percentage  = max( 0, min( 100, $percentage ) );

        if ( empty( $skill_name ) ) {
            wp_send_json_error( [ 'message' => 'Skill name cannot be empty.' ] );
        }

        if ( ! $category_id ) {
            wp_send_json_error( [ 'message' => 'Please select a valid category.' ] );
        }

        // Verify category exists
        $cat_table = SPM_Database::categories_table();
        $cat_check = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$cat_table} WHERE id = %d", $category_id ) );
        if ( ! $cat_check ) {
            wp_send_json_error( [ 'message' => 'Selected category does not exist.' ] );
        }

        $skills_table = SPM_Database::skills_table();

        if ( $id > 0 ) {
            $updated = $wpdb->update(
                $skills_table,
                [
                    'category_id' => $category_id,
                    'skill_name'  => $skill_name,
                    'percentage'  => $percentage,
                    'updated_at'  => current_time( 'mysql' ),
                ],
                [ 'id' => $id ],
                [ '%d', '%s', '%d', '%s' ],
                [ '%d' ]
            );
            if ( false === $updated ) {
                wp_send_json_error( [ 'message' => 'Failed to update skill.' ] );
            }
            wp_send_json_success( [ 'message' => "Skill '{$skill_name}' updated successfully!" ] );
        } else {
            $inserted = $wpdb->insert(
                $skills_table,
                [
                    'category_id' => $category_id,
                    'skill_name'  => $skill_name,
                    'percentage'  => $percentage,
                    'updated_at'  => current_time( 'mysql' ),
                ],
                [ '%d', '%s', '%d', '%s' ]
            );
            if ( ! $inserted ) {
                wp_send_json_error( [ 'message' => 'Failed to create skill.' ] );
            }
            wp_send_json_success( [
                'message' => "Skill '{$skill_name}' added at {$percentage}%!",
                'id'      => $wpdb->insert_id,
            ] );
        }
    }

    /**
     * Quick +/- percentage adjustment.
     */
    public static function handle_adjust_percentage() {
        self::check_auth();
        global $wpdb;

        $id    = absint( $_POST['id'] ?? 0 );
        $delta = intval( $_POST['delta'] ?? 0 );

        if ( ! $id || 0 === $delta ) {
            wp_send_json_error( [ 'message' => 'Invalid adjustment parameters.' ] );
        }

        $skills_table = SPM_Database::skills_table();
        $skill = $wpdb->get_row( $wpdb->prepare( "SELECT id, percentage, skill_name FROM {$skills_table} WHERE id = %d", $id ) );

        if ( ! $skill ) {
            wp_send_json_error( [ 'message' => 'Skill not found.' ] );
        }

        $new_pct = max( 0, min( 100, (int) $skill->percentage + $delta ) );

        $wpdb->update(
            $skills_table,
            [
                'percentage' => $new_pct,
                'updated_at' => current_time( 'mysql' ),
            ],
            [ 'id' => $id ],
            [ '%d', '%s' ],
            [ '%d' ]
        );

        wp_send_json_success( [
            'id'             => $id,
            'new_percentage' => $new_pct,
            'message'        => "{$skill->skill_name} adjusted to {$new_pct}%",
        ] );
    }

    /**
     * Delete a single skill.
     */
    public static function handle_delete_skill() {
        self::check_auth();
        global $wpdb;

        $id = absint( $_POST['id'] ?? 0 );
        if ( ! $id ) {
            wp_send_json_error( [ 'message' => 'Invalid skill ID.' ] );
        }

        $skills_table = SPM_Database::skills_table();
        $deleted = $wpdb->delete( $skills_table, [ 'id' => $id ], [ '%d' ] );

        if ( ! $deleted ) {
            wp_send_json_error( [ 'message' => 'Failed to delete skill.' ] );
        }

        wp_send_json_success( [ 'message' => 'Skill deleted successfully.' ] );
    }
}
