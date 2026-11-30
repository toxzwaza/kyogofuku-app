<template>
    <UiDialog :open="open" title="ラベルを一括で付ける・外す" size="md" @update:open="$emit('update:open', $event)">
        <div class="space-y-4">
            <p class="text-sm text-brand-text-muted">
                いまの絞り込み（{{ conditionText }}）に合う人<b class="text-brand-text">全員</b>が対象です。選んだ人（チェック）ではありません。
            </p>

            <div v-if="!labels.length" class="text-sm text-brand-text-muted">
                ラベルがまだありません。「ラベルの管理」で作ってください。
            </div>
            <template v-else>
                <UiFormField label="ラベル">
                    <UiSelect v-model="labelId" :options="labelOptions" />
                </UiFormField>

                <fieldset>
                    <legend class="text-xs font-medium text-brand-text-muted mb-1.5">すること</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="a in ACTIONS"
                            :key="a.value"
                            :class="[
                                'flex items-center justify-center gap-1.5 rounded-soft border px-2 py-2 cursor-pointer text-sm transition-colors',
                                action === a.value ? 'border-brand-primary bg-brand-surface-2' : 'border-brand-border hover:bg-brand-surface-2',
                            ]"
                        >
                            <input v-model="action" type="radio" :value="a.value" class="sr-only" />
                            <component :is="a.icon" :size="14" />{{ a.label }}
                        </label>
                    </div>
                </fieldset>

                <div class="rounded-soft border border-brand-border bg-brand-surface-2 px-4 py-3 text-sm" aria-live="polite">
                    <div v-if="previewing" class="text-brand-text-muted">人数を数えています...</div>
                    <div v-else-if="previewError" class="text-brand-danger">{{ previewError }}</div>
                    <dl v-else-if="counts" class="grid grid-cols-[1fr_auto] gap-y-1">
                        <dt class="text-brand-text-muted">絞り込みに合う人</dt>
                        <dd class="text-right tabular-nums">{{ num(counts.matched) }} 人</dd>
                        <dt class="text-brand-text-muted">もう付いている人</dt>
                        <dd class="text-right tabular-nums">{{ num(counts.already) }} 人</dd>
                        <dt class="font-medium">{{ action === 'attach' ? '新しく付く人' : '外れる人' }}</dt>
                        <dd class="text-right tabular-nums font-semibold text-brand-accent">{{ num(changeCount) }} 人</dd>
                    </dl>
                    <p v-if="counts && action === 'attach' && counts.already" class="mt-2 text-xs text-brand-text-muted">
                        もう付いている人には重ねません（きっかけなどのメモもそのままです）。
                    </p>
                </div>
            </template>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="$emit('update:open', false)">キャンセル</UiButton>
            <UiButton
                :variant="action === 'attach' ? 'primary' : 'danger'"
                :loading="saving"
                :disabled="!counts || previewing || !changeCount"
                @click="run"
            >
                {{ num(changeCount) }} 人{{ action === 'attach' ? 'に付ける' : 'から外す' }}
            </UiButton>
        </template>
    </UiDialog>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { UiDialog, UiButton, UiSelect, UiFormField } from '@/Components/UI';
import { Tag, X } from 'lucide-vue-next';
import { useToast } from '@/composables/useToast.js';
import { num } from '@/services/meibo/constants.js';

/**
 * いまの絞り込みに合う人全員にラベルを付ける・外す。
 * 開いたら人数（合う人・もう付いている人）を数えて見せ、その人数で確かめてから実行する
 * （その間に名簿が変わっていたらサーバーが 409 を返すので、数え直して見せる）。
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    api: { type: Object, required: true },
    labels: { type: Array, default: () => [] },
    filters: { type: Object, required: true },
    conditionText: { type: String, default: '条件なし' },
});
const emit = defineEmits(['update:open', 'done']);
const toast = useToast();

const ACTIONS = [
    { value: 'attach', label: '付ける', icon: Tag },
    { value: 'detach', label: '外す', icon: X },
];

const labelId = ref('');
const action = ref('attach');
const counts = ref(null);
const previewing = ref(false);
const previewError = ref('');
const saving = ref(false);

const labelOptions = computed(() => props.labels.map((l) => ({ value: String(l.id), label: `${l.name}（${num(l.count)}人）` })));
const changeCount = computed(() => {
    if (!counts.value) return 0;
    return action.value === 'attach' ? counts.value.to_attach : counts.value.already;
});

let seq = 0;
const preview = async () => {
    const mine = ++seq;
    counts.value = null;
    previewError.value = '';
    if (!labelId.value) return;
    previewing.value = true;
    try {
        const c = await props.api.bulkLabelPreview(labelId.value, props.filters);
        if (mine === seq) counts.value = c;
    } catch (e) {
        if (mine === seq) previewError.value = `人数を数えられませんでした：${e.message}`;
    } finally {
        if (mine === seq) previewing.value = false;
    }
};

watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    action.value = 'attach';
    if (!props.labels.some((l) => String(l.id) === labelId.value)) labelId.value = props.labels[0] ? String(props.labels[0].id) : '';
    preview();
});
watch(labelId, () => { if (props.open) preview(); });

const run = async () => {
    const label = props.labels.find((l) => String(l.id) === labelId.value);
    saving.value = true;
    try {
        const r = await props.api.bulkLabel(labelId.value, props.filters, action.value, counts.value.matched);
        toast.success(action.value === 'attach'
            ? `「${label?.name}」を ${num(r.changed)} 人に付けました。`
            : `「${label?.name}」を ${num(r.changed)} 人から外しました。`);
        emit('done');
        emit('update:open', false);
    } catch (e) {
        if (e.code === 'count_changed') {
            counts.value = e.data?.counts || null;
            toast.warning(e.message);
            if (!counts.value) preview();
        } else {
            toast.danger(`できませんでした：${e.message}`);
        }
    } finally {
        saving.value = false;
    }
};
</script>
