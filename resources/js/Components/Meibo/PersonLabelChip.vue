<template>
    <span
        class="inline-flex items-center gap-1 rounded-full border border-brand-border bg-brand-surface-2 text-brand-text font-medium whitespace-nowrap"
        :class="size === 'sm' ? 'text-[10px] px-1.5 py-0.5' : 'text-xs px-2 py-0.5'"
        :title="note ? `${name}（${note}）` : name"
    >
        <span class="h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: labelColor(color) }" aria-hidden="true" />
        {{ name }}
        <button
            v-if="removable"
            type="button"
            class="-mr-0.5 rounded-full p-0.5 text-brand-text-muted hover:text-brand-text hover:bg-brand-border disabled:opacity-50"
            :disabled="busy"
            :aria-label="`ラベル「${name}」を外す`"
            @click="$emit('remove')"
        >
            <X :size="11" />
        </button>
    </span>
</template>

<script setup>
import { X } from 'lucide-vue-next';
import { labelColor } from '@/services/meibo/constants.js';

/** 名簿のラベル 1 つ（色の点＋名前）。note（浴衣のきっかけなど）は title に出す */
defineProps({
    name: { type: String, required: true },
    color: { type: String, default: '' },
    note: { type: String, default: '' },
    size: { type: String, default: 'sm' }, // sm | md
    removable: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
defineEmits(['remove']);
</script>
