<?php
/**
 * QUANTUM CUT — Card-to-Card (کارت‌به‌کارت) Billing & Upgrade View (Pure PHP Edition)
 */
declare(strict_types=1);
header('Content-Type: application/javascript; charset=utf-8');
?>
const BillingView = (function() {
    let selectedPlan = 'REGISTRATION_30';
    let compressedFile = null;

    const TIER_LABELS = {
        UNPAID: { text: 'عضویت غیرفعال (نیاز به ثبت‌نام)', color: 'var(--danger)', bg: 'var(--danger-soft)' },
        BASIC_30: { text: 'عضویت پایه (BASIC_30)', color: 'var(--accent)', bg: 'var(--accent-soft)' },
        LAB_100: { text: 'آزمایشگاه کامل (LAB_100)', color: 'var(--ok)', bg: 'rgba(16,185,129,.12)' },
        PRO_250: { text: 'اشتراک طلایی المپیاد (PRO_250 VIP)', color: '#f59e0b', bg: 'rgba(245,158,11,.14)' }
    };

    const STATUS_LABELS = {
        PENDING: { text: 'در انتظار تایید مدیریت', cls: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/30' },
        APPROVED: { text: 'تایید شده', cls: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-500/30' },
        REJECTED: { text: 'رد شده', cls: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/30' }
    };

    const PLAN_NAMES = {
        REGISTRATION_30: 'عضویت پایه (۳۰,۰۰۰ تومان)',
        LAB_100: 'آزمایشگاه کامل ماهانه (۱۰۰,۰۰۰ تومان)',
        PRO_250: 'اشتراک پرو VIP ماهانه (۲۵۰,۰۰۰ تومان)'
    };

    function formatDateFa(dt) {
        if (!dt) return 'نامحدود';
        try {
            return new Date(dt.replace(' ', 'T')).toLocaleDateString('fa-IR');
        } catch (_) {
            return dt;
        }
    }

    async function compressImage(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = (ev) => {
                const img = new Image();
                img.onload = () => {
                    const maxW = 1200;
                    let w = img.width;
                    let h = img.height;
                    if (w > maxW) {
                        h = Math.round((h * maxW) / w);
                        w = maxW;
                    }
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, w, h);
                    canvas.toBlob((blob) => {
                        if (!blob) return reject(new Error('خطا در فشرده‌سازی تصویر'));
                        const outFile = new File([blob], 'receipt.jpg', { type: 'image/jpeg' });
                        resolve({ file: outFile, previewUrl: URL.createObjectURL(blob) });
                    }, 'image/jpeg', 0.75);
                };
                img.onerror = () => reject(new Error('فایل انتخاب‌شده یک تصویر معتبر نیست.'));
                img.src = ev.target.result;
            };
            reader.onerror = () => reject(new Error('خطا در خواندن فایل.'));
            reader.readAsDataURL(file);
        });
    }

    async function handleFileSelect(inputEl) {
        const preview = document.getElementById('billing-receipt-preview');
        const info = document.getElementById('billing-file-info');
        compressedFile = null;
        if (!inputEl.files || !inputEl.files[0]) {
            if (preview) preview.classList.add('hidden');
            if (info) info.textContent = '';
            return;
        }
        try {
            if (info) info.textContent = 'در حال بهینه‌سازی و فشرده‌سازی تصویر...';
            const res = await compressImage(inputEl.files[0]);
            compressedFile = res.file;
            if (preview) {
                preview.src = res.previewUrl;
                preview.classList.remove('hidden');
            }
            if (info) {
                info.textContent = `آماده ارسال (${Math.round(res.file.size / 1024)} کیلوبایت · فشرده‌سازی خودکار)`;
            }
        } catch (err) {
            alert(err.message);
            inputEl.value = '';
            if (info) info.textContent = '';
        }
    }

    function selectPlan(code) {
        selectedPlan = code;
        const sel = document.getElementById('billing-plan-select');
        if (sel) sel.value = code;
        const formEl = document.getElementById('billing-upload-form');
        if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function copyCardNumber(cardNum) {
        const clean = String(cardNum || '').replace(/\s+/g, '');
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(clean).then(() => {
                if (window.qcToast) window.qcToast('شماره کارت کپی شد: ' + clean, 'ok', 2800);
                else alert('شماره کارت کپی شد: ' + clean);
            }).catch(() => prompt('شماره کارت را کپی کنید:', clean));
        } else {
            prompt('شماره کارت را کپی کنید:', clean);
        }
    }

    async function submitForm(e) {
        e.preventDefault();
        const btn = document.getElementById('billing-submit-btn');
        const plan = document.getElementById('billing-plan-select').value;
        const tracking = document.getElementById('billing-tracking-code').value.trim();
        const last4 = document.getElementById('billing-card-last4').value.trim();
        const fileInput = document.getElementById('billing-receipt-file');

        const fileToSend = compressedFile || (fileInput.files && fileInput.files[0]);
        if (!fileToSend) {
            alert('لطفاً تصویر فیش واریزی را انتخاب کنید.');
            return;
        }

        const fd = new FormData();
        fd.append('plan_requested', plan);
        fd.append('tracking_code', tracking);
        fd.append('card_last4', last4);
        fd.append('receipt_image', fileToSend);

        btn.disabled = true;
        btn.innerHTML = '<span class="qc-spinner"></span> در حال ارسال رسید...';
        try {
            const res = await window.api.submitBillingReceipt(fd);
            if (window.qcToast) window.qcToast(res.message_fa || 'رسید ثبت شد.', 'ok', 3500);
            else alert(res.message_fa);
            compressedFile = null;
            await render('app-main-content');
        } catch (err) {
            alert(err.message || 'خطا در ثبت رسید');
            btn.disabled = false;
            btn.innerHTML = '<i data-lucide="upload" class="w-4 h-4"></i> ثبت و ارسال رسید پرداخت';
            if (window.lucide) window.lucide.createIcons();
        }
    }

    async function render(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;

        if (!window.store || !window.store.currentUser) {
            window.openAuthModal && window.openAuthModal('login');
            return;
        }

        container.innerHTML = `<div class="qc-shell qc-section"><div class="qc-card qc-card--p"><div class="qc-loading"><div class="qc-spinner"></div><span>در حال بارگذاری اطلاعات اشتراک و پرداخت...</span></div></div></div>`;

        let data;
        try {
            const [billingRes, meRes] = await Promise.all([
                window.api.getBillingInfo(),
                window.api.getMe().catch(() => null)
            ]);
            data = billingRes;
            if (meRes && window.store && window.store.setUser) {
                window.store.setUser(meRes);
            }
        } catch (err) {
            container.innerHTML = `<div class="qc-shell qc-section"><div class="qc-card qc-card--p text-center text-rose-600 dark:text-rose-400">${err.message}</div></div>`;
            return;
        }

        const tierInfo = TIER_LABELS[data.user_tier] || TIER_LABELS.UNPAID;
        if (data.user_tier !== 'UNPAID' && selectedPlan === 'REGISTRATION_30') {
            selectedPlan = data.user_tier === 'BASIC_30' ? 'LAB_100' : 'PRO_250';
        }

        container.innerHTML = `
        <div class="qc-shell qc-section space-y-6">
            <!-- Header & Current Tier Status -->
            <div class="qc-card qc-card--p space-y-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <span class="qc-eyebrow">MEMBERSHIP & BILLING</span>
                        <h1 class="text-xl sm:text-2xl font-black text-[var(--ink)] mt-1">فعالسازی عضویت و ارتقای اشتراک (کارت‌به‌کارت)</h1>
                        <p class="text-xs text-[var(--muted)] mt-1">پس از واریز مبلغ طرح مورد نظر به شماره کارت زیر، تصویر رسید را بارگذاری کنید تا پس از تایید مدیریت دسترسی شما باز شود.</p>
                    </div>
                    <div class="flex flex-col items-start md:items-end gap-1.5">
                        <span class="px-3 py-1.5 rounded-xl text-xs font-black border" style="background:${tierInfo.bg};color:${tierInfo.color};border-color:${tierInfo.color}44;">
                            ${tierInfo.text}
                        </span>
                        <span class="text-[11px] text-[var(--muted)] font-mono">
                            سهمیه هوش مصنوعی امروز: ${data.ai_daily_count} / ${data.ai_daily_limit}
                            ${data.plan_expires_at ? ` · انقضا: ${formatDateFa(data.plan_expires_at)}` : ''}
                        </span>
                        <div class="flex flex-wrap gap-2 mt-1">
                            <button type="button" onclick="BillingView.render('app-main-content')" class="qc-btn qc-btn--ghost qc-btn--sm">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> بروزرسانی وضعیت
                            </button>
                            ${data.user_tier !== 'UNPAID' ? `
                            <button type="button" onclick="window.store.setView('dashboard')" class="qc-btn qc-btn--sm">
                                <i data-lucide="layout-dashboard" class="w-3.5 h-3.5"></i> ورود به داشبورد
                            </button>` : ''}
                        </div>
                    </div>
                </div>

                ${data.user_tier === 'UNPAID' ? `
                <div class="p-3.5 rounded-2xl border border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300 text-xs font-bold flex items-center gap-2.5">
                    <i data-lucide="lock" class="w-4 h-4 shrink-0"></i>
                    <span>حساب کاربری شما هنوز فعال نشده است. برای دسترسی به آموزش‌ها، مسابقات و شبیه‌سازها ابتدا اشتراک پایه (۳۰,۰۰۰ تومان) یا بالاتر را فعال نمایید.</span>
                </div>` : ''}

                <!-- Destination Bank Card Box -->
                <div class="p-4 sm:p-5 rounded-2xl border border-[var(--accent-line)] bg-[var(--surface-2)] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="text-[11px] text-[var(--muted)] font-bold">شماره کارت مقصد جهت واریز کارت‌به‌کارت:</div>
                        <div class="text-lg sm:text-2xl font-black font-mono tracking-wider text-[var(--ink)]" dir="ltr">${data.destination_card_number}</div>
                        <div class="text-xs font-bold text-[var(--accent)]">به نام: ${data.destination_card_owner}</div>
                    </div>
                    <button type="button" onclick="BillingView.copyCardNumber('${data.destination_card_number}')" class="qc-btn qc-btn--sm shrink-0">
                        <i data-lucide="copy" class="w-4 h-4"></i> کپی شماره کارت
                    </button>
                </div>
            </div>

            <!-- 3 Subscription Tier Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <!-- Tier 1 -->
                <div class="qc-card qc-card--p flex flex-col justify-between gap-4 border-2 ${selectedPlan === 'REGISTRATION_30' ? 'border-[var(--accent)]' : 'border-transparent'}">
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="qc-chip qc-chip--accent">سطح ۱ · عضویت پایه</span>
                            <span class="text-[11px] font-bold text-[var(--muted)]">یک‌بار برای همیشه</span>
                        </div>
                        <h3 class="text-base font-black text-[var(--ink)]">ثبت‌نام و عضویت پایه</h3>
                        <div class="text-2xl font-black text-[var(--accent)]">۳۰,۰۰۰ <span class="text-xs font-bold text-[var(--muted)]">تومان</span></div>
                        <ul class="text-xs text-[var(--ink-2)] space-y-1.5 pt-2 border-t border-[var(--line)]">
                            <li>✓ پروفایل، اخبار علمی و تالار پرسش و پاسخ</li>
                            <li>✓ کتب و درسنامه‌های سمپاد (هفتم، هشتم، نهم)</li>
                            <li>✓ مسابقات هفتگی و دوئل ۱ به ۱</li>
                            <li>✓ ۵ شبیه‌ساز پایه PhET + ۵ پیام AI روزانه</li>
                        </ul>
                    </div>
                    <button type="button" onclick="BillingView.selectPlan('REGISTRATION_30')" class="qc-btn qc-btn--soft qc-btn--block">انتخاب طرح پایه</button>
                </div>

                <!-- Tier 2 -->
                <div class="qc-card qc-card--p flex flex-col justify-between gap-4 border-2 ${selectedPlan === 'LAB_100' ? 'border-[var(--ok)]' : 'border-transparent'}">
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="qc-chip qc-chip--ok">سطح ۲ · محبوب‌ترین</span>
                            <span class="text-[11px] font-bold text-[var(--muted)]">ماهانه (۳۰ روز)</span>
                        </div>
                        <h3 class="text-base font-black text-[var(--ink)]">آزمایشگاه کامل فیزیک</h3>
                        <div class="text-2xl font-black text-emerald-600 dark:text-emerald-400">۱۰۰,۰۰۰ <span class="text-xs font-bold text-[var(--muted)]">تومان / ماه</span></div>
                        <ul class="text-xs text-[var(--ink-2)] space-y-1.5 pt-2 border-t border-[var(--line)]">
                            <li>✓ تمام امکانات عضویت پایه</li>
                            <li>✓ دسترسی به <b>هر ۲۹ شبیه‌ساز PhET</b></li>
                            <li>✓ آزمایشگاه سنسوری موبایل + ثبت داده و رگرسیون</li>
                            <li>✓ کتابخانه کامل جزوات PDF + آزمون تطبیقی (CAT)</li>
                            <li>✓ ۳۰ پرسش روزانه دستیار هوشمند</li>
                        </ul>
                    </div>
                    <button type="button" onclick="BillingView.selectPlan('LAB_100')" class="qc-btn qc-btn--block" style="background:var(--ok);color:#04121c;">انتخاب آزمایشگاه کامل</button>
                </div>

                <!-- Tier 3 -->
                <div class="qc-card qc-card--p flex flex-col justify-between gap-4 border-2 ${selectedPlan === 'PRO_250' ? 'border-amber-400' : 'border-transparent'}">
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="qc-chip qc-chip--warn">سطح ۳ · المپیاد VIP</span>
                            <span class="text-[11px] font-bold text-[var(--muted)]">ماهانه (۳۰ روز)</span>
                        </div>
                        <h3 class="text-base font-black text-[var(--ink)]">اشتراک پرو المپیاد و AI</h3>
                        <div class="text-2xl font-black text-amber-600 dark:text-amber-400">۲۵۰,۰۰۰ <span class="text-xs font-bold text-[var(--muted)]">تومان / ماه</span></div>
                        <ul class="text-xs text-[var(--ink-2)] space-y-1.5 pt-2 border-t border-[var(--line)]">
                            <li>✓ دسترسی ۱۰۰٪ نامحدود به تمام سامانه</li>
                            <li>✓ دستیار نکسورا پیشرفته (۲۰۰ پیام روزانه)</li>
                            <li>✓ تصحیح دست‌نوشته و حل تشریحی با AI</li>
                            <li>✓ راهنمای المپیاد چندمرحله‌ای</li>
                            <li>✓ نشان طلایی VIP در پروفایل و رتبه‌بندی</li>
                        </ul>
                    </div>
                    <button type="button" onclick="BillingView.selectPlan('PRO_250')" class="qc-btn qc-btn--warn qc-btn--block">انتخاب اشتراک پرو VIP</button>
                </div>
            </div>

            <!-- Upload Receipt Form & History -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <form id="billing-upload-form" onsubmit="BillingView.submitForm(event)" class="qc-card qc-card--p space-y-4">
                    <h2 class="text-base font-black text-[var(--ink)]">ثبت فیش واریزی کارت‌به‌کارت</h2>

                    <div class="space-y-1">
                        <label class="text-xs font-bold text-[var(--ink-2)]">طرح انتخابی</label>
                        <select id="billing-plan-select" class="qc-input w-full">
                            <option value="REGISTRATION_30" ${selectedPlan === 'REGISTRATION_30' ? 'selected' : ''}>عضویت پایه — ۳۰,۰۰۰ تومان (دائمی)</option>
                            <option value="LAB_100" ${selectedPlan === 'LAB_100' ? 'selected' : ''}>آزمایشگاه کامل — ۱۰۰,۰۰۰ تومان (ماهانه)</option>
                            <option value="PRO_250" ${selectedPlan === 'PRO_250' ? 'selected' : ''}>اشتراک پرو المپیاد VIP — ۲۵۰,۰۰۰ تومان (ماهانه)</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label class="text-xs font-bold text-[var(--ink-2)]">شماره پیگیری تراکنش</label>
                            <input id="billing-tracking-code" type="text" required minlength="4" maxlength="64" placeholder="مثلاً 98451234" class="qc-input w-full font-mono" dir="ltr" />
                        </div>
                        <div class="space-y-1">
                            <label class="text-xs font-bold text-[var(--ink-2)]">۴ رقم آخر کارت مبدا</label>
                            <input id="billing-card-last4" type="text" required pattern="[0-9۰-۹]{4}" maxlength="4" placeholder="1234" class="qc-input w-full font-mono text-center" dir="ltr" />
                        </div>
                    </div>

                    <div class="space-y-2">
                        <label class="text-xs font-bold text-[var(--ink-2)]">تصویر رسید واریزی (حداکثر ۵ مگابایت)</label>
                        <input id="billing-receipt-file" type="file" accept="image/jpeg,image/png,image/webp" required onchange="BillingView.handleFileSelect(this)" class="block w-full text-xs text-[var(--muted)] file:ml-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:bg-[var(--accent-soft)] file:text-[var(--accent)] file:font-bold" />
                        <div id="billing-file-info" class="text-[11px] text-emerald-600 dark:text-emerald-400 font-bold"></div>
                        <img id="billing-receipt-preview" alt="پیش‌نمایش رسید" class="hidden max-h-48 rounded-xl border border-[var(--line)] object-contain" />
                    </div>

                    <button id="billing-submit-btn" type="submit" class="qc-btn qc-btn--block">
                        <i data-lucide="upload" class="w-4 h-4"></i> ثبت و ارسال رسید پرداخت
                    </button>
                </form>

                <!-- Payment History -->
                <div class="qc-card qc-card--p space-y-4">
                    <h2 class="text-base font-black text-[var(--ink)]">سوابق پرداخت‌های من</h2>
                    ${(!data.payments || data.payments.length === 0) ? `
                    <div class="qc-empty py-8">
                        <i data-lucide="receipt" class="w-8 h-8 text-[var(--muted)]"></i>
                        <span class="qc-empty__title">هنوز رسیدی ثبت نکرده‌اید</span>
                    </div>` : `
                    <div class="space-y-2.5 max-h-[420px] overflow-y-auto">
                        ${data.payments.map(p => {
                            const st = STATUS_LABELS[p.status] || STATUS_LABELS.PENDING;
                            return `
                            <div class="p-3.5 rounded-2xl bg-[var(--surface-2)] border border-[var(--line)] space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-black text-[var(--ink)]">${PLAN_NAMES[p.plan_requested] || p.plan_requested}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border ${st.cls}">${st.text}</span>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-[var(--muted)] font-mono">
                                    <span>پیگیری: ${p.tracking_code} · کارت: ****${p.card_last4}</span>
                                    <span>${formatDateFa(p.created_at)}</span>
                                </div>
                                ${p.admin_note ? `<div class="text-[11px] text-amber-700 dark:text-amber-300 pt-1 border-t border-[var(--line)]">توضیح مدیریت: ${p.admin_note}</div>` : ''}
                            </div>`;
                        }).join('')}
                    </div>`}
                </div>
            </div>
        </div>`;

        if (window.lucide) window.lucide.createIcons();
    }

    function showUpgradeModal(requiredTier, message) {
        const existing = document.getElementById('qc-upgrade-modal');
        if (existing) existing.remove();
        const tierName = requiredTier === 'PRO_250' ? 'اشتراک پرو المپیاد VIP (۲۵۰,۰۰۰ تومان)'
                       : requiredTier === 'LAB_100' ? 'اشتراک آزمایشگاه کامل (۱۰۰,۰۰۰ تومان)'
                       : 'عضویت پایه (۳۰,۰۰۰ تومان)';
        const div = document.createElement('div');
        div.id = 'qc-upgrade-modal';
        div.className = 'qc-overlay';
        div.innerHTML = `
        <div class="qc-modal">
            <div class="qc-modal__head">
                <div class="flex items-center gap-2.5">
                    <span class="grid place-items-center w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30">
                        <i data-lucide="crown" class="w-5 h-5"></i>
                    </span>
                    <div>
                        <h3 class="text-sm font-black text-[var(--ink)]">نیاز به فعال‌سازی یا ارتقای اشتراک</h3>
                        <p class="text-[11px] text-[var(--muted)]">${tierName}</p>
                    </div>
                </div>
                <button type="button" onclick="document.getElementById('qc-upgrade-modal').remove()" class="qc-icon-btn">×</button>
            </div>
            <div class="qc-modal__body space-y-3">
                <p class="text-xs leading-6 text-[var(--ink-2)]">${message || 'برای دسترسی به این بخش لازم است اشتراک خود را فعال یا ارتقا دهید.'}</p>
            </div>
            <div class="qc-modal__foot">
                <button type="button" onclick="document.getElementById('qc-upgrade-modal').remove(); window.store.setView('billing');" class="qc-btn qc-btn--sm">
                    <i data-lucide="credit-card" class="w-4 h-4"></i> مشاهده پلن‌ها و پرداخت کارت‌به‌کارت
                </button>
                <button type="button" onclick="document.getElementById('qc-upgrade-modal').remove()" class="qc-btn qc-btn--ghost qc-btn--sm">بستن</button>
            </div>
        </div>`;
        document.body.appendChild(div);
        if (window.lucide) window.lucide.createIcons();
    }

    return { render, selectPlan, copyCardNumber, handleFileSelect, submitForm, showUpgradeModal };
})();
window.BillingView = BillingView;
