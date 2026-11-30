/**
 * Skill Percentage Manager - Frontend JavaScript
 * Modern reactive dashboard with real-time AJAX syncing, search, filtering, and toasts
 */

(function ($) {
    'use strict';

    // Global configuration from wp_localize_script
    const config = window.spmData || {
        ajaxUrl: '/wp-admin/admin-ajax.php',
        nonce: '',
        isLoggedIn: false,
        userCount: 0,
        siteUrl: '/'
    };

    // State management
    const state = {
        categories: [],
        skills: [],
        stats: {},
        activeFilter: 'all',
        searchQuery: '',
        pendingConfirmAction: null
    };

    /* ==========================================================================
       Toast Notifications
       ========================================================================== */
    function showToast(message, type = 'success') {
        const container = document.getElementById('spm-toast-container');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `spm-toast spm-toast-${type}`;

        let iconSvg = '';
        if (type === 'success') {
            iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>';
        } else if (type === 'error') {
            iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#ef4444" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>';
        } else {
            iconSvg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>';
        }

        toast.innerHTML = `
            <span class="spm-toast-icon">${iconSvg}</span>
            <span class="spm-toast-msg">${escapeHtml(message)}</span>
        `;

        container.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-10px)';
            setTimeout(() => toast.remove(), 250);
        }, 3200);
    }

    function escapeHtml(text) {
        if (!text) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /* ==========================================================================
       Modal Helpers
       ========================================================================== */
    function openModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeModal(id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = '';
        }
    }

    function setupModals() {
        document.querySelectorAll('[data-close-modal]').forEach(btn => {
            btn.addEventListener('click', function () {
                const modalId = this.getAttribute('data-close-modal');
                closeModal(modalId);
            });
        });

        // Close on backdrop click
        document.querySelectorAll('.spm-modal-backdrop').forEach(backdrop => {
            backdrop.addEventListener('click', function (e) {
                if (e.target === this) {
                    closeModal(this.id);
                }
            });
        });
    }

    /* ==========================================================================
       Authentication Handlers (Registration, Login, Logout)
       ========================================================================== */
    function setupAuth() {
        // Register form
        const regForm = document.getElementById('spm-register-form');
        if (regForm) {
            regForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const btn = document.getElementById('spm-reg-btn');
                const username = document.getElementById('spm-reg-username').value.trim();
                const password = document.getElementById('spm-reg-password').value.trim();

                btn.disabled = true;
                btn.querySelector('span').textContent = 'Creating account...';

                $.post(config.ajaxUrl, {
                    action: 'spm_register',
                    nonce: config.nonce,
                    username: username,
                    password: password
                }).done(function (res) {
                    if (res.success) {
                        showToast(res.data.message || 'Account created successfully!', 'success');
                        setTimeout(() => window.location.reload(), 800);
                    } else {
                        showToast(res.data.message || 'Registration failed.', 'error');
                        btn.disabled = false;
                        btn.querySelector('span').textContent = 'Create Account & Sign In';
                    }
                }).fail(function () {
                    showToast('Connection error. Please try again.', 'error');
                    btn.disabled = false;
                    btn.querySelector('span').textContent = 'Create Account & Sign In';
                });
            });
        }

        // Login form
        const loginForm = document.getElementById('spm-login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', function (e) {
                e.preventDefault();
                const btn = document.getElementById('spm-login-btn');
                const username = document.getElementById('spm-login-username').value.trim();
                const password = document.getElementById('spm-login-password').value.trim();

                btn.disabled = true;
                btn.querySelector('span').textContent = 'Signing in...';

                $.post(config.ajaxUrl, {
                    action: 'spm_login',
                    nonce: config.nonce,
                    username: username,
                    password: password
                }).done(function (res) {
                    if (res.success) {
                        showToast(res.data.message || 'Welcome back!', 'success');
                        setTimeout(() => window.location.reload(), 600);
                    } else {
                        showToast(res.data.message || 'Invalid credentials.', 'error');
                        btn.disabled = false;
                        btn.querySelector('span').textContent = 'Sign In';
                    }
                }).fail(function () {
                    showToast('Connection error. Please try again.', 'error');
                    btn.disabled = false;
                    btn.querySelector('span').textContent = 'Sign In';
                });
            });
        }

        // Logout button
        const logoutBtn = document.getElementById('spm-logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', function () {
                if (!confirm('Are you sure you want to sign out?')) return;
                $.post(config.ajaxUrl, {
                    action: 'spm_logout',
                    nonce: config.nonce
                }).always(function () {
                    showToast('Logged out successfully.', 'info');
                    setTimeout(() => window.location.reload(), 500);
                });
            });
        }
    }

    /* ==========================================================================
       Dashboard Data Fetching & Rendering
       ========================================================================== */
    function fetchDashboardData() {
        if (!config.isLoggedIn) return;

        $.post(config.ajaxUrl, {
            action: 'spm_get_data',
            nonce: config.nonce
        }).done(function (res) {
            if (res.success && res.data) {
                state.categories = res.data.categories || [];
                state.skills = res.data.skills || [];
                state.stats = res.data.stats || {};
                renderDashboard();
            } else {
                showToast(res.data.message || 'Failed to load skill data.', 'error');
            }
        }).fail(function () {
            showToast('Unable to connect to server.', 'error');
        });
    }

    function renderDashboard() {
        renderStats();
        renderFilterPills();
        populateCategoryDropdown();
        renderCategoriesListInModal();
        renderSkillsContent();
    }

    function renderStats() {
        document.getElementById('spm-stat-cats').textContent = state.stats.total_categories || 0;
        document.getElementById('spm-stat-skills').textContent = state.stats.total_skills || 0;
        document.getElementById('spm-stat-avg').textContent = (state.stats.overall_average || 0) + '%';
        
        const topEl = document.getElementById('spm-stat-top');
        if (state.stats.top_skill_name && state.stats.top_skill_name !== 'N/A') {
            topEl.textContent = `${state.stats.top_skill_name} (${state.stats.top_skill_pct}%)`;
            topEl.title = `${state.stats.top_skill_name} (${state.stats.top_skill_pct}%)`;
        } else {
            topEl.textContent = 'None yet';
            topEl.title = '';
        }
    }

    function renderFilterPills() {
        const container = document.getElementById('spm-category-pills');
        if (!container) return;

        let html = `
            <button type="button" class="spm-pill ${state.activeFilter === 'all' ? 'active' : ''}" data-category-id="all">
                All Skills (${state.skills.length})
            </button>
        `;

        state.categories.forEach(cat => {
            const isActive = String(state.activeFilter) === String(cat.id);
            const count = state.skills.filter(s => String(s.category_id) === String(cat.id)).length;
            html += `
                <button type="button" class="spm-pill ${isActive ? 'active' : ''}" data-category-id="${cat.id}">
                    <span class="spm-pill-dot" style="background:${cat.color_hex};"></span>
                    ${escapeHtml(cat.name)} (${count})
                </button>
            `;
        });

        container.innerHTML = html;

        container.querySelectorAll('.spm-pill').forEach(pill => {
            pill.addEventListener('click', function () {
                state.activeFilter = this.getAttribute('data-category-id');
                renderFilterPills();
                renderSkillsContent();
            });
        });
    }

    function populateCategoryDropdown() {
        const select = document.getElementById('spm-skill-category');
        if (!select) return;

        const currentVal = select.value;
        let html = '<option value="">Select a Category</option>';

        state.categories.forEach(cat => {
            html += `<option value="${cat.id}">${escapeHtml(cat.name)}</option>`;
        });

        select.innerHTML = html;
        if (currentVal) select.value = currentVal;
    }

    function renderCategoriesListInModal() {
        const list = document.getElementById('spm-categories-list');
        if (!list) return;

        if (state.categories.length === 0) {
            list.innerHTML = '<p class="spm-hint" style="text-align:left;">No categories created yet.</p>';
            return;
        }

        let html = '';
        state.categories.forEach(cat => {
            html += `
                <div class="spm-cat-item">
                    <div class="spm-cat-item-left">
                        <span class="spm-cat-color-dot" style="background:${cat.color_hex};"></span>
                        <strong>${escapeHtml(cat.name)}</strong>
                        <span class="spm-hint" style="margin:0;">(${cat.skill_count} skills, ${cat.avg_percentage}% avg)</span>
                    </div>
                    <div class="spm-cat-actions">
                        <button type="button" class="spm-btn-icon spm-edit-cat-btn" data-id="${cat.id}" data-name="${escapeHtml(cat.name)}" data-color="${cat.color_hex}" title="Edit Category">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>
                        </button>
                        <button type="button" class="spm-btn-icon spm-btn-icon-danger spm-del-cat-btn" data-id="${cat.id}" data-name="${escapeHtml(cat.name)}" title="Delete Category">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        </button>
                    </div>
                </div>
            `;
        });

        list.innerHTML = html;

        // Bind Category Edit buttons
        list.querySelectorAll('.spm-edit-cat-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const color = this.getAttribute('data-color');

                document.getElementById('spm-cat-id').value = id;
                document.getElementById('spm-cat-name').value = name;
                document.getElementById('spm-cat-color').value = color;
                document.getElementById('spm-color-hex-label').textContent = color;
                document.getElementById('spm-cat-form-title').textContent = 'Edit Category';
                document.getElementById('spm-save-cat-btn').textContent = 'Update Category';
                document.getElementById('spm-cancel-cat-edit-btn').style.display = 'inline-flex';
            });
        });

        // Bind Category Delete buttons
        list.querySelectorAll('.spm-del-cat-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                promptDeleteCategory(id, name, false);
            });
        });
    }

    function renderSkillsContent() {
        const container = document.getElementById('spm-content-area');
        if (!container) return;

        // Empty state: No categories at all
        if (state.categories.length === 0) {
            container.innerHTML = `
                <div class="spm-empty-state">
                    <div class="spm-empty-icon">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h7"/></svg>
                    </div>
                    <h3 class="spm-empty-title">No categories yet</h3>
                    <p class="spm-empty-desc">Create your first category (such as Frontend, Backend, or DevOps) to start organizing skills.</p>
                    <button type="button" class="spm-btn spm-btn-primary" id="spm-empty-add-cat-btn">
                        + Create Category
                    </button>
                </div>
            `;
            document.getElementById('spm-empty-add-cat-btn').addEventListener('click', () => {
                openModal('spm-category-modal');
            });
            return;
        }

        // Filter categories according to active filter
        let targetCategories = state.categories;
        if (state.activeFilter !== 'all') {
            targetCategories = state.categories.filter(c => String(c.id) === String(state.activeFilter));
        }

        const query = state.searchQuery.toLowerCase().trim();
        let totalMatchedSkills = 0;
        let html = '';

        targetCategories.forEach(cat => {
            let catSkills = state.skills.filter(s => String(s.category_id) === String(cat.id));
            if (query) {
                catSkills = catSkills.filter(s => s.skill_name.toLowerCase().includes(query));
            }

            // If a search query is active and this category has no matches, omit it
            if (query && catSkills.length === 0) {
                return;
            }

            totalMatchedSkills += catSkills.length;

            // Compute category average for this block
            const catAvg = catSkills.length > 0 
                ? Math.round(catSkills.reduce((acc, s) => acc + parseInt(s.percentage, 10), 0) / catSkills.length)
                : 0;

            html += `
                <div class="spm-category-block" data-category-id="${cat.id}">
                    <div class="spm-category-header">
                        <div class="spm-category-badge">
                            <span class="spm-cat-color-dot" style="background:${cat.color_hex};"></span>
                            <h3 class="spm-category-title">${escapeHtml(cat.name)}</h3>
                            <span class="spm-cat-avg-badge">${catAvg}% Avg (${catSkills.length})</span>
                        </div>
                        <div class="spm-cat-actions">
                            <button type="button" class="spm-btn-icon spm-edit-cat-btn" data-id="${cat.id}" data-name="${escapeHtml(cat.name)}" data-color="${cat.color_hex}" title="Edit Category">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>
                            </button>
                            <button type="button" class="spm-btn-icon spm-btn-icon-danger spm-del-cat-btn" data-id="${cat.id}" data-name="${escapeHtml(cat.name)}" title="Delete Category">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                            </button>
                        </div>
                    </div>

                    ${catSkills.length === 0 ? `
                        <div class="spm-empty-state" style="padding:1.5rem; background:transparent;">
                            <p class="spm-empty-desc" style="margin:0 0 0.85rem;">No skills in this category yet.</p>
                            <button type="button" class="spm-btn spm-btn-secondary spm-inline-add-skill-btn" data-category-id="${cat.id}">
                                + Add Skill to ${escapeHtml(cat.name)}
                            </button>
                        </div>
                    ` : `
                        <div class="spm-skills-grid">
                            ${catSkills.map(s => renderSkillCard(s)).join('')}
                        </div>
                    `}
                </div>
            `;
        });

        if (query && totalMatchedSkills === 0) {
            html = `
                <div class="spm-empty-state">
                    <h3 class="spm-empty-title">No matching skills found</h3>
                    <p class="spm-empty-desc">No skills match the query "${escapeHtml(state.searchQuery)}".</p>
                </div>
            `;
        }

        container.innerHTML = html;
        bindSkillCardActions(container);
    }

    function getPercentageClass(pct) {
        pct = parseInt(pct, 10);
        if (pct >= 90) return 'spm-pct-expert';
        if (pct >= 70) return 'spm-pct-high';
        if (pct >= 40) return 'spm-pct-mid';
        return 'spm-pct-low';
    }

    function renderSkillCard(skill) {
        const pct = parseInt(skill.percentage, 10);
        const colorClass = getPercentageClass(pct);

        return `
            <div class="spm-skill-card" data-skill-id="${skill.id}">
                <div class="spm-skill-top">
                    <h4 class="spm-skill-name">${escapeHtml(skill.skill_name)}</h4>
                    <div class="spm-skill-actions">
                        <button type="button" class="spm-btn-icon spm-edit-skill-btn" 
                                data-id="${skill.id}" 
                                data-name="${escapeHtml(skill.skill_name)}" 
                                data-category="${skill.category_id}" 
                                data-percentage="${pct}" 
                                title="Edit Skill">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>
                        </button>
                        <button type="button" class="spm-btn-icon spm-btn-icon-danger spm-del-skill-btn" 
                                data-id="${skill.id}" 
                                data-name="${escapeHtml(skill.skill_name)}" 
                                title="Delete Skill">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                        </button>
                    </div>
                </div>

                <div class="spm-progress-wrapper">
                    <div class="spm-progress-meta">
                        <span style="color:var(--spm-text-muted); font-size:0.75rem; text-transform:uppercase;">Mastery</span>
                        <span class="spm-card-pct" style="font-size:0.85rem;">${pct}%</span>
                    </div>
                    <div class="spm-progress-track">
                        <div class="spm-progress-fill ${colorClass}" style="width: ${pct}%;"></div>
                    </div>
                </div>

                <div class="spm-skill-footer">
                    <div class="spm-quick-adjust">
                        <button type="button" class="spm-adj-btn" data-id="${skill.id}" data-delta="-5" title="Decrease 5%">-5%</button>
                        <button type="button" class="spm-adj-btn" data-id="${skill.id}" data-delta="+5" title="Increase 5%">+5%</button>
                    </div>
                    <span class="spm-skill-updated">${skill.category_name ? escapeHtml(skill.category_name) : ''}</span>
                </div>
            </div>
        `;
    }

    function bindSkillCardActions(container) {
        // Quick +/- adjustment buttons
        container.querySelectorAll('.spm-adj-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = parseInt(this.getAttribute('data-id'), 10);
                const delta = parseInt(this.getAttribute('data-delta'), 10);
                adjustSkillPercentage(id, delta);
            });
        });

        // Inline "+ Add Skill" in empty category
        container.querySelectorAll('.spm-inline-add-skill-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const catId = this.getAttribute('data-category-id');
                openSkillModal(0, '', catId, 50);
            });
        });

        // Edit Skill buttons
        container.querySelectorAll('.spm-edit-skill-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const catId = this.getAttribute('data-category');
                const pct = this.getAttribute('data-percentage');
                openSkillModal(id, name, catId, pct);
            });
        });

        // Delete Skill buttons
        container.querySelectorAll('.spm-del-skill-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                promptDeleteSkill(id, name);
            });
        });

        // Category Edit/Delete from category header
        container.querySelectorAll('.spm-edit-cat-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                const color = this.getAttribute('data-color');
                openCategoryModalForEdit(id, name, color);
            });
        });

        container.querySelectorAll('.spm-del-cat-btn').forEach(btn => {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const name = this.getAttribute('data-name');
                promptDeleteCategory(id, name, false);
            });
        });
    }

    /* ==========================================================================
       Skill Operations (Add / Edit / Adjust / Delete)
       ========================================================================== */
    function openSkillModal(id = 0, name = '', categoryId = '', percentage = 50) {
        document.getElementById('spm-skill-id').value = id || 0;
        document.getElementById('spm-skill-name').value = name || '';
        document.getElementById('spm-skill-category').value = categoryId || '';
        document.getElementById('spm-skill-range').value = percentage;
        document.getElementById('spm-skill-number').value = percentage;
        document.getElementById('spm-range-display').textContent = percentage + '%';

        const title = id ? 'Edit Skill' : 'Add New Skill';
        document.getElementById('spm-skill-modal-title').textContent = title;
        document.getElementById('spm-save-skill-btn').textContent = id ? 'Update Skill' : 'Add Skill';

        openModal('spm-skill-modal');
    }

    function setupSkillModalSync() {
        const range = document.getElementById('spm-skill-range');
        const number = document.getElementById('spm-skill-number');
        const display = document.getElementById('spm-range-display');

        if (!range || !number) return;

        range.addEventListener('input', function () {
            number.value = this.value;
            display.textContent = this.value + '%';
        });

        number.addEventListener('input', function () {
            let val = parseInt(this.value, 10);
            if (isNaN(val)) val = 0;
            val = Math.max(0, Math.min(100, val));
            range.value = val;
            display.textContent = val + '%';
        });

        // Save skill form
        const form = document.getElementById('spm-skill-form');
        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                const saveBtn = document.getElementById('spm-save-skill-btn');
                saveBtn.disabled = true;

                const payload = {
                    action: 'spm_save_skill',
                    nonce: config.nonce,
                    id: document.getElementById('spm-skill-id').value,
                    skill_name: document.getElementById('spm-skill-name').value.trim(),
                    category_id: document.getElementById('spm-skill-category').value,
                    percentage: document.getElementById('spm-skill-range').value
                };

                $.post(config.ajaxUrl, payload).done(function (res) {
                    if (res.success) {
                        showToast(res.data.message || 'Skill saved!', 'success');
                        closeModal('spm-skill-modal');
                        fetchDashboardData();
                    } else {
                        showToast(res.data.message || 'Failed to save skill.', 'error');
                    }
                }).fail(function () {
                    showToast('Connection error.', 'error');
                }).always(function () {
                    saveBtn.disabled = false;
                });
            });
        }
    }

    function adjustSkillPercentage(skillId, delta) {
        // Optimistic UI update
        const card = document.querySelector(`.spm-skill-card[data-skill-id="${skillId}"]`);
        if (card) {
            const pctEl = card.querySelector('.spm-card-pct');
            const fillEl = card.querySelector('.spm-progress-fill');
            let cur = parseInt(pctEl.textContent, 10) || 0;
            let next = Math.max(0, Math.min(100, cur + delta));
            pctEl.textContent = next + '%';
            fillEl.style.width = next + '%';
            fillEl.className = `spm-progress-fill ${getPercentageClass(next)}`;
        }

        $.post(config.ajaxUrl, {
            action: 'spm_adjust_percentage',
            nonce: config.nonce,
            id: skillId,
            delta: delta
        }).done(function (res) {
            if (res.success) {
                showToast(res.data.message, 'success');
                // Refresh full data to update averages and stats
                fetchDashboardData();
            } else {
                showToast(res.data.message || 'Could not adjust percentage.', 'error');
                fetchDashboardData();
            }
        }).fail(function () {
            showToast('Connection error.', 'error');
            fetchDashboardData();
        });
    }

    function promptDeleteSkill(skillId, skillName) {
        document.getElementById('spm-confirm-title').textContent = 'Delete Skill';
        document.getElementById('spm-confirm-message').textContent = `Are you sure you want to permanently delete "${skillName}"?`;
        
        state.pendingConfirmAction = function () {
            $.post(config.ajaxUrl, {
                action: 'spm_delete_skill',
                nonce: config.nonce,
                id: skillId
            }).done(function (res) {
                if (res.success) {
                    showToast(`Deleted skill "${skillName}".`, 'success');
                    closeModal('spm-confirm-modal');
                    fetchDashboardData();
                } else {
                    showToast(res.data.message || 'Failed to delete skill.', 'error');
                }
            }).fail(function () {
                showToast('Connection error.', 'error');
            });
        };

        openModal('spm-confirm-modal');
    }

    /* ==========================================================================
       Category Operations (Create / Edit / Delete)
       ========================================================================== */
    function openCategoryModalForEdit(id, name, color) {
        openModal('spm-category-modal');
        document.getElementById('spm-cat-id').value = id;
        document.getElementById('spm-cat-name').value = name;
        document.getElementById('spm-cat-color').value = color;
        document.getElementById('spm-color-hex-label').textContent = color;
        document.getElementById('spm-cat-form-title').textContent = 'Edit Category';
        document.getElementById('spm-save-cat-btn').textContent = 'Update Category';
        document.getElementById('spm-cancel-cat-edit-btn').style.display = 'inline-flex';
    }

    function setupCategoryForm() {
        const form = document.getElementById('spm-category-form');
        const colorInput = document.getElementById('spm-cat-color');
        const colorLabel = document.getElementById('spm-color-hex-label');
        const cancelBtn = document.getElementById('spm-cancel-cat-edit-btn');

        if (colorInput && colorLabel) {
            colorInput.addEventListener('input', function () {
                colorLabel.textContent = this.value;
            });
        }

        // Palette swatches
        document.querySelectorAll('.spm-palette-swatch').forEach(swatch => {
            swatch.addEventListener('click', function () {
                const color = this.getAttribute('data-color');
                if (colorInput) colorInput.value = color;
                if (colorLabel) colorLabel.textContent = color;
            });
        });

        // Cancel edit reset
        if (cancelBtn) {
            cancelBtn.addEventListener('click', resetCategoryForm);
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                const saveBtn = document.getElementById('spm-save-cat-btn');
                saveBtn.disabled = true;

                const payload = {
                    action: 'spm_save_category',
                    nonce: config.nonce,
                    id: document.getElementById('spm-cat-id').value,
                    name: document.getElementById('spm-cat-name').value.trim(),
                    color_hex: document.getElementById('spm-cat-color').value
                };

                $.post(config.ajaxUrl, payload).done(function (res) {
                    if (res.success) {
                        showToast(res.data.message || 'Category saved!', 'success');
                        resetCategoryForm();
                        fetchDashboardData();
                    } else {
                        showToast(res.data.message || 'Failed to save category.', 'error');
                    }
                }).fail(function () {
                    showToast('Connection error.', 'error');
                }).always(function () {
                    saveBtn.disabled = false;
                });
            });
        }
    }

    function resetCategoryForm() {
        const form = document.getElementById('spm-category-form');
        if (form) form.reset();
        document.getElementById('spm-cat-id').value = 0;
        document.getElementById('spm-cat-color').value = '#6366f1';
        document.getElementById('spm-color-hex-label').textContent = '#6366f1';
        document.getElementById('spm-cat-form-title').textContent = 'Create Category';
        document.getElementById('spm-save-cat-btn').textContent = 'Add Category';
        const cancelBtn = document.getElementById('spm-cancel-cat-edit-btn');
        if (cancelBtn) cancelBtn.style.display = 'none';
    }

    function promptDeleteCategory(categoryId, categoryName, force = false) {
        $.post(config.ajaxUrl, {
            action: 'spm_delete_category',
            nonce: config.nonce,
            id: categoryId,
            force_delete: force ? 1 : 0
        }).done(function (res) {
            if (res.success) {
                showToast(`Deleted category "${categoryName}".`, 'success');
                closeModal('spm-confirm-modal');
                fetchDashboardData();
            } else if (res.data && res.data.requires_confirmation) {
                // Show confirmation modal
                document.getElementById('spm-confirm-title').textContent = 'Warning: Skills Inside Category';
                document.getElementById('spm-confirm-message').textContent = res.data.message;
                
                state.pendingConfirmAction = function () {
                    promptDeleteCategory(categoryId, categoryName, true);
                };

                openModal('spm-confirm-modal');
            } else {
                showToast(res.data.message || 'Could not delete category.', 'error');
            }
        }).fail(function () {
            showToast('Connection error.', 'error');
        });
    }

    /* ==========================================================================
       Initialization
       ========================================================================== */
    $(document).ready(function () {
        setupModals();
        setupAuth();

        if (config.isLoggedIn) {
            setupSkillModalSync();
            setupCategoryForm();

            // Toolbar search input
            const searchInput = document.getElementById('spm-search-input');
            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    state.searchQuery = this.value;
                    renderSkillsContent();
                });
            }

            // Header button listeners
            const openCatBtn = document.getElementById('spm-open-categories-btn');
            if (openCatBtn) {
                openCatBtn.addEventListener('click', () => {
                    resetCategoryForm();
                    openModal('spm-category-modal');
                });
            }

            const openAddSkillBtn = document.getElementById('spm-open-add-skill-btn');
            if (openAddSkillBtn) {
                openAddSkillBtn.addEventListener('click', () => {
                    openSkillModal(0, '', '', 50);
                });
            }

            // Quick add category from skill modal
            const quickAddCatBtn = document.getElementById('spm-quick-add-cat-btn');
            if (quickAddCatBtn) {
                quickAddCatBtn.addEventListener('click', () => {
                    closeModal('spm-skill-modal');
                    resetCategoryForm();
                    openModal('spm-category-modal');
                });
            }

            // Global Confirmation Modal Yes button
            const confirmYesBtn = document.getElementById('spm-confirm-yes-btn');
            if (confirmYesBtn) {
                confirmYesBtn.addEventListener('click', function () {
                    if (typeof state.pendingConfirmAction === 'function') {
                        state.pendingConfirmAction();
                        state.pendingConfirmAction = null;
                    }
                });
            }

            // Initial data load
            fetchDashboardData();
        }
    });

})(jQuery);
