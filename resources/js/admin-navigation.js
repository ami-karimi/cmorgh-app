// Admin navigation shell: collapse persistence, accordion state, instant menu
// search and collapsed-mode tooltips. No backend request is made while typing.

const COLLAPSED_KEY = 'arta.admin.nav.collapsed';
const OPEN_GROUP_KEY = 'arta.admin.nav.group';

const PERSIAN_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
const ARABIC_DIGITS = '٠١٢٣٤٥٦٧٨٩';

export function normalizeNavQuery(value) {
    return String(value ?? '')
        .toLowerCase()
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/[\u200c\u200e\u200f]/g, ' ')
        .replace(/[۰-۹]/g, (digit) => String(PERSIAN_DIGITS.indexOf(digit)))
        .replace(/[٠-٩]/g, (digit) => String(ARABIC_DIGITS.indexOf(digit)))
        .replace(/\s+/g, ' ')
        .trim();
}

function readJson(id) {
    try {
        const node = document.getElementById(id);
        return node ? JSON.parse(node.textContent || '[]') : [];
    } catch (error) {
        return [];
    }
}

function readStorage(key) {
    try {
        return window.localStorage.getItem(key);
    } catch (error) {
        return null;
    }
}

function writeStorage(key, value) {
    try {
        if (value === null) {
            window.localStorage.removeItem(key);
            return;
        }
        window.localStorage.setItem(key, value);
    } catch (error) {
        // Private browsing can deny storage; the menu still works for this page.
    }
}

export function adminShell(config = {}) {
    return {
        sidebarOpen: false,
        collapsed: false,
        isMobile: false,
        activeGroup: config.activeGroup || null,
        openGroup: null,
        query: '',
        nav: [],
        tooltipEl: null,
        mediaQuery: null,

        init() {
            this.collapsed = document.documentElement.classList.contains('admin-nav-collapsed');

            this.mediaQuery = window.matchMedia('(max-width: 1023.98px)');
            this.isMobile = this.mediaQuery.matches;
            this.onViewportChange = (event) => {
                this.isMobile = event.matches;
                if (this.isMobile) {
                    this.hideTooltip();
                }
            };
            this.mediaQuery.addEventListener?.('change', this.onViewportChange);

            this.nav = readJson('admin-nav-data');
            this.openGroup = this.activeGroup || readStorage(OPEN_GROUP_KEY) || null;

            this.$watch('openGroup', (value) => writeStorage(OPEN_GROUP_KEY, value || null));

            this.onKeydown = (event) => {
                const isShortcut = (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k';
                if (isShortcut) {
                    event.preventDefault();
                    this.openSearch();
                    return;
                }

                if (event.key === 'Escape') {
                    if (this.query !== '') {
                        this.query = '';
                    } else if (this.sidebarOpen) {
                        this.closeMobile();
                    }
                }
            };
            window.addEventListener('keydown', this.onKeydown);

            this.onOpenEvent = () => {
                // Move focus into the drawer without focusing the search field:
                // on phones that would pop the keyboard and hide half the menu.
                this.sidebarOpen = true;
                this.$nextTick(() => this.$refs.drawerClose?.focus({ preventScroll: true }));
            };
            window.addEventListener('admin-nav:open', this.onOpenEvent);

            this.onPointerOver = (event) => {
                const target = event.target.closest?.('[data-nav-tip]');
                if (!target) {
                    return;
                }
                this.showTooltip(target);
            };
            this.onPointerOut = (event) => {
                if (event.target.closest?.('[data-nav-tip]')) {
                    this.hideTooltip();
                }
            };
            this.onFocusIn = (event) => {
                const target = event.target.closest?.('[data-nav-tip]');
                if (target) {
                    this.showTooltip(target);
                }
            };
            this.onFocusOut = () => this.hideTooltip();
            this.onScroll = () => this.hideTooltip();

            document.addEventListener('pointerover', this.onPointerOver);
            document.addEventListener('pointerout', this.onPointerOut);
            document.addEventListener('focusin', this.onFocusIn);
            document.addEventListener('focusout', this.onFocusOut);
            document.querySelector('.admin-sidebar-nav')?.addEventListener('scroll', this.onScroll, { passive: true });

            this.$nextTick(() => this.revealActiveItem());
        },

        destroy() {
            this.mediaQuery?.removeEventListener?.('change', this.onViewportChange);
            window.removeEventListener('keydown', this.onKeydown);
            window.removeEventListener('admin-nav:open', this.onOpenEvent);
            document.removeEventListener('pointerover', this.onPointerOver);
            document.removeEventListener('pointerout', this.onPointerOut);
            document.removeEventListener('focusin', this.onFocusIn);
            document.removeEventListener('focusout', this.onFocusOut);
            this.tooltipEl?.remove();
            this.tooltipEl = null;
        },

        get results() {
            const query = normalizeNavQuery(this.query);
            if (query === '') {
                return [];
            }

            const tokens = query.split(' ');
            const matches = [];

            for (const item of this.nav) {
                const haystack = normalizeNavQuery([item.label, item.group, item.keywords, item.path].join(' '));
                if (!tokens.every((token) => haystack.includes(token))) {
                    continue;
                }

                const label = normalizeNavQuery(item.label);
                let score = 0;
                if (label === query) score = 3;
                else if (label.startsWith(query)) score = 2;
                else if (label.includes(query)) score = 1;

                matches.push({ item, score });
            }

            return matches
                .sort((a, b) => b.score - a.score || a.item.label.localeCompare(b.item.label, 'fa'))
                .slice(0, 14)
                .map((match) => match.item);
        },

        toggleCollapse() {
            this.collapsed = !this.collapsed;
            if (this.collapsed) {
                this.query = '';
            }
            document.documentElement.classList.toggle('admin-nav-collapsed', this.collapsed);
            writeStorage(COLLAPSED_KEY, this.collapsed ? '1' : null);

            if (this.collapsed) {
                this.hideTooltip();
            }
        },

        expand() {
            if (this.collapsed) {
                this.toggleCollapse();
            }
        },

        toggleGroup(id) {
            if (this.collapsed) {
                this.expand();
                this.openGroup = id;
                return;
            }

            this.openGroup = this.openGroup === id ? null : id;
        },

        openSearch() {
            this.expand();
            if (this.isMobile) {
                this.sidebarOpen = true;
            }
            this.$nextTick(() => this.$refs.menuSearch?.focus({ preventScroll: true }));
        },

        closeMobile() {
            this.sidebarOpen = false;
            this.hideTooltip();
        },

        faNumber(value) {
            return String(value ?? '').replace(/[0-9]/g, (digit) => PERSIAN_DIGITS[Number(digit)]);
        },

        revealActiveItem() {
            // The active page can sit deep inside its group (e.g. RADIUS audit).
            window.setTimeout(() => {
                if (this.collapsed) {
                    return;
                }

                const nav = document.querySelector('.admin-sidebar-nav');
                const active = nav?.querySelector('.admin-menu-child.is-active, .admin-menu-row.is-active');

                if (!nav || !active) {
                    return;
                }

                const navRect = nav.getBoundingClientRect();
                // Scroll to the group header, not the active row: the user must
                // still see which section the highlighted page belongs to.
                const target = active.closest('.admin-menu-group') || active;
                const rect = target.getBoundingClientRect();

                if (rect.top < navRect.top + 8 || rect.bottom > navRect.bottom - 8) {
                    nav.scrollTop += rect.top - navRect.top - 8;
                }
            }, 280);
        },

        showTooltip(target) {
            if (!this.collapsed || this.isMobile) {
                return;
            }

            const text = target.getAttribute('data-nav-tip');
            if (!text) {
                return;
            }

            if (!this.tooltipEl) {
                this.tooltipEl = document.createElement('div');
                this.tooltipEl.className = 'admin-nav-tooltip';
                this.tooltipEl.setAttribute('role', 'tooltip');
                this.tooltipEl.hidden = true;
                document.body.appendChild(this.tooltipEl);
            }

            const tooltip = this.tooltipEl;
            tooltip.textContent = text;
            tooltip.hidden = false;

            const rect = target.getBoundingClientRect();
            const left = Math.max(8, rect.left - tooltip.offsetWidth - 10);
            const top = Math.min(
                window.innerHeight - tooltip.offsetHeight - 8,
                Math.max(8, rect.top + rect.height / 2 - tooltip.offsetHeight / 2)
            );

            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
        },

        hideTooltip() {
            if (this.tooltipEl) {
                this.tooltipEl.hidden = true;
            }
        },
    };
}

if (typeof window !== 'undefined') {
    window.adminShell = adminShell;
}