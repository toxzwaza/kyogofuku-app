<template>
    <!-- 支払シミュレーション（credit-26）。保存はしない。計算はサーバの契約登録と同じ（CreditSchedule） -->
    <UiDialog :open="open" title="支払シミュレーション" size="xl" @update:open="(v) => emit('update:open', v)">
        <form class="space-y-4" @submit.prevent="calculate">
            <div class="flex gap-4 text-sm">
                <label class="inline-flex items-center gap-1"><input v-model="input.mode" type="radio" value="monthly" /> 月額で入れる</label>
                <label class="inline-flex items-center gap-1"><input v-model="input.mode" type="radio" value="total" /> 元金と手数料から</label>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <UiFormField label="支払開始月" required :error="errors.start_month">
                    <UiInput v-model="input.start_month" type="month" />
                </UiFormField>
                <UiFormField label="回数" required :error="errors.count">
                    <UiInput v-model.number="input.count" type="number" min="1" max="120" />
                </UiFormField>
                <template v-if="input.mode === 'monthly'">
                    <UiFormField label="月額（円）" required :error="errors.monthly_amount">
                        <UiInput v-model.number="input.monthly_amount" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="初回だけ別の金額（円）" :error="errors.first_amount">
                        <UiInput v-model.number="input.first_amount" type="number" min="0" />
                    </UiFormField>
                </template>
                <template v-else>
                    <UiFormField label="元金（円）" required :error="errors.principal">
                        <UiInput v-model.number="input.principal" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="手数料（円）" :error="errors.fee">
                        <UiInput v-model.number="input.fee" type="number" min="0" />
                    </UiFormField>
                </template>
                <UiFormField label="ボーナス月（複数可）" :error="errors.bonus_months" class="col-span-2 sm:col-span-3">
                    <CreditBonusMonths v-model="input.bonus_months" />
                </UiFormField>
                <UiFormField v-if="input.bonus_months.length" label="ボーナス時の加算額（円）" :error="errors.bonus_amount">
                    <UiInput v-model.number="input.bonus_amount" type="number" min="0" />
                </UiFormField>
            </div>
            <div class="flex items-center gap-3">
                <UiButton type="submit" variant="primary" :loading="loading">計算する</UiButton>
                <span class="text-xs text-brand-text-muted">保存はしません。今の支払額は、このお客様の今の契約（解約・組換を除く）の予定額の合計です。</span>
            </div>
        </form>

        <div v-if="result" class="mt-5 space-y-3">
            <div class="text-sm bg-brand-surface-2 rounded-soft p-3 flex flex-wrap gap-x-6 gap-y-1">
                <div>月額 <span class="tabular-nums font-semibold">{{ yen(result.monthly_amount) }}</span>
                    <span v-if="result.first_amount !== null" class="text-xs text-brand-text-muted">（初回 {{ yen(result.first_amount) }}）</span>
                </div>
                <div v-if="result.bonus_months.length && result.bonus_amount">ボーナス月 {{ result.bonus_months.map((m) => `${m}月`).join('・') }} ＋{{ yen(result.bonus_amount) }}</div>
                <div>追加分の合計 <span class="tabular-nums font-semibold">{{ yen(result.added_total) }}</span></div>
                <div>最終回 <span class="tabular-nums">{{ result.end_month }}</span></div>
                <div>いちばん多い月の合計 <span class="tabular-nums font-semibold">{{ yen(result.max_total) }}</span></div>
            </div>
            <div class="overflow-auto max-h-[50vh] border border-brand-border rounded-soft">
                <table class="w-full text-sm">
                    <thead class="bg-brand-surface-2 text-xs text-brand-text-muted sticky top-0">
                        <tr>
                            <th class="text-left px-3 py-2">年月</th>
                            <th class="text-right px-3 py-2">今の支払額</th>
                            <th class="text-right px-3 py-2">追加分</th>
                            <th class="text-right px-3 py-2">合計</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in result.rows" :key="r.month" class="border-t border-brand-border">
                            <td class="px-3 py-1.5 tabular-nums">
                                {{ r.month }}
                                <span v-if="r.is_bonus" class="ml-1 text-[10px] text-brand-text-muted">ボーナス</span>
                            </td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ yen(r.current) }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ yen(r.added) }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums font-semibold">{{ yen(r.total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <!-- この計算のまま契約を登録へ（credit-16 の 1-5）。編集できる人だけ -->
            <div v-if="canRegister" class="flex justify-end">
                <UiButton variant="primary" @click="register">この内容で契約を登録へ →</UiButton>
            </div>
        </div>
    </UiDialog>
</template>

<script setup>
import { ref, reactive } from 'vue';
import axios from 'axios';
import { UiDialog, UiButton, UiInput, UiFormField } from '@/Components/UI';
import CreditBonusMonths from '@/Components/Admin/CreditBonusMonths.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    customerId: { type: Number, required: true },
    canRegister: { type: Boolean, default: false },
});
const emit = defineEmits(['update:open', 'register']);

const nextMonth = () => {
    const d = new Date();
    d.setDate(1);
    d.setMonth(d.getMonth() + 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

const input = reactive({
    mode: 'monthly',
    start_month: nextMonth(),
    count: 10,
    monthly_amount: null,
    first_amount: null,
    principal: null,
    fee: null,
    bonus_months: [],
    bonus_amount: null,
});
const loading = ref(false);
const errors = ref({});
const result = ref(null);

const yen = (v) => '¥' + Number(v || 0).toLocaleString();

// 計算した内容を契約登録の入力にして渡す。元金は「元金と手数料から」ならその値、月額で入れたときは支払の合計
const register = () => {
    const r = result.value;
    if (!r) return;
    emit('register', {
        start_month: input.start_month,
        count: input.count,
        monthly_amount: r.monthly_amount,
        first_amount: r.first_amount,
        bonus_months: r.bonus_months?.length && r.bonus_amount ? [...r.bonus_months] : [],
        bonus_amount: r.bonus_months?.length && r.bonus_amount ? r.bonus_amount : null,
        principal: input.mode === 'total' ? input.principal : r.added_total,
        fee: input.mode === 'total' ? input.fee : null,
    });
};

const calculate = async () => {
    loading.value = true;
    errors.value = {};
    const params = { mode: input.mode, start_month: input.start_month, count: input.count, bonus_months: input.bonus_months };
    const keys = input.mode === 'monthly' ? ['monthly_amount', 'first_amount'] : ['principal', 'fee'];
    if (input.bonus_months.length) keys.push('bonus_amount');
    keys.forEach((k) => { if (input[k] !== null && input[k] !== '') params[k] = input[k]; });
    try {
        const { data } = await axios.get(route('admin.customers.credits.simulate', props.customerId), { params });
        result.value = data;
    } catch (e) {
        if (e.response?.status === 422) {
            const errs = e.response.data.errors || {};
            errors.value = Object.fromEntries(Object.entries(errs).map(([k, v]) => [k.replace(/\.\d+$/, ''), v[0]]));
        } else {
            errors.value = { start_month: '計算できませんでした。もう一度お試しください。' };
        }
        result.value = null;
    } finally {
        loading.value = false;
    }
};
</script>
