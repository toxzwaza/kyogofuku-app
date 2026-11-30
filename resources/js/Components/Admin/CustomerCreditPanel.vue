<template>
    <!-- 全画面（credit-15）：同じ中身を body の上に出し直す。Esc か「閉じる」で戻る -->
    <Teleport to="body" :disabled="!fullscreen">
    <div :class="fullscreen ? 'fixed inset-0 z-[70] overflow-auto bg-brand-bg p-4 sm:p-6' : ''">
        <div v-if="fullscreen && customerName" class="mb-2 text-base font-semibold text-brand-text">{{ customerName }} 様のクレジット</div>
        <div class="flex items-center justify-between mb-3">
            <!-- 上の集計（credit-16 の 1-3）：支払中の件数・残額・今月・遅れ -->
            <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-brand-text-muted">
                <template v-if="contracts.length">
                    <span>支払中 <b class="tabular-nums text-brand-text">{{ activeCount }}</b> 件</span>
                    <span>残額 <b class="tabular-nums text-brand-text">{{ yen(totalUnpaid) }}</b></span>
                    <span v-if="thisMonthTotal">今月 <b class="tabular-nums text-brand-text">{{ yen(thisMonthTotal) }}</b></span>
                    <span v-if="late.count" class="text-red-700">遅れ <b class="tabular-nums">{{ late.count }}</b> 回・<b class="tabular-nums">{{ yen(late.amount) }}</b></span>
                </template>
            </div>
            <div class="flex items-center gap-2">
                <UiButton v-if="!fullscreen" variant="subtle" size="sm" @click="simOpen = true">
                    <template #leading><Calculator :size="13" /></template>
                    支払シミュレーション
                </UiButton>
                <!-- 画面を移らずにその場で登録する（credit-25） -->
                <UiButton v-if="canEdit && formOptions && !fullscreen" variant="primary" size="sm" @click="openCreateFrom(null)">
                    <template #leading><Plus :size="13" /></template>
                    契約を追加
                </UiButton>
                <UiButton
                    v-if="contracts.length"
                    variant="subtle"
                    size="sm"
                    :title="fullscreen ? '全画面を閉じる（Esc）' : '全画面で見る'"
                    :aria-label="fullscreen ? '全画面を閉じる' : '全画面で見る'"
                    @click="fullscreen = !fullscreen"
                >
                    <Minimize2 v-if="fullscreen" :size="14" />
                    <Maximize2 v-else :size="14" />
                    <span v-if="fullscreen" class="ml-1">閉じる</span>
                </UiButton>
            </div>
        </div>
        <CreditSimulation v-model:open="simOpen" :customer-id="customerId" :can-register="!!(canEdit && formOptions)" @register="openCreateFrom" />
        <CreditCreateDialog
            v-if="formOptions"
            v-model:open="createOpen"
            :customer-id="customerId"
            :customer-name="formOptions.customerName"
            :options="formOptions"
            :initial="createInitial"
            @created="onCreated"
        />
        <UiAlert v-if="createdMessage" variant="success" class="mb-3">
            {{ createdMessage }}
            <Link v-if="createdId" :href="route('admin.credits.edit', createdId)" class="ml-2 underline">月ごとの金額を直す</Link>
        </UiAlert>

        <div v-if="loading" class="py-10 text-center text-sm text-brand-text-muted">読み込み中…</div>
        <div v-else-if="contracts.length === 0" class="py-10 text-center text-sm text-brand-text-muted">クレジットの契約はありません。</div>

        <!-- Excel の支払一覧表と同じ並び：行＝年月、列＝契約、右端＝月合計。
             列の上の帯＝支払方法の色（credit-9）、契約と契約の間に縦線（credit-11） -->
        <div v-else class="overflow-auto border border-brand-border rounded-soft bg-brand-surface" :class="fullscreen ? 'max-h-[calc(100vh-8rem)]' : 'max-h-[70vh]'">
            <table class="text-sm min-w-full border-separate border-spacing-0">
                <thead class="bg-brand-surface-2 text-xs sticky top-0 z-10">
                    <tr>
                        <th class="px-3 py-2 text-left sticky left-0 z-20 bg-brand-surface-2 border-b border-brand-border">年月</th>
                        <th
                            v-for="c in shown"
                            :key="c.id"
                            class="px-3 py-2 text-right align-top min-w-[140px] bg-brand-surface border-b border-brand-border border-l-2 border-l-brand-border-strong border-t-4"
                            :style="{ borderTopColor: companyColor(c.company) }"
                        >
                            <Link :href="route('admin.credits.edit', c.id)" class="hover:underline">
                                <div class="flex justify-end font-semibold text-brand-text"><CreditCompanyMark :name="c.company" /></div>
                                <div class="font-normal text-brand-text-muted">{{ [c.item_name, c.contract_date].filter(Boolean).join('・') || '—' }}</div>
                                <div class="font-normal text-brand-text-subtle">元金 {{ yen(c.principal) }}<span v-if="c.fee">／手数料 {{ yen(c.fee) }}</span>・担当 {{ c.staff || '—' }}</div>
                            </Link>
                            <UiBadge size="sm" :variant="statusVariant(c.status)" class="mt-1">{{ c.status_label }}</UiBadge>
                            <UiBadge v-if="c.is_provisional" size="sm" variant="danger" class="mt-1 ml-1" :title="c.provisional_note || ''">仮登録</UiBadge>
                        </th>
                        <th class="px-3 py-2 text-right bg-brand-surface-2 border-b border-brand-border border-l-2 border-l-brand-border-strong">月合計</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- 済んだ月はたたむ -->
                    <tr v-if="pastFolded.length">
                        <td :colspan="shown.length + 2" class="px-3 py-1.5 border-t border-brand-border bg-brand-bg">
                            <button type="button" class="inline-flex items-center gap-1 text-xs text-brand-text-muted hover:text-brand-text" @click="pastOpen = !pastOpen">
                                <ChevronRight :size="13" class="transition-transform" :class="pastOpen ? 'rotate-90' : ''" />
                                済んだ月 {{ pastFolded.length }} か月（{{ pastFolded[0] }}〜{{ pastFolded[pastFolded.length - 1] }}）
                            </button>
                        </td>
                    </tr>
                    <tr v-for="m in visibleMonths" :key="m" :class="m === thisMonth ? 'font-semibold' : ''">
                        <td class="px-3 py-1 tabular-nums whitespace-nowrap sticky left-0 border-t border-brand-border bg-brand-surface" :class="m === thisMonth ? 'border-l-4 border-l-brand-primary' : ''">
                            {{ m }}<span v-if="m === thisMonth" class="ml-1 text-xs text-brand-primary">今月</span>
                        </td>
                        <td
                            v-for="c in shown"
                            :key="c.id"
                            class="px-3 py-1 text-right tabular-nums whitespace-nowrap border-t border-brand-border border-l-2 border-l-brand-border-strong"
                            :class="payToneClass(tone(c, m))"
                        >
                            <template v-if="cell(c, m)">
                                <CreditPayMarks :cell="cell(c, m)" :bonus="isBonusMonth(c, m)" class="mr-1" />{{ yen(cell(c, m).amount) }}<Check v-if="tone(c, m) === 'paid'" :size="12" class="inline ml-1 text-green-600" />
                            </template>
                        </td>
                        <td class="px-3 py-1 text-right tabular-nums border-t border-brand-border border-l-2 border-l-brand-border-strong">{{ yen(monthTotal(m)) }}</td>
                    </tr>
                    <!-- ずっと先の月はたたむ -->
                    <tr v-if="futureFolded.length">
                        <td :colspan="shown.length + 2" class="px-3 py-1.5 border-t border-brand-border bg-brand-bg">
                            <button type="button" class="inline-flex items-center gap-1 text-xs text-brand-text-muted hover:text-brand-text" @click="futureOpen = !futureOpen">
                                <ChevronRight :size="13" class="transition-transform" :class="futureOpen ? 'rotate-90' : ''" />
                                先の月 {{ futureFolded.length }} か月（{{ futureFolded[0] }}〜{{ futureFolded[futureFolded.length - 1] }}）
                            </button>
                        </td>
                    </tr>
                </tbody>
                <tfoot class="bg-brand-surface-2 text-xs">
                    <tr>
                        <td class="px-3 py-2 sticky left-0 bg-brand-surface-2 border-t-2 border-brand-border">合計</td>
                        <td v-for="c in shown" :key="c.id" class="px-3 py-2 text-right tabular-nums border-t-2 border-brand-border border-l-2 border-l-brand-border-strong">{{ yen(c.scheduled_total) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums border-t-2 border-brand-border border-l-2 border-l-brand-border-strong">{{ yen(shown.reduce((s, c) => s + c.scheduled_total, 0)) }}</td>
                    </tr>
                    <tr>
                        <td class="px-3 py-2 sticky left-0 bg-brand-surface-2 font-semibold">残額</td>
                        <td v-for="c in shown" :key="c.id" class="px-3 py-2 text-right tabular-nums font-semibold border-brand-border border-l-2 border-l-brand-border-strong">{{ yen(c.unpaid_total) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums font-semibold border-brand-border border-l-2 border-l-brand-border-strong">{{ yen(shownUnpaid) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div v-if="contracts.length" class="mt-2 space-y-1">
            <CreditLegend note="列の上の色は支払方法。見出しを押すと契約の確認・修正" />
            <button v-if="closedCount" type="button" class="text-xs text-brand-primary hover:underline" @click="showClosed = !showClosed">
                {{ showClosed ? '完了した契約を隠す' : `完了した契約も見る（${closedCount} 件）` }}
            </button>
        </div>
    </div>
    </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import axios from 'axios';
import { Link } from '@inertiajs/vue3';
import { UiButton, UiBadge, UiAlert } from '@/Components/UI';
import { Plus, Check, Maximize2, Minimize2, Calculator, ChevronRight } from 'lucide-vue-next';
import CreditCompanyMark from '@/Components/Admin/CreditCompanyMark.vue';
import CreditSimulation from '@/Components/Admin/CreditSimulation.vue';
import CreditCreateDialog from '@/Components/Admin/CreditCreateDialog.vue';
import CreditPayMarks from '@/Components/Admin/CreditPayMarks.vue';
import CreditLegend from '@/Components/Admin/CreditLegend.vue';
import { payTone, payToneClass, isBonusMonth } from '@/constants/creditPayState';
import { creditCompanyColor as companyColor } from '@/constants/creditCompanyColors';

const props = defineProps({
    customerId: { type: Number, required: true },
    customerName: { type: String, default: '' },
});

const loading = ref(true);
const contracts = ref([]);
const canEdit = ref(false);
const simOpen = ref(false);
const fullscreen = ref(false);

// 全画面のあいだは後ろの画面を動かさない。Esc で閉じる
const onKey = (e) => { if (e.key === 'Escape') fullscreen.value = false; };
watch(fullscreen, (on) => {
    document.body.style.overflow = on ? 'hidden' : '';
    if (on) window.addEventListener('keydown', onKey);
    else window.removeEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', onKey);
});

const createOpen = ref(false);
const formOptions = ref(null);
const createdMessage = ref('');
const createdId = ref(null);
// 支払シミュレーションの「この内容で契約を登録へ」から開くときの値（credit-16 の 1-5）
const createInitial = ref(null);
const openCreateFrom = (values) => {
    createInitial.value = values;
    simOpen.value = false;
    createOpen.value = true;
};

const load = async () => {
    try {
        const { data } = await axios.get(route('admin.customers.credits', props.customerId));
        contracts.value = data.contracts || [];
        canEdit.value = !!data.canEdit;
        formOptions.value = data.form || null;
    } finally {
        loading.value = false;
    }
};
onMounted(load);

// 登録できたら、この画面のまま表を読み直す
const onCreated = async (data) => {
    createdMessage.value = data?.message || '契約を登録しました。';
    createdId.value = data?.contract_id ?? null;
    await load();
};

const now = new Date();
const thisMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;

// 済んだ契約（完済・解約）の列は「完了した契約も見る」で出す。支払中が1件もなければ全部出す
const showClosed = ref(false);
const activeCount = computed(() => contracts.value.filter((c) => c.status === 'active').length);
const closedCount = computed(() => (activeCount.value ? contracts.value.length - activeCount.value : 0));
const shown = computed(() => (showClosed.value || !activeCount.value ? contracts.value : contracts.value.filter((c) => c.status === 'active')));

const months = computed(() => {
    const set = new Set();
    shown.value.forEach((c) => c.payments.forEach((p) => set.add(p.due_month)));
    return [...set].sort();
});

const index = computed(() => {
    const map = {};
    contracts.value.forEach((c) => {
        map[c.id] = {};
        c.payments.forEach((p) => { map[c.id][p.due_month] = p; });
    });
    return map;
});

const cell = (c, m) => index.value[c.id]?.[m];
const tone = (c, m) => payTone(cell(c, m), m, thisMonth, c.needs_check);

// 済んだ月（今月より前で、すべて済の月が頭から続く分）と、ずっと先の月（4か月後から）はたたむ
const addMonths = (ym, n) => {
    const [y, mo] = ym.split('-').map(Number);
    const d = new Date(y, mo - 1 + n, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};
const pastOpen = ref(false);
const futureOpen = ref(false);
const pastFolded = computed(() => {
    const out = [];
    for (const m of months.value) {
        if (m >= thisMonth) break;
        if (!shown.value.every((c) => !cell(c, m) || tone(c, m) === 'paid')) break;
        out.push(m);
    }
    // 1〜2か月だけならたたまない
    return out.length >= 3 ? out : [];
});
const futureFolded = computed(() => {
    const limit = addMonths(thisMonth, 3);
    const out = months.value.filter((m) => m > limit);
    return out.length >= 3 ? out : [];
});
const visibleMonths = computed(() => months.value.filter((m) =>
    (pastOpen.value || !pastFolded.value.includes(m)) && (futureOpen.value || !futureFolded.value.includes(m))));

const monthTotal = (m) => shown.value.reduce((s, c) => s + (cell(c, m)?.amount || 0), 0);
const totalUnpaid = computed(() => contracts.value.reduce((s, c) => s + c.unpaid_total, 0));
const shownUnpaid = computed(() => shown.value.reduce((s, c) => s + c.unpaid_total, 0));
const thisMonthTotal = computed(() => contracts.value.reduce((s, c) => s + (cell(c, thisMonth)?.amount || 0), 0));
const late = computed(() => {
    const rows = contracts.value.flatMap((c) => c.payments.filter((p) => tone(c, p.due_month) === 'late'));
    return { count: rows.length, amount: rows.reduce((s, p) => s + (p.remaining ?? p.amount), 0) };
});
const yen = (v) => '¥' + Number(v || 0).toLocaleString();
const statusVariant = (s) => ({ active: 'primary', completed: 'success', cancelled: 'neutral' }[s] || 'neutral');
</script>
