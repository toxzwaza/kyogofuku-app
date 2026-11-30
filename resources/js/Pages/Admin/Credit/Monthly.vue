<template>
    <Head title="今月の支払確認" />

    <AdminLayout :breadcrumb="[{ label: 'クレジット' }, { label: '今月の支払確認' }]">
        <UiPageHeader
            title="今月の支払確認"
            description="自社クレジット・現金回収の分だけを、お客様ごとに出します（信販会社の分は確認不要）。遅れのある人が上、すべて支払済の人は下にたたみます。"
        >
            <template #actions>
                <UiButton variant="ghost" size="sm" @click="printPage">
                    <template #leading><Printer :size="14" /></template>
                    印刷
                </UiButton>
                <!-- ファイルを落とすので Inertia の Link ではなく素の a -->
                <a
                    :href="csvUrl"
                    class="inline-flex items-center gap-1.5 rounded-soft border border-brand-border bg-brand-surface px-3 py-1.5 text-sm text-brand-text hover:bg-brand-surface-2"
                >
                    <Download :size="14" />
                    CSV
                </a>
            </template>
        </UiPageHeader>

        <!-- 月の切り替えと集計 -->
        <div class="flex flex-wrap items-center gap-2 mb-4">
            <UiButton variant="ghost" size="sm" aria-label="前の月" @click="go(-1)"><ChevronLeft :size="14" /></UiButton>
            <div class="font-serif text-lg font-semibold tabular-nums w-32 text-center">{{ monthLabel }}</div>
            <UiButton variant="ghost" size="sm" aria-label="次の月" @click="go(1)"><ChevronRight :size="14" /></UiButton>
            <UiButton variant="link" size="sm" @click="goThisMonth">今月</UiButton>
            <div class="ml-auto flex flex-wrap gap-x-5 gap-y-1 text-sm text-brand-text-muted">
                <span>お客様 <b class="text-brand-text tabular-nums">{{ people.length }}</b> 人（済 {{ paidPeople.length }} 人）</span>
                <span>今月の予定 <b class="text-brand-text tabular-nums">{{ monthPaid }} / {{ monthCount }}</b> 件済・<b class="text-brand-text tabular-nums">{{ yen(monthTotal) }}</b></span>
                <span v-if="lateCount" class="text-red-700">遅れ <b class="tabular-nums">{{ lateCount }}</b> 人・<b class="tabular-nums">{{ yen(lateAmount) }}</b></span>
            </div>
        </div>

        <!-- 絞り込み -->
        <form class="mb-4" @submit.prevent="search">
            <div class="grid grid-cols-1 sm:grid-cols-[2fr_1fr_1fr_auto] gap-2 items-end">
                <label class="block text-xs text-brand-text-muted">お客様名・かな・電話
                    <input v-model="f.q" type="search" class="mt-1 w-full rounded-soft border-brand-border text-sm" placeholder="例：見本／090" />
                </label>
                <label class="block text-xs text-brand-text-muted">状態
                    <select v-model="f.state" class="mt-1 w-full rounded-soft border-brand-border text-sm">
                        <option value="">すべて</option>
                        <option value="unpaid">未払いあり（遅れを含む）</option>
                        <option value="late">遅れあり</option>
                        <option value="paid">支払済</option>
                    </select>
                </label>
                <label class="block text-xs text-brand-text-muted">支払方法
                    <select v-model="f.company" class="mt-1 w-full rounded-soft border-brand-border text-sm">
                        <option value="">すべて</option>
                        <option v-for="c in companies" :key="c.id" :value="String(c.id)">{{ c.name }}</option>
                    </select>
                </label>
                <UiButton type="submit" variant="primary">
                    <template #leading><Search :size="14" /></template>
                    検索
                </UiButton>
            </div>
            <button type="button" class="mt-2 text-xs text-brand-primary hover:underline" @click="moreOpen = !moreOpen">
                {{ moreOpen ? '− 詳しい条件をたたむ' : '＋ 詳しい条件（店舗・担当・商品・金額）' }}
            </button>
            <div v-if="moreOpen" class="mt-2 grid grid-cols-2 sm:grid-cols-5 gap-2 items-end">
                <label class="block text-xs text-brand-text-muted">店舗
                    <select v-model="f.shop" class="mt-1 w-full rounded-soft border-brand-border text-sm">
                        <option value="">すべて</option>
                        <option v-for="s in shops" :key="s.id" :value="String(s.id)">{{ s.name }}</option>
                        <option value="none">店舗未設定</option>
                    </select>
                </label>
                <label class="block text-xs text-brand-text-muted">担当
                    <input v-model="f.staff" type="text" class="mt-1 w-full rounded-soft border-brand-border text-sm" placeholder="例：平田" />
                </label>
                <label class="block text-xs text-brand-text-muted">商品
                    <input v-model="f.item" type="text" class="mt-1 w-full rounded-soft border-brand-border text-sm" placeholder="例：振袖" />
                </label>
                <label class="block text-xs text-brand-text-muted">金額の下限（円）
                    <input v-model="f.min" type="number" min="0" step="1000" class="mt-1 w-full rounded-soft border-brand-border text-sm tabular-nums" />
                </label>
                <label class="block text-xs text-brand-text-muted">金額の上限（円）
                    <input v-model="f.max" type="number" min="0" step="1000" class="mt-1 w-full rounded-soft border-brand-border text-sm tabular-nums" />
                </label>
                <p class="col-span-2 sm:col-span-5 text-xs text-brand-text-muted">金額は「今月の分＋前の月までの未払いの残り」の合計で比べます。</p>
            </div>
            <div v-if="hasFilter" class="mt-2 text-xs">
                <button type="button" class="text-brand-primary hover:underline" @click="clearFilters">条件を消す</button>
            </div>
        </form>

        <!-- まとめて入金済にする -->
        <div
            v-if="canEdit && selectedIds.length"
            class="sticky top-0 z-10 mb-3 flex flex-wrap items-end gap-3 rounded-soft border border-brand-primary/40 bg-brand-surface p-3 shadow-soft"
        >
            <div class="text-sm">
                選んだ <b class="tabular-nums">{{ selectedPeople.length }}</b> 人・<b class="tabular-nums">{{ selectedIds.length }}</b> 件・<b class="tabular-nums">{{ yen(selectedAmount) }}</b>
            </div>
            <label class="text-xs text-brand-text-muted">入金日
                <input v-model="bulk.received_on" type="date" class="mt-1 block rounded-soft border-brand-border text-sm" />
            </label>
            <label class="text-xs text-brand-text-muted">受け取り方
                <select v-model="bulk.method" class="mt-1 block rounded-soft border-brand-border text-sm">
                    <option v-for="(label, key) in receiptMethods" :key="key" :value="key">{{ label }}</option>
                </select>
            </label>
            <UiButton variant="primary" :loading="saving" @click="receive">
                <template #leading><Check :size="14" /></template>
                入金済にする
            </UiButton>
            <UiButton variant="ghost" @click="selected = []">選ぶのをやめる</UiButton>
        </div>

        <!-- お客様ごとの表 -->
        <UiCard padding="none" class="mb-4 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-brand-surface-2 text-brand-text-muted text-xs">
                    <tr class="whitespace-nowrap">
                        <th v-if="canEdit" class="w-10 px-3 py-2">
                            <input
                                type="checkbox"
                                class="rounded border-brand-border text-brand-primary"
                                aria-label="未払いの人をすべて選ぶ"
                                :checked="openPeople.length > 0 && openPeople.every(isPersonSelected)"
                                @change="toggleAll($event.target.checked)"
                            />
                        </th>
                        <th class="w-6"></th>
                        <th class="text-left px-3 py-2">お客様</th>
                        <th class="text-left px-3 py-2">支払方法</th>
                        <th class="text-right px-3 py-2">今月の分</th>
                        <th class="text-left px-3 py-2">今月の確認</th>
                        <th class="text-left px-3 py-2">遅れ</th>
                        <th class="text-right px-3 py-2">未払いの残り</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="g in openPeople" :key="g.customer.id">
                        <PersonRows :g="g" />
                    </template>
                    <tr v-if="openPeople.length === 0">
                        <td :colspan="colCount" class="px-3 py-8 text-center text-brand-text-muted">
                            {{ people.length ? 'この条件の未払いはありません。すべて支払済です。' : 'この条件に合う支払予定はありません。' }}
                        </td>
                    </tr>
                </tbody>
                <!-- 支払済の人（たたむ） -->
                <tbody v-if="paidPeople.length">
                    <tr class="border-t-2 border-brand-border bg-brand-surface-2">
                        <td :colspan="colCount" class="px-3 py-2">
                            <button type="button" class="inline-flex items-center gap-1 text-sm text-brand-text-muted hover:text-brand-text" @click="paidOpen = !paidOpen">
                                <ChevronRight :size="14" class="transition-transform" :class="paidOpen ? 'rotate-90' : ''" />
                                支払済の人 {{ paidPeople.length }} 人
                            </button>
                        </td>
                    </tr>
                    <template v-if="paidOpen">
                        <template v-for="g in paidPeople" :key="g.customer.id">
                            <PersonRows :g="g" />
                        </template>
                    </template>
                </tbody>
            </table>
        </UiCard>
        <p class="text-xs text-brand-text-muted mb-8">
            人の行のチェックで、その人の未払いの回をまとめて選べます（行を開くと1回分ずつ選べます）。一部入金・支払予定日・メモは各回の「入金・メモ」から入れます。
        </p>

        <CreditPaymentDialog
            v-model:open="dialogOpen"
            :payment-id="dialogPayment?.id"
            :label="dialogPayment?.customer?.name"
            :can-edit="canEdit"
            :methods="receiptMethods"
            @changed="reload"
        />

        <!-- 印刷用（画面には出さない） -->
        <Teleport to="body">
            <div class="credit-monthly-print hidden">
                <h1>今月の支払確認　{{ monthLabel }}</h1>
                <p>お客様 {{ people.length }} 人・今月の予定 {{ monthPaid }} / {{ monthCount }} 件済 {{ yen(monthTotal) }}<span v-if="lateCount">・遅れ {{ lateCount }} 人 {{ yen(lateAmount) }}</span>　（{{ today }} 印刷）</p>
                <table>
                    <thead>
                        <tr><th>お客様</th><th>電話</th><th>支払月</th><th>支払方法</th><th>商品</th><th>担当</th><th>金額</th><th>状態</th><th>確認</th></tr>
                    </thead>
                    <tbody>
                        <template v-for="g in people" :key="g.customer.id">
                            <tr v-for="(r, i) in g.rows" :key="r.id" :class="i === 0 ? 'first' : ''">
                                <td>{{ i === 0 ? g.customer.name : '' }}</td>
                                <td>{{ i === 0 ? (g.customer.phone_number || '') : '' }}</td>
                                <td>{{ r.due_month }}</td>
                                <td>{{ shortCompany(r.company) }}</td>
                                <td>{{ r.item_name }}</td>
                                <td>{{ r.staff }}</td>
                                <td class="num">{{ yen(r.amount) }}</td>
                                <td>{{ rowStateText(r) }}</td>
                                <td>{{ r.is_paid ? '✓' : '□' }}</td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </Teleport>
    </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed, h } from 'vue';
import CreditPaymentDialog from '@/Components/Admin/CreditPaymentDialog.vue';
import CreditCompanyMark from '@/Components/Admin/CreditCompanyMark.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { UiPageHeader, UiButton, UiCard, UiBadge } from '@/Components/UI';
import { ChevronLeft, ChevronRight, Check, StickyNote, Search, Printer, Download, Phone } from 'lucide-vue-next';
import { creditCompanyShortName } from '@/constants/creditCompanyColors';

const props = defineProps({
    month: String,
    people: { type: Array, default: () => [] },
    payments: Array,
    overdue: Array,
    filters: { type: Object, default: () => ({}) },
    companies: { type: Array, default: () => [] },
    shops: { type: Array, default: () => [] },
    today: String,
    receiptMethods: Object,
    canEdit: Boolean,
});

const yen = (v) => '¥' + Number(v || 0).toLocaleString();
const shortDate = (d) => (d ? `${Number(d.slice(5, 7))}/${Number(d.slice(8, 10))}` : '');
const shortCompany = (n) => creditCompanyShortName(n);
const colCount = computed(() => (props.canEdit ? 8 : 7));

/* ---------- 並び（サーバーで 遅れの月が多い順 → 遅れの金額が多い順、済は下） ---------- */
const openPeople = computed(() => props.people.filter((g) => g.state !== 'paid'));
const paidPeople = computed(() => props.people.filter((g) => g.state === 'paid'));
const paidOpen = ref(false);

const monthCount = computed(() => props.people.reduce((s, g) => s + g.month_count, 0));
const monthPaid = computed(() => props.people.reduce((s, g) => s + g.month_paid_count, 0));
const monthTotal = computed(() => props.people.reduce((s, g) => s + g.month_total, 0));
const lateCount = computed(() => props.people.filter((g) => g.late_months > 0).length);
const lateAmount = computed(() => props.people.reduce((s, g) => s + g.late_amount, 0));

/* ---------- 開いている人（契約ごとの行） ---------- */
const expanded = ref(new Set());
const isExpanded = (g) => expanded.value.has(g.customer.id);
const toggleExpand = (g) => {
    const s = new Set(expanded.value);
    s.has(g.customer.id) ? s.delete(g.customer.id) : s.add(g.customer.id);
    expanded.value = s;
};

/* ---------- 選ぶ（人の行＝その人の未払いの回すべて） ---------- */
const selected = ref([]);
const unpaidIds = (g) => g.rows.filter((r) => !r.is_paid).map((r) => r.id);
const isPersonSelected = (g) => {
    const ids = unpaidIds(g);
    return ids.length > 0 && ids.every((id) => selected.value.includes(id));
};
const isPersonPartly = (g) => !isPersonSelected(g) && unpaidIds(g).some((id) => selected.value.includes(id));
const togglePerson = (g, on) => {
    const ids = unpaidIds(g);
    selected.value = on
        ? [...new Set([...selected.value, ...ids])]
        : selected.value.filter((id) => !ids.includes(id));
};
const toggleRow = (id, on) => {
    selected.value = on ? [...new Set([...selected.value, id])] : selected.value.filter((x) => x !== id);
};
const toggleAll = (on) => {
    selected.value = on ? openPeople.value.flatMap(unpaidIds) : [];
};
const allRows = computed(() => props.people.flatMap((g) => g.rows));
const selectedIds = computed(() => selected.value.filter((id) => allRows.value.some((r) => r.id === id && !r.is_paid)));
const selectedPeople = computed(() => props.people.filter((g) => g.rows.some((r) => selectedIds.value.includes(r.id))));
const selectedAmount = computed(() => allRows.value.filter((r) => selectedIds.value.includes(r.id)).reduce((s, r) => s + r.remaining, 0));

/* ---------- まとめて入金済にする（入金日・受け取り方。初期値は今日・振込） ---------- */
const bulk = reactive({ received_on: props.today, method: 'transfer' });
const saving = ref(false);
const receive = () => {
    saving.value = true;
    router.post(route('admin.credits.payments.receive'), { ids: selectedIds.value, ...bulk }, {
        preserveScroll: true,
        onSuccess: () => { selected.value = []; },
        onFinish: () => { saving.value = false; },
    });
};
// 入金の記録なしで支払済にした回だけ、ここから未払いに戻せる（入金があれば「入金・メモ」で取り消す）
const unmark = (r) => {
    router.post(route('admin.credits.payments.paid'), { ids: [r.id], is_paid: false }, { preserveScroll: true });
};

/* ---------- 入金・メモのダイアログ（credit-19・21） ---------- */
const dialogOpen = ref(false);
const dialogPayment = ref(null);
const openDialog = (p) => { dialogPayment.value = p; dialogOpen.value = true; };
const reload = () => router.reload({ preserveScroll: true });

/* ---------- 絞り込み ---------- */
const blank = { q: '', state: '', company: '', shop: '', staff: '', item: '', min: '', max: '' };
const f = reactive({ ...blank, ...Object.fromEntries(Object.entries(props.filters || {}).map(([k, v]) => [k, v ?? ''])) });
const moreOpen = ref(!!(f.shop || f.staff || f.item || f.min !== '' || f.max !== ''));
const query = (extra = {}) => {
    const q = { month: props.month, ...extra };
    Object.entries(f).forEach(([k, v]) => { if (v !== '' && v !== null) q[k] = v; });
    return q;
};
const hasFilter = computed(() => Object.entries(props.filters || {}).some(([, v]) => v !== '' && v !== null));
const search = () => router.get(route('admin.credits.monthly'), query(), { preserveState: true });
const clearFilters = () => { Object.assign(f, blank); search(); };
const csvUrl = computed(() => route('admin.credits.monthly.csv', query()));

/* ---------- 月の切り替え ---------- */
const monthLabel = computed(() => {
    const [y, m] = props.month.split('-');
    return `${y}年${Number(m)}月`;
});
const go = (delta) => {
    const [y, m] = props.month.split('-').map(Number);
    const d = new Date(y, m - 1 + delta, 1);
    const ym = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    router.get(route('admin.credits.monthly'), { ...query(), month: ym });
};
const goThisMonth = () => { const q = query(); delete q.month; router.get(route('admin.credits.monthly'), q); };

/* ---------- 印刷（全員の行を開いた形で出す） ---------- */
const printPage = () => window.print();
const rowStateText = (r) => {
    if (r.is_paid) return '支払済';
    const parts = [r.is_late ? '遅れ' : (r.is_overdue ? '繰越' : '未払い')];
    if (r.status === 'partial') parts.push(`残り${yen(r.remaining)}`);
    if (r.promised_on) parts.push(`${shortDate(r.promised_on)}予定`);
    return parts.join('・');
};

/* ---------- 1人分の行（人の行＋開いたときの1回分ずつの行） ---------- */
const memoTitle = (r) => [r.promised_on ? `支払予定日 ${r.promised_on}` : '', r.memo || ''].filter(Boolean).join('\n');
const rowBadge = (r) => {
    if (r.is_paid) return h(UiBadge, { size: 'sm', variant: 'success' }, () => '支払済');
    if (r.is_late) return h(UiBadge, { size: 'sm', variant: 'danger' }, () => '遅れ');
    if (r.is_overdue) return h(UiBadge, { size: 'sm', variant: 'primary' }, () => `${shortDate(r.promised_on)} 支払予定`);
    if (r.status === 'partial') return h(UiBadge, { size: 'sm', variant: 'primary' }, () => '一部入金');
    return h(UiBadge, { size: 'sm', variant: 'warning' }, () => '未払い');
};

const PersonRows = (fp) => {
    const g = fp.g;
    const open = isExpanded(g);
    const paid = g.state === 'paid';
    const td = 'px-3 py-2 border-t border-brand-border';
    const tdn = `${td} whitespace-nowrap`;
    const personRow = h('tr', {
        class: ['cursor-pointer hover:bg-brand-surface-2', paid ? 'text-brand-text-muted' : '', g.state === 'late' ? 'bg-red-50/60' : ''],
        onClick: () => toggleExpand(g),
    }, [
        props.canEdit ? h('td', { class: `${td} text-center`, onClick: (e) => e.stopPropagation() }, [
            unpaidIds(g).length ? h('input', {
                type: 'checkbox',
                class: 'rounded border-brand-border text-brand-primary',
                'aria-label': `${g.customer.name} の未払いをまとめて選ぶ`,
                checked: isPersonSelected(g),
                indeterminate: isPersonPartly(g),
                onChange: (e) => togglePerson(g, e.target.checked),
            }) : null,
        ]) : null,
        h('td', { class: `${td} pl-1 text-brand-text-muted` }, [h(ChevronRight, { size: 16, class: ['transition-transform', open ? 'rotate-90' : ''] })]),
        h('td', { class: td }, [
            h(Link, { href: route('admin.customers.show', g.customer.id) + '?tab=credit', class: 'font-medium hover:underline', onClick: (e) => e.stopPropagation() }, () => g.customer.name),
            g.customer.guardian_name ? h('span', { class: 'ml-1 text-xs text-brand-text-muted' }, `（保護者：${g.customer.guardian_name}）`) : null,
            g.has_memo ? h('span', { class: 'ml-1 inline-flex align-middle text-amber-600', title: g.rows.filter((r) => r.has_memo).map((r) => `${r.due_month}：${memoTitle(r)}`).join('\n') }, [h(StickyNote, { size: 13 })]) : null,
            h('div', { class: 'text-xs text-brand-text-muted flex flex-wrap gap-x-3' }, [
                g.customer.phone_number
                    ? h('a', { href: `tel:${g.customer.phone_number}`, class: 'inline-flex items-center gap-0.5 tabular-nums hover:underline', onClick: (e) => e.stopPropagation() }, [h(Phone, { size: 11 }), g.customer.phone_number])
                    : h('span', '電話なし'),
                h('span', g.customer.shop || '店舗未設定'),
            ]),
        ]),
        h('td', { class: tdn }, [h('span', { class: 'inline-flex flex-wrap gap-x-2 text-xs' }, g.companies.map((n) => h(CreditCompanyMark, { name: n, key: n })))]),
        h('td', { class: `${tdn} text-right tabular-nums font-semibold` }, g.month_count ? yen(g.month_total) : '—'),
        h('td', { class: tdn }, g.month_count
            ? [h('span', { class: ['tabular-nums', g.month_paid_count === g.month_count ? 'text-emerald-700' : ''] }, `${g.month_count}件中 ${g.month_paid_count}件済`)]
            : [h('span', { class: 'text-xs text-brand-text-muted' }, '今月の予定なし')]),
        h('td', { class: tdn }, g.late_months
            ? [h('span', { class: 'text-red-700 font-semibold tabular-nums' }, `${g.late_months}か月・${yen(g.late_amount)}`)]
            : (g.rows.some((r) => r.is_overdue && !r.is_paid)
                ? [h('span', { class: 'text-xs text-sky-700' }, '支払予定日待ち')]
                : [h('span', { class: 'text-xs text-brand-text-muted' }, 'なし')])),
        h('td', { class: `${tdn} text-right tabular-nums` }, g.remaining ? yen(g.remaining) : h('span', { class: 'text-emerald-700' }, '済')),
    ]);

    if (!open) return [personRow];

    const sub = 'px-3 py-1.5 border-t border-dashed border-brand-border';
    const rows = g.rows.map((r) => h('tr', { key: r.id, class: ['bg-brand-surface-2/40', r.is_paid ? 'text-brand-text-muted' : '', r.is_late ? 'text-red-800' : ''] }, [
        props.canEdit ? h('td', { class: `${sub} text-center` }, [
            !r.is_paid ? h('input', {
                type: 'checkbox',
                class: 'rounded border-brand-border text-brand-primary',
                'aria-label': `${r.due_month} ${r.item_name || ''} を選ぶ`,
                checked: selected.value.includes(r.id),
                onChange: (e) => toggleRow(r.id, e.target.checked),
            }) : null,
        ]) : null,
        h('td', { class: sub }),
        h('td', { class: `${sub} pl-6 text-xs` }, [
            h('span', { class: 'tabular-nums' }, r.due_month),
            r.is_overdue ? h('span', { class: 'ml-1 text-brand-text-muted' }, '（前の月）') : null,
            h('span', { class: 'ml-2' }, r.item_name || '（商品なし）'),
            r.staff ? h('span', { class: 'ml-2 text-brand-text-muted' }, `担当 ${r.staff}`) : null,
        ]),
        h('td', { class: `${sub} whitespace-nowrap text-xs` }, [h(CreditCompanyMark, { name: r.company })]),
        h('td', { class: `${sub} whitespace-nowrap text-right tabular-nums text-xs` }, [
            yen(r.amount),
            r.status === 'partial' ? h('div', { class: 'text-brand-text-muted' }, `${yen(r.paid_amount)} 入金・残り ${yen(r.remaining)}`) : null,
        ]),
        h('td', { class: `${sub} whitespace-nowrap text-xs`, colspan: 3 }, [
            rowBadge(r),
            r.is_paid && r.checker ? h('span', { class: 'ml-1 text-brand-text-muted' }, r.checker) : null,
            r.has_memo ? h('span', { class: 'ml-1 inline-flex align-middle text-amber-600', title: memoTitle(r) }, [h(StickyNote, { size: 13 })]) : null,
            h('button', { type: 'button', class: 'ml-2 text-brand-primary hover:underline', onClick: () => openDialog(r) }, '入金・メモ'),
            props.canEdit && r.is_paid && !r.receipts?.length
                ? h('button', { type: 'button', class: 'ml-2 text-brand-text-muted hover:underline', onClick: () => unmark(r) }, '未払いに戻す')
                : null,
        ]),
    ]));

    return [personRow, ...rows];
};
PersonRows.props = ['g'];
</script>

<style>
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    body * { visibility: hidden; }
    .credit-monthly-print, .credit-monthly-print * { visibility: visible; }
    .credit-monthly-print { display: block !important; position: absolute; left: 0; top: 0; width: 100%; font-size: 10pt; color: #000; }
    .credit-monthly-print h1 { font-size: 14pt; margin: 0 0 4px; }
    .credit-monthly-print p { margin: 0 0 6px; }
    .credit-monthly-print table { width: 100%; border-collapse: collapse; }
    .credit-monthly-print th, .credit-monthly-print td { border: 1px solid #999; padding: 2px 4px; text-align: left; }
    .credit-monthly-print td.num { text-align: right; }
    .credit-monthly-print tr.first td { border-top: 2px solid #333; }
}
</style>
