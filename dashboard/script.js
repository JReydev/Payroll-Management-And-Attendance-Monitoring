// Sidebar active state, grouping, and collapse/expand behavior
const menuBar = document.querySelector('#content nav .bx.bx-menu');
const sidebar = document.getElementById('sidebar');

function getDashboardPrefix() {
    const normalizedPath = window.location.pathname.replace(/\\/g, '/');
    const marker = '/dashboard/';
    const markerIndex = normalizedPath.toLowerCase().indexOf(marker);

    if (markerIndex === -1) {
        return '';
    }

    const route = normalizedPath.substring(markerIndex + marker.length);
    const parts = route.split('/').filter(Boolean);

    if (parts.length <= 1) {
        return '';
    }

    return '../'.repeat(parts.length - 1);
}

function getCurrentDashboardRoute() {
    const normalizedPath = window.location.pathname.replace(/\\/g, '/');
    const marker = '/dashboard/';
    const markerIndex = normalizedPath.toLowerCase().indexOf(marker);

    if (markerIndex === -1) {
        return normalizedPath.split('/').pop() || '';
    }

    return normalizedPath.substring(markerIndex + marker.length);
}

function setActiveMenuByPath() {
    const currentRoute = getCurrentDashboardRoute();
    const links = Array.from(document.querySelectorAll('#sidebar .side-menu.top a[data-nav-link="true"]'));

    links.forEach((link) => {
        const li = link.closest('li');
        if (!li) {
            return;
        }

        const route = link.dataset.route || '';
        const aliases = (link.dataset.aliases || '')
            .split(',')
            .map((v) => v.trim())
            .filter(Boolean);

        const isActive = currentRoute === route || aliases.includes(currentRoute);
        li.classList.toggle('active', isActive);

        const group = link.closest('.dropdown-group');
        if (group && isActive) {
            group.classList.add('open');
        }
    });
}

// Build grouped dropdown modules for consistent sidebar across all pages
(function ensureSidebarModules() {
    const topMenu = document.querySelector('#sidebar .side-menu.top');
    if (!topMenu) return;

    const prefix = getDashboardPrefix();
    const groups = [
        {
            key: 'production',
            icon: 'bx bx-package',
            label: 'Production',
            modules: [
                { route: 'index.php', icon: 'bx bxs-dashboard', text: 'Dashboard' },
                { route: 'attendance.php', icon: 'bx bx-calendar', text: 'Attendance', aliases: ['attendance_view.php'] },
                {
                    route: 'employees.php',
                    icon: 'bx bx-group',
                    text: 'Employees',
                    aliases: [
                        'employees/add_employee.php',
                        'employees/update_employee.php',
                        'employees/delete_employee.php',
                        'employees/populateEmployee.php',
                        'employees/check_fingerprint_status.php',
                        'employees/getdata.php',
                        'employees/biometricattendance/index.php'
                    ]
                },
                {
                    route: 'job_order.php',
                    icon: 'bx bx-briefcase-alt',
                    text: 'Job Order',
                    aliases: [
                        'job_order/add_job_order.php',
                        'job_order/edit_job_order.php',
                        'job_order/delete_job_order.php',
                        'job_order/operation_breakdown.php',
                        'job_order/part/add_part.php',
                        'job_order/part/edit_part.php',
                        'job_order/part/delete_part.php'
                    ]
                },
                { route: 'report.php', icon: 'bx bx-file', text: 'Report' }
            ]
        },
        {
            key: 'operations',
            icon: 'bx bx-cog',
            label: 'Operations',
            modules: [
                { route: 'payroll.php', icon: 'bx bx-money', text: 'Payroll', aliases: ['payroll_generate.php'] },
                { route: 'analytics.php', icon: 'bx bx-line-chart', text: 'Analytics', aliases: ['analytics_drilldown.php'] },
                { route: 'notifications.php', icon: 'bx bx-bell', text: 'Notifications' },
                { route: 'leave_requests.php', icon: 'bx bx-calendar-heart', text: 'Leave Requests' },
                { route: 'activity_logs.php', icon: 'bx bx-history', text: 'Activity Logs' },
                { route: 'migrate_legacy_data.php', icon: 'bx bx-transfer-alt', text: 'Data Migration' },
                { route: 'migration_history.php', icon: 'bx bx-time-five', text: 'Migration History' },
                { route: 'migration_validation.php', icon: 'bx bx-check-shield', text: 'Validation' }
            ]
        }
    ];

    topMenu.innerHTML = '';

    groups.forEach((groupData) => {
        const groupLi = document.createElement('li');
        groupLi.className = 'dropdown-group';
        groupLi.dataset.group = groupData.key;

        const toggleBtn = document.createElement('button');
        toggleBtn.type = 'button';
        toggleBtn.className = 'dropdown-toggle';
        toggleBtn.setAttribute('aria-expanded', 'false');
        toggleBtn.innerHTML = [
            `<i class='bx ${groupData.icon}'></i>`,
            `<span class='text'>${groupData.label}</span>`,
            "<i class='bx bx-chevron-down chevron'></i>"
        ].join('');

        const submenu = document.createElement('ul');
        submenu.className = 'dropdown-submenu';

        groupData.modules.forEach((moduleData) => {
            const itemLi = document.createElement('li');
            const itemLink = document.createElement('a');

            itemLink.href = `${prefix}${moduleData.route}`;
            itemLink.dataset.navLink = 'true';
            itemLink.dataset.route = moduleData.route;
            itemLink.dataset.aliases = (moduleData.aliases || []).join(',');
            itemLink.innerHTML = `<i class='${moduleData.icon}'></i><span class='text'>${moduleData.text}</span>`;

            itemLi.appendChild(itemLink);
            submenu.appendChild(itemLi);
        });

        groupLi.appendChild(toggleBtn);
        groupLi.appendChild(submenu);
        topMenu.appendChild(groupLi);
    });

    topMenu.addEventListener('click', function (event) {
        const toggleBtn = event.target.closest('.dropdown-toggle');
        if (!toggleBtn) {
            return;
        }

        const group = toggleBtn.closest('.dropdown-group');
        if (!group) {
            return;
        }

        const isOpen = group.classList.contains('open');
        document.querySelectorAll('#sidebar .side-menu.top .dropdown-group').forEach((node) => {
            node.classList.remove('open');
            const btn = node.querySelector('.dropdown-toggle');
            if (btn) {
                btn.setAttribute('aria-expanded', 'false');
            }
        });

        if (!isOpen) {
            group.classList.add('open');
            toggleBtn.setAttribute('aria-expanded', 'true');
        }
    });
})();

if (menuBar && sidebar) {
    const savedState = localStorage.getItem('sidebarHidden');
    if (savedState === 'true') {
        sidebar.classList.add('hide');
    }

    menuBar.addEventListener('click', function () {
        sidebar.classList.toggle('hide');
        localStorage.setItem('sidebarHidden', String(sidebar.classList.contains('hide')));
    });
}

setActiveMenuByPath();

// Ensure Settings + Logout always exist in the bottom submenu on every page
(function ensureBottomSettingsMenu() {
    const bottomMenu = document.querySelector('#sidebar .side-menu:not(.top)');
    if (!bottomMenu) return;

    const prefix = getDashboardPrefix();
    const currentRoute = getCurrentDashboardRoute();
    const settingsRoutes = ['settings.php', 'settings_account.php', 'settings_security.php', 'settings_system.php'];

    bottomMenu.innerHTML = '';

    const settingsLi = document.createElement('li');
    if (settingsRoutes.includes(currentRoute)) {
        settingsLi.classList.add('active');
    }

    const settingsLink = document.createElement('a');
    settingsLink.href = `${prefix}settings.php`;
    settingsLink.innerHTML = "<i class='bx bxs-cog'></i><span class='text'>Settings</span>";
    settingsLi.appendChild(settingsLink);

    const logoutLi = document.createElement('li');
    const logoutLink = document.createElement('a');
    logoutLink.href = `${prefix}../login/logout.php`;
    logoutLink.className = 'logout';
    logoutLink.innerHTML = "<i class='bx bxs-log-out-circle'></i><span class='text'>Logout</span>";
    logoutLi.appendChild(logoutLink);

    bottomMenu.appendChild(settingsLi);
    bottomMenu.appendChild(logoutLi);
})();

// Move user display to sidebar center section and keep nav clean
(function setupSidebarUserCard() {
    const sidebarRoot = document.getElementById('sidebar');
    const brand = sidebarRoot ? sidebarRoot.querySelector('.brand') : null;
    const nav = document.querySelector('#content nav');
    if (!sidebarRoot || !brand || !nav) return;

    const navUsername = nav.querySelector('h3');
    const navProfileAnchor = nav.querySelector('a.profile');
    const navProfileImage = navProfileAnchor ? navProfileAnchor.querySelector('img') : null;

    const username = (navUsername && navUsername.textContent ? navUsername.textContent.trim() : '') || 'User';
    const imageSrc = (navProfileImage && navProfileImage.getAttribute('src')) || 'user.png';

    let userCard = sidebarRoot.querySelector('.sidebar-user-card');
    if (!userCard) {
        userCard = document.createElement('div');
        userCard.className = 'sidebar-user-card';
        userCard.innerHTML = [
            '<img class="sidebar-user-image" alt="User Profile">',
            '<p class="sidebar-user-name"></p>'
        ].join('');
        brand.insertAdjacentElement('afterend', userCard);
    }

    const cardImage = userCard.querySelector('.sidebar-user-image');
    const cardName = userCard.querySelector('.sidebar-user-name');
    if (cardImage) {
        cardImage.src = imageSrc;
    }
    if (cardName) {
        cardName.textContent = username;
    }

    if (navUsername) {
        navUsername.style.display = 'none';
    }
    if (navProfileAnchor) {
        navProfileAnchor.style.display = 'none';
    }
})();

// Add global nav utility area: clock + notification (notification on the right)
(function setupNavbarUtilityArea() {
    const nav = document.querySelector('#content nav');
    if (!nav) return;

    const prefix = getDashboardPrefix();
    let utility = nav.querySelector('.nav-utility');
    if (!utility) {
        utility = document.createElement('div');
        utility.className = 'nav-utility';
        nav.appendChild(utility);
    }

    let navClock = utility.querySelector('.nav-clock');
    if (!navClock) {
        navClock = document.createElement('span');
        navClock.className = 'nav-clock';
        utility.appendChild(navClock);
    }

    const updateClock = () => {
        const now = new Date();
        navClock.textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    };
    updateClock();
    setInterval(updateClock, 1000);

    let notificationLink = nav.querySelector('a.notification');

    if (!notificationLink) {
        notificationLink = document.createElement('a');
        notificationLink.href = `${prefix}notifications.php`;
        notificationLink.className = 'notification';
        notificationLink.innerHTML = "<i class='bx bxs-bell'></i><span class='num'>0</span>";
    }

    utility.appendChild(notificationLink);

    if (!notificationLink.getAttribute('href') || notificationLink.getAttribute('href') === '#') {
        notificationLink.setAttribute('href', `${prefix}notifications.php`);
    }

    const badge = notificationLink.querySelector('.num');
    fetch(`${prefix}get_notification_count.php`)
        .then((res) => res.json())
        .then((data) => {
            if (!badge) return;
            const count = Number(data.count || 0);
            badge.textContent = String(count);
            badge.style.display = count > 0 ? 'flex' : 'none';
        })
        .catch(() => {
            if (badge) {
                badge.style.display = 'none';
            }
        });
})();

// Add table quick-search to module pages without custom filters
(function setupGlobalTableSearch() {
    const containers = Array.from(document.querySelectorAll('#content main .container'));
    if (!containers.length) return;

    containers.forEach((container, index) => {
        const table = container.querySelector('table');
        if (!table) return;
        if (container.querySelector('.global-table-search')) return;

        const bodyRows = table.querySelectorAll('tbody tr');
        if (bodyRows.length < 4) return;

        const toolbar = document.createElement('div');
        toolbar.style.display = 'flex';
        toolbar.style.justifyContent = 'flex-end';
        toolbar.style.margin = '0 0 12px';

        const input = document.createElement('input');
        input.type = 'text';
        input.className = 'global-table-search';
        input.placeholder = 'Search table...';
        input.setAttribute('aria-label', `Search table ${index + 1}`);
        input.style.maxWidth = '280px';
        input.style.width = '100%';

        input.addEventListener('input', function () {
            const value = this.value.toLowerCase().trim();
            bodyRows.forEach((row) => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(value) ? '' : 'none';
            });
        });

        toolbar.appendChild(input);
        container.insertBefore(toolbar, table);
    });
})();

// Reusable modal helpers for all pages
function openModalElement(modal) {
    if (!modal) return;
    modal.style.display = 'flex';
    modal.classList.add('show');
    modal.setAttribute('aria-hidden', 'false');
}

function openModal(modalId) {
    openModalElement(document.getElementById(modalId));
}

function closeModalElement(modal) {
    if (!modal) return;
    modal.classList.remove('show');
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
}

function closeModal(modalId) {
    closeModalElement(document.getElementById(modalId));
}

document.querySelectorAll('.modal').forEach((modal) => {
    modal.setAttribute('aria-hidden', modal.style.display === 'block' ? 'false' : 'true');

    modal.addEventListener('click', function (event) {
        if (event.target === modal) {
            closeModalElement(modal);
        }
    });
});

document.querySelectorAll('.modal .close').forEach((closeBtn) => {
    closeBtn.addEventListener('click', function () {
        const modal = closeBtn.closest('.modal');
        closeModalElement(modal);
    });
});

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal.show').forEach((modal) => closeModalElement(modal));
    }
});

// Global logout confirmation for all dashboard pages
(function setupLogoutConfirmation() {
    const logoutLinks = Array.from(document.querySelectorAll('a.logout'));
    if (!logoutLinks.length) return;

    let pendingLogoutUrl = null;
    const existingModal = document.getElementById('globalLogoutConfirmModal');
    const modal = existingModal || document.createElement('div');

    if (!existingModal) {
        modal.id = 'globalLogoutConfirmModal';
        modal.className = 'modal modal-logout-confirm';
        modal.innerHTML = [
            '<div class="modal-content modal-content-compact" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">',
            '<div class="logout-mark"><i class="bx bx-log-out-circle"></i></div>',
            '<h3 id="logoutTitle">Sign Out Now?</h3>',
            '<p>You are about to end your current session. Unsaved changes may be lost.</p>',
            '<div class="modal-actions">',
            '<button type="button" class="btn-cancel" id="logoutCancelAction">Stay Logged In</button>',
            '<button type="button" class="btn-danger" id="logoutConfirmAction">Yes, Log Out</button>',
            '</div>',
            '</div>'
        ].join('');
        document.body.appendChild(modal);
    }

    const cancelBtn = document.getElementById('logoutCancelAction');
    const confirmBtn = document.getElementById('logoutConfirmAction');

    logoutLinks.forEach((link) => {
        const url = link.getAttribute('data-logout-url') || link.getAttribute('href');
        if (!url || !url.includes('logout.php')) return;

        link.addEventListener('click', function (event) {
            event.preventDefault();
            pendingLogoutUrl = url;
            openModalElement(modal);
        });
    });

    if (cancelBtn) {
        cancelBtn.addEventListener('click', function () {
            closeModalElement(modal);
        });
    }

    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            if (pendingLogoutUrl) {
                window.location.href = pendingLogoutUrl;
            }
        });
    }
})();

// Attendance polling should run only when table and jQuery are available
function populateAttendanceTable() {
    if (!window.jQuery || !document.getElementById('attendanceTableBody')) return;
    window.jQuery.get('get_attendance.php', function (data) {
        window.jQuery('#attendanceTableBody').html(data);
    });
}

if (window.jQuery && document.getElementById('attendanceTableBody')) {
    window.jQuery(function () {
        populateAttendanceTable();
        setInterval(populateAttendanceTable, 3000);
    });
}