<template>
    <!-- 支払方法の印：色の四角＋名前（credit-9）。色は constants/creditCompanyColors.js の1か所で決める -->
    <span class="inline-flex items-center gap-1 whitespace-nowrap" :title="name || '（未定）'">
        <span class="inline-block w-2 h-2 rounded-[2px] shrink-0" :style="{ backgroundColor: color }" aria-hidden="true"></span>
        <span v-if="!dotOnly">{{ label }}</span>
    </span>
</template>

<script setup>
import { computed } from 'vue';
import { creditCompanyColor, creditCompanyShortName } from '@/constants/creditCompanyColors';

const props = defineProps({
    name: { type: String, default: null },
    dotOnly: Boolean,
});

const color = computed(() => creditCompanyColor(props.name));
const label = computed(() => creditCompanyShortName(props.name));
</script>
