<script setup>
/**
 * 「テンプレートから付ける」の選択（スタッフ編集・追加で使う）。
 * 選ぶと権限のチェック欄がそのテンプレートの中身に入れ替わる（保存前なので、このあと1つずつ調整できる）。
 * テンプレートと中身が違うときは「テンプレートから調整あり」と出す。
 */
import { computed } from 'vue';

const SYSTEM_ADMIN_KEY = 'staff.manage';

const props = defineProps({
    templates: { type: Array, default: () => [] },   // [{ id, name, description, permissions: [key] }]
    allKeys: { type: Array, default: () => [] },     // 全権限の key（staff.manage＝全部 の比較用）
    templateId: { type: [Number, null], default: null },
    permissions: { type: Array, default: () => [] },
    lockSystemAdmin: { type: Boolean, default: false }, // 自分の「スタッフ・権限の管理」は外せない
});

const emit = defineEmits(['update:templateId', 'update:permissions']);

const selected = computed(() => props.templates.find((t) => t.id === props.templateId) || null);

// 「スタッフ・権限の管理」があれば全部ある扱いにそろえて比べる
const normalize = (keys) => {
    if (keys.includes(SYSTEM_ADMIN_KEY)) return [...props.allKeys].sort();
    return props.allKeys.filter((k) => keys.includes(k)).sort();
};

const isAdjusted = computed(() => {
    if (!selected.value) return false;
    const a = normalize(selected.value.permissions);
    const b = normalize(props.permissions);
    return a.length !== b.length || a.some((k, i) => k !== b[i]);
});

const keptSystemAdmin = computed(() =>
    props.lockSystemAdmin
    && selected.value
    && !selected.value.permissions.includes(SYSTEM_ADMIN_KEY)
    && props.permissions.includes(SYSTEM_ADMIN_KEY),
);

const onChange = (event) => {
    const value = event.target.value === '' ? null : Number(event.target.value);
    emit('update:templateId', value);
    const template = props.templates.find((t) => t.id === value);
    if (!template) return; // 「使わない」を選んだときは、チェックはそのまま
    const next = [...template.permissions];
    // 自分の「スタッフ・権限の管理」は外せないので残す
    if (props.lockSystemAdmin && props.permissions.includes(SYSTEM_ADMIN_KEY) && !next.includes(SYSTEM_ADMIN_KEY)) {
        next.push(SYSTEM_ADMIN_KEY);
    }
    emit('update:permissions', next);
};
</script>

<template>
    <div class="rounded-md border border-brand-border bg-brand-surface-2 p-3">
        <label class="block text-sm font-medium text-brand-text mb-1" for="permission-template-select">テンプレートから付ける</label>
        <div class="flex flex-wrap items-center gap-2">
            <select
                id="permission-template-select"
                :value="templateId ?? ''"
                class="rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                @change="onChange"
            >
                <option value="">使わない</option>
                <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
            <span
                v-if="isAdjusted"
                class="inline-flex items-center rounded bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800"
                data-template-adjusted
            >
                テンプレートから調整あり
            </span>
        </div>
        <p class="mt-1 text-xs text-brand-text-muted">
            選ぶと、下のチェックがテンプレートの中身に入れ替わります。そのあと1つずつ付け外しできます（保存するまで変わりません）。
        </p>
        <p v-if="selected && selected.description" class="mt-1 text-xs text-brand-text-muted">{{ selected.description }}</p>
        <p v-if="keptSystemAdmin" class="mt-1 text-xs text-amber-700">
            自分の「スタッフ・権限の管理」は外せないため、残しています。
        </p>
    </div>
</template>
