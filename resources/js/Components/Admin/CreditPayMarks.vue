<template>
    <!-- 1回分の印（credit-16）：✎＝メモ・支払予定日あり／賞＝ボーナス月／残 ¥◯＝一部入金の残り -->
    <span v-if="hasMemo || bonus || partial" class="inline-flex items-center gap-0.5 align-middle font-normal">
        <span v-if="bonus" class="rounded px-0.5 text-[10px] leading-tight border border-brand-accent text-brand-accent" title="ボーナス月">賞</span>
        <span v-if="partial" class="text-[10px] leading-tight text-brand-text-muted tabular-nums" :title="`一部入金 ¥${Number(cell.paid_amount || 0).toLocaleString()}`">残 ¥{{ Number(cell.remaining || 0).toLocaleString() }}</span>
        <span v-if="hasMemo" class="text-[11px] leading-none text-sky-700 dark:text-sky-300" :title="memoTitle(cell)" aria-label="メモあり">✎</span>
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { memoTitle } from '@/constants/creditPayState';

const props = defineProps({
    cell: { type: Object, default: null },
    bonus: { type: Boolean, default: false },
});
const hasMemo = computed(() => !!(props.cell?.has_memo || props.cell?.promised_on || props.cell?.memo));
const partial = computed(() => props.cell?.status === 'partial' && !props.cell?.is_paid);
</script>
