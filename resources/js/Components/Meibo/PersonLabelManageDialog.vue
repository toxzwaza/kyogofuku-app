<template>
    <UiDialog :open="open" title="ラベルの管理" size="lg" @update:open="$emit('update:open', $event)">
        <div class="space-y-4">
            <!-- 作る -->
            <form class="flex flex-wrap items-end gap-2" @submit.prevent="create">
                <UiFormField label="新しいラベル" class="flex-1 min-w-[12rem]">
                    <UiInput v-model="newName" maxlength="60" placeholder="例：浴衣きっかけ" />
                </UiFormField>
                <ColorPicker v-model="newColor" />
                <UiButton type="submit" variant="primary" :loading="creating" :disabled="!newName.trim()">
                    <template #leading><Plus :size="14" /></template>
                    作る
                </UiButton>
            </form>

            <!-- 一覧 -->
            <div v-if="!labels.length" class="text-sm text-brand-text-muted">ラベルはまだありません。</div>
            <ul v-else class="divide-y divide-brand-border rounded-soft border border-brand-border">
                <li v-for="l in labels" :key="l.id" class="px-3 py-2 flex flex-wrap items-center gap-2">
                    <template v-if="editingId === l.id">
                        <UiInput v-model="editName" maxlength="60" class="flex-1 min-w-[10rem]" :aria-label="`「${l.name}」の新しい名前`" @keydown.enter.prevent="saveEdit(l)" />
                        <ColorPicker v-model="editColor" />
                        <UiButton size="sm" variant="primary" :loading="busyId === l.id" :disabled="!editName.trim()" @click="saveEdit(l)">保存</UiButton>
                        <UiButton size="sm" variant="ghost" @click="editingId = null">やめる</UiButton>
                    </template>
                    <template v-else-if="deletingId === l.id">
                        <span class="flex-1 text-sm">
                            「{{ l.name }}」を消しますか？ 付いている <b class="tabular-nums">{{ num(l.count) }}</b> 人からも外れます（人は消えません）。
                        </span>
                        <UiButton size="sm" variant="danger" :loading="busyId === l.id" @click="remove(l)">消す</UiButton>
                        <UiButton size="sm" variant="ghost" @click="deletingId = null">やめる</UiButton>
                    </template>
                    <template v-else>
                        <PersonLabelChip :name="l.name" :color="l.color" size="md" />
                        <span class="text-xs text-brand-text-muted tabular-nums">{{ num(l.count) }} 人</span>
                        <span class="ml-auto flex gap-1">
                            <UiButton size="sm" variant="ghost" @click="startEdit(l)">
                                <template #leading><Pencil :size="12" /></template>
                                名前・色
                            </UiButton>
                            <UiButton size="sm" variant="ghost" @click="deletingId = l.id; editingId = null">
                                <template #leading><Trash2 :size="12" /></template>
                                削除
                            </UiButton>
                        </span>
                    </template>
                </li>
            </ul>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="$emit('update:open', false)">閉じる</UiButton>
        </template>
    </UiDialog>
</template>

<script setup>
import { ref, watch, h } from 'vue';
import { UiDialog, UiButton, UiInput, UiFormField } from '@/Components/UI';
import { Plus, Pencil, Trash2 } from 'lucide-vue-next';
import PersonLabelChip from '@/Components/Meibo/PersonLabelChip.vue';
import { useToast } from '@/composables/useToast.js';
import { num, LABEL_COLOR_NAMES, labelColor } from '@/services/meibo/constants.js';

/** 名簿のラベルを作る・名前と色を変える・消す（消す前に付いている人数を見せて確かめる） */
const props = defineProps({
    open: { type: Boolean, default: false },
    api: { type: Object, required: true },
    labels: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:open', 'changed']);
const toast = useToast();

// 色の選び（丸を並べる）
const ColorPicker = {
    props: { modelValue: { type: String, default: 'gray' } },
    emits: ['update:modelValue'],
    setup(p, { emit: e }) {
        return () => h('div', { class: 'flex flex-wrap gap-1 py-1', role: 'radiogroup', 'aria-label': '色' },
            LABEL_COLOR_NAMES.map((c) => h('button', {
                type: 'button',
                role: 'radio',
                'aria-checked': p.modelValue === c,
                'aria-label': c,
                class: ['h-5 w-5 rounded-full border-2', p.modelValue === c ? 'border-brand-text' : 'border-transparent'],
                style: { backgroundColor: labelColor(c) },
                onClick: () => e('update:modelValue', c),
            })));
    },
};

const newName = ref('');
const newColor = ref('gray');
const creating = ref(false);
const editingId = ref(null);
const editName = ref('');
const editColor = ref('gray');
const deletingId = ref(null);
const busyId = ref(null);

watch(() => props.open, (o) => { if (o) { editingId.value = null; deletingId.value = null; } });

const create = async () => {
    creating.value = true;
    try {
        const l = await props.api.createPersonLabel({ name: newName.value.trim(), color: newColor.value });
        toast.success(`ラベル「${l.name}」を作りました。`);
        newName.value = '';
        emit('changed');
    } catch (e) {
        toast.danger(e.message);
    } finally {
        creating.value = false;
    }
};

const startEdit = (l) => {
    editingId.value = l.id;
    deletingId.value = null;
    editName.value = l.name;
    editColor.value = l.color || 'gray';
};

const saveEdit = async (l) => {
    if (!editName.value.trim()) return;
    busyId.value = l.id;
    try {
        await props.api.updatePersonLabel(l.id, { name: editName.value.trim(), color: editColor.value });
        toast.success('ラベルを変えました。');
        editingId.value = null;
        emit('changed');
    } catch (e) {
        toast.danger(e.message);
    } finally {
        busyId.value = null;
    }
};

const remove = async (l) => {
    busyId.value = l.id;
    try {
        const r = await props.api.deletePersonLabel(l.id);
        toast.success(`ラベル「${l.name}」を消しました（${num(r.removed)} 人から外れました）。`);
        deletingId.value = null;
        emit('changed');
    } catch (e) {
        toast.danger(`消せませんでした：${e.message}`);
    } finally {
        busyId.value = null;
    }
};
</script>
