<template>
    <!-- Google カレンダーの予約の色（イベントごと）。時間予約の種類（振袖・袴）のときだけ出す -->
    <div v-if="isTimeslotType">
        <label class="block text-sm font-medium text-brand-text mb-1">カレンダーの色</label>
        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="カレンダーの色">
            <button
                type="button"
                role="radio"
                :aria-checked="modelValue == null"
                class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm"
                :class="modelValue == null ? 'border-brand-primary ring-2 ring-brand-primary/40 bg-brand-surface' : 'border-brand-border bg-brand-surface hover:bg-gray-50'"
                @click="$emit('update:modelValue', null)"
            >
                <span class="inline-block h-4 w-4 rounded-full border border-dashed border-gray-400" aria-hidden="true"></span>
                自動（今までどおり）
            </button>
            <button
                v-for="c in GOOGLE_CALENDAR_COLORS"
                :key="c.id"
                type="button"
                role="radio"
                :aria-checked="Number(modelValue) === c.id"
                class="inline-flex items-center gap-2 rounded-md border px-3 py-1.5 text-sm"
                :class="Number(modelValue) === c.id ? 'border-brand-primary ring-2 ring-brand-primary/40 bg-brand-surface' : 'border-brand-border bg-brand-surface hover:bg-gray-50'"
                @click="$emit('update:modelValue', c.id)"
            >
                <span class="inline-block h-4 w-4 rounded-full" :style="{ backgroundColor: c.hex }" aria-hidden="true"></span>
                {{ c.name }}
            </button>
        </div>
        <p class="mt-1 text-xs text-brand-text-muted">
            このイベントの予約を Google カレンダーに入れるときの色です。「自動」は今までどおり（振袖は状態の色＝グレー・ミカン・トマト、袴は緑）。
        </p>
        <p v-if="modelValue != null && !isHakamaType" class="mt-1 text-xs text-brand-text-muted">
            色を選ぶと、振袖の予約は件名の先頭の記号で状態を表します：△ 未対応・その他／○ 確認中・返信待ち／◎ 対応完了済み。
        </p>
        <p v-if="modelValue != null && isHakamaType" class="mt-1 text-xs text-brand-text-muted">
            袴の予約は色だけ変わり、件名の【状態】は今までどおりです。
        </p>
        <p class="mt-1 text-xs text-brand-text-muted">
            すでにカレンダーに入っている予約の色は、予約の状態を変えたときか、まとめて送り直したときに変わります。
        </p>
        <div v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: [Number, String, null], default: null },
    formType: { type: String, default: '' },
    error: { type: String, default: '' },
});

defineEmits(['update:modelValue']);

/** Google カレンダーの予定の 11 色（番号は Google の colorId。名前は Google カレンダーの画面の呼び方） */
const GOOGLE_CALENDAR_COLORS = [
    { id: 1, name: 'ラベンダー', hex: '#7986cb' },
    { id: 2, name: 'セージ', hex: '#33b679' },
    { id: 3, name: 'ブドウ', hex: '#8e24aa' },
    { id: 4, name: 'フラミンゴ', hex: '#e67c73' },
    { id: 5, name: 'バナナ', hex: '#f6bf26' },
    { id: 6, name: 'ミカン', hex: '#f4511e' },
    { id: 7, name: 'ピーコック', hex: '#039be5' },
    { id: 8, name: 'グラファイト', hex: '#616161' },
    { id: 9, name: 'ブルーベリー', hex: '#3f51b5' },
    { id: 10, name: 'バジル', hex: '#0b8043' },
    { id: 11, name: 'トマト', hex: '#d50000' },
];

const TIMESLOT_TYPES = ['reservation', 'reservation_hakama', 'reservation_hakama_fukui'];
const HAKAMA_TYPES = ['reservation_hakama', 'reservation_hakama_fukui'];

const isTimeslotType = computed(() => TIMESLOT_TYPES.includes(props.formType));
const isHakamaType = computed(() => HAKAMA_TYPES.includes(props.formType));
</script>
