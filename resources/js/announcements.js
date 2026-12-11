// Announcement & campaign runtime: display surfaces, dismissal persistence,
// event tracking, the rich text editor and the client-side image cropper.

const BAR_SELECTOR = '[data-ann-bar]';
const CARD_SELECTOR = '[data-ann-card]';

function runtime() {
    const node = document.getElementById('ann-runtime');
    if (!node) return {};
    try { return JSON.parse(node.textContent || '{}'); } catch { return {}; }
}

function token() {
    return runtime().token || document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function track(url, event, center = false) {
    if (!url) return;
    fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        keepalive: true,
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify({ event, center }),
    }).catch(() => {});
}

function ensureGuestId() {
    const name = runtime().guestIdCookie || 'ann_guest_id';
    if (document.cookie.split('; ').some(row => row.startsWith(name + '='))) return;
    const value = (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(16).slice(2));
    document.cookie = `${name}=${encodeURIComponent(value)};path=/;max-age=31536000;SameSite=Lax`;
}

function readGuestState() {
    const name = runtime().guestCookie || 'ann_gs';
    const row = document.cookie.split('; ').find(item => item.startsWith(name + '='));
    if (!row) return {};
    try { return JSON.parse(decodeURIComponent(row.slice(name.length + 1))) || {}; } catch { return {}; }
}

function writeGuestState(id, kind) {
    if (runtime().authenticated) return;
    const name = runtime().guestCookie || 'ann_gs';
    const state = readGuestState();
    const entry = state[id] && typeof state[id] === 'object' ? state[id] : {};
    const now = Math.floor(Date.now() / 1000);
    entry[kind] = now;
    if (kind === 'popup') entry.popup_last = now;
    state[id] = entry;

    const stamp = (entry) => Math.max(entry.popup || 0, entry.bar || 0, entry.popup_last || 0);
    const ids = Object.keys(state).sort((a, b) => stamp(state[b]) - stamp(state[a]));
    const pruned = {};
    ids.slice(0, 30).forEach(key => { pruned[key] = state[key]; });

    const value = encodeURIComponent(JSON.stringify(pruned));
    document.cookie = `${name}=${value};path=/;max-age=31536000;SameSite=Lax`;
    try { localStorage.setItem(name, value); } catch {}
}

function bumpGuestView(id) {
    if (runtime().authenticated) return;
    const name = runtime().guestCookie || 'ann_gs';
    const state = readGuestState();
    const entry = state[id] && typeof state[id] === 'object' ? state[id] : {};
    entry.views = (Number(entry.views) || 0) + 1;
    state[id] = entry;
    document.cookie = `${name}=${encodeURIComponent(JSON.stringify(state))};path=/;max-age=31536000;SameSite=Lax`;
}

function hideDismissedGuestBars() {
    if (runtime().authenticated) return;
    const state = readGuestState();
    document.querySelectorAll(BAR_SELECTOR).forEach(bar => {
        if (state[bar.dataset.annId] && state[bar.dataset.annId].bar) bar.remove();
    });
}

function closeBar(bar) {
    const id = bar.dataset.annId;
    track(bar.dataset.annEventUrl, 'bar_dismiss');
    writeGuestState(id, 'bar');
    bar.style.maxHeight = bar.offsetHeight + 'px';
    bar.classList.add('is-closing');
    setTimeout(() => bar.remove(), 220);
}

function onBarClick(event) {
    const bar = event.target.closest(BAR_SELECTOR);
    if (!bar) return;

    if (event.target.closest('[data-ann-bar-close]')) {
        event.preventDefault();
        event.stopPropagation();
        closeBar(bar);
        return;
    }

    const cta = event.target.closest('[data-ann-click]');
    if (cta) {
        track(bar.dataset.annEventUrl, cta.dataset.annClick || 'cta_click');
        return;
    }

    if (bar.dataset.annLink && !event.target.closest('a,button')) {
        track(bar.dataset.annEventUrl, 'banner_click');
        window.location.href = bar.dataset.annLink;
    }
}

function onContentClick(event) {
    const cta = event.target.closest('.ann-cta, .ann-modal [data-ann-click="cta_click"]');
    const media = event.target.closest('[data-ann-click="banner_click"]');
    if (!cta && !media) return;
    const root = (cta || media).closest('[data-ann-event-url]');
    if (!root) return;
    track(root.dataset.annEventUrl, cta ? 'cta_click' : 'banner_click');
}

function onBarKeydown(event) {
    if (event.key !== 'Enter') return;
    const bar = event.target.closest(BAR_SELECTOR);
    if (bar && bar.dataset.annLink) {
        track(bar.dataset.annEventUrl, 'banner_click');
        window.location.href = bar.dataset.annLink;
    }
}

function scanImpressions() {
    const day = new Date().toISOString().slice(0, 10);
    const seen = (key) => {
        try {
            const storageKey = `ann_imp_${key}_${day}`;
            if (localStorage.getItem(storageKey)) return true;
            localStorage.setItem(storageKey, '1');
            return false;
        } catch { return false; }
    };

    document.querySelectorAll(BAR_SELECTOR).forEach(bar => {
        if (!seen('bar_' + bar.dataset.annId)) track(bar.dataset.annEventUrl, 'impression');
    });

    document.querySelectorAll(CARD_SELECTOR).forEach(card => {
        if (!seen('card_' + card.dataset.annId)) track(card.dataset.annEventUrl, 'impression');
    });
}

function bootRuntime() {
    ensureGuestId();
    hideDismissedGuestBars();
    scanImpressions();
}

if (typeof document !== 'undefined') {
    document.addEventListener('click', onBarClick);
    document.addEventListener('click', onContentClick);
    document.addEventListener('keydown', onBarKeydown);
    document.addEventListener('DOMContentLoaded', bootRuntime, { once: true });
    document.addEventListener('livewire:navigated', bootRuntime);
}

function sanitizeEditorHtml(html) {
    const doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
    doc.querySelectorAll('script,style,iframe,object,embed,form,input,button,textarea,select,link,meta,svg,math,video,audio,source,track,canvas,noscript').forEach(node => node.remove());
    doc.querySelectorAll('*').forEach(element => {
        Array.from(element.attributes).forEach(attribute => {
            const name = attribute.name.toLowerCase();
            const value = attribute.value || '';
            if (name.startsWith('on') || name === 'srcdoc') { element.removeAttribute(attribute.name); return; }
            if ((name === 'href' || name === 'src') && /^\s*(javascript|vbscript|data:text)/i.test(value)) { element.removeAttribute(attribute.name); return; }
            if (name === 'style' && /(url\s*\(|expression\s*\(|javascript:|@import|behavior\s*:)/i.test(value)) { element.removeAttribute(attribute.name); }
        });
    });
    return doc.body.innerHTML;
}

function safePromptUrl(value) {
    const url = String(value || '').trim();
    if (!url) return null;
    if (/^https?:\/\//i.test(url) || /^\/[^/]/i.test(url) || /^mailto:/i.test(url) || /^tel:/i.test(url)) return url;
    return null;
}

function escapeHtml(value) {
    return String(value || '').replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
}

document.addEventListener('alpine:init', () => {
    if (!window.Alpine) return;

    window.Alpine.data('annPopup', (config = {}) => ({
        open: false,
        motionClass: '',
        timer: null,
        previousFocus: null,
        boot() {
            const key = `ann_popup_seen_${config.id}`;
            try { if (sessionStorage.getItem(key)) return; } catch {}

            if (!runtime().authenticated) {
                const state = readGuestState()[config.id] || {};
                const now = Math.floor(Date.now() / 1000);
                const last = Math.max(Number(state.popup || 0), Number(state.popup_last || 0));
                if (config.mode === 'once' && last) return;
                if (config.mode === 'repeat' && last && now - last < Number(config.cooldown || 0) * 3600) return;
                if (Number(config.maxViews || 0) > 0 && Number(state.views || 0) >= Number(config.maxViews)) return;
            }

            const delay = Math.max(0, Number(config.delay || 0)) * 1000;
            this.timer = setTimeout(() => this.show(), delay);
        },
        show() {
            this.open = true;
            this.previousFocus = document.activeElement;
            document.documentElement.classList.add('ann-scroll-lock');
            try { sessionStorage.setItem(`ann_popup_seen_${config.id}`, '1'); } catch {}
            writeGuestState(config.id, 'popup_last');
            bumpGuestView(config.id);
            track(config.eventUrl, 'popup_view');
            track(config.eventUrl, 'impression');
            requestAnimationFrame(() => { this.motionClass = 'is-entering'; this.$nextTick(() => this.$el.querySelector('.ann-popup-close')?.focus()); });
            setTimeout(() => { this.motionClass = ''; }, 320);
        },
        dismiss() {
            if (!this.open || this.motionClass === 'is-closing') return;
            this.motionClass = 'is-closing';
            track(config.eventUrl, 'popup_dismiss');
            writeGuestState(config.id, 'popup');
            clearTimeout(this.timer);
            setTimeout(() => {
                this.open = false;
                this.motionClass = '';
                document.documentElement.classList.remove('ann-scroll-lock');
                try { this.previousFocus?.focus(); } catch {}
            }, 200);
        },
        onPanelClick(event) {
            if (!event.target.closest('[data-ann-popup-cta]')) return;
            track(config.eventUrl, 'cta_click');
            if (config.closeOnCta) {
                this.motionClass = 'is-closing';
                writeGuestState(config.id, 'popup');
                setTimeout(() => {
                    this.open = false;
                    this.motionClass = '';
                    document.documentElement.classList.remove('ann-scroll-lock');
                }, 160);
            }
        },
    }));

    window.Alpine.data('announcementEditor', (config = {}) => ({
        mediaOpen: false,
        uploading: false,
        media: (() => {
            try { return JSON.parse(document.getElementById('ann-editor-media')?.textContent || '[]'); } catch { return []; }
        })(),
        _syncTimer: null,

        wire() {
            if (this.$wire) return this.$wire;
            const root = this.$el.closest('[wire\\:id]');
            return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
        },
        boot() {
            let initial = '';
            try { initial = JSON.parse(document.getElementById('ann-editor-content')?.textContent || '""'); } catch {}
            this.$nextTick(() => {
                if (!this.$refs.editor) return;
                this.$refs.editor.innerHTML = initial && String(initial).trim() !== '' ? initial : '<p><br></p>';
                this.mirror(this.$refs.editor.innerHTML);
                const input = document.querySelector('[data-ann-content-sync]');
                if (input) input.value = this.$refs.editor.innerHTML;
            });
        },
        focus() { this.$refs.editor?.focus(); },
        syncNow() {
            const html = this.$refs.editor?.innerHTML || '';
            this.mirror(html);
            const input = document.querySelector('[data-ann-content-sync]');
            if (input) {
                input.value = html;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        },
        sync() {
            this.mirror(this.$refs.editor?.innerHTML || '');
            clearTimeout(this._syncTimer);
            this._syncTimer = setTimeout(() => this.syncNow(), 220);
        },
        mirror(html) {
            document.querySelectorAll('[data-ann-preview-content]').forEach(node => { node.innerHTML = html || ''; });
        },
        cmd(name, value = null) {
            this.focus();
            try { document.execCommand('styleWithCSS', false, true); } catch {}
            document.execCommand(name, false, value);
            this.sync();
        },
        formatBlock(tag) { this.cmd('formatBlock', tag); },
        applyColor(color) { this.cmd('foreColor', color); },
        highlight(color) { this.cmd('hiliteColor', color); },
        align(direction) {
            const command = { right: 'justifyRight', center: 'justifyCenter', left: 'justifyLeft' }[direction] || 'justifyRight';
            this.cmd(command);
        },
        fontSize(size) {
            this.focus();
            const selection = window.getSelection();
            if (!selection || selection.rangeCount === 0 || selection.isCollapsed) return;
            const range = selection.getRangeAt(0);
            const span = document.createElement('span');
            span.style.fontSize = size;
            try {
                range.surroundContents(span);
            } catch {
                span.appendChild(range.extractContents());
                range.insertNode(span);
            }
            selection.removeAllRanges();
            const next = document.createRange();
            next.selectNodeContents(span);
            selection.addRange(next);
            this.sync();
        },
        insertLink() {
            const url = safePromptUrl(window.prompt('آدرس لینک (https:// یا مسیر داخلی):', 'https://'));
            if (!url) return;
            const selection = window.getSelection();
            if (selection && !selection.isCollapsed) {
                this.cmd('createLink', url);
            } else {
                const text = window.prompt('متن نمایش لینک:', 'مشاهده') || 'مشاهده';
                this.insertHtml(`<a href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(text)}</a>`);
            }
        },
        insertHtml(html) { this.cmd('insertHTML', sanitizeEditorHtml(html)); },
        insertImage(url, alt = '') {
            if (!url) return;
            this.insertHtml(`<p><img src="${escapeHtml(url)}" alt="${escapeHtml(alt)}" loading="lazy" style="max-width:100%;height:auto;border-radius:12px"></p>`);
            this.mediaOpen = false;
        },
        insertTable() {
            const rows = Math.min(12, Math.max(1, parseInt(window.prompt('تعداد سطرها:', '3') || '3', 10) || 3));
            const columns = Math.min(8, Math.max(1, parseInt(window.prompt('تعداد ستون‌ها:', '3') || '3', 10) || 3));
            let html = '<table><thead><tr>';
            for (let c = 0; c < columns; c++) html += '<th>عنوان</th>';
            html += '</tr></thead><tbody>';
            for (let r = 0; r < rows; r++) {
                html += '<tr>';
                for (let c = 0; c < columns; c++) html += '<td>متن</td>';
                html += '</tr>';
            }
            html += '</tbody></table>';
            this.insertHtml(html);
        },
        insertCta() {
            const text = window.prompt('متن دکمه اقدام:', 'همین حالا اقدام کنید');
            if (!text) return;
            const url = safePromptUrl(window.prompt('آدرس مقصد دکمه:', 'https://'));
            if (!url) return;
            this.insertHtml(`<p style="text-align:center"><a class="ann-cta" href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(text)}</a></p>`);
        },
        insertCode() {
            const code = window.prompt('متن یا کد را وارد کنید:');
            if (!code) return;
            this.insertHtml(`<pre><code>${escapeHtml(code)}</code></pre>`);
        },
        clearFormat() {
            this.cmd('removeFormat');
            this.cmd('unlink');
        },
        selectedImage() {
            const selection = window.getSelection();
            let node = selection ? selection.anchorNode : null;
            while (node) {
                if (node.nodeType === 1 && node.tagName === 'IMG') return node;
                node = node.parentNode;
            }
            return null;
        },
        imageWidth(width) {
            const image = this.selectedImage();
            if (!image) { window.showToast?.('warning', 'تصویری انتخاب نشده', 'برای تغییر اندازه، ابتدا روی تصویر کلیک کنید.'); return; }
            image.style.width = width;
            image.style.maxWidth = '100%';
            image.style.height = 'auto';
            this.sync();
        },
        imageAlign(direction) {
            const image = this.selectedImage();
            if (!image) return;
            image.style.display = 'block';
            image.style.float = 'none';
            if (direction === 'center') { image.style.marginLeft = 'auto'; image.style.marginRight = 'auto'; }
            if (direction === 'right') { image.style.marginRight = '0'; image.style.marginLeft = 'auto'; }
            if (direction === 'left') { image.style.marginLeft = '0'; image.style.marginRight = 'auto'; }
            this.sync();
        },
        imageAlt() {
            const image = this.selectedImage();
            if (!image) return;
            const alt = window.prompt('متن جایگزین تصویر:', image.alt || '');
            if (alt !== null) { image.alt = alt; this.sync(); }
        },
        onPaste() {
            setTimeout(() => {
                if (!this.$refs.editor) return;
                this.$refs.editor.innerHTML = sanitizeEditorHtml(this.$refs.editor.innerHTML);
                this.sync();
            }, 0);
        },
        async uploadImage(event) {
            const file = event.target.files && event.target.files[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                window.showToast?.('error', 'فرمت نامعتبر', 'فقط JPG، PNG یا WebP مجاز است.');
                event.target.value = '';
                return;
            }
            if (file.size > 6 * 1024 * 1024) {
                window.showToast?.('error', 'حجم زیاد', 'حجم تصویر باید کمتر از ۶ مگابایت باشد.');
                event.target.value = '';
                return;
            }

            this.uploading = true;
            const data = new FormData();
            data.append('file', file);

            try {
                const response = await fetch(config.uploadUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.token || token(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });
                const payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'بارگذاری تصویر ممکن نشد.');
                this.insertImage(payload.url, payload.alt || '');
                window.showToast?.('success', 'تصویر درج شد', 'نسخه فشرده WebP داخل متن قرار گرفت.');
            } catch (error) {
                window.showToast?.('error', 'خطا در بارگذاری', error.message || 'دوباره تلاش کنید.');
            } finally {
                this.uploading = false;
                event.target.value = '';
            }
        },
    }));

    window.Alpine.data('announcementCropper', () => ({
        visible: false,
        url: '',
        field: 'image',
        aspect: 'free',
        box: { x: 0, y: 0, w: 0, h: 0 },
        rect: { x: 0, y: 0, w: 0, h: 0 },
        busy: false,
        error: '',
        mode: null,
        start: null,
        _move: null,
        _up: null,

        wire() {
            if (this.$wire) return this.$wire;
            const root = this.$el.closest('[wire\\:id]');
            return root && window.Livewire ? window.Livewire.find(root.getAttribute('wire:id')) : null;
        },
        open(detail = {}) {
            this.url = detail.url || '';
            this.field = detail.field || 'image';
            this.aspect = detail.aspect ? String(detail.aspect) : 'free';
            this.visible = true;
            this.error = '';
            this.busy = false;
            this.box = { x: 0, y: 0, w: 0, h: 0 };
            this.$nextTick(() => { if (this.$refs.img?.complete) this.imageLoaded(); });
        },
        close() {
            this.visible = false;
            this.mode = null;
            this.detach();
        },
        imageLoaded() {
            const image = this.$refs.img;
            const stage = this.$refs.stage;
            if (!image || !stage) return;
            this.rect = { x: image.offsetLeft, y: image.offsetTop, w: image.clientWidth, h: image.clientHeight };
            const ratio = this.ratio() || (this.rect.w && this.rect.h ? this.rect.w / this.rect.h : 1.6);
            let width = this.rect.w * 0.82;
            let height = width / ratio;
            if (height > this.rect.h * 0.9) { height = this.rect.h * 0.9; width = height * ratio; }
            this.box = { x: this.rect.x + (this.rect.w - width) / 2, y: this.rect.y + (this.rect.h - height) / 2, w: width, h: height };
        },
        ratio() {
            const parsed = parseFloat(this.aspect);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
        },
        applyAspect() { if (this.rect.w) this.imageLoaded(); },
        get boxStyle() {
            return `left:${this.box.x}px;top:${this.box.y}px;width:${this.box.w}px;height:${this.box.h}px;`;
        },
        startMove(event) {
            if (!this.rect.w) return;
            this.mode = 'move';
            this.start = { x: event.clientX, y: event.clientY, box: { ...this.box } };
            this.attach();
        },
        startResize(event, handle) {
            if (!this.rect.w) return;
            this.mode = 'resize';
            this.start = { x: event.clientX, y: event.clientY, handle, box: { ...this.box } };
            this.attach();
        },
        attach() {
            if (!this._move) {
                this._move = (event) => this.onMove(event);
                this._up = () => this.detach();
            }
            window.addEventListener('pointermove', this._move);
            window.addEventListener('pointerup', this._up);
        },
        detach() {
            if (this._move) window.removeEventListener('pointermove', this._move);
            if (this._up) window.removeEventListener('pointerup', this._up);
            this.mode = null;
        },
        onMove(event) {
            if (!this.mode || !this.start) return;
            const dx = event.clientX - this.start.x;
            const dy = event.clientY - this.start.y;
            const min = 40;
            const start = this.start.box;
            const bounds = this.rect;

            if (this.mode === 'move') {
                this.box.x = Math.min(bounds.x + bounds.w - start.w, Math.max(bounds.x, start.x + dx));
                this.box.y = Math.min(bounds.y + bounds.h - start.h, Math.max(bounds.y, start.y + dy));
                return;
            }

            const east = this.start.handle.includes('e');
            const south = this.start.handle.includes('s');
            const maxWidth = east ? bounds.x + bounds.w - start.x : start.x + start.w - bounds.x;
            let width = Math.max(min, Math.min(maxWidth, east ? start.w + dx : start.w - dx));

            const ratio = this.ratio();
            let height;
            if (ratio) {
                height = width / ratio;
                const maxHeight = south ? bounds.y + bounds.h - start.y : start.y + start.h - bounds.y;
                if (height > maxHeight) {
                    height = Math.max(min, maxHeight);
                    width = height * ratio;
                }
            } else {
                const maxHeight = south ? bounds.y + bounds.h - start.y : start.y + start.h - bounds.y;
                height = Math.max(min, Math.min(maxHeight, south ? start.h + dy : start.h - dy));
            }

            this.box.w = width;
            this.box.h = height;
            this.box.x = east ? start.x : start.x + start.w - width;
            this.box.y = south ? start.y : start.y + start.h - height;
        },
        async confirm() {
            const image = this.$refs.img;
            if (!image || !this.box.w) return;
            this.busy = true;
            this.error = '';

            try {
                const scaleX = image.naturalWidth / Math.max(1, image.clientWidth);
                const scaleY = image.naturalHeight / Math.max(1, image.clientHeight);
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(this.box.w * scaleX));
                canvas.height = Math.max(1, Math.round(this.box.h * scaleY));
                const context = canvas.getContext('2d');
                context.drawImage(
                    image,
                    Math.max(0, (this.box.x - this.rect.x) * scaleX),
                    Math.max(0, (this.box.y - this.rect.y) * scaleY),
                    canvas.width,
                    canvas.height,
                    0, 0, canvas.width, canvas.height
                );
                let data = canvas.toDataURL('image/webp', 0.9);
                if (!data.startsWith('data:image/webp')) data = canvas.toDataURL('image/png');
                const request = this.wire();
                if (!request) throw new Error('اتصال به فرم برقرار نشد.');
                await request.uploadCroppedImage(data, this.field);
                window.showToast?.('success', 'تصویر ذخیره شد', 'نسخه کراپ‌شده و فشرده جایگزین شد.');
                this.close();
            } catch (error) {
                this.error = error?.message || 'ذخیره تصویر ممکن نشد.';
            } finally {
                this.busy = false;
            }
        },
    }));
});

// Closing bar animation + scroll lock support.
document.addEventListener('DOMContentLoaded', () => {
    const style = document.createElement('style');
    style.textContent = '.ann-bar.is-closing{max-height:0!important;opacity:0;overflow:hidden;transition:max-height .2s ease,opacity .2s ease}.ann-scroll-lock{overflow:hidden}';
    document.head.appendChild(style);
});
