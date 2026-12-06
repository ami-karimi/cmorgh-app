// Mobile navigation shell: bottom sheet behaviour, keyboard awareness and
// safe focus handling. Registered once; Livewire navigation keeps the listeners.
let sheetCount = 0;
let baseViewportHeight = typeof window !== 'undefined' ? window.innerHeight : 0;

function setSheetLocked(locked) {
    document.documentElement.classList.toggle('m-sheet-open', locked);
}

function syncKeyboardClass() {
    if (typeof window === 'undefined' || window.innerWidth >= 1024) {
        document.documentElement.classList.remove('m-keyboard-open');
        return;
    }

    const viewport = window.visualViewport;
    const currentHeight = viewport ? viewport.height : window.innerHeight;
    const active = document.activeElement;
    const typing = !!active && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName);
    const keyboardVisible = typing && baseViewportHeight - currentHeight > 140;

    document.documentElement.classList.toggle('m-keyboard-open', keyboardVisible);
}

function registerMobileSheets() {
    if (typeof document === 'undefined') return;

    document.addEventListener('alpine:init', () => {
        if (!window.Alpine || window.Alpine.__mobileSheetRegistered) return;
        window.Alpine.__mobileSheetRegistered = true;

        window.Alpine.data('mobileSheet', (name) => ({
            open: false,
            name,
            dragStartY: null,
            dragOffset: 0,
            lastFocus: null,

            init() {
                this.$watch('open', (value) => {
                    if (value) {
                        this.lastFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                    }
                });
            },

            show() {
                if (this.open) return;
                this.open = true;
                sheetCount += 1;
                setSheetLocked(true);
                this.$nextTick(() => this.$refs.panel?.focus({ preventScroll: true }));
            },

            hide() {
                if (!this.open) return;
                this.open = false;
                this.dragOffset = 0;
                this.dragStartY = null;
                sheetCount = Math.max(0, sheetCount - 1);
                if (sheetCount === 0) setSheetLocked(false);
                if (this.lastFocus && document.contains(this.lastFocus)) {
                    this.lastFocus.focus({ preventScroll: true });
                }
                window.dispatchEvent(new CustomEvent('mobile-sheet:closed', { detail: { name: this.name } }));
            },

            onOpen(event) {
                if (!event.detail?.name || event.detail.name === this.name) this.show();
            },

            onClose(event) {
                if (!event.detail?.name || event.detail.name === this.name) this.hide();
            },

            startDrag(event) {
                if (!event.touches?.[0]) return;
                this.dragStartY = event.touches[0].clientY;
                this.dragOffset = 0;
            },

            drag(event) {
                if (this.dragStartY === null || !event.touches?.[0]) return;
                const offset = event.touches[0].clientY - this.dragStartY;
                if (offset <= 0) return;
                this.dragOffset = Math.min(offset, 260);
                if (event.cancelable) event.preventDefault();
            },

            endDrag() {
                if (this.dragOffset > 90) {
                    this.hide();
                    return;
                }
                this.dragOffset = 0;
                this.dragStartY = null;
            },

            destroy() {
                if (this.open) {
                    sheetCount = Math.max(0, sheetCount - 1);
                    if (sheetCount === 0) setSheetLocked(false);
                }
            },
        }));
    });
}

function registerViewportAwareness() {
    if (typeof window === 'undefined') return;

    const refreshBase = () => {
        const active = document.activeElement;
        const typing = !!active && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName);
        if (!typing) baseViewportHeight = Math.max(window.innerHeight, window.visualViewport?.height ?? 0);
    };

    window.visualViewport?.addEventListener('resize', syncKeyboardClass, { passive: true });
    window.visualViewport?.addEventListener('scroll', syncKeyboardClass, { passive: true });
    window.addEventListener('resize', () => {
        refreshBase();
        syncKeyboardClass();
    }, { passive: true });
    window.addEventListener('orientationchange', () => setTimeout(() => {
        refreshBase();
        syncKeyboardClass();
    }, 120), { passive: true });

    document.addEventListener('focusin', (event) => {
        const field = event.target?.closest?.('input, textarea, select');
        if (!field || window.innerWidth >= 1024) {
            syncKeyboardClass();
            return;
        }

        setTimeout(() => {
            syncKeyboardClass();
            if (field.closest('.m-sheet-body, .acct-page')) {
                field.scrollIntoView({ block: 'center', behavior: 'smooth' });
            }
        }, 260);
    });

    document.addEventListener('focusout', () => setTimeout(() => {
        refreshBase();
        syncKeyboardClass();
    }, 120));

    // A Livewire navigation replaces the page; never leave the old lock behind.
    document.addEventListener('livewire:navigating', () => {
        sheetCount = 0;
        setSheetLocked(false);
        document.documentElement.classList.remove('m-keyboard-open');
    });
}

registerMobileSheets();
registerViewportAwareness();
