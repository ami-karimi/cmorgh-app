@php
    $channelLabels = config('announcements.channels', []);
    $roleLabels = config('announcements.roles', []);
    $roleIcons = config('announcements.role_icons', []);
    $iconOptions = config('announcements.icons', []);
    $stateLabels = config('announcements.state_labels', []);

    $imagePreview = null;
    try { if ($imageUpload) { $imagePreview = $imageUpload->temporaryUrl(); } } catch (\Throwable) {}
    if (! $imagePreview && $image_path) { $imagePreview = asset('storage/' . ltrim($image_path, '/')); }

    $bannerPreview = null;
    try { if ($bannerUpload) { $bannerPreview = $bannerUpload->temporaryUrl(); } } catch (\Throwable) {}
    if (! $bannerPreview && $banner_path) { $bannerPreview = asset('storage/' . ltrim($banner_path, '/')); }

    $selectedChannelCount = count($channels);
@endphp

<div class="ann-page ann-editor-page">
    <header class="ann-heading">
        <div class="ann-heading-main">
            <a href="{{ route('admin.announcements') }}" class="ann-back" aria-label="بازگشت به فهرست اطلاعیه‌ها"><x-ui.icon name="arrow" /></a>
            <div>
                <h1>{{ $announcementId ? 'ویرایش اطلاعیه' : 'ساخت اطلاعیه جدید' }}</h1>
                <p>محتوا، ظاهر، مخاطب و زمان انتشار را در یک صفحه مدیریت کنید.</p>
            </div>
        </div>
        <div class="ann-heading-actions">
            <span class="ann-badge ann-badge--{{ $status === 'published' ? 'success' : ($status === 'archived' ? 'muted' : 'warning') }}">
                {{ $status === 'published' ? 'آماده انتشار' : ($status === 'archived' ? 'بایگانی' : 'پیش‌نویس') }}
            </span>
            @if($announcementId)
                <a href="{{ route('admin.announcements.stats', $announcementId) }}" class="commerce-button commerce-button-secondary"><x-ui.icon name="chart" />آمار</a>
            @endif
        </div>
    </header>

    @if($errors->any())
        <div role="alert" class="commerce-alert commerce-alert-error">
            <x-ui.icon name="alert" />
            <div><strong>چند مورد نیاز به بررسی دارد</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
    @endif

    <form wire:submit="save" class="ann-editor-layout">
        <div class="ann-editor-main">
            <section class="commerce-panel">
                <div class="commerce-panel-head">
                    <div><h2>قالب آماده</h2><p>یک شروع سریع انتخاب کنید؛ بعد همه‌چیز قابل تغییر است.</p></div>
                    <span class="commerce-badge">{{ $templates[$template]['label'] ?? $template }}</span>
                </div>
                <div class="ann-template-grid">
                    @foreach($templates as $key => $templateOption)
                        <button type="button" wire:click="applyTemplate('{{ $key }}')" class="ann-template-card {{ $template === $key ? 'is-active' : '' }}" aria-pressed="{{ $template === $key ? 'true' : 'false' }}">
                            <span class="ann-template-icon"><x-ui.icon :name="$templateOption['icon']" /></span>
                            <strong>{{ $templateOption['label'] }}</strong>
                            <small>{{ $templateOption['description'] }}</small>
                        </button>
                    @endforeach
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>۱ · محتوای اطلاعیه</h2><p>عنوان کوتاه، توضیح فهرست و متن کامل با ویرایشگر حرفه‌ای.</p></div></div>
                <div class="ann-form-body">
                    <div class="ann-fields">
                        <div class="commerce-field ann-wide">
                            <label for="ann-title">عنوان اطلاعیه</label>
                            <input id="ann-title" wire:model.live.debounce.400ms="title" class="commerce-input" maxlength="255" placeholder="مثلاً جشنواره تخفیف زمستانه">
                            @error('title')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field ann-wide">
                            <label for="ann-short">توضیح کوتاه <span class="commerce-optional">در بنر، کارت و پاپ‌آپ استفاده می‌شود</span></label>
                            <textarea id="ann-short" wire:model.live.debounce.500ms="short_description" rows="2" class="commerce-input" maxlength="500" placeholder="یک جمله جذاب برای جلب توجه"></textarea>
                            @error('short_description')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="ann-category">دسته‌بندی</label>
                            <select id="ann-category" wire:model.live="category_id" class="commerce-input">
                                <option value="">بدون دسته</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                            @error('category_id')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="ann-template">قالب ذخیره‌شده</label>
                            <select id="ann-template" wire:model="template" class="commerce-input">
                                @foreach($templates as $key => $templateOption)
                                    <option value="{{ $key }}">{{ $templateOption['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="ann-editor-section">
                    <div class="ann-editor-section-head">
                        <h3>متن کامل</h3>
                        <div class="ann-editor-head-actions">
                            @if($canRawHtml)
                                <label class="commerce-check"><input type="checkbox" wire:click="$toggle('rawMode')" @checked($rawMode)>ویرایش HTML خام</label>
                            @endif
                            <span class="ann-note">خروجی برای امنیت پاک‌سازی می‌شود.</span>
                        </div>
                    </div>

                    @if($rawMode)
                        <div class="ann-raw-box">
                            <textarea wire:model.live.debounce.700ms="content" class="ann-raw-editor" dir="ltr" rows="18" spellcheck="false" aria-label="کد HTML اطلاعیه"></textarea>
                            <label class="commerce-check"><input type="checkbox" wire:model="allow_raw_html">اجازه نگه‌داشتن HTML خام در ذخیره‌سازی (فقط مدیر ارشد)</label>
                            <p class="ann-note">حتی در حالت خام، اسکریپت‌ها، رویدادها و لینک‌های خطرناک حذف می‌شوند.</p>
                        </div>
                    @else
                        @php
                            $announcementMediaPayload = $mediaLibrary->map(fn ($item) => ['url' => $item->url, 'thumb' => $item->thumb_url, 'alt' => $item->alt]);
                            $announcementContentPayload = $content;
                        @endphp
                        <script type="application/json" id="ann-editor-media">@json($announcementMediaPayload)</script>
                        <script type="application/json" id="ann-editor-content">@json($announcementContentPayload)</script>
                        <div wire:ignore
                             x-data="announcementEditor({ uploadUrl: '{{ route('admin.announcements.media.store') }}', token: '{{ csrf_token() }}' })"
                             x-init="boot()">
                            <div class="ann-editor-toolbar" role="toolbar" aria-label="ابزارهای ویرایش متن">
                                <select class="ann-toolbar-select" @change="formatBlock($event.target.value); $event.target.value=''" aria-label="تیتر">
                                    <option value="">تیتر</option>
                                    <option value="p">متن معمولی</option>
                                    <option value="h2">تیتر ۲</option>
                                    <option value="h3">تیتر ۳</option>
                                    <option value="h4">تیتر ۴</option>
                                </select>
                                <select class="ann-toolbar-select" @change="fontSize($event.target.value); $event.target.value=''" aria-label="اندازه فونت">
                                    <option value="">اندازه</option>
                                    <option value="12px">۱۲</option><option value="14px">۱۴</option><option value="16px">۱۶</option>
                                    <option value="18px">۱۸</option><option value="22px">۲۲</option><option value="28px">۲۸</option>
                                </select>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="cmd('bold')" title="درشت" aria-label="درشت"><b>B</b></button>
                                    <button type="button" @click="cmd('italic')" title="کج" aria-label="کج"><i>I</i></button>
                                    <button type="button" @click="cmd('underline')" title="زیرخط" aria-label="زیرخط"><u>U</u></button>
                                    <button type="button" @click="cmd('strikeThrough')" title="خط‌خورده" aria-label="خط‌خورده"><s>S</s></button>
                                </span>
                                <span class="ann-toolbar-group">
                                    <label class="ann-color-tool" title="رنگ متن"><x-ui.icon name="activity" /><input type="color" value="#e2e8f0" @input="applyColor($event.target.value)" aria-label="رنگ متن"></label>
                                    <label class="ann-color-tool" title="رنگ پس‌زمینه"><x-ui.icon name="eye" /><input type="color" value="#fde68a" @input="highlight($event.target.value)" aria-label="رنگ پس‌زمینه متن"></label>
                                </span>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="align('right')" title="راست‌چین" aria-label="راست‌چین">⇥</button>
                                    <button type="button" @click="align('center')" title="وسط‌چین" aria-label="وسط‌چین">≡</button>
                                    <button type="button" @click="align('left')" title="چپ‌چین" aria-label="چپ‌چین">⇤</button>
                                </span>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="cmd('insertUnorderedList')" title="لیست بولت‌دار" aria-label="لیست بولت‌دار">•</button>
                                    <button type="button" @click="cmd('insertOrderedList')" title="لیست شماره‌دار" aria-label="لیست شماره‌دار">1.</button>
                                    <button type="button" @click="cmd('formatBlock', 'blockquote')" title="نقل‌قول" aria-label="نقل‌قول">❞</button>
                                </span>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="insertLink()" title="لینک" aria-label="لینک">🔗</button>
                                    <button type="button" @click="$refs.imageInput.click()" title="درج تصویر" aria-label="درج تصویر">🖼</button>
                                    <button type="button" @click="insertTable()" title="جدول" aria-label="جدول">▦</button>
                                    <button type="button" @click="insertCta()" title="دکمه اقدام" aria-label="دکمه اقدام">CTA</button>
                                    <button type="button" @click="insertCode()" title="بلوک کد" aria-label="بلوک کد">&lt;/&gt;</button>
                                </span>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="imageWidth('25%')" title="اندازه ۲۵٪" aria-label="اندازه تصویر ۲۵ درصد">۲۵</button>
                                    <button type="button" @click="imageWidth('50%')" title="اندازه ۵۰٪" aria-label="اندازه تصویر ۵۰ درصد">۵۰</button>
                                    <button type="button" @click="imageWidth('100%')" title="اندازه ۱۰۰٪" aria-label="اندازه تصویر ۱۰۰ درصد">۱۰۰</button>
                                    <button type="button" @click="imageAlign('right')" title="چینش راست" aria-label="چینش راست تصویر">▷</button>
                                    <button type="button" @click="imageAlign('center')" title="چینش وسط" aria-label="چینش وسط تصویر">▣</button>
                                    <button type="button" @click="imageAlt()" title="متن جایگزین" aria-label="متن جایگزین تصویر">Alt</button>
                                </span>
                                <span class="ann-toolbar-group">
                                    <button type="button" @click="cmd('undo')" title="واگرد" aria-label="واگرد">↶</button>
                                    <button type="button" @click="cmd('redo')" title="ازنو" aria-label="ازنو">↷</button>
                                    <button type="button" @click="clearFormat()" title="پاک‌سازی فرمت" aria-label="پاک‌سازی فرمت">✕</button>
                                    <button type="button" @click="mediaOpen = !mediaOpen" title="کتابخانه تصاویر" aria-label="کتابخانه تصاویر">▤</button>
                                </span>
                            </div>

                            <div class="ann-editor-surface" x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-label="متن کامل اطلاعیه" @input.debounce.200ms="sync()" @paste="onPaste($event)" dir="rtl"></div>

                            <div class="ann-media-drawer" x-show="mediaOpen" x-cloak>
                                <div class="ann-media-drawer-head"><strong>کتابخانه تصاویر</strong><button type="button" @click="mediaOpen = false" aria-label="بستن">×</button></div>
                                <div class="ann-media-drawer-grid">
                                    <template x-for="item in media" :key="item.url">
                                        <button type="button" class="ann-media-drawer-item" @click="insertImage(item.url, item.alt || '')"><img :src="item.thumb" :alt="item.alt || ''"></button>
                                    </template>
                                    <p x-show="media.length === 0" class="ann-note">هنوز تصویری در کتابخانه نیست.</p>
                                </div>
                            </div>

                            <input type="file" x-ref="imageInput" accept="image/jpeg,image/png,image/webp" hidden @change="uploadImage($event)">
                            <div class="ann-upload-hint" x-show="uploading" x-cloak>در حال بارگذاری و فشرده‌سازی تصویر…</div>
                            <p class="ann-note">تصویر داخل متن به‌صورت Responsive نمایش داده می‌شود. برای انتخاب تصویر از کتابخانه، دکمه ▤ را بزنید.</p>
                        </div>
                        <textarea wire:model="content" data-ann-content-sync class="ann-hidden-sync" aria-hidden="true" tabindex="-1">{{ $content }}</textarea>
                    @endif
                    @error('content')<p class="commerce-field-error">{{ $message }}</p>@enderror
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>۲ · تصاویر و لینک</h2><p>تصویر اصلی برای کارت و مرکز، بنر برای پاپ‌آپ و نوار.</p></div></div>
                <div class="ann-form-body">
                    <div class="ann-image-grid">
                        <article class="ann-image-card">
                            <header><strong>تصویر اصلی</strong><span class="commerce-optional">نسبت پیشنهادی ۱۶:۱۰</span></header>
                            <div class="ann-image-preview">
                                @if($imagePreview)
                                    <img src="{{ $imagePreview }}" alt="{{ $image_alt ?: 'پیش‌نمایش تصویر اصلی' }}">
                                @else
                                    <span class="ann-image-empty"><x-ui.icon name="download" /><small>تصویری انتخاب نشده</small></span>
                                @endif
                            </div>
                            <div class="ann-image-actions">
                                <label class="commerce-button commerce-button-secondary"><input type="file" wire:model="imageUpload" accept="image/jpeg,image/png,image/webp" class="ann-hidden-input">انتخاب از کامپیوتر</label>
                                @if($imagePreview)
                                    <button type="button" class="commerce-button commerce-button-quiet" @click="$dispatch('ann-crop', { url: @js($imagePreview), field: 'image', aspect: 1.6 })">کراپ و فشرده‌سازی</button>
                                    <button type="button" class="commerce-button commerce-button-danger" wire:click="removeImage('image')">حذف</button>
                                @endif
                            </div>
                            <div class="commerce-field"><label>متن جایگزین تصویر</label><input wire:model="image_alt" class="commerce-input" maxlength="255"></div>
                            <div class="commerce-field"><label>لینک روی تصویر <span class="commerce-optional">اختیاری</span></label><input wire:model="image_link" dir="ltr" class="commerce-input" maxlength="500" placeholder="https://..."></div>
                            @error('imageUpload')<p class="commerce-field-error">{{ $message }}</p>@enderror
                            @error('image_link')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </article>

                        <article class="ann-image-card">
                            <header><strong>تصویر بنر</strong><span class="commerce-optional">نسبت پیشنهادی ۲:۱</span></header>
                            <div class="ann-image-preview">
                                @if($bannerPreview)
                                    <img src="{{ $bannerPreview }}" alt="{{ $banner_alt ?: 'پیش‌نمایش بنر' }}">
                                @else
                                    <span class="ann-image-empty"><x-ui.icon name="grid" /><small>بنری انتخاب نشده</small></span>
                                @endif
                            </div>
                            <div class="ann-image-actions">
                                <label class="commerce-button commerce-button-secondary"><input type="file" wire:model="bannerUpload" accept="image/jpeg,image/png,image/webp" class="ann-hidden-input">انتخاب از کامپیوتر</label>
                                @if($bannerPreview)
                                    <button type="button" class="commerce-button commerce-button-quiet" @click="$dispatch('ann-crop', { url: @js($bannerPreview), field: 'banner', aspect: 2 })">کراپ و فشرده‌سازی</button>
                                    <button type="button" class="commerce-button commerce-button-danger" wire:click="removeImage('banner')">حذف</button>
                                @endif
                            </div>
                            <div class="commerce-field"><label>متن جایگزین بنر</label><input wire:model="banner_alt" class="commerce-input" maxlength="255"></div>
                            <div class="commerce-field"><label>لینک روی بنر <span class="commerce-optional">اختیاری</span></label><input wire:model="banner_link" dir="ltr" class="commerce-input" maxlength="500" placeholder="https://..."></div>
                            @error('bannerUpload')<p class="commerce-field-error">{{ $message }}</p>@enderror
                            @error('banner_link')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </article>
                    </div>

                    <details class="ann-library">
                        <summary><x-ui.icon name="grid" /><span>انتخاب از کتابخانه رسانه</span><small>{{ \App\Support\PersianNumber::format($mediaLibrary->count()) }} تصویر</small></summary>
                        <div class="ann-media-grid ann-media-grid--compact">
                            @forelse($mediaLibrary as $item)
                                <article class="ann-media-card">
                                    <img src="{{ $item->thumb_url }}" alt="{{ $item->alt ?: 'تصویر کتابخانه' }}" loading="lazy">
                                    <div class="ann-media-actions">
                                        <button type="button" wire:click="selectMedia({{ $item->id }}, 'image')" class="ann-action">تصویر اصلی</button>
                                        <button type="button" wire:click="selectMedia({{ $item->id }}, 'banner')" class="ann-action">بنر</button>
                                    </div>
                                </article>
                            @empty
                                <p class="ann-note">کتابخانه خالی است؛ از بخش «کتابخانه تصاویر» در صفحه مدیریت، تصویر اضافه کنید.</p>
                            @endforelse
                        </div>
                    </details>

                    <div class="ann-fields">
                        <div class="commerce-field ann-wide">
                            <label for="ann-link">لینک مقصد دکمه اقدام</label>
                            <input id="ann-link" wire:model.live.debounce.400ms="link_url" dir="ltr" class="commerce-input" maxlength="500" placeholder="https://example.com/offer">
                            <p class="commerce-hint">برای لینک روی کل بنر نیز از همین آدرس استفاده می‌شود. فقط http(s)، مسیر داخلی، mailto و tel مجاز است.</p>
                            @error('link_url')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="ann-button-text">متن دکمه</label>
                            <input id="ann-button-text" wire:model.live.debounce.400ms="button_text" class="commerce-input" maxlength="80" placeholder="مثلاً مشاهده پیشنهاد">
                            @error('button_text')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>۳ · روش نمایش</h2><p>هر اطلاعیه می‌تواند هم‌زمان در چند سطح نمایش داده شود.</p></div><span class="commerce-badge">{{ \App\Support\PersianNumber::format($selectedChannelCount) }} روش</span></div>
                <div class="ann-form-body">
                    <div class="ann-choice-grid">
                        @foreach($channelLabels as $key => $channel)
                            <label class="ann-choice {{ in_array($key, $channels, true) ? 'is-active' : '' }}">
                                <input type="checkbox" value="{{ $key }}" wire:model.live="channels">
                                <span class="ann-choice-icon"><x-ui.icon :name="$channel['icon']" /></span>
                                <span><strong>{{ $channel['label'] }}</strong><small>{{ $channel['description'] }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('channels')<p class="commerce-field-error">{{ $message }}</p>@enderror

                    <div class="ann-subsection">
                        <div class="ann-subsection-head">
                            <h3>محل نمایش</h3>
                            <div class="ann-heading-actions">
                                <button type="button" wire:click="$set('placement_pages', ['all_panel'])" class="commerce-button commerce-button-quiet">تمام صفحات پنل</button>
                                <button type="button" wire:click="$set('placement_pages', ['all'])" class="commerce-button commerce-button-quiet">همه صفحات</button>
                            </div>
                        </div>
                        <p class="commerce-hint">حداقل یک صفحه انتخاب کنید. «تمام صفحات پنل» همه داشبوردهای کاربر، نماینده و مدیر را پوشش می‌دهد.</p>
                        @foreach($pageGroups as $groupLabel => $pages)
                            <div class="ann-page-group">
                                <strong>{{ $groupLabel }}</strong>
                                <div class="ann-page-options">
                                    @foreach($pages as $page)
                                        <label class="ann-check-pill"><input type="checkbox" value="{{ $page['key'] }}" wire:model.live="placement_pages"><span>{{ $page['label'] }}</span></label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        @error('placement_pages')<p class="commerce-field-error">{{ $message }}</p>@enderror
                    </div>

                    <div class="ann-theme-grid">
                        <div class="ann-subsection">
                            <div class="ann-subsection-head"><h3>ظاهر نوار بالای هدر</h3></div>
                            <div class="ann-fields">
                                <div class="commerce-field"><label>پس‌زمینه</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.bar_bg"><input type="text" wire:model.live.debounce.400ms="theme.bar_bg" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>رنگ متن</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.bar_text"><input type="text" wire:model.live.debounce.400ms="theme.bar_text" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>پس‌زمینه دکمه</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.bar_button_bg"><input type="text" wire:model.live.debounce.400ms="theme.bar_button_bg" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>رنگ متن دکمه</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.bar_button_text"><input type="text" wire:model.live.debounce.400ms="theme.bar_button_text" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>آیکن</label><select wire:model.live="theme.bar_icon" class="commerce-input">@foreach($iconOptions as $icon => $label)<option value="{{ $icon }}">{{ $label }}</option>@endforeach</select></div>
                                <div class="commerce-field"><label>اندازه</label><select wire:model.live="theme.bar_size" class="commerce-input"><option value="sm">فشرده</option><option value="md">معمولی</option><option value="lg">بزرگ</option></select></div>
                            </div>
                            <div class="ann-switch-row">
                                <label class="commerce-check"><input type="checkbox" wire:model.live="theme.bar_dismissible">دکمه بستن داشته باشد</label>
                                <label class="commerce-check"><input type="checkbox" wire:model.live="theme.bar_show_image">تصویر کوچک بنر نمایش داده شود</label>
                            </div>
                        </div>

                        <div class="ann-subsection">
                            <div class="ann-subsection-head"><h3>ظاهر پاپ‌آپ</h3></div>
                            <div class="ann-fields">
                                <div class="commerce-field"><label>پس‌زمینه</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.popup_bg"><input type="text" wire:model.live.debounce.400ms="theme.popup_bg" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>رنگ متن</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.popup_text"><input type="text" wire:model.live.debounce.400ms="theme.popup_text" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>رنگ تأکید</label><div class="ann-color-input"><input type="color" wire:model.live.debounce.300ms="theme.popup_accent"><input type="text" wire:model.live.debounce.400ms="theme.popup_accent" dir="ltr" class="commerce-input"></div></div>
                                <div class="commerce-field"><label>چیدمان</label><select wire:model.live="theme.popup_layout" class="commerce-input"><option value="image_top">تصویر بالای متن</option><option value="image_side">تصویر کنار متن</option><option value="text_only">فقط متن</option></select></div>
                                <div class="commerce-field"><label>عرض <span class="commerce-optional">پیکسل</span></label><input type="number" min="320" max="900" wire:model.live.debounce.400ms="theme.popup_width" class="commerce-input commerce-numeric" dir="ltr"></div>
                                <div class="commerce-field"><label>گردی گوشه <span class="commerce-optional">پیکسل</span></label><input type="number" min="0" max="36" wire:model.live.debounce.400ms="theme.popup_radius" class="commerce-input commerce-numeric" dir="ltr"></div>
                                <div class="commerce-field"><label>انیمیشن</label><select wire:model.live="theme.popup_animation" class="commerce-input"><option value="fade-up">محو از پایین</option><option value="fade">محو ساده</option><option value="zoom">بزرگ‌نمایی</option></select></div>
                            </div>
                            <label class="commerce-check"><input type="checkbox" wire:model.live="theme.popup_overlay">پس‌زمینه تیره پشت پاپ‌آپ</label>
                        </div>
                    </div>

                    <div class="ann-subsection">
                        <div class="ann-subsection-head"><h3>رفتار پاپ‌آپ</h3></div>
                        <div class="ann-fields">
                            <div class="commerce-field"><label>حالت نمایش</label><select wire:model.live="popup_settings.display_mode" class="commerce-input"><option value="once">فقط یک‌بار برای هر کاربر</option><option value="repeat">بعد از مدت مشخص دوباره</option><option value="every_login">در هر ورود</option></select></div>
                            <div class="commerce-field"><label>تأخیر نمایش <span class="commerce-optional">ثانیه</span></label><input type="number" min="0" max="60" wire:model.live.debounce.300ms="popup_settings.delay_seconds" class="commerce-input commerce-numeric" dir="ltr"></div>
                            @if(($popup_settings['display_mode'] ?? 'repeat') === 'repeat')
                                <div class="commerce-field"><label>فاصله نمایش مجدد <span class="commerce-optional">ساعت · ۲۴ = یک روز</span></label><input type="number" min="0" max="8760" wire:model.live.debounce.300ms="popup_settings.cooldown_hours" class="commerce-input commerce-numeric" dir="ltr"><p class="commerce-hint">مثلاً ۲۴ برای روزانه و ۱۶۸ برای هفتگی.</p></div>
                            @endif
                            <div class="commerce-field"><label>حداکثر دفعات نمایش <span class="commerce-optional">۰ = نامحدود</span></label><input type="number" min="0" max="1000" wire:model.live.debounce.300ms="popup_settings.max_views" class="commerce-input commerce-numeric" dir="ltr"></div>
                        </div>
                        <label class="commerce-check"><input type="checkbox" wire:model.live="popup_settings.close_on_cta">کلیک روی دکمه اقدام، پاپ‌آپ را ببندد</label>
                    </div>
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>۴ · جامعه هدف</h2><p>ترکیب نقش و فیلترها با هم بررسی می‌شود؛ هیچ کاربری خارج از محدوده، اطلاعیه را نمی‌بیند.</p></div><span class="commerce-badge">تخمین {{ \App\Support\PersianNumber::format($audienceEstimate) }} کاربر</span></div>
                <div class="ann-form-body">
                    <div class="ann-choice-grid ann-choice-grid--roles">
                        @foreach($roleLabels as $key => $label)
                            <label class="ann-choice {{ in_array($key, $audience_roles, true) ? 'is-active' : '' }}">
                                <input type="checkbox" value="{{ $key }}" wire:model.live="audience_roles">
                                <span class="ann-choice-icon"><x-ui.icon :name="$roleIcons[$key] ?? 'users'" /></span>
                                <span><strong>{{ $label }}</strong><small>{{ $key === 'guest' ? 'صفحات عمومی و ورود' : 'کاربران واردشده' }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('audience_roles')<p class="commerce-field-error">{{ $message }}</p>@enderror

                    <div class="ann-subsection">
                        <div class="ann-subsection-head"><h3>هدف‌گذاری دقیق</h3><button type="button" wire:click="clearTargeting" class="commerce-button commerce-button-quiet">پاک‌کردن فیلترها</button></div>
                        <div class="ann-fields">
                            <div class="commerce-field"><label>کاربران زیرمجموعه نماینده</label><select multiple size="5" wire:model="parent_agent_ids" class="commerce-input ann-multiselect">@foreach($agents as $agent)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endforeach</select><p class="commerce-hint">مشتریان و زیرنمایندگانی که نماینده‌شان انتخاب شده است.</p></div>
                            <div class="commerce-field"><label>نمایندگان مشخص</label><select multiple size="5" wire:model="agent_ids" class="commerce-input ann-multiselect">@foreach($agents as $agent)<option value="{{ $agent->id }}">{{ $agent->name }}</option>@endforeach</select><p class="commerce-hint">فقط خود نماینده انتخاب‌شده.</p></div>
                            <div class="commerce-field"><label>زیرنمایندگان مشخص</label><select multiple size="5" wire:model="sub_agent_ids" class="commerce-input ann-multiselect">@foreach($subAgents as $subAgent)<option value="{{ $subAgent->id }}">{{ $subAgent->name }}</option>@endforeach</select><p class="commerce-hint">زیرنماینده و کاربران زیرمجموعه او.</p></div>
                            <div class="commerce-field">
                                <label>کاربران دستی</label>
                                <input wire:model.live.debounce.400ms="userSearch" class="commerce-input" placeholder="نام، تلفن یا شناسه کاربر">
                                @if($userResults->isNotEmpty())
                                    <div class="ann-user-results">
                                        @foreach($userResults as $result)
                                            <button type="button" wire:click="addUser({{ $result->id }})" class="ann-user-result"><strong>{{ $result->name }}</strong><small>{{ $result->phone ?: $result->role_label }}</small></button>
                                        @endforeach
                                    </div>
                                @endif
                                @if($selectedUsers->isNotEmpty())
                                    <div class="ann-selected-users">
                                        @foreach($selectedUsers as $selectedUser)
                                            <span class="ann-selected-user">{{ $selectedUser->name }}<button type="button" wire:click="removeUser({{ $selectedUser->id }})" aria-label="حذف {{ $selectedUser->name }}">×</button></span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="commerce-field"><label>موجودی کیف پول از <span class="commerce-optional">تومان</span></label><input type="number" min="0" wire:model.live.debounce.400ms="wallet_min" class="commerce-input commerce-numeric" dir="ltr" placeholder="بدون حداقل"></div>
                            <div class="commerce-field"><label>تا <span class="commerce-optional">تومان</span></label><input type="number" min="0" wire:model.live.debounce.400ms="wallet_max" class="commerce-input commerce-numeric" dir="ltr" placeholder="بدون حداکثر"></div>
                            <x-ui.jalali-datetime model="joined_from" label="عضویت از تاریخ" hint="اختیاری · بر اساس تاریخ عضویت" />
                            <x-ui.jalali-datetime model="joined_to" label="عضویت تا تاریخ" hint="اختیاری · بر اساس تاریخ عضویت" />
                        </div>
                        <div class="ann-switch-row">
                            <label class="commerce-check"><input type="checkbox" wire:model.live="has_active_service">فقط کاربران دارای سرویس فعال</label>
                            <label class="commerce-check"><input type="checkbox" wire:model.live="has_no_service">فقط کاربران فاقد سرویس</label>
                        </div>
                        <p class="ann-note">فیلترهای کیف پول و سرویس برای مهمان‌ها قابل ارزیابی نیستند؛ اگر مهمان را انتخاب کنید و این فیلترها فعال باشند، مهمان اطلاعیه را نمی‌بیند.</p>
                    </div>
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>۵ · انتشار و اولویت</h2><p>زمان‌ها شمسی و به وقت تهران ذخیره می‌شوند.</p></div></div>
                <div class="ann-form-body">
                    <div class="ann-fields">
                        <div class="commerce-field"><label for="ann-status">وضعیت</label><select id="ann-status" wire:model.live="status" class="commerce-input"><option value="draft">پیش‌نویس</option><option value="published">منتشرشده</option><option value="archived">بایگانی</option></select></div>
                        <div class="commerce-field"><label for="ann-priority">اولویت نمایش <span class="commerce-optional">۰ تا ۱۰۰</span></label><input id="ann-priority" type="number" min="0" max="100" wire:model.live="priority" class="commerce-input commerce-numeric" dir="ltr"><p class="commerce-hint">عدد بزرگ‌تر در جایگاه‌های محدود (مثل پاپ‌آپ) جلوتر می‌آید.</p></div>
                        <x-ui.jalali-datetime model="starts_at" label="شروع انتشار" hint="خالی = انتشار فوری" />
                        <x-ui.jalali-datetime model="ends_at" label="پایان انتشار" hint="خالی = بدون تاریخ پایان" />
                    </div>
                    <div class="ann-publish-summary">
                        <div><span>روش نمایش</span><strong>{{ \App\Support\PersianNumber::format($selectedChannelCount) }} سطح</strong></div>
                        <div><span>تخمین مخاطب</span><strong>{{ \App\Support\PersianNumber::format($audienceEstimate) }} کاربر</strong></div>
                        <div><span>وضعیت نهایی</span><strong>{{ $status === 'published' ? 'منتشر می‌شود' : ($status === 'archived' ? 'بایگانی' : 'پیش‌نویس') }}</strong></div>
                    </div>
                </div>
                <footer class="ann-form-footer">
                    <a href="{{ route('admin.announcements') }}" class="commerce-button commerce-button-quiet">انصراف</a>
                    <div class="ann-heading-actions">
                        <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" class="commerce-button commerce-button-secondary">ذخیره پیش‌نویس</button>
                        <button type="button" wire:click="publish" wire:loading.attr="disabled" class="commerce-button"><x-ui.icon name="check" />انتشار</button>
                        <button type="submit" wire:loading.attr="disabled" class="commerce-button">ذخیره</button>
                    </div>
                </footer>
            </section>
        </div>

        <aside class="ann-preview-column" x-data="{ previewTab: 'bar' }">
            <section class="commerce-panel ann-preview-panel">
                <div class="commerce-panel-head"><div><h2>پیش‌نمایش زنده</h2><p>هم‌زمان با ویرایش، خروجی هر سطح را ببینید.</p></div></div>
                <div class="ann-preview-tabs" role="tablist">
                    <button type="button" role="tab" @click="previewTab='bar'" :class="{ 'is-active': previewTab==='bar' }" :aria-selected="previewTab==='bar'">نوار بالای هدر</button>
                    <button type="button" role="tab" @click="previewTab='popup'" :class="{ 'is-active': previewTab==='popup' }" :aria-selected="previewTab==='popup'">پاپ‌آپ</button>
                    <button type="button" role="tab" @click="previewTab='center'" :class="{ 'is-active': previewTab==='center' }" :aria-selected="previewTab==='center'">مرکز اطلاعیه‌ها</button>
                </div>

                <div x-show="previewTab==='bar'" class="ann-preview-stage">
                    <div class="ann-bar ann-bar--{{ $theme['bar_size'] ?? 'md' }}" style="--ann-bar-bg: {{ $theme['bar_bg'] ?? '#1d4ed8' }}; --ann-bar-text: {{ $theme['bar_text'] ?? '#eff6ff' }}; --ann-bar-btn-bg: {{ $theme['bar_button_bg'] ?? '#ffffff' }}; --ann-bar-btn-text: {{ $theme['bar_button_text'] ?? '#1d4ed8' }};" dir="rtl">
                        <div class="ann-bar-inner">
                            @if(($theme['bar_show_image'] ?? false) && $bannerPreview)
                                <img src="{{ $bannerPreview }}" alt="" class="ann-bar-image">
                            @else
                                <span class="ann-bar-icon"><x-ui.icon :name="$theme['bar_icon'] ?? 'bell'" /></span>
                            @endif
                            <div class="ann-bar-copy"><strong class="ann-bar-title">{{ $title ?: 'عنوان اطلاعیه شما' }}</strong><span class="ann-bar-message">{{ $short_description ?: 'توضیح کوتاه اطلاعیه در اینجا نمایش داده می‌شود.' }}</span></div>
                            @if(trim($button_text) !== '')<span class="ann-bar-cta">{{ $button_text }}</span>@endif
                            @if($theme['bar_dismissible'] ?? true)<span class="ann-bar-close" aria-hidden="true">×</span>@endif
                        </div>
                    </div>
                    <p class="ann-preview-hint">نوار همیشه بالای هدر و در جریان صفحه قرار می‌گیرد؛ روی موبایل جمع‌وجور می‌شود.</p>
                </div>

                <div x-show="previewTab==='popup'" x-cloak class="ann-preview-stage">
                    <div class="ann-preview-popup" style="--ann-popup-bg: {{ $theme['popup_bg'] ?? '#111c2e' }}; --ann-popup-text: {{ $theme['popup_text'] ?? '#e2e8f0' }}; --ann-popup-accent: {{ $theme['popup_accent'] ?? '#3b82f6' }}; --ann-popup-radius: {{ $theme['popup_radius'] ?? 22 }}px;" dir="rtl">
                        <div class="ann-preview-popup-panel ann-popup-panel--{{ $theme['popup_layout'] ?? 'image_top' }}">
                            @if(($theme['popup_layout'] ?? 'image_top') !== 'text_only' && $bannerPreview)
                                <div class="ann-preview-popup-media"><img src="{{ $bannerPreview }}" alt="{{ $banner_alt }}"></div>
                            @endif
                            <div class="ann-popup-copy">
                                <div class="ann-popup-category">{{ $previewPopup['category']['name'] }}</div>
                                <h2 class="ann-popup-title">{{ $title ?: 'عنوان پاپ‌آپ' }}</h2>
                                <div class="ann-popup-body" data-ann-preview-content>{!! $previewPopup['content'] !!}</div>
                                @if($previewPopup['cta'])<span class="ann-popup-cta">{{ $previewPopup['cta']['text'] }}</span>@endif
                            </div>
                        </div>
                    </div>
                    <p class="ann-preview-hint">تأخیر {{ \App\Support\PersianNumber::format($popup_settings['delay_seconds'] ?? 3) }} ثانیه · {{ ['once' => 'یک‌بار', 'repeat' => 'تکرارشونده', 'every_login' => 'هر ورود'][$popup_settings['display_mode'] ?? 'repeat'] }}</p>
                </div>

                <div x-show="previewTab==='center'" x-cloak class="ann-preview-stage">
                    <article class="ann-center-card ann-center-card--preview">
                        @if($bannerPreview || $imagePreview)
                            <div class="ann-center-cover"><img src="{{ $bannerPreview ?: $imagePreview }}" alt="{{ $banner_alt ?: $image_alt }}"></div>
                        @endif
                        <div class="ann-center-body">
                            <div class="ann-center-meta">
                                <span class="ann-category-chip" style="--ann-cat: {{ $previewCard['category']['color'] }}; --ann-cat-bg: {{ $previewCard['category']['bg'] }};"><x-ui.icon :name="$previewCard['category']['icon']" />{{ $previewCard['category']['name'] }}</span>
                                <span class="ann-center-date">هم‌اکنون</span>
                            </div>
                            <h3>{{ $title ?: 'عنوان اطلاعیه شما' }}</h3>
                            <p>{{ $short_description ?: 'خلاصه اطلاعیه در این بخش نمایش داده می‌شود.' }}</p>
                            <div class="ann-center-footer"><span class="ann-badge">جدید</span><span class="ann-action">خواندن اطلاعیه ←</span></div>
                        </div>
                    </article>
                </div>

                <div class="ann-preview-summary">
                    <div><span>مخاطب</span><strong>{{ \App\Support\PersianNumber::format($audienceEstimate) }} کاربر</strong></div>
                    <div><span>دسته</span><strong>{{ $previewCard['category']['name'] }}</strong></div>
                    <div><span>اولویت</span><strong>{{ \App\Support\PersianNumber::format($priority) }}</strong></div>
                    <div><span>وضعیت</span><strong>{{ $status === 'published' ? 'منتشرشده' : ($status === 'archived' ? 'بایگانی' : 'پیش‌نویس') }}</strong></div>
                </div>
            </section>
        </aside>
    </form>

    <div x-data="announcementCropper()" @ann-crop.window="open($event.detail)" x-show="visible" x-cloak class="ann-crop-root" role="dialog" aria-modal="true" aria-label="کراپ تصویر">
        <div class="ann-crop-backdrop" @click="close()"></div>
        <div class="ann-crop-dialog">
            <header><h2>کراپ و فشرده‌سازی تصویر</h2><button type="button" @click="close()" aria-label="بستن">×</button></header>
            <div class="ann-crop-toolbar">
                <label>نسبت تصویر<select x-model="aspect" @change="applyAspect()"><option value="free">آزاد</option><option value="1.7778">۱۶:۹</option><option value="1.6">۱۶:۱۰</option><option value="1.3333">۴:۳</option><option value="2">۲:۱</option><option value="1">۱:۱</option></select></label>
                <span>پس از تأیید، نسخه WebP فشرده ذخیره می‌شود.</span>
            </div>
            <div class="ann-crop-stage" x-ref="stage" @pointerdown="null">
                <img x-ref="img" :src="url" alt="تصویر برای کراپ" @load="imageLoaded()" draggable="false">
                <div class="ann-crop-box" :style="boxStyle" @pointerdown.prevent="startMove($event)">
                    <span class="ann-crop-handle" data-handle="nw" @pointerdown.stop.prevent="startResize($event, 'nw')"></span>
                    <span class="ann-crop-handle" data-handle="ne" @pointerdown.stop.prevent="startResize($event, 'ne')"></span>
                    <span class="ann-crop-handle" data-handle="sw" @pointerdown.stop.prevent="startResize($event, 'sw')"></span>
                    <span class="ann-crop-handle" data-handle="se" @pointerdown.stop.prevent="startResize($event, 'se')"></span>
                </div>
            </div>
            <footer>
                <button type="button" class="commerce-button commerce-button-quiet" @click="close()">انصراف</button>
                <button type="button" class="commerce-button" @click="confirm()" :disabled="busy"><span x-text="busy ? 'در حال ذخیره…' : 'تأیید کراپ'"></span></button>
            </footer>
            <p class="commerce-field-error" x-show="error" x-text="error" x-cloak></p>
        </div>
    </div>
</div>
