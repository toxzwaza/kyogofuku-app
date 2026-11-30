<template>
    <!-- 顧客詳細から画面を移らずに契約を登録する（credit-25）。登録は契約登録の画面と同じ store を JSON で呼ぶ -->
    <UiDialog :open="open" title="契約を追加" size="xl" @update:open="(v) => emit('update:open', v)">
        <form id="credit-create-form" class="space-y-5" @submit.prevent="submit">
            <p class="text-sm text-brand-text-muted">
                お客様：<span class="font-medium text-brand-text">{{ customerName }}</span>
                　回数と月額を入れると、毎月の支払予定が自動でできます。
            </p>

            <section>
                <h4 class="text-xs font-semibold text-brand-text-muted mb-2">契約の内容</h4>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    <UiFormField
                        label="支払方法（信販会社）"
                        :required="!form.is_provisional"
                        :error="errors.credit_company_id"
                    >
                        <UiSelect v-model="form.credit_company_id" :options="companyOptions" placeholder="選んでください" />
                    </UiFormField>
                    <UiFormField label="契約日" :error="errors.contract_date">
                        <UiInput v-model="form.contract_date" type="date" />
                    </UiFormField>
                    <UiFormField label="商品" :error="errors.item_name">
                        <UiInput v-model="form.item_name" placeholder="例：振袖" />
                    </UiFormField>
                    <UiFormField label="元金（円）" required :error="errors.principal">
                        <UiInput v-model.number="form.principal" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="手数料（円）" :error="errors.fee">
                        <UiInput v-model.number="form.fee" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="担当者" :error="errors.staff_user_id">
                        <UiSelect v-model="form.staff_user_id" :options="staffOptions" placeholder="選んでください" />
                    </UiFormField>
                    <UiFormField label="メモ" :error="errors.note" class="col-span-2 sm:col-span-3">
                        <UiTextarea v-model="form.note" :rows="2" />
                    </UiFormField>
                </div>
                <div class="mt-3 rounded-soft border border-brand-border p-3 space-y-2" :class="form.is_provisional ? 'bg-natane-50 dark:bg-natane-900/30' : ''">
                    <label class="inline-flex items-center gap-2 text-sm font-medium">
                        <input v-model="form.is_provisional" type="checkbox" />
                        仮登録（担当の方に内容を確認中）
                    </label>
                    <UiFormField v-if="form.is_provisional" label="確認していること" :error="errors.provisional_note">
                        <UiTextarea v-model="form.provisional_note" :rows="2" placeholder="例：信販会社がわからない" />
                    </UiFormField>
                </div>
            </section>

            <section>
                <h4 class="text-xs font-semibold text-brand-text-muted mb-2">支払予定</h4>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <UiFormField label="支払開始月" required :error="errors.start_month">
                        <UiInput v-model="form.start_month" type="month" />
                    </UiFormField>
                    <UiFormField label="回数" required :error="errors.count">
                        <UiInput v-model.number="form.count" type="number" min="1" max="120" />
                    </UiFormField>
                    <UiFormField label="月額（円）" required :error="errors.monthly_amount">
                        <UiInput v-model.number="form.monthly_amount" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="初回だけ別の金額（円）" hint="同じなら空のまま" :error="errors.first_amount">
                        <UiInput v-model.number="form.first_amount" type="number" min="0" />
                    </UiFormField>
                    <UiFormField label="ボーナス月（複数可）" hint="ボーナス払いがなければ選ばない" :error="errors.bonus_months" class="col-span-2 sm:col-span-3">
                        <CreditBonusMonths v-model="form.bonus_months" />
                    </UiFormField>
                    <UiFormField v-if="form.bonus_months.length" label="ボーナス時の加算額（円）" :error="errors.bonus_amount">
                        <UiInput v-model.number="form.bonus_amount" type="number" min="0" />
                    </UiFormField>
                </div>
                <div class="mt-3 text-sm bg-brand-surface-2 rounded-soft p-3 flex flex-wrap gap-x-6 gap-y-1">
                    <div>支払総額：<span class="tabular-nums font-semibold">{{ yen(plannedTotal) }}</span></div>
                    <div v-if="plannedEnd">最終回：<span class="tabular-nums">{{ plannedEnd }}</span></div>
                    <div v-if="plannedBonusTimes">うちボーナス月の加算：{{ plannedBonusTimes }}回 × {{ yen(form.bonus_amount) }}</div>
                    <div v-if="principalPlusFee && plannedTotal !== principalPlusFee" class="text-amber-700">
                        元金＋手数料（{{ yen(principalPlusFee) }}）と {{ yen(plannedTotal - principalPlusFee) }} 違います。
                    </div>
                </div>
            </section>

            <p v-if="failed" class="text-sm text-brand-danger">{{ failed }}</p>
        </form>

        <template #footer>
            <UiButton variant="ghost" @click="emit('update:open', false)">やめる</UiButton>
            <UiButton type="submit" form="credit-create-form" variant="primary" :loading="saving">登録する</UiButton>
        </template>
    </UiDialog>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import axios from 'axios';
import { UiDialog, UiButton, UiInput, UiSelect, UiTextarea, UiFormField } from '@/Components/UI';
import CreditBonusMonths from '@/Components/Admin/CreditBonusMonths.vue';

const props = defineProps({
    open: { type: Boolean, default: false },
    customerId: { type: Number, required: true },
    customerName: { type: String, default: '' },
    // { companies, staffs, defaultStaffId }（顧客詳細のクレジットの JSON の form）
    options: { type: Object, default: null },
});
const emit = defineEmits(['update:open', 'created']);

const thisMonth = () => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};
const today = () => {
    const d = new Date();
    return `${thisMonth()}-${String(d.getDate()).padStart(2, '0')}`;
};

const blank = () => ({
    credit_company_id: '',
    contract_date: today(),
    item_name: '',
    principal: null,
    fee: null,
    staff_user_id: props.options?.defaultStaffId ? String(props.options.defaultStaffId) : '',
    note: '',
    is_provisional: false,
    provisional_note: '',
    start_month: thisMonth(),
    count: 10,
    monthly_amount: null,
    first_amount: null,
    bonus_months: [],
    bonus_amount: null,
});

const form = reactive(blank());
const errors = ref({});
const failed = ref('');
const saving = ref(false);

// 開くたびに空の入力から始める
watch(() => props.open, (v) => {
    if (!v) return;
    Object.assign(form, blank());
    errors.value = {};
    failed.value = '';
});

const companyOptions = computed(() => [
    ...(form.is_provisional ? [{ value: '', label: '（未定）' }] : []),
    ...(props.options?.companies ?? []).map((c) => ({ value: String(c.id), label: c.name })),
]);
const staffOptions = computed(() => [
    { value: '', label: '（なし）' },
    ...(props.options?.staffs ?? []).map((s) => ({ value: String(s.id), label: s.name })),
]);

const yen = (v) => '¥' + Number(v || 0).toLocaleString();

// 予定の中でボーナス月に当たる回の数（サーバの CreditSchedule と同じ数え方）
const plannedBonusTimes = computed(() => {
    if (!form.start_month || !form.bonus_months.length || !(Number(form.bonus_amount) > 0)) return 0;
    const mo = Number(form.start_month.split('-')[1]);
    let n = 0;
    for (let i = 0; i < (Number(form.count) || 0); i++) {
        if (form.bonus_months.includes(((mo - 1 + i) % 12) + 1)) n++;
    }
    return n;
});
const plannedTotal = computed(() => {
    const n = Number(form.count) || 0;
    const m = Number(form.monthly_amount) || 0;
    if (n <= 0) return 0;
    const first = form.first_amount === null || form.first_amount === '' ? m : Number(form.first_amount);
    return first + m * (n - 1) + plannedBonusTimes.value * (Number(form.bonus_amount) || 0);
});
const plannedEnd = computed(() => {
    if (!form.start_month || !form.count) return '';
    const [y, mo] = form.start_month.split('-').map(Number);
    const d = new Date(y, mo - 1 + Number(form.count) - 1, 1);
    return `${d.getFullYear()}年${d.getMonth() + 1}月`;
});
const principalPlusFee = computed(() => (Number(form.principal) || 0) + (Number(form.fee) || 0));

const submit = async () => {
    saving.value = true;
    errors.value = {};
    failed.value = '';
    try {
        const { data } = await axios.post(route('admin.credits.store'), { ...form, customer_id: props.customerId });
        emit('created', data);
        emit('update:open', false);
    } catch (e) {
        if (e.response?.status === 422) {
            // bonus_months.0 のような細かいキーは bonus_months にまとめる
            const out = {};
            Object.entries(e.response.data.errors || {}).forEach(([k, v]) => {
                const key = k.split('.')[0];
                out[key] = out[key] || v[0];
            });
            errors.value = out;
            failed.value = '入力を確かめてください。';
        } else {
            failed.value = '登録できませんでした。時間をおいてもう一度お試しください。';
        }
    } finally {
        saving.value = false;
    }
};
</script>
