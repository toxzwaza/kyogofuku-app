<template>
    <!-- ボーナス月（複数可）を 1〜12 月のボタンで選ぶ。v-model は月の配列（例 [7, 12]） -->
    <div class="flex flex-wrap gap-1">
        <button
            v-for="m in 12"
            :key="m"
            type="button"
            :disabled="disabled"
            class="w-10 py-1 text-xs rounded-md border tabular-nums"
            :class="selected.includes(m) ? 'bg-brand-primary text-white border-brand-primary' : 'border-brand-border text-brand-text-muted hover:bg-brand-surface-2'"
            :aria-pressed="selected.includes(m)"
            @click="toggle(m)"
        >{{ m }}月</button>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: { type: Array, default: () => [] },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const selected = computed(() => (props.modelValue || []).map(Number));
const toggle = (m) => {
    const next = selected.value.includes(m) ? selected.value.filter((x) => x !== m) : [...selected.value, m];
    emit('update:modelValue', next.sort((a, b) => a - b));
};
</script>
