/**
 * Driftlist Family Web App Main Frontend Controller
 */

document.addEventListener('DOMContentLoaded', () => {
  window.CadenceApp = {
    // State
    user: null,
    activeTenant: null,
    tenants: [],
    members: [],
    categories: [],
    tasks: [],
    filteredTasks: [],
    analytics: null,
    
    // Filters & View
    currentView: 'feed', // 'feed', 'focus', 'analytics', 'archive'
    energyBudget: null, // null, 15, 45, 90
    maxMinutesFilter: null, // null, 15, 30, 60
    categoryFilter: 'all',
    assigneeFilter: 'all',
    searchQuery: '',
    
    // Modals
    activeModal: null, // 'auth', 'task', 'snooze', 'backdate', 'household', 'invite'
    authTab: 'login', // 'login', 'register'
    editingTask: null,
    snoozingTask: null,
    backdatingTask: null,
    
    // Undo Toast
    undoToast: null,
    undoTimer: null,

    // Initialization
    async init() {
      this.bindEvents();
      await this.checkAuth();
      if (this.user) {
        await this.loadAllData();
      } else {
        this.render();
        this.openModal('auth');
      }

      // Re-evaluate decay every 30s
      setInterval(() => {
        if (this.tasks.length > 0) {
          this.recalculateAndRender();
        }
      }, 30000);
    },

    // API Helper
    async api(endpoint, method = 'GET', data = null) {
      const basePath = (window.DRIFTLIST_BASE_PATH || (window.location.pathname.startsWith('/driftlist') ? '/driftlist/' : '/')).replace(/\/+$/, '') + '/';
      const cleanEndpoint = endpoint.replace(/^\/+/, '');
      const fullUrl = `${basePath}${cleanEndpoint}`;

      const headers = {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      };
      
      const token = localStorage.getItem('driftlist_session');
      if (token) {
        headers['Authorization'] = `Bearer ${token}`;
      }

      if (method !== 'GET' && method !== 'HEAD') {
        const csrfCookie = document.cookie.split('; ').find(r => r.startsWith('driftlist_csrf='))?.split('=')[1];
        const csrfToken = window.DRIFTLIST_CSRF_TOKEN || (csrfCookie ? decodeURIComponent(csrfCookie) : '');
        if (csrfToken) {
          headers['X-CSRF-Token'] = csrfToken;
        }
      }

      const options = {
        method,
        headers,
        credentials: 'same-origin',
      };
      if (data && (method === 'POST' || method === 'PUT')) {
        options.body = JSON.stringify(data);
      }

      try {
        const response = await fetch(fullUrl, options);
        let json;
        try {
          json = await response.json();
        } catch (e) {
          json = { error: `Server error (${response.status})` };
        }

        if (!response.ok || json.success === false) {
          throw new Error(json.error || `HTTP ${response.status}`);
        }
        return json;
      } catch (err) {
        console.error(`API Error on ${fullUrl}:`, err);
        throw err;
      }
    },

    // Auth
    async checkAuth() {
      try {
        const res = await this.api('/api/auth/me');
        if (res.authenticated && res.user) {
          this.user = res.user;
          this.activeTenant = res.active_tenant;
          this.renderUserHeader();
        } else {
          this.user = null;
          this.activeTenant = null;
        }
      } catch (e) {
        this.user = null;
        this.activeTenant = null;
      }
    },

    async handleLogin(email, password) {
      this.showLoading(true);
      try {
        const res = await this.api('/api/auth/login', 'POST', { email, password });
        if (res.data?.session_token) {
          localStorage.setItem('driftlist_session', res.data.session_token);
        }
        this.user = res.data.user;
        this.activeTenant = res.data.active_tenant;
        this.closeModal();
        this.renderUserHeader();
        await this.loadAllData();
        this.showNotification(`Welcome back, ${this.user.display_name}!`, 'success');
      } catch (err) {
        this.showNotification(err.message || 'Login failed', 'error');
      } finally {
        this.showLoading(false);
      }
    },

    async handleRegister(email, password, displayName, householdName) {
      this.showLoading(true);
      try {
        const res = await this.api('/api/auth/register', 'POST', {
          email,
          password,
          display_name: displayName,
          household_name: householdName,
        });
        if (res.data?.session_token) {
          localStorage.setItem('driftlist_session', res.data.session_token);
        }
        this.user = res.data.user;
        this.activeTenant = res.data.active_tenant;
        this.closeModal();
        this.renderUserHeader();
        await this.loadAllData();
        this.showNotification(`Household "${this.activeTenant.name}" created!`, 'success');
      } catch (err) {
        this.showNotification(err.message || 'Registration failed', 'error');
      } finally {
        this.showLoading(false);
      }
    },

    async handleLogout() {
      try {
        await this.api('/api/auth/logout', 'POST');
      } catch (e) {}
      localStorage.removeItem('driftlist_session');
      this.user = null;
      this.activeTenant = null;
      this.tasks = [];
      this.render();
      this.openModal('auth');
    },

    // Data Loading
    async loadAllData() {
      if (!this.user) return;
      this.showLoading(true);
      try {
        await Promise.all([
          this.loadTenants(),
          this.loadCategories(),
          this.loadMembers(),
          this.loadTasks(),
        ]);
        this.render();
      } catch (err) {
        this.showNotification('Error loading data: ' + err.message, 'error');
      } finally {
        this.showLoading(false);
      }
    },

    async loadTenants() {
      const res = await this.api('/api/tenants');
      this.tenants = res.data || [];
    },

    async loadCategories() {
      const res = await this.api('/api/categories');
      this.categories = res.data || [];
    },

    async loadMembers() {
      if (!this.activeTenant) return;
      const res = await this.api('/api/tenants/members');
      this.members = res.data || [];
    },

    async loadTasks() {
      if (!this.activeTenant) return;
      const res = await this.api('/api/tasks');
      this.tasks = res.data || [];
      this.recalculateAndRender();
    },

    async loadAnalytics() {
      if (!this.activeTenant) return;
      const res = await this.api('/api/analytics');
      this.analytics = res.data || null;
      this.renderAnalyticsView();
    },

    // Cadence Recalculation & Sorting
    recalculateAndRender() {
      const now = new Date();
      const scored = this.tasks.map(task => {
        const metrics = CadenceMath.calculatePriorityScore(task, now);
        return { ...task, ...metrics };
      });

      // Filter
      let filtered = scored;

      // Filter by category
      if (this.categoryFilter !== 'all') {
        filtered = filtered.filter(t => t.category_id === this.categoryFilter);
      }

      // Filter by assignee
      if (this.assigneeFilter === 'me') {
        filtered = filtered.filter(t => t.assigned_user_id === this.user?.id);
      } else if (this.assigneeFilter === 'unassigned') {
        filtered = filtered.filter(t => !t.assigned_user_id);
      } else if (this.assigneeFilter !== 'all') {
        filtered = filtered.filter(t => t.assigned_user_id === this.assigneeFilter);
      }

      // Filter by quick wins / max minutes
      if (this.maxMinutesFilter) {
        filtered = filtered.filter(t => (t.estimated_minutes || 15) <= this.maxMinutesFilter);
      }

      // Filter by search
      if (this.searchQuery.trim()) {
        const q = this.searchQuery.toLowerCase();
        filtered = filtered.filter(t => 
          (t.title && t.title.toLowerCase().includes(q)) ||
          (t.category_name && t.category_name.toLowerCase().includes(q))
        );
      }

      // Dynamic Priority Sort (Descending by priority score)
      filtered.sort((a, b) => b.priority_score - a.priority_score);

      // Handle Energy Budget Focus Queue
      if (this.energyBudget && this.currentView === 'focus') {
        const focusResult = CadenceMath.generateFocusQueue(filtered, this.energyBudget);
        this.filteredTasks = focusResult.tasks;
        this.focusMinutes = focusResult.total_minutes;
      } else {
        this.filteredTasks = filtered;
      }

      this.renderTaskList();
      this.renderFilterChips();
    },

    // Task Actions
    async markTaskDone(taskId) {
      const task = this.tasks.find(t => t.id === taskId);
      if (!task) return;

      // Visual optimistic feedback
      const cardEl = document.getElementById(`task-card-${taskId}`);
      if (cardEl) {
        cardEl.classList.add('opacity-40', 'scale-95');
      }

      try {
        const res = await this.api(`/api/tasks/${taskId}/complete`, 'POST');
        const updatedTask = res.data.task;
        const completionId = res.data.completion_id;

        // Update in state
        this.tasks = this.tasks.map(t => t.id === taskId ? updatedTask : t);
        this.recalculateAndRender();

        // Trigger 6-second undo toast
        this.showUndoToast({
          completionId,
          taskId,
          title: task.title,
          isMinorTouchUp: res.data.is_minor_touch_up,
        });

      } catch (err) {
        this.showNotification('Error completing task: ' + err.message, 'error');
        this.recalculateAndRender();
      }
    },

    async undoTaskCompletion(completionId) {
      try {
        const res = await this.api('/api/tasks/undo', 'POST', { completion_id: completionId });
        const restoredTask = res.data.task;
        this.tasks = this.tasks.map(t => t.id === restoredTask.id ? restoredTask : t);
        this.hideUndoToast();
        this.recalculateAndRender();
        this.showNotification('Completion undone!', 'success');
      } catch (err) {
        this.showNotification('Error undoing completion: ' + err.message, 'error');
      }
    },

    async saveTask(formData) {
      this.showLoading(true);
      try {
        if (this.editingTask) {
          const res = await this.api(`/api/tasks/${this.editingTask.id}`, 'PUT', formData);
          this.tasks = this.tasks.map(t => t.id === this.editingTask.id ? res.data : t);
          this.showNotification('Task updated!', 'success');
        } else {
          const res = await this.api('/api/tasks', 'POST', formData);
          this.tasks.unshift(res.data);
          this.showNotification('Task created!', 'success');
        }
        this.closeModal();
        this.recalculateAndRender();
      } catch (err) {
        this.showNotification(err.message, 'error');
      } finally {
        this.showLoading(false);
      }
    },

    async deleteTask(taskId) {
      if (!confirm('Are you sure you want to delete this task?')) return;
      try {
        await this.api(`/api/tasks/${taskId}`, 'DELETE');
        this.tasks = this.tasks.filter(t => t.id !== taskId);
        this.recalculateAndRender();
        this.showNotification('Task deleted', 'success');
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    async snoozeTask(taskId, days, customDate = null) {
      try {
        const res = await this.api(`/api/tasks/${taskId}/snooze`, 'POST', {
          days,
          snoozed_until: customDate,
        });
        this.tasks = this.tasks.map(t => t.id === taskId ? res.data : t);
        this.closeModal();
        this.recalculateAndRender();
        this.showNotification(`Task snoozed for ${days} days`, 'success');
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    async softResetTask(taskId) {
      if (!confirm('Restart this task timer now without recording a completion log? (Useful after holidays/breaks)')) return;
      try {
        const res = await this.api(`/api/tasks/${taskId}/reset`, 'POST');
        this.tasks = this.tasks.map(t => t.id === taskId ? res.data : t);
        this.recalculateAndRender();
        this.showNotification('Task timer restarted (Soft Reset)', 'success');
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    async backdateTask(taskId, completedAt, notes) {
      try {
        const res = await this.api(`/api/tasks/${taskId}/complete`, 'POST', {
          completed_at: completedAt,
          entry_type: 'BACKDATED',
          notes,
        });
        this.tasks = this.tasks.map(t => t.id === taskId ? res.data.task : t);
        this.closeModal();
        this.recalculateAndRender();
        this.showNotification('Backdated completion logged!', 'success');
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    // Household & Tenant Management
    async switchHousehold(tenantId) {
      try {
        const res = await this.api('/api/tenants/switch', 'POST', { tenant_id: tenantId });
        this.activeTenant = res.data;
        this.closeModal();
        await this.loadAllData();
        this.showNotification(`Switched to ${this.activeTenant.name}`, 'success');
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    async createHousehold(name) {
      try {
        const res = await this.api('/api/tenants', 'POST', { name });
        await this.switchHousehold(res.data.id);
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    async generateInviteCode() {
      try {
        const res = await this.api('/api/tenants/invite', 'POST');
        return res.data.invite_code;
      } catch (err) {
        this.showNotification(err.message, 'error');
        return null;
      }
    },

    async joinHousehold(inviteCode) {
      try {
        const res = await this.api('/api/tenants/join', 'POST', { invite_code: inviteCode });
        this.showNotification(res.data.message, 'success');
        await this.switchHousehold(res.data.tenant_id);
      } catch (err) {
        this.showNotification(err.message, 'error');
      }
    },

    // UI Rendering
    render() {
      this.renderUserHeader();
      this.renderFilterChips();
      this.renderTaskList();
    },

    renderUserHeader() {
      const userSection = document.getElementById('user-header-section');
      if (!userSection) return;

      if (!this.user) {
        userSection.innerHTML = `
          <button onclick="CadenceApp.openModal('auth')" class="px-4 py-2 text-xs font-bold rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white shadow-sm transition">
            Sign In / Register
          </button>
        `;
        return;
      }

      const tenantOptions = this.tenants.map(t => 
        `<option value="${t.id}" ${t.id === this.activeTenant?.id ? 'selected' : ''}>${this.escapeHtml(t.name)}</option>`
      ).join('');

      userSection.innerHTML = `
        <div class="flex items-center gap-3">
          <!-- Household Switcher -->
          <div class="relative flex items-center bg-slate-100 dark:bg-slate-800 rounded-xl px-3 py-1.5 border border-slate-200 dark:border-slate-700">
            <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 mr-2 flex items-center gap-1">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
              Home:
            </span>
            <select id="household-select" onchange="CadenceApp.switchHousehold(this.value)" class="bg-transparent text-xs font-bold text-slate-800 dark:text-slate-100 focus:outline-none cursor-pointer">
              ${tenantOptions}
            </select>
            <button onclick="CadenceApp.openModal('household')" title="Household & Family Settings" class="ml-2 text-slate-400 hover:text-emerald-500 transition">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
            </button>
          </div>

          <!-- Family Analytics Tab Toggle -->
          <button onclick="CadenceApp.setView(CadenceApp.currentView === 'analytics' ? 'feed' : 'analytics')" class="p-2 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition relative" title="Family Streaks & Stats">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
          </button>

          <!-- User Avatar & Dropdown -->
          <div class="flex items-center gap-2 pl-2 border-l border-slate-200 dark:border-slate-800">
            <div class="w-8 h-8 rounded-full flex items-center justify-center text-white font-bold text-xs shadow-sm" style="background-color: ${this.user.avatar_color || '#10b981'}">
              ${this.escapeHtml((this.user.display_name || 'U')[0].toUpperCase())}
            </div>
            <button onclick="CadenceApp.handleLogout()" class="text-xs font-semibold text-slate-500 hover:text-rose-500 transition">
              Logout
            </button>
          </div>
        </div>
      `;
    },

    renderFilterChips() {
      const container = document.getElementById('filters-container');
      if (!container) return;

      if (!this.user || this.currentView === 'analytics') {
        container.classList.add('hidden');
        return;
      }
      container.classList.remove('hidden');

      // Category chips
      const catChips = [
        `<button onclick="CadenceApp.setCategoryFilter('all')" class="px-3 py-1 text-xs font-semibold rounded-lg transition ${this.categoryFilter === 'all' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'}">All</button>`,
        ...this.categories.map(c => 
          `<button onclick="CadenceApp.setCategoryFilter('${c.id}')" class="px-3 py-1 text-xs font-semibold rounded-lg transition ${this.categoryFilter === c.id ? 'bg-emerald-600 text-white shadow-sm' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'}">${this.escapeHtml(c.name)}</button>`
        )
      ].join('');

      // Time quick win chips
      const timeChips = [
        { label: 'Any Effort', val: null },
        { label: '⚡ ≤15m', val: 15 },
        { label: '⚡ ≤30m', val: 30 },
        { label: '⚡ ≤60m', val: 60 },
      ].map(t => 
        `<button onclick="CadenceApp.setMaxMinutesFilter(${t.val})" class="px-2.5 py-1 text-xs font-medium rounded-lg transition ${this.maxMinutesFilter === t.val ? 'bg-indigo-600 text-white shadow-sm font-semibold' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-200'}">${t.label}</button>`
      ).join('');

      // Energy budget focus mode chips
      const energyChips = [
        { label: 'All Urgency Feed', budget: null },
        { label: '🌱 Low (15m Focus)', budget: 15 },
        { label: '⚡ Med (45m Focus)', budget: 45 },
        { label: '🔥 High (90m Focus)', budget: 90 },
      ].map(e => 
        `<button onclick="CadenceApp.setEnergyBudget(${e.budget})" class="px-3 py-1.5 text-xs font-semibold rounded-xl transition ${this.energyBudget === e.budget ? 'bg-amber-500 text-white shadow-md' : 'bg-slate-100 dark:bg-slate-800/80 text-slate-700 dark:text-slate-300 hover:bg-slate-200'}">${e.label}</button>`
      ).join('');

      // Assignee chips
      const assigneeChips = [
        `<option value="all" ${this.assigneeFilter === 'all' ? 'selected' : ''}>Everyone (Shared)</option>`,
        `<option value="me" ${this.assigneeFilter === 'me' ? 'selected' : ''}>Assigned to Me</option>`,
        `<option value="unassigned" ${this.assigneeFilter === 'unassigned' ? 'selected' : ''}>Unassigned</option>`,
        ...this.members.map(m => 
          `<option value="${m.id}" ${this.assigneeFilter === m.id ? 'selected' : ''}>${this.escapeHtml(m.display_name)}</option>`
        )
      ].join('');

      container.innerHTML = `
        <div class="flex flex-col gap-3">
          <!-- Row 1: Energy Budget & View mode -->
          <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900/60 p-3 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Energy Plan:</span>
              ${energyChips}
            </div>

            <!-- Search input -->
            <div class="relative w-full sm:w-64">
              <input type="text" placeholder="Search tasks..." value="${this.escapeHtml(this.searchQuery)}" oninput="CadenceApp.setSearch(this.value)" class="w-full pl-9 pr-3 py-1.5 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-800 dark:text-slate-100 border border-slate-200 dark:border-slate-700 focus:outline-none focus:ring-2 focus:ring-emerald-500">
              <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
          </div>

          <!-- Row 2: Secondary Quick Filters (Category, Time, Assignee) -->
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-1.5 flex-wrap">
              <span class="font-semibold text-slate-400 mr-1">Categories:</span>
              ${catChips}
            </div>

            <div class="flex items-center gap-3">
              <div class="flex items-center gap-1">
                <span class="font-semibold text-slate-400">Effort:</span>
                ${timeChips}
              </div>

              <div class="flex items-center gap-1.5">
                <select onchange="CadenceApp.setAssigneeFilter(this.value)" class="bg-slate-100 dark:bg-slate-800 text-xs font-medium rounded-lg px-2.5 py-1 border border-slate-200 dark:border-slate-700 focus:outline-none">
                  ${assigneeChips}
                </select>
              </div>
            </div>
          </div>
        </div>
      `;
    },

    renderTaskList() {
      const container = document.getElementById('task-list-container');
      if (!container) return;

      if (this.currentView === 'analytics') {
        this.renderAnalyticsView();
        return;
      }

      if (!this.user) {
        container.innerHTML = `
          <div class="text-center py-16 px-4">
            <div class="w-16 h-16 bg-emerald-100 dark:bg-emerald-950/40 text-emerald-600 rounded-3xl flex items-center justify-center mx-auto mb-4 text-2xl">⚡</div>
            <h3 class="text-lg font-bold text-slate-800 dark:text-slate-100">Welcome to Cadence</h3>
            <p class="text-sm text-slate-500 max-w-md mx-auto mt-1 mb-6">Cadence replaces static deadlines with zero-debt dynamic prioritization for chores and family tasks.</p>
            <button onclick="CadenceApp.openModal('auth')" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-2xl shadow-lg shadow-emerald-600/20 transition">
              Get Started / Sign In
            </button>
          </div>
        `;
        return;
      }

      if (this.filteredTasks.length === 0) {
        container.innerHTML = `
          <div class="text-center py-16 px-4 bg-white dark:bg-slate-900/40 rounded-3xl border border-dashed border-slate-200 dark:border-slate-800">
            <div class="w-12 h-12 bg-slate-100 dark:bg-slate-800 text-slate-400 rounded-2xl flex items-center justify-center mx-auto mb-3">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            </div>
            <h4 class="font-bold text-slate-700 dark:text-slate-300">All clear! No tasks match current filters.</h4>
            <p class="text-xs text-slate-500 mt-1">Enjoy your day or adjust your filter presets.</p>
            <button onclick="CadenceApp.openModal('task')" class="mt-4 px-4 py-2 bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-semibold rounded-xl transition shadow-sm">
              + Add New Chore
            </button>
          </div>
        `;
        return;
      }

      const headerTitle = this.energyBudget && this.currentView === 'focus'
        ? `🔥 Today's Focus Queue (${this.focusMinutes}m / ${this.energyBudget}m budget)`
        : `⚡ Dynamic Urgency Feed (${this.filteredTasks.length} tasks)`;

      const cardsHtml = this.filteredTasks.map(task => this.renderTaskCard(task)).join('');

      container.innerHTML = `
        <div class="flex items-center justify-between mb-4">
          <div>
            <h3 class="font-bold text-base text-slate-800 dark:text-slate-100 flex items-center gap-2">
              ${headerTitle}
            </h3>
            <p class="text-xs text-slate-500">
              Sorted by Power-Law Urgency (γ = 0.75) dampened by effort. Floating zero-debt resets.
            </p>
          </div>
          <button onclick="CadenceApp.openModal('task')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-sm transition flex items-center gap-1.5">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            New Task
          </button>
        </div>

        <div class="flex flex-col gap-3">
          ${cardsHtml}
        </div>
      `;
    },

    renderTaskCard(task) {
      const badgeStyle = CadenceMath.getStatusBadgeStyle(task.status);
      const dueText = CadenceMath.formatDueText(task, task.cadence_days);
      const cadenceLabel = this.formatCadenceLabel(task.cadence_days);
      
      const categoryTag = task.category_name 
        ? `<span class="px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">${this.escapeHtml(task.category_name)}</span>`
        : '';

      const assigneeBadge = task.assigned_user_name
        ? `<div class="flex items-center gap-1 text-[11px] text-slate-500 font-medium" title="Assigned to ${this.escapeHtml(task.assigned_user_name)}">
             <div class="w-4 h-4 rounded-full flex items-center justify-center text-white text-[9px] font-bold" style="background-color: ${task.assigned_user_color || '#3b82f6'}">${this.escapeHtml(task.assigned_user_name[0])}</div>
             <span>${this.escapeHtml(task.assigned_user_name)}</span>
           </div>`
        : `<span class="text-[11px] text-slate-400">Shared</span>`;

      const decayMeterPercent = Math.min(100, Math.max(0, task.decay_percent));
      const isSnoozedBadge = task.is_snoozed 
        ? `<span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">💤 SNOOZED</span>`
        : '';

      return `
        <div id="task-card-${task.id}" class="task-card group relative bg-white dark:bg-slate-900 rounded-2xl border ${badgeStyle.border} p-4 shadow-sm hover:shadow-md transition">
          <!-- Dynamic Decay Progress Background Bar -->
          <div class="absolute bottom-0 left-0 right-0 h-1.5 overflow-hidden rounded-b-2xl pointer-events-none">
            <div class="h-full ${badgeStyle.progress} opacity-80 transition-all duration-500 rounded-b-2xl" style="width: ${decayMeterPercent}%"></div>
          </div>

          <div class="flex items-start justify-between gap-3">
            <div class="flex-1 min-w-0">
              <!-- Status & Meta Header -->
              <div class="flex items-center gap-2 flex-wrap mb-1.5">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold tracking-wide uppercase ${badgeStyle.bg} ${badgeStyle.text}">
                  <span class="w-1.5 h-1.5 rounded-full ${badgeStyle.dot}"></span>
                  ${badgeStyle.label} (Score: ${task.priority_score})
                </span>
                ${isSnoozedBadge}
                ${categoryTag}
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">• ${cadenceLabel}</span>
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">• ${task.estimated_minutes} mins</span>
              </div>

              <!-- Task Title -->
              <h4 class="font-bold text-slate-900 dark:text-slate-100 text-base leading-snug break-words">
                ${this.escapeHtml(task.title)}
              </h4>

              <!-- Footer info: due text, decay % -->
              <div class="flex items-center gap-3 mt-2 text-xs text-slate-500">
                <span class="font-medium ${task.is_overdue ? 'text-rose-600 dark:text-rose-400 font-semibold' : ''}">${dueText}</span>
                <span>•</span>
                <span>Decayed ${Math.round(task.decay_percent)}%</span>
                <span>•</span>
                ${assigneeBadge}
              </div>
            </div>

            <!-- Primary Quick Actions -->
            <div class="flex items-center gap-2 flex-shrink-0">
              <!-- Mark Done Button -->
              <button onclick="CadenceApp.markTaskDone('${task.id}')" class="px-3.5 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-xs flex items-center gap-1.5 shadow-sm shadow-emerald-500/20 active:scale-95 transition" title="Mark Done (Floating Recurrence Reset)">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                <span>DONE</span>
              </button>

              <!-- Snooze Quick Button -->
              <button onclick="CadenceApp.openSnoozeModal('${task.id}')" class="p-2 rounded-xl text-slate-400 hover:text-indigo-600 hover:bg-slate-100 dark:hover:bg-slate-800 transition" title="Snooze / Delay">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
              </button>

              <!-- More Options Menu Dropdown -->
              <div class="relative">
                <button onclick="CadenceApp.toggleTaskMenu('${task.id}')" class="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                </button>
                <div id="task-menu-${task.id}" class="hidden absolute right-0 top-11 w-44 bg-white dark:bg-slate-800 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 py-1.5 z-40">
                  <button onclick="CadenceApp.openEditTaskModal('${task.id}')" class="w-full text-left px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 flex items-center gap-2">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    Edit Task
                  </button>
                  <button onclick="CadenceApp.openBackdateModal('${task.id}')" class="w-full text-left px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 flex items-center gap-2">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    Backdate Done
                  </button>
                  <button onclick="CadenceApp.softResetTask('${task.id}')" class="w-full text-left px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/60 flex items-center gap-2">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    Soft Reset Timer
                  </button>
                  <div class="my-1 border-t border-slate-100 dark:border-slate-700"></div>
                  <button onclick="CadenceApp.deleteTask('${task.id}')" class="w-full text-left px-3.5 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 flex items-center gap-2">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    Delete Task
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      `;
    },

    renderAnalyticsView() {
      const container = document.getElementById('task-list-container');
      if (!container) return;

      if (!this.analytics) {
        this.loadAnalytics();
        container.innerHTML = '<div class="py-12 text-center text-slate-500">Loading household analytics...</div>';
        return;
      }

      const a = this.analytics;
      const leaderboardHtml = (a.leaderboard || []).map((m, idx) => `
        <div class="flex items-center justify-between p-3 bg-white dark:bg-slate-900 rounded-xl border border-slate-200 dark:border-slate-800">
          <div class="flex items-center gap-3">
            <span class="font-bold text-xs text-slate-400 w-4">${idx + 1}.</span>
            <div class="w-8 h-8 rounded-full flex items-center justify-center text-white text-xs font-bold" style="background-color: ${m.avatar_color || '#10b981'}">
              ${this.escapeHtml(m.display_name[0])}
            </div>
            <div>
              <h5 class="font-bold text-xs text-slate-800 dark:text-slate-100">${this.escapeHtml(m.display_name)}</h5>
              <p class="text-[11px] text-slate-500">${m.total_effort_minutes} mins contributed</p>
            </div>
          </div>
          <span class="px-2.5 py-1 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 font-bold text-xs rounded-lg">
            ${m.completion_count} chores completed
          </span>
        </div>
      `).join('');

      const activityHtml = (a.activity_stream || []).map(act => `
        <div class="flex items-start gap-3 py-2.5 border-b border-slate-100 dark:border-slate-800/60 last:border-0">
          <div class="w-7 h-7 rounded-full flex items-center justify-center text-white text-[10px] font-bold mt-0.5" style="background-color: ${act.user_avatar || '#10b981'}">
            ${this.escapeHtml((act.user_name || 'U')[0])}
          </div>
          <div class="flex-1 min-w-0">
            <p class="text-xs text-slate-800 dark:text-slate-200">
              <span class="font-bold">${this.escapeHtml(act.user_name || 'Someone')}</span> completed 
              <span class="font-semibold text-emerald-600 dark:text-emerald-400">${this.escapeHtml(act.task_title)}</span>
              ${act.entry_type === 'BACKDATED' ? '<span class="text-[10px] text-slate-400 font-medium">(backdated)</span>' : ''}
            </p>
            <span class="text-[10px] text-slate-400">${new Date(act.completed_at).toLocaleString()}</span>
          </div>
        </div>
      `).join('');

      container.innerHTML = `
        <div class="flex items-center justify-between mb-4">
          <h3 class="font-bold text-base text-slate-800 dark:text-slate-100 flex items-center gap-2">
            🏆 Family Chore Streaks & Activity
          </h3>
          <button onclick="CadenceApp.setView('feed')" class="text-xs font-bold text-emerald-600 hover:underline">
            ← Back to Urgency Feed
          </button>
        </div>

        <!-- Metric Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6">
          <div class="p-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">
            <span class="text-xs text-slate-400 font-semibold">Active Streak</span>
            <div class="text-2xl font-black text-amber-500 mt-1 flex items-center gap-1">
              🔥 ${a.current_streak_days} <span class="text-xs font-normal text-slate-400">days</span>
            </div>
          </div>
          <div class="p-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">
            <span class="text-xs text-slate-400 font-semibold">Completed (7d)</span>
            <div class="text-2xl font-black text-emerald-600 mt-1">
              ${a.completions_7_days}
            </div>
          </div>
          <div class="p-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">
            <span class="text-xs text-slate-400 font-semibold">Completed (30d)</span>
            <div class="text-2xl font-black text-indigo-600 mt-1">
              ${a.completions_30_days}
            </div>
          </div>
          <div class="p-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800">
            <span class="text-xs text-slate-400 font-semibold">Total Active Chores</span>
            <div class="text-2xl font-black text-slate-800 dark:text-slate-100 mt-1">
              ${a.total_active_tasks}
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <!-- Member Leaderboard -->
          <div>
            <h4 class="font-bold text-xs uppercase tracking-wider text-slate-400 mb-2">Household Member Contributions (30d)</h4>
            <div class="flex flex-col gap-2">
              ${leaderboardHtml || '<div class="text-xs text-slate-400">No completions yet.</div>'}
            </div>
          </div>

          <!-- Activity Stream -->
          <div>
            <h4 class="font-bold text-xs uppercase tracking-wider text-slate-400 mb-2">Recent Completion Activity</h4>
            <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800">
              ${activityHtml || '<div class="text-xs text-slate-400">No recent activity.</div>'}
            </div>
          </div>
        </div>
      `;
    },

    // Undo Toast
    showUndoToast({ completionId, taskId, title, isMinorTouchUp }) {
      if (this.undoTimer) clearTimeout(this.undoTimer);

      const msg = isMinorTouchUp 
        ? `Logged touch-up for "${this.escapeHtml(title)}"`
        : `Completed "${this.escapeHtml(title)}"`;

      const toastEl = document.getElementById('undo-toast');
      if (!toastEl) return;

      toastEl.innerHTML = `
        <div class="relative overflow-hidden bg-slate-900 text-white rounded-2xl shadow-2xl px-4 py-3 flex items-center justify-between gap-4 border border-slate-700 min-w-[300px]">
          <!-- 6-second countdown bar -->
          <div class="absolute bottom-0 left-0 h-1 bg-emerald-500 animate-countdown"></div>

          <div class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
            <span class="text-xs font-semibold">${msg}</span>
          </div>

          <button onclick="CadenceApp.undoTaskCompletion('${completionId}')" class="px-3 py-1 bg-white/10 hover:bg-white/20 text-emerald-400 hover:text-emerald-300 font-bold text-xs rounded-lg transition">
            Undo
          </button>
        </div>
      `;

      toastEl.classList.remove('hidden');

      this.undoTimer = setTimeout(() => {
        this.hideUndoToast();
      }, 6000);
    },

    hideUndoToast() {
      const toastEl = document.getElementById('undo-toast');
      if (toastEl) toastEl.classList.add('hidden');
    },

    // Modal Handlers
    openModal(name) {
      this.activeModal = name;
      const modalEl = document.getElementById('app-modal');
      const contentEl = document.getElementById('modal-content');
      if (!modalEl || !contentEl) return;

      if (name === 'auth') {
        contentEl.innerHTML = this.renderAuthModal();
      } else if (name === 'task') {
        contentEl.innerHTML = this.renderTaskModal();
      } else if (name === 'household') {
        contentEl.innerHTML = this.renderHouseholdModal();
      }
      modalEl.classList.remove('hidden');
    },

    closeModal() {
      this.activeModal = null;
      this.editingTask = null;
      this.snoozingTask = null;
      this.backdatingTask = null;
      const modalEl = document.getElementById('app-modal');
      if (modalEl) modalEl.classList.add('hidden');
    },

    openEditTaskModal(taskId) {
      this.editingTask = this.tasks.find(t => t.id === taskId);
      this.openModal('task');
    },

    openSnoozeModal(taskId) {
      this.snoozingTask = this.tasks.find(t => t.id === taskId);
      const modalEl = document.getElementById('app-modal');
      const contentEl = document.getElementById('modal-content');
      if (!modalEl || !contentEl) return;

      contentEl.innerHTML = `
        <div class="p-6">
          <h3 class="font-bold text-lg text-slate-800 dark:text-slate-100 mb-1">💤 Snooze Task</h3>
          <p class="text-xs text-slate-500 mb-4">Temporarily delay "${this.escapeHtml(this.snoozingTask.title)}" without distorting cadence analytics.</p>
          
          <div class="grid grid-cols-2 gap-2 mb-4">
            <button onclick="CadenceApp.snoozeTask('${taskId}', 1)" class="p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 text-center transition">
              +1 Day
            </button>
            <button onclick="CadenceApp.snoozeTask('${taskId}', 3)" class="p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 text-center transition">
              +3 Days
            </button>
            <button onclick="CadenceApp.snoozeTask('${taskId}', 7)" class="p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 text-center transition">
              +1 Week
            </button>
            <button onclick="CadenceApp.snoozeTask('${taskId}', 14)" class="p-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 text-center transition">
              +2 Weeks
            </button>
          </div>

          <div class="flex justify-end">
            <button onclick="CadenceApp.closeModal()" class="px-4 py-2 text-xs font-bold text-slate-500 hover:text-slate-700">Cancel</button>
          </div>
        </div>
      `;
      modalEl.classList.remove('hidden');
    },

    openBackdateModal(taskId) {
      this.backdatingTask = this.tasks.find(t => t.id === taskId);
      const modalEl = document.getElementById('app-modal');
      const contentEl = document.getElementById('modal-content');
      if (!modalEl || !contentEl) return;

      const defaultDate = new Date().toISOString().slice(0, 16);

      contentEl.innerHTML = `
        <form onsubmit="event.preventDefault(); CadenceApp.backdateTask('${taskId}', this.date.value, this.notes.value)" class="p-6">
          <h3 class="font-bold text-lg text-slate-800 dark:text-slate-100 mb-1">📅 Log Backdated Completion</h3>
          <p class="text-xs text-slate-500 mb-4">Record chore completed at an earlier date/time for "${this.escapeHtml(this.backdatingTask.title)}".</p>
          
          <div class="space-y-4">
            <div>
              <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Completion Date & Time</label>
              <input type="datetime-local" name="date" value="${defaultDate}" required class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Notes (Optional)</label>
              <input type="text" name="notes" placeholder="e.g. Cleared while kids were napping" maxlength="280" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>
          </div>

          <div class="flex justify-end gap-2 mt-6">
            <button type="button" onclick="CadenceApp.closeModal()" class="px-4 py-2 text-xs font-bold text-slate-500 hover:text-slate-700">Cancel</button>
            <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition">Record Backdate</button>
          </div>
        </form>
      `;
      modalEl.classList.remove('hidden');
    },

    renderTaskModal() {
      const isEdit = !!this.editingTask;
      const t = this.editingTask || {
        title: '',
        cadence_days: 7,
        estimated_minutes: 15,
        importance_weight: 1.0,
        category_id: this.categories[0]?.id || '',
        assigned_user_id: '',
      };

      const categoryOptions = this.categories.map(c => 
        `<option value="${c.id}" ${c.id === t.category_id ? 'selected' : ''}>${this.escapeHtml(c.name)}</option>`
      ).join('');

      const memberOptions = [
        '<option value="">Shared (Anyone in Household)</option>',
        ...this.members.map(m => 
          `<option value="${m.id}" ${m.id === t.assigned_user_id ? 'selected' : ''}>${this.escapeHtml(m.display_name)}</option>`
        )
      ].join('');

      return `
        <form onsubmit="event.preventDefault(); CadenceApp.handleTaskFormSubmit(this)" class="p-6">
          <h3 class="font-bold text-lg text-slate-800 dark:text-slate-100 mb-4">
            ${isEdit ? 'Edit Task' : 'Create New Cadence Task'}
          </h3>

          <div class="space-y-4">
            <!-- Title -->
            <div>
              <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Task / Chore Title *</label>
              <input type="text" name="title" value="${this.escapeHtml(t.title)}" required placeholder="e.g. Wipe down kitchen counters" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none text-slate-900 dark:text-slate-100 font-medium">
            </div>

            <!-- Cadence Preset & Input -->
            <div>
              <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Target Recurrence Cadence (Days)</label>
              <div class="grid grid-cols-4 gap-1.5 mb-2">
                <button type="button" onclick="document.getElementById('cadence-input').value = 1" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Daily (1d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 3.5" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Semi-wk (3.5d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 7" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Weekly (7d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 14" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Fortnight (14d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 30" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Monthly (30d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 90" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Quarter (90d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 180" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Bi-ann (180d)</button>
                <button type="button" onclick="document.getElementById('cadence-input').value = 365" class="py-1 px-2 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-emerald-50 hover:text-emerald-600 rounded-lg">Annual (365d)</button>
              </div>
              <input type="number" id="cadence-input" step="0.1" min="0.1" name="cadence_days" value="${t.cadence_days}" required class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
            </div>

            <!-- Effort and Category Row -->
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Estimated Effort (Mins)</label>
                <input type="number" min="1" max="600" name="estimated_minutes" value="${t.estimated_minutes}" required class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Category</label>
                <select name="category_id" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                  ${categoryOptions}
                </select>
              </div>
            </div>

            <!-- Importance Weight Slider -->
            <div>
              <div class="flex items-center justify-between text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                <span>Importance Weight (W)</span>
                <span id="importance-val">${t.importance_weight}x</span>
              </div>
              <input type="range" name="importance_weight" min="0.5" max="2.0" step="0.1" value="${t.importance_weight}" oninput="document.getElementById('importance-val').innerText = this.value + 'x'" class="w-full accent-emerald-500">
              <div class="flex justify-between text-[10px] text-slate-400">
                <span>0.5x Cosmetic</span>
                <span>1.0x Standard</span>
                <span>2.0x Critical</span>
              </div>
            </div>

            <!-- Assignee -->
            <div>
              <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Assigned Family Member</label>
              <select name="assigned_user_id" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                ${memberOptions}
              </select>
            </div>
          </div>

          <div class="flex justify-end gap-2 mt-6">
            <button type="button" onclick="CadenceApp.closeModal()" class="px-4 py-2 text-xs font-bold text-slate-500 hover:text-slate-700">Cancel</button>
            <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition shadow-sm">
              ${isEdit ? 'Save Changes' : 'Create Task'}
            </button>
          </div>
        </form>
      `;
    },

    handleTaskFormSubmit(form) {
      const data = {
        title: form.title.value,
        cadence_days: parseFloat(form.cadence_days.value),
        estimated_minutes: parseInt(form.estimated_minutes.value),
        category_id: form.category_id.value || null,
        importance_weight: parseFloat(form.importance_weight.value),
        assigned_user_id: form.assigned_user_id.value || null,
      };
      this.saveTask(data);
    },

    renderHouseholdModal() {
      const membersList = (this.members || []).map(m => `
        <div class="flex items-center justify-between p-2.5 bg-slate-50 dark:bg-slate-800/60 rounded-xl">
          <div class="flex items-center gap-2">
            <div class="w-7 h-7 rounded-full flex items-center justify-center text-white text-[10px] font-bold" style="background-color: ${m.avatar_color || '#10b981'}">
              ${this.escapeHtml(m.display_name[0])}
            </div>
            <div>
              <div class="font-bold text-xs text-slate-800 dark:text-slate-100">${this.escapeHtml(m.display_name)}</div>
              <div class="text-[10px] text-slate-400">${this.escapeHtml(m.email)}</div>
            </div>
          </div>
          <span class="text-[10px] font-semibold uppercase px-2 py-0.5 rounded bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
            ${m.role}
          </span>
        </div>
      `).join('');

      return `
        <div class="p-6">
          <h3 class="font-bold text-lg text-slate-800 dark:text-slate-100 mb-1">🏡 Household & Family Settings</h3>
          <p class="text-xs text-slate-500 mb-4">Manage family members for <strong>${this.escapeHtml(this.activeTenant?.name || 'Household')}</strong>.</p>

          <!-- Invite Section -->
          <div class="bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/60 rounded-2xl p-4 mb-4">
            <h4 class="font-bold text-xs text-emerald-800 dark:text-emerald-300 mb-1">Invite Family Members</h4>
            <p class="text-[11px] text-emerald-600 dark:text-emerald-400 mb-3">Share your invite code so others can join this household.</p>
            
            <div class="flex items-center gap-2">
              <button onclick="CadenceApp.revealInviteCode()" id="invite-btn" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-sm transition">
                Generate Invite Code
              </button>
              <span id="invite-code-display" class="font-mono font-black text-sm text-emerald-800 dark:text-emerald-200 tracking-wider"></span>
            </div>
          </div>

          <!-- Members list -->
          <div class="mb-6">
            <h4 class="font-bold text-xs text-slate-500 uppercase tracking-wider mb-2">Household Members (${this.members.length})</h4>
            <div class="flex flex-col gap-2 max-h-48 overflow-y-auto">
              ${membersList}
            </div>
          </div>

          <!-- Join or Create Another Household -->
          <div class="border-t border-slate-100 dark:border-slate-800 pt-4 flex flex-col gap-3">
            <form onsubmit="event.preventDefault(); CadenceApp.joinHousehold(this.code.value)" class="flex gap-2">
              <input type="text" name="code" placeholder="Enter 8-digit Invite Code" required class="flex-1 px-3 py-1.5 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 uppercase focus:outline-none">
              <button type="submit" class="px-3 py-1.5 bg-slate-800 text-white font-bold text-xs rounded-xl hover:bg-slate-900 transition">Join</button>
            </form>

            <form onsubmit="event.preventDefault(); CadenceApp.createHousehold(this.name.value)" class="flex gap-2">
              <input type="text" name="name" placeholder="New Household Name" required class="flex-1 px-3 py-1.5 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:outline-none">
              <button type="submit" class="px-3 py-1.5 bg-indigo-600 text-white font-bold text-xs rounded-xl hover:bg-indigo-700 transition">Create</button>
            </form>
          </div>

          <div class="flex justify-end mt-4">
            <button onclick="CadenceApp.closeModal()" class="px-4 py-1.5 text-xs font-bold text-slate-500 hover:text-slate-700">Close</button>
          </div>
        </div>
      `;
    },

    async revealInviteCode() {
      const code = await this.generateInviteCode();
      if (code) {
        document.getElementById('invite-code-display').innerText = code;
        document.getElementById('invite-btn').innerText = 'Code Ready:';
      }
    },

    renderAuthModal() {
      const isLogin = this.authTab === 'login';
      return `
        <div class="p-6">
          <div class="flex items-center justify-between mb-4 border-b border-slate-100 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-2">
              <span class="text-xl font-black text-emerald-600">⚡ DRIFTLIST</span>
            </div>
            <div class="flex bg-slate-100 dark:bg-slate-800 p-1 rounded-xl">
              <button type="button" onclick="CadenceApp.setAuthTab('login')" class="px-3 py-1 text-xs font-bold rounded-lg transition ${isLogin ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'}">Sign In</button>
              <button type="button" onclick="CadenceApp.setAuthTab('register')" class="px-3 py-1 text-xs font-bold rounded-lg transition ${!isLogin ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'}">Register</button>
            </div>
          </div>

          ${isLogin ? `
            <form onsubmit="event.preventDefault(); CadenceApp.handleLogin(this.email.value, this.password.value)" class="space-y-4">
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Email Address</label>
                <input type="email" name="email" required placeholder="you@family.com" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Password</label>
                <input type="password" name="password" required placeholder="••••••••" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <button type="submit" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-md shadow-emerald-600/20 transition mt-2">
                Sign In to Household
              </button>
            </form>
          ` : `
            <form onsubmit="event.preventDefault(); CadenceApp.handleRegister(this.email.value, this.password.value, this.display_name.value, this.household_name.value)" class="space-y-3">
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Your Name</label>
                <input type="text" name="display_name" required placeholder="e.g. Thomas" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Email Address</label>
                <input type="email" name="email" required placeholder="you@family.com" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Household / Family Name</label>
                <input type="text" name="household_name" placeholder="e.g. The Shiny Toys Home" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">Password</label>
                <input type="password" name="password" required minlength="6" placeholder="At least 6 characters" class="w-full px-3 py-2 text-xs rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
              </div>
              <button type="submit" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-md shadow-emerald-600/20 transition mt-2">
                Create Account & Household
              </button>
            </form>
          `}
        </div>
      `;
    },

    setAuthTab(tab) {
      this.authTab = tab;
      const contentEl = document.getElementById('modal-content');
      if (contentEl) contentEl.innerHTML = this.renderAuthModal();
    },

    // Filter Setters
    setView(view) {
      this.currentView = view;
      if (view === 'analytics') {
        this.loadAnalytics();
      } else {
        this.recalculateAndRender();
      }
    },

    setEnergyBudget(budget) {
      this.energyBudget = budget;
      this.currentView = budget ? 'focus' : 'feed';
      this.recalculateAndRender();
    },

    setMaxMinutesFilter(maxMins) {
      this.maxMinutesFilter = maxMins;
      this.recalculateAndRender();
    },

    setCategoryFilter(catId) {
      this.categoryFilter = catId;
      this.recalculateAndRender();
    },

    setAssigneeFilter(userId) {
      this.assigneeFilter = userId;
      this.recalculateAndRender();
    },

    setSearch(query) {
      this.searchQuery = query;
      this.recalculateAndRender();
    },

    toggleTaskMenu(taskId) {
      const menu = document.getElementById(`task-menu-${taskId}`);
      const card = document.getElementById(`task-card-${taskId}`);
      if (!menu) return;

      const isOpening = menu.classList.contains('hidden');

      // Close all other menus and reset their z-indexes
      document.querySelectorAll('[id^="task-menu-"]').forEach(el => el.classList.add('hidden'));
      document.querySelectorAll('.task-card').forEach(el => el.classList.remove('z-30'));

      if (isOpening) {
        menu.classList.remove('hidden');
        if (card) card.classList.add('z-30');
      }
    },

    // Helpers
    formatCadenceLabel(days) {
      const d = parseFloat(days);
      if (d === 1) return 'Daily (1d)';
      if (d === 3.5) return 'Semi-weekly (3.5d)';
      if (d === 7) return 'Weekly (7d)';
      if (d === 14) return 'Fortnightly (14d)';
      if (d === 30) return 'Monthly (30d)';
      if (d === 90) return 'Quarterly (90d)';
      if (d === 180) return 'Bi-annually (180d)';
      if (d === 365) return 'Annually (365d)';
      return `Every ${d} days`;
    },

    escapeHtml(str) {
      if (!str) return '';
      return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
    },

    showNotification(msg, type = 'info') {
      const notif = document.createElement('div');
      const bg = type === 'error' ? 'bg-rose-600' : (type === 'success' ? 'bg-emerald-600' : 'bg-slate-800');
      notif.className = `fixed top-5 right-5 z-50 px-4 py-2.5 rounded-xl text-white text-xs font-bold shadow-xl transition-all duration-300 transform translate-y-0 ${bg}`;
      notif.innerText = msg;
      document.body.appendChild(notif);
      setTimeout(() => {
        notif.classList.add('opacity-0', '-translate-y-2');
        setTimeout(() => notif.remove(), 300);
      }, 3500);
    },

    showLoading(show) {
      const loader = document.getElementById('global-loader');
      if (loader) {
        loader.classList.toggle('hidden', !show);
      }
    },

    bindEvents() {
      // Close dropdowns on outside click
      document.addEventListener('click', (e) => {
        if (!e.target.closest('[id^="task-menu-"]') && !e.target.closest('button[onclick*="toggleTaskMenu"]')) {
          document.querySelectorAll('[id^="task-menu-"]').forEach(el => el.classList.add('hidden'));
          document.querySelectorAll('.task-card').forEach(el => el.classList.remove('z-30'));
        }
      });
    }
  };

  window.CadenceApp.init();
});
