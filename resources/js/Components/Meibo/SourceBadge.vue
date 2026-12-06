<template>
    <span class="inline-flex flex-wrap items-center gap-1" :title="sourceVersions || '出所なし'">
        <template v-for="s in items" :key="s.code">
            <UiBadge v-if="s.code === R11_SOURCE_CODE" variant="accent" size="sm">{{ s.name }}</UiBadge>
            <UiBadge v-else-if="s.code === R11_IMOUTO_SOURCE_CODE" variant="primary" size="sm">{{ s.name }}</UiBadge>
            <span v-else class="text-[11px] text-brand-text-muted whitespace-nowrap">{{ s.name }}</span>
        </template>
        <span v-if="mergeCount > 1" class="text-[11px] text-brand-text-subtle tabular-nums whitespace-nowrap">統合 {{ mergeCount }}件</span>
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { UiBadge } from '@/Components/UI';
import { parseSources, sourceName, R11_SOURCE_CODE, R11_IMOUTO_SOURCE_CODE } from '@/services/meibo/constants.js';

/**
 * 出所（統合元版）を短い名前で見せる。R11成人名簿・R11妹はバッジ、ほかは小さな文字。
 * 知らないコードはコードのまま、出所なしは何も出さない。統合件数（何件の元の行を 1 人にまとめたか）は「統合 N件」で別に出す。
 * 元のコードは title（マウスを載せたとき）で見られる
 */
const props = defineProps({
    sourceVersions: { type: String, default: '' },
    mergeCount: { type: Number, default: 1 },
});

const items = computed(() => {
    const seen = new Set();
    return parseSources(props.sourceVersions)
        .map((code) => ({ code, name: sourceName(code) }))
        .filter((s) => (seen.has(s.name) ? false : seen.add(s.name)));
});
</script>
