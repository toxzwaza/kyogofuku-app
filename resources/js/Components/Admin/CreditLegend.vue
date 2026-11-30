<template>
    <!-- 凡例は1行だけ（credit-16） -->
    <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-brand-text-muted">
        <span v-for="(t, key) in PAY_TONES" :key="key" class="inline-flex items-center gap-1">
            <span class="w-3 h-3 rounded-sm border" :class="t.swatch"></span>{{ t.label }}
        </span>
        <span><span class="text-sky-700 dark:text-sky-300">✎</span> メモ</span>
        <span><span class="rounded px-0.5 text-[10px] border border-brand-accent text-brand-accent">賞</span> ボーナス月</span>
        <span>残 ¥ 一部入金の残り</span>
        <span v-if="note">{{ note }}</span>
    </p>
</template>

<script setup>
import { PAY_TONES } from '@/constants/creditPayState';

defineProps({ note: { type: String, default: '' } });
</script>
