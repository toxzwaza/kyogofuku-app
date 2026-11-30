<template>
    <!-- 1回分の支払いの「入金の記録」（credit-21）と「繰越メモ」（credit-19）。見た目は credit-16 の案で後から整える -->
    <UiDialog :open="open" :title="title" size="lg" @update:open="(v) => !v && close()">
        <div v-if="loading" class="py-8 text-center text-sm text-brand-text-muted">読み込み中…</div>
        <div v-else-if="payment" class="space-y-5 text-sm">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                <span>予定額 <b class="tabular-nums">{{ yen(payment.amount) }}</b></span>
                <span>入金 <b class="tabular-nums">{{ yen(payment.paid_amount) }}</b></span>
                <span v-if="!payment.is_paid">残り <b class="tabular-nums text-brand-danger">{{ yen(payment.remaining) }}</b></span>
                <UiBadge size="sm" :variant="statusVariant(payment)">{{ payment.status_label }}</UiBadge>
                <UiBadge v-if="payment.is_late" size="sm" variant="danger">遅れ</UiBadge>
            </div>

            <!-- 入金の記録 -->
            <section>
                <h4 class="font-semibold mb-2">入金の記録</h4>
                <table v-if="payment.receipts.length" class="w-full mb-3">
                    <thead class="text-xs text-brand-text-muted">
                        <tr><th class="text-left py-1">入金日</th><th class="text-right py-1">金額</th><th class="text-left py-1 pl-3">受け取り方</th><th class="text-left py-1">メモ</th><th></th></tr>
                    </thead>
                    <tbody>
                        <tr v-for="r in payment.receipts" :key="r.id" class="border-t border-brand-border">
                            <td class="py-1 tabular-nums">{{ r.received_on }}</td>
                            <td class="py-1 text-right tabular-nums">{{ yen(r.amount) }}</td>
                            <td class="py-1 pl-3">{{ r.method_label }}</td>
                            <td class="py-1 text-brand-text-muted">{{ r.note }}<span v-if="r.creator" class="ml-1 text-xs">（{{ r.creator }}）</span></td>
                            <td class="py-1 text-right">
                                <button v-if="canEdit" type="button" class="text-xs text-brand-danger hover:underline" @click="removeReceipt(r)">取り消す</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="mb-3 text-brand-text-muted">まだ入金の記録はありません。</p>

                <form v-if="canEdit && (payment.remaining > 0 || payment.contract_remaining > 0)" class="grid grid-cols-2 md:grid-cols-5 gap-2 items-end" @submit.prevent="addReceipt">
                    <label v-if="payment.contract_remaining > payment.remaining" class="col-span-2 md:col-span-5 flex items-center gap-2">
                        <input v-model="receipt.spread" type="checkbox" :disabled="payment.remaining <= 0" />
                        <span>まとめて入金：この契約の古い月の未払いから順に充てる<span class="ml-1 text-xs text-brand-text-muted">（契約の残り {{ yen(payment.contract_remaining) }}）</span></span>
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-brand-text-muted">入金日</span>
                        <input v-model="receipt.received_on" type="date" required :class="inputClass" />
                    </label>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-brand-text-muted">入金額</span>
                        <input v-model.number="receipt.amount" type="number" min="1" :max="receipt.spread ? payment.contract_remaining : payment.remaining" required :class="inputClass + ' text-right'" />
                    </label>
                    <fieldset class="flex flex-col gap-1">
                        <span class="text-xs text-brand-text-muted">受け取り方</span>
                        <div class="flex gap-3 h-9 items-center">
                            <label v-for="(label, key) in methods" :key="key" class="flex items-center gap-1">
                                <input v-model="receipt.method" type="radio" :value="key" /> {{ label }}
                            </label>
                        </div>
                    </fieldset>
                    <label class="flex flex-col gap-1">
                        <span class="text-xs text-brand-text-muted">メモ（任意）</span>
                        <input v-model="receipt.note" type="text" maxlength="255" :class="inputClass" />
                    </label>
                    <UiButton type="submit" variant="primary" size="sm" :loading="saving">入金を記録</UiButton>
                </form>
            </section>

            <!-- 繰越メモ -->
            <section>
                <h4 class="font-semibold mb-1">支払予定日・メモ</h4>
                <p class="mb-2 text-xs text-brand-text-muted">支払予定日までは遅れ（赤）にしません。予定日を過ぎても払われていなければ、また遅れになります。</p>
                <div class="grid grid-cols-1 md:grid-cols-[10rem_1fr] gap-2">
                    <input v-model="promise.promised_on" type="date" :disabled="!canEdit" :class="inputClass" />
                    <textarea v-model="promise.memo" rows="2" maxlength="2000" :disabled="!canEdit" placeholder="例：12/10 に窓口で払うとのこと" :class="inputClass + ' py-2 h-auto'" />
                </div>
                <div class="mt-2 flex items-center gap-3">
                    <UiButton v-if="canEdit" variant="subtle" size="sm" :loading="saving" @click="savePromise">メモを保存</UiButton>
                    <span v-if="payment.memo_updated_at" class="text-xs text-brand-text-muted">{{ payment.memo_updated_at }} {{ payment.memo_updater }}</span>
                </div>
            </section>

            <p v-if="notice" class="text-brand-success">{{ notice }}</p>
            <p v-if="error" class="text-brand-danger">{{ error }}</p>
        </div>
    </UiDialog>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import axios from 'axios';
import { UiDialog, UiButton, UiBadge } from '@/Components/UI';

const props = defineProps({
    open: { type: Boolean, default: false },
    paymentId: { type: Number, default: null },
    label: { type: String, default: '' },
    canEdit: { type: Boolean, default: false },
    methods: { type: Object, default: () => ({ transfer: '振込', counter: '窓口' }) },
});
const emit = defineEmits(['update:open', 'changed']);

const payment = ref(null);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');
const changed = ref(false);
const today = () => new Date().toLocaleDateString('sv-SE');
const receipt = reactive({ received_on: today(), amount: null, method: 'transfer', note: '', spread: false });
const promise = reactive({ promised_on: '', memo: '' });

const inputClass = 'h-9 rounded-soft border border-brand-border-strong bg-transparent px-2 text-sm';
const title = computed(() => `入金・メモ${props.label ? '：' + props.label : ''}${payment.value ? `（${payment.value.due_month}）` : ''}`);
const yen = (v) => '¥' + Number(v || 0).toLocaleString();
const statusVariant = (p) => ({ paid: 'success', partial: 'primary', unpaid: 'warning' }[p.status] || 'neutral');

const apply = (p) => {
    payment.value = p;
    receipt.spread = p.remaining <= 0 && p.contract_remaining > 0;
    receipt.amount = receipt.spread ? p.contract_remaining : (p.remaining > 0 ? p.remaining : null);
    promise.promised_on = p.promised_on || '';
    promise.memo = p.memo || '';
};

const load = async () => {
    if (!props.paymentId) return;
    loading.value = true;
    error.value = '';
    try {
        const { data } = await axios.get(route('admin.credits.payments.show', props.paymentId));
        apply(data);
    } catch (e) {
        error.value = '読み込めませんでした。';
    } finally {
        loading.value = false;
    }
};

watch(() => [props.open, props.paymentId], ([open]) => {
    if (open) {
        changed.value = false;
        notice.value = '';
        receipt.received_on = today();
        receipt.note = '';
        load();
    }
}, { immediate: true });

const send = async (fn) => {
    saving.value = true;
    error.value = '';
    notice.value = '';
    try {
        const { data } = await fn();
        apply(data.payment);
        notice.value = data.message || '';
        changed.value = true;
    } catch (e) {
        const errs = e.response?.data?.errors;
        error.value = errs ? Object.values(errs).flat().join(' ') : '保存できませんでした。';
    } finally {
        saving.value = false;
    }
};

const addReceipt = () => send(() => axios.post(route('admin.credits.payments.receipts.store', props.paymentId), { ...receipt }));
const removeReceipt = (r) => {
    if (!confirm(`${r.received_on} の入金 ${yen(r.amount)} を取り消しますか？`)) return;
    send(() => axios.delete(route('admin.credits.receipts.destroy', r.id)));
};
const savePromise = () => send(() => axios.put(route('admin.credits.payments.promise', props.paymentId), {
    promised_on: promise.promised_on || null,
    memo: promise.memo,
}));

const close = () => {
    emit('update:open', false);
    if (changed.value) emit('changed');
};
</script>
