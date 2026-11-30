# Skill Percentage Manager 🎯

[![WordPress](https://img.shields.io/badge/WordPress-6.0+-blue.svg)](https://wordpress.org)
[![PHP](https://img.shields.io/badge/PHP-8.0+-purple.svg)](https://php.net)
[![License: GPL-2.0](https://img.shields.io/badge/License-GPL--2.0-green.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

A clean, responsive, single-user **Skill Percentage Management System** for WordPress, powered by custom MySQL tables (`$wpdb` + `dbDelta`) and high-performance asynchronous AJAX workflows.

---

## ✨ Features

- **Single-User Lock**:
  - Automatically evaluates total registered users.
  - If **0 users** exist: Displays a clean "Create Account" form (Username & Password only). Automatically creates an internal placeholder email (`username@local.skill`) and signs in immediately.
  - If **1 user** exists: Completely disables registration and presents a clean "Sign In" interface.
- **Custom MySQL Database Schema**:
  - `wp_skill_categories`: Manages category names, custom color badges (`color_hex`), and timestamps.
  - `wp_user_skills`: Stores skills with foreign key index to categories, skill names, and proficiency percentages (0–100%).
- **Front-End Only Experience**:
  - Automatically provisions a **"Skill Dashboard"** page containing `[skill_manager_app]` and sets it as the static front page (`http://localhost:8000`).
  - Completely hides the WordPress top admin bar (`show_admin_bar(false)`).
- **Interactive Dashboard & Category Management**:
  - **Category Manager**: Add, edit, or delete categories with a custom color picker and quick preset palette. Includes a confirmation modal warning if deleting a category containing skills.
  - **Add / Edit Skill**: Dynamic category dropdown with inline "+ New Category" shortcut, skill name input, and an interactive range slider synced to a numeric field.
  - **Animated Color-Coded Progress Bars**:
    - `0–39%`: Coral / Red (Beginner)
    - `40–69%`: Amber / Gold (Intermediate)
    - `70–89%`: Royal Blue (Advanced)
    - `90–100%`: Emerald Green (Expert)
  - **Quick Adjust**: Dedicated `[-5%]` and `[+5%]` buttons on each skill card for instant live tweaks.
  - **Search & Filters**: Live search input and category filter pills with color indicators.
  - **Instant Toast Notifications**: Non-blocking alerts on every AJAX action.

---

## 📁 Repository Structure

```
skill-percentage-manager/
├── skill-percentage-manager.php       # Plugin bootstrap, hooks, and shortcode
├── includes/
│   ├── class-spm-database.php         # Custom schema & dbDelta() provisioning
│   └── class-spm-ajax.php             # Secure AJAX endpoints (Auth, CRUD, Nonces)
├── assets/
│   ├── css/
│   │   └── skill-manager.css          # Mobile-first CSS Grid & Flexbox styling
│   └── js/
│       └── skill-manager.js           # Reactive dashboard, modals, slider sync, toasts
├── .gitignore
└── README.md
```

---

## 🚀 Installation & Deployment

### Local / Standard WordPress
1. Clone or download this repository into your WordPress plugins folder:
   ```bash
   cd wp-content/plugins/
   git clone https://github.com/dleiszarjeisalther/skill-percentage-manager.git
   ```
2. Activate the plugin via WP-CLI:
   ```bash
   wp plugin activate skill-percentage-manager
   ```
   *Or activate via the WordPress Plugins menu.*
3. Visit `http://localhost:8000` to access the Skill Dashboard directly.

### Deploying to Pantheon.io
1. In your Pantheon site repository, navigate to `wp-content/plugins/`:
   ```bash
   cd wp-content/plugins/
   git submodule add https://github.com/dleiszarjeisalther/skill-percentage-manager.git skill-percentage-manager
   git commit -am "Add Skill Percentage Manager plugin"
   git push origin master
   ```
2. In your Pantheon dashboard, activate the plugin under **WordPress Admin** or via Terminus:
   ```bash
   terminus wp <site>.<env> -- plugin activate skill-percentage-manager
   ```

---

## 🔒 Security

- All AJAX operations are protected with `wp_verify_nonce()`.
- Data inputs are sanitized with `sanitize_text_field()`, `sanitize_hex_color()`, and `absint()`.
- State-changing actions enforce `is_user_logged_in()` authorization checks.
