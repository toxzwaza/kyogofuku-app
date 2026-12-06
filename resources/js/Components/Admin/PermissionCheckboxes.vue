<script setup>
/**
 * 権限のチェック欄（まとまりごと）。スタッフ編集で使う。
 * 「スタッフ・権限の管理」（システム管理者）にチェックがあると、ほかの権限もすべて持つ扱いになるので、
 * ほかの欄はチェック済み・変えられない表示にする。
 */
import { computed } from 'vue';

const SYSTEM_ADMIN_KEY = 'staff.manage';

const props = defineProps({
    groups: { type: Array, required: true },       // [{ group, permissions: [{ key, name, description }] }]
    modelValue: { type: Array, default: () => [] }, // チェックした key
    lockSystemAdmin: { type: Boolean, default: false }, // 自分の「スタッフ・権限の管理」は外せない
});

const emit = defineEmits(['update:modelValue']);

const isSystemAdmin = computed(() => props.modelValue.includes(SYSTEM_ADMIN_KEY));

const isChecked = (key) => isSystemAdmin.value || props.modelValue.includes(key);

const isDisabled = (key) => {
    if (key === SYSTEM_ADMIN_KEY) return props.lockSystemAdmin && isSystemAdmin.value;
    return isSystemAdmin.value;
};

const toggle = (key, checked) => {
    const set = new Set(props.modelValue);
    if (checked) set.add(key);
    else set.delete(key);
    emit('update:modelValue', [...set]);
};
</script>

<template>
    <div class="space-y-4">
        <p v-if="isSystemAdmin" class="text-sm text-brand-text-muted">
            「スタッフ・権限の管理」を持つ人（システム管理者）は、ほかの権限もすべて持つ扱いです。
            <span v-if="lockSystemAdmin">自分の「スタッフ・権限の管理」は外せません。</span>
        </p>
        <fieldset
            v-for="g in groups"
            :key="g.group"
            class="rounded-md border border-brand-border p-3"
        >
            <legend class="px-1 text-sm font-semibold text-brand-text">{{ g.group }}</legend>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2">
                <label
                    v-for="p in g.permissions"
                    :key="p.key"
                    class="flex items-start gap-2 text-sm text-brand-text"
                    :class="isDisabled(p.key) ? 'opacity-70' : 'cursor-pointer'"
                >
                    <input
                        type="checkbox"
                        class="mt-0.5 rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                        :checked="isChecked(p.key)"
                        :disabled="isDisabled(p.key)"
                        :data-permission="p.key"
                        @change="toggle(p.key, $event.target.checked)"
                    />
                    <span>
                        <span class="font-medium">{{ p.name }}</span>
                        <span class="block text-xs text-brand-text-muted">{{ p.description }}</span>
                    </span>
                </label>
            </div>
        </fieldset>
    </div>
</template>
