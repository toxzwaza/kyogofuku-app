<template>
    <div class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs font-medium text-brand-text-muted">
                {{ label }}（{{ modelValue.length }} / {{ keys.length }}）
            </span>
            <div class="flex gap-3">
                <button type="button" class="text-xs text-brand-primary hover:underline" @click="$emit('select-all')">すべて選択</button>
                <button type="button" class="text-xs text-brand-primary hover:underline" @click="$emit('clear')">すべて解除</button>
                <button type="button" class="text-xs text-brand-primary hover:underline" @click="$emit('reset')">{{ resetLabel }}</button>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-2 max-h-[50vh] overflow-y-auto rounded-md border border-brand-border p-3">
            <label
                v-for="key in keys"
                :key="key"
                class="flex items-center gap-2 text-sm text-brand-text cursor-pointer"
            >
                <input
                    type="checkbox"
                    :checked="modelValue.includes(key)"
                    class="rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                    @change="$emit('toggle', key)"
                />
                {{ options[key] }}
            </label>
        </div>
    </div>
</template>

<script setup>
/**
 * CSV 出力のモーダルの「出力する列」のチェック一覧（顧客一覧・名簿で共通の見た目）。
 * 選択の中身は useCsvColumns（localStorage に保存）で持ち、ここは表示とイベントだけ。
 */
import { computed } from 'vue';

const props = defineProps({
    /** 列のキー → 見出し（この順に並べる） */
    options: { type: Object, required: true },
    /** 選んでいる列のキー */
    modelValue: { type: Array, required: true },
    label: { type: String, default: '出力する列' },
    resetLabel: { type: String, default: '初期設定に戻す' },
});
defineEmits(['toggle', 'select-all', 'clear', 'reset']);

const keys = computed(() => Object.keys(props.options || {}));
</script>
