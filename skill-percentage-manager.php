<?php
/**
 * Plugin Name: Skill Percentage Manager
 * Plugin URI:  http://localhost:8000
 * Description: Single-User Skill Percentage Management System backed by active MySQL database (wordpress_skill) using $wpdb and dbDelta().
 * Version:     1.0.0
 * Author:      Universal
 * Text Domain: skill-percentage-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SPM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SPM_VERSION', '1.0.0' );

// Include core classes
require_once SPM_PLUGIN_DIR . 'includes/class-spm-database.php';
require_once SPM_PLUGIN_DIR . 'includes/class-spm-ajax.php';

// Register activation hooks
register_activation_hook( __FILE__, function() {
    SPM_Database::create_tables();
    SPM_Database::setup_front_page();
    update_option( 'spm_db_version', SPM_VERSION );
} );

// Ensure tables exist on load if db version is not recorded
add_action( 'plugins_loaded', function() {
    if ( get_option( 'spm_db_version' ) !== SPM_VERSION ) {
        SPM_Database::create_tables();
        SPM_Database::setup_front_page();
        update_option( 'spm_db_version', SPM_VERSION );
    }
} );

// Initialize AJAX
SPM_Ajax::init();

/**
 * Remove admin bar for all users on front-end.
 */
add_filter( 'show_admin_bar', '__return_false' );

/**
 * Prevent front-end redirect loops or redirects to wp-admin.
 */
add_action( 'init', function() {
    if ( ! is_admin() ) {
        show_admin_bar( false );
    }
} );

/**
 * Enqueue CSS and JS assets.
 */
add_action( 'wp_enqueue_scripts', function() {
    wp_enqueue_style(
        'spm-styles',
        SPM_PLUGIN_URL . 'assets/css/skill-manager.css',
        [],
        SPM_VERSION
    );

    wp_enqueue_script(
        'spm-scripts',
        SPM_PLUGIN_URL . 'assets/js/skill-manager.js',
        [ 'jquery' ],
        SPM_VERSION,
        true
    );

    $user_count = (int) ( count_users()['total_users'] ?? 0 );

    wp_localize_script( 'spm-scripts', 'spmData', [
        'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
        'nonce'         => wp_create_nonce( 'spm_nonce' ),
        'isLoggedIn'    => is_user_logged_in(),
        'userCount'     => $user_count,
        'currentUserId' => get_current_user_id(),
        'siteUrl'       => home_url( '/' ),
    ] );
} );

/**
 * Register shortcode [skill_manager_app].
 */
add_shortcode( 'skill_manager_app', function() {
    ob_start();
    ?>
    <div id="spm-app-root" class="spm-container">
        <!-- Toast Notification Container -->
        <div id="spm-toast-container" class="spm-toast-container"></div>

        <?php if ( ! is_user_logged_in() ) : 
            $user_count = (int) ( count_users()['total_users'] ?? 0 );
        ?>
            <!-- Authentication View (Logged Out) -->
            <div class="spm-auth-wrapper">
                <div class="spm-auth-card">
                    <div class="spm-auth-header">
                        <div class="spm-badge-logo">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                            </svg>
                        </div>
                        <h2>Skill Manager</h2>
                        <p class="spm-auth-subtitle">
                            <?php if ( 0 === $user_count ) : ?>
                                Welcome! Create your administrator account to get started.
                            <?php else : ?>
                                Single-User Skill Percentage Management System
                            <?php endif; ?>
                        </p>
                    </div>

                    <?php if ( 0 === $user_count ) : ?>
                        <!-- Single User Registration Form (0 users exist) -->
                        <form id="spm-register-form" class="spm-form">
                            <div class="spm-field">
                                <label for="spm-reg-username">Username</label>
                                <input type="text" id="spm-reg-username" name="username" required autocomplete="username" placeholder="Choose a username (min 3 chars)" />
                            </div>
                            <div class="spm-field">
                                <label for="spm-reg-password">Password</label>
                                <input type="password" id="spm-reg-password" name="password" required autocomplete="new-password" placeholder="Create a password (min 6 chars)" />
                            </div>
                            <button type="submit" class="spm-btn spm-btn-primary spm-btn-block" id="spm-reg-btn">
                                <span>Create Account & Sign In</span>
                            </button>
                            <p class="spm-hint">Single-User Lock: Registration will be permanently closed after your account is created.</p>
                        </form>
                    <?php else : ?>
                        <!-- Login Form (1 user already exists) -->
                        <form id="spm-login-form" class="spm-form">
                            <div class="spm-field">
                                <label for="spm-login-username">Username</label>
                                <input type="text" id="spm-login-username" name="username" required autocomplete="username" placeholder="Enter username" />
                            </div>
                            <div class="spm-field">
                                <label for="spm-login-password">Password</label>
                                <input type="password" id="spm-login-password" name="password" required autocomplete="current-password" placeholder="Enter password" />
                            </div>
                            <button type="submit" class="spm-btn spm-btn-primary spm-btn-block" id="spm-login-btn">
                                <span>Sign In</span>
                            </button>
                            <p class="spm-hint">Single-User Mode: Only the administrator can access this dashboard.</p>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

        <?php else : 
            $current_user = wp_get_current_user();
        ?>
            <!-- Dashboard View (Logged In) -->
            <div class="spm-dashboard">
                <!-- Top Navigation Bar -->
                <header class="spm-header">
                    <div class="spm-brand">
                        <div class="spm-brand-icon">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
                            </svg>
                        </div>
                        <div>
                            <h1 class="spm-title">Skill Percentage Manager</h1>
                            <span class="spm-user-tag">Logged in as <strong><?php echo esc_html( $current_user->display_name ?: $current_user->user_login ); ?></strong></span>
                        </div>
                    </div>

                    <div class="spm-header-actions">
                        <button type="button" class="spm-btn spm-btn-secondary" id="spm-open-categories-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h7"/></svg>
                            <span>Categories</span>
                        </button>
                        <button type="button" class="spm-btn spm-btn-primary" id="spm-open-add-skill-btn">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            <span>+ Add Skill</span>
                        </button>
                        <button type="button" class="spm-btn spm-btn-ghost" id="spm-logout-btn" title="Sign Out">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                        </button>
                    </div>
                </header>

                <!-- Metric Cards -->
                <section class="spm-stats-grid">
                    <div class="spm-stat-card">
                        <div class="spm-stat-icon spm-stat-blue">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                        </div>
                        <div>
                            <span class="spm-stat-label">Categories</span>
                            <span class="spm-stat-value" id="spm-stat-cats">0</span>
                        </div>
                    </div>

                    <div class="spm-stat-card">
                        <div class="spm-stat-icon spm-stat-indigo">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        </div>
                        <div>
                            <span class="spm-stat-label">Total Skills</span>
                            <span class="spm-stat-value" id="spm-stat-skills">0</span>
                        </div>
                    </div>

                    <div class="spm-stat-card">
                        <div class="spm-stat-icon spm-stat-emerald">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                        </div>
                        <div>
                            <span class="spm-stat-label">Overall Mastery</span>
                            <span class="spm-stat-value" id="spm-stat-avg">0%</span>
                        </div>
                    </div>

                    <div class="spm-stat-card">
                        <div class="spm-stat-icon spm-stat-purple">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                        </div>
                        <div>
                            <span class="spm-stat-label">Top Skill</span>
                            <span class="spm-stat-value spm-stat-small" id="spm-stat-top">N/A</span>
                        </div>
                    </div>
                </section>

                <!-- Toolbar (Search & Filter) -->
                <section class="spm-toolbar">
                    <div class="spm-search-box">
                        <svg class="spm-search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <input type="text" id="spm-search-input" placeholder="Search skills by name..." />
                    </div>

                    <div class="spm-filter-pills" id="spm-category-pills">
                        <button type="button" class="spm-pill active" data-category-id="all">All Skills</button>
                    </div>
                </section>

                <!-- Skill Categories & Skills Grid Container -->
                <section id="spm-content-area" class="spm-content-area">
                    <div class="spm-loading-state">
                        <div class="spm-spinner"></div>
                        <p>Loading your skill matrix...</p>
                    </div>
                </section>
            </div>

            <!-- Modal: Add / Edit Skill -->
            <div id="spm-skill-modal" class="spm-modal-backdrop">
                <div class="spm-modal">
                    <div class="spm-modal-header">
                        <h3 id="spm-skill-modal-title">Add New Skill</h3>
                        <button type="button" class="spm-modal-close" data-close-modal="spm-skill-modal">&times;</button>
                    </div>
                    <form id="spm-skill-form">
                        <input type="hidden" id="spm-skill-id" name="id" value="0" />
                        
                        <div class="spm-field">
                            <label for="spm-skill-name">Skill Name</label>
                            <input type="text" id="spm-skill-name" name="skill_name" required placeholder="e.g. React.js, Docker, Python" />
                        </div>

                        <div class="spm-field">
                            <div class="spm-label-row">
                                <label for="spm-skill-category">Category</label>
                                <button type="button" class="spm-link-btn" id="spm-quick-add-cat-btn">+ New Category</button>
                            </div>
                            <select id="spm-skill-category" name="category_id" required>
                                <option value="">Select a Category</option>
                            </select>
                        </div>

                        <div class="spm-field">
                            <div class="spm-label-row">
                                <label for="spm-skill-range">Proficiency Percentage</label>
                                <span class="spm-badge-pct" id="spm-range-display">50%</span>
                            </div>
                            <div class="spm-slider-container">
                                <input type="range" id="spm-skill-range" min="0" max="100" value="50" step="1" />
                                <input type="number" id="spm-skill-number" name="percentage" min="0" max="100" value="50" class="spm-num-input" />
                            </div>
                        </div>

                        <div class="spm-modal-footer">
                            <button type="button" class="spm-btn spm-btn-secondary" data-close-modal="spm-skill-modal">Cancel</button>
                            <button type="submit" class="spm-btn spm-btn-primary" id="spm-save-skill-btn">Save Skill</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Modal: Category Manager -->
            <div id="spm-category-modal" class="spm-modal-backdrop">
                <div class="spm-modal spm-modal-lg">
                    <div class="spm-modal-header">
                        <h3>Manage Categories</h3>
                        <button type="button" class="spm-modal-close" data-close-modal="spm-category-modal">&times;</button>
                    </div>
                    <div class="spm-modal-body">
                        <!-- Add/Edit Category Form -->
                        <form id="spm-category-form" class="spm-inline-card">
                            <input type="hidden" id="spm-cat-id" name="id" value="0" />
                            <h4 id="spm-cat-form-title">Create Category</h4>
                            
                            <div class="spm-row">
                                <div class="spm-field spm-col-grow">
                                    <label for="spm-cat-name">Category Name</label>
                                    <input type="text" id="spm-cat-name" name="name" required placeholder="e.g. Frontend, Cloud, DevOps" />
                                </div>
                                <div class="spm-field">
                                    <label for="spm-cat-color">Badge Color</label>
                                    <div class="spm-color-picker-wrap">
                                        <input type="color" id="spm-cat-color" name="color_hex" value="#6366f1" />
                                        <span id="spm-color-hex-label">#6366f1</span>
                                    </div>
                                </div>
                            </div>

                            <div class="spm-color-palette">
                                <span class="spm-palette-swatch" data-color="#3b82f6" style="background:#3b82f6;"></span>
                                <span class="spm-palette-swatch" data-color="#10b981" style="background:#10b981;"></span>
                                <span class="spm-palette-swatch" data-color="#f59e0b" style="background:#f59e0b;"></span>
                                <span class="spm-palette-swatch" data-color="#ef4444" style="background:#ef4444;"></span>
                                <span class="spm-palette-swatch" data-color="#8b5cf6" style="background:#8b5cf6;"></span>
                                <span class="spm-palette-swatch" data-color="#ec4899" style="background:#ec4899;"></span>
                                <span class="spm-palette-swatch" data-color="#06b6d4" style="background:#06b6d4;"></span>
                                <span class="spm-palette-swatch" data-color="#14b8a6" style="background:#14b8a6;"></span>
                            </div>

                            <div class="spm-form-actions">
                                <button type="button" class="spm-btn spm-btn-secondary" id="spm-cancel-cat-edit-btn" style="display:none;">Cancel</button>
                                <button type="submit" class="spm-btn spm-btn-primary" id="spm-save-cat-btn">Add Category</button>
                            </div>
                        </form>

                        <!-- Existing Categories List -->
                        <div class="spm-cat-list-section">
                            <h4>Existing Categories</h4>
                            <div id="spm-categories-list" class="spm-categories-list">
                                <!-- Populated dynamically -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Confirmation Prompt -->
            <div id="spm-confirm-modal" class="spm-modal-backdrop">
                <div class="spm-modal spm-modal-sm">
                    <div class="spm-modal-header">
                        <h3 id="spm-confirm-title">Confirm Action</h3>
                        <button type="button" class="spm-modal-close" data-close-modal="spm-confirm-modal">&times;</button>
                    </div>
                    <div class="spm-modal-body">
                        <p id="spm-confirm-message">Are you sure you want to proceed?</p>
                    </div>
                    <div class="spm-modal-footer">
                        <button type="button" class="spm-btn spm-btn-secondary" data-close-modal="spm-confirm-modal">Cancel</button>
                        <button type="button" class="spm-btn spm-btn-danger" id="spm-confirm-yes-btn">Delete</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
} );
