<script setup>
// 前撮り：その時刻の枠を足す・定員を変える・枠を消す小さい画面（権限機能で「前撮りの管理」の人だけにする予定）
import { ref, watch } from 'vue';
import axios from 'axios';
import { UiDialog, UiButton } from '@/Components/UI';
import { formatDateJaWithWeekday } from '@/utils/dateFormat';

const props = defineProps({
    open: { type: Boolean, default: false },
    studio: { type: Object, default: null }, // { id, name }
    date: { type: String, default: '' },
    time: { type: String, default: '' },
    capacity: { type: Number, default: 0 }, // いまの定員（枠がなければ 0）
    booked: { type: Number, default: 0 },
    maxCapacity: { type: Number, default: 10 },
    // 成人式お支度でも使うため、差し替えられるようにしている（既定は前撮り）
    seatsRoute: { type: String, default: 'admin.photo-slots.seats.store' },
    capacityRoute: { type: String, default: 'admin.photo-slots.capacity' },
    // その時刻の枠を消すルート（渡したときだけ「この枠を削除」を出す）
    destroyRoute: { type: String, default: null },
    fields: { type: Object, default: () => ({ place: 'photo_studio_id', date: 'shoot_date', time: 'shoot_time' }) },
    seatLabel: { type: String, default: '枠' },
    bookedLabel: { type: String, default: '予約' },
    // 成人式お支度の福井（番号枠）：時刻がなく、その日の枠数を変える
    numbered: { type: Boolean, default: false },
});
const emit = defineEmits(['update:open', 'changed']);

const next = ref(1);
const saving = ref(false);
const error = ref('');
const confirmingDelete = ref(false);

watch(() => props.open, (open) => {
    if (!open) return;
    next.value = props.capacity > 0 ? props.capacity : 1;
    error.value = '';
    confirmingDelete.value = false;
});

const target = () => (props.numbered
    ? { [props.fields.place]: props.studio.id, [props.fields.date]: props.date }
    : { [props.fields.place]: props.studio.id, [props.fields.date]: props.date, [props.fields.time]: props.time });
const messageOf = (e, fallback) => {
    const errors = e.response?.data?.errors;
    return errors ? Object.values(errors).flat().join(' ') : (e.response?.data?.message || fallback);
};

const close = () => emit('update:open', false);

const addOne = async () => {
    saving.value = true;
    error.value = '';
    try {
        const res = await axios.post(route(props.seatsRoute), target());
        emit('changed', res.data.message);
        close();
    } catch (e) {
        error.value = messageOf(e, `${props.seatLabel}を足せませんでした。`);
    } finally {
        saving.value = false;
    }
};

const changeCapacity = async () => {
    const n = Number(next.value);
    saving.value = true;
    error.value = '';
    try {
        let res;
        if (props.capacity === 0) {
            // 枠のない時刻：1枠作ってから定員をそろえる
            res = await axios.post(route(props.seatsRoute), target());
            if (n > 1) res = await axios.put(route(props.capacityRoute), { ...target(), capacity: n });
        } else {
            res = await axios.put(route(props.capacityRoute), { ...target(), capacity: n });
        }
        emit('changed', res.data.message);
        close();
    } catch (e) {
        error.value = messageOf(e, '定員を変えられませんでした。');
        if (props.capacity === 0) emit('changed', null); // 1枠目はできているかもしれないので、表を読み直す
    } finally {
        saving.value = false;
    }
};

// その時刻の枠（定員ぶんの席すべて）を消す。予約が入っていたら消せない（サーバーでも確かめる）
const destroyTime = async () => {
    saving.value = true;
    error.value = '';
    try {
        const res = await axios.delete(route(props.destroyRoute), { data: target() });
        emit('changed', res.data.message);
        close();
    } catch (e) {
        error.value = messageOf(e, `${props.seatLabel}を削除できませんでした。`);
        confirmingDelete.value = false;
    } finally {
        saving.value = false;
    }
};
</script>

<template>
    <UiDialog :open="open" :title="numbered ? '枠数を変える' : `${seatLabel}の数を変える`" size="sm" @update:open="emit('update:open', $event)">
        <div class="space-y-4 text-sm">
            <div class="rounded-soft bg-brand-surface-2 px-3 py-2">
                <div class="font-semibold">{{ studio?.name }}</div>
                <div class="tabular-nums">{{ date ? formatDateJaWithWeekday(date) : '' }} {{ numbered ? '' : time }}</div>
                <div class="mt-1 text-xs text-brand-text-muted">
                    <template v-if="capacity > 0">いま：{{ bookedLabel }} {{ booked }}／{{ numbered ? '枠数' : '定員' }} {{ capacity }}</template>
                    <template v-else>{{ numbered ? 'この日' : 'この時刻' }}には枠がありません</template>
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-brand-text-muted mb-1">{{ numbered ? `枠数（1〜${maxCapacity}）` : `定員（1〜${maxCapacity}人）` }}</label>
                <div class="flex items-center gap-2">
                    <input v-model.number="next" type="number" :min="Math.max(1, booked)" :max="maxCapacity" class="w-24 rounded-md border-brand-border text-sm tabular-nums focus:border-brand-primary focus:ring-brand-primary" />
                    <UiButton size="sm" :loading="saving" :disabled="!next || next === capacity" @click="changeCapacity">
                        {{ capacity > 0 ? (numbered ? '枠数を変える' : '定員を変える') : '枠を作る' }}
                    </UiButton>
                </div>
                <p class="mt-1 text-xs text-brand-text-muted">減らすときは、番号の大きい空き{{ seatLabel }}から消します。{{ bookedLabel }}の入っている{{ seatLabel }}は消しません。</p>
            </div>

            <div v-if="capacity > 0 && capacity < maxCapacity" class="border-t border-brand-border pt-3">
                <UiButton variant="ghost" size="sm" :loading="saving" @click="addOne">{{ numbered ? 'この日' : 'この時刻' }}に1{{ seatLabel }}足す</UiButton>
            </div>

            <div v-if="destroyRoute && capacity > 0" class="border-t border-brand-border pt-3">
                <template v-if="booked > 0">
                    <UiButton variant="ghost" size="sm" disabled>この{{ seatLabel }}を削除</UiButton>
                    <p class="mt-1 text-xs text-red-700">{{ bookedLabel }}が入っている{{ seatLabel }}は削除できません。先に{{ bookedLabel }}を解除してください。</p>
                </template>
                <template v-else-if="!confirmingDelete">
                    <UiButton variant="ghost" size="sm" class="!text-brand-danger" @click="confirmingDelete = true">この{{ seatLabel }}を削除</UiButton>
                </template>
                <div v-else class="rounded-soft border border-red-200 bg-red-50 px-3 py-2">
                    <p class="text-sm text-red-800">{{ numbered ? 'この日' : `${time} ` }}の{{ seatLabel }}（{{ capacity }}席）を削除します。よろしいですか？</p>
                    <p class="mt-0.5 text-xs text-red-700">この操作は取り消せません。</p>
                    <div class="mt-2 flex justify-end gap-2">
                        <UiButton variant="ghost" size="sm" :disabled="saving" @click="confirmingDelete = false">やめる</UiButton>
                        <UiButton variant="danger" size="sm" :loading="saving" @click="destroyTime">削除する</UiButton>
                    </div>
                </div>
            </div>

            <p v-if="error" class="rounded-soft bg-red-50 border border-red-200 px-3 py-2 text-red-700">{{ error }}</p>
        </div>
    </UiDialog>
</template>
