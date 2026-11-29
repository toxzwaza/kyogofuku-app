<template>
    <UiDialog :open="open" title="名簿のCSV出力" size="lg" @update:open="$emit('update:open', $event)">
        <div v-if="config" class="space-y-4">
            <p class="text-sm text-brand-text">
                選んだ
                <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1.5 text-[11px] font-bold leading-none text-white tabular-nums">
                    {{ num(ids.length) }}
                </span>
                件のうち
                <b class="tabular-nums">{{ preview ? num(preview.count) : '…' }}</b>
                件を出力します。
                <span v-if="preview && sendableOnly && preview.selected > preview.count" class="text-xs text-brand-text-muted">
                    （送付可でない {{ num(preview.selected - preview.count) }} 件を除く）
                </span>
            </p>

            <!-- プリセット -->
            <fieldset>
                <legend class="text-xs font-medium text-brand-text-muted mb-1.5">プリセット</legend>
                <div class="grid grid-cols-2 gap-2">
                    <label
                        v-for="(p, key) in config.presets"
                        :key="key"
                        :class="[
                            'rounded-soft border px-3 py-2 cursor-pointer transition-colors',
                            preset === key ? 'border-brand-primary bg-brand-surface-2' : 'border-brand-border hover:bg-brand-surface-2',
                        ]"
                    >
                        <input :checked="preset === key" type="radio" name="meibo-export-preset" :value="key" class="sr-only" @change="choosePreset(key)" />
                        <div class="text-sm font-medium">{{ PRESET_TEXT[key]?.title || p.label }}</div>
                        <div class="text-[11px] text-brand-text-muted">{{ PRESET_TEXT[key]?.hint }}</div>
                    </label>
                </div>
            </fieldset>

            <CsvColumnPicker
                :options="config.columns"
                :model-value="cols.columns.value"
                reset-label="プリセットに戻す"
                @toggle="cols.toggle"
                @select-all="cols.selectAll"
                @clear="cols.clear"
                @reset="cols.reset"
            />

            <UiFormField v-if="cols.columns.value.includes('tantou')" label="担当名（「担当」の列に全員同じ値を入れる）">
                <UiInput v-model="tantou" placeholder="例：村上" />
            </UiFormField>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <fieldset>
                    <legend class="text-xs font-medium text-brand-text-muted mb-1.5">宛名</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="o in ADDRESSEE"
                            :key="o.value"
                            :class="[
                                'rounded-soft border px-3 py-2 cursor-pointer transition-colors',
                                addressee === o.value ? 'border-brand-primary bg-brand-surface-2' : 'border-brand-border hover:bg-brand-surface-2',
                            ]"
                        >
                            <input v-model="addressee" type="radio" :value="o.value" class="sr-only" />
                            <div class="text-sm font-medium">{{ o.label }}</div>
                            <div class="text-[11px] text-brand-text-muted">{{ o.hint }}</div>
                        </label>
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="text-xs font-medium text-brand-text-muted mb-1.5">文字コード</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            v-for="o in ENCODING"
                            :key="o.value"
                            :class="[
                                'rounded-soft border px-3 py-2 cursor-pointer transition-colors',
                                encoding === o.value ? 'border-brand-primary bg-brand-surface-2' : 'border-brand-border hover:bg-brand-surface-2',
                            ]"
                        >
                            <input v-model="encoding" type="radio" :value="o.value" class="sr-only" />
                            <div class="text-sm font-medium">{{ o.label }}</div>
                            <div class="text-[11px] text-brand-text-muted">{{ o.hint }}</div>
                        </label>
                    </div>
                </fieldset>
            </div>

            <label class="flex items-center gap-2 text-sm cursor-pointer">
                <input v-model="sendableOnly" type="checkbox" class="rounded border-brand-border-strong text-brand-primary focus:ring-brand-primary" />
                DM 状態が「送付可」の人だけ出力する
            </label>

            <p v-if="preview && preview.unencodable" class="rounded-soft border border-brand-warning/40 bg-brand-warning/10 px-3 py-2 text-xs text-brand-warning">
                {{ num(preview.unencodable) }} 件に Shift-JIS で表せない字があり、その字は「?」になります。そのままでよいか、UTF-8 での出力も考えてください。
            </p>
            <p v-if="previewError" class="text-xs text-brand-danger">{{ previewError }}</p>

            <p class="text-xs text-brand-text-muted">
                宛名用は郵便番号順、全項目は名簿一覧と同じ並びです。保護者宛のとき、保護者名がない人は本人宛になり、保護者宛の人の宛名フリガナは空になります。
                列・プリセット・宛名・文字コードはこの端末に保存され、次回も引き継がれます。
            </p>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="$emit('update:open', false)">キャンセル</UiButton>
            <UiButton variant="primary" :loading="exporting" :disabled="!canExport" @click="download">
                <template #leading><Download :size="14" /></template>
                出力（{{ preview ? num(preview.count) : '…' }}件）
            </UiButton>
        </template>
    </UiDialog>
</template>

<script setup>
/**
 * 名簿のCSV出力のモーダル（名簿一覧・ラベル発行で共通）。見た目と列の選び方は顧客一覧の「CSV出力」にそろえる。
 * 列とプリセットはサーバーの props.meiboExport（MeiboCsvExport::clientConfig）から受け取る。
 */
import { ref, computed, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { UiDialog, UiButton, UiInput, UiFormField } from '@/Components/UI';
import CsvColumnPicker from '@/Components/Csv/CsvColumnPicker.vue';
import { Download } from 'lucide-vue-next';
import { useCsvColumns } from '@/composables/useCsvColumns.js';
import { useDebounceFn } from '@/composables/useDebounceFn.js';
import { useToast } from '@/composables/useToast.js';
import { num } from '@/services/meibo';

const props = defineProps({
    open: { type: Boolean, default: false },
    api: { type: Object, required: true },
    /** 選んだ人の id */
    ids: { type: Array, required: true },
});
const emit = defineEmits(['update:open']);
const toast = useToast();

const config = computed(() => usePage().props.meiboExport || null);

const PRESET_TEXT = {
    address: { title: '宛名用', hint: '郵便番号順・印刷業者に渡す' },
    all: { title: '一覧の全項目', hint: '一覧と同じ並び・Excel で確かめる' },
};
const ADDRESSEE = [
    { value: 'self', label: '本人宛', hint: '本人の氏名・フリガナ' },
    { value: 'guardian', label: '保護者宛', hint: '保護者の氏名' },
];
const ENCODING = [
    { value: 'utf8', label: 'UTF-8', hint: 'Excel 向け・BOM 付き' },
    { value: 'cp932', label: 'Shift-JIS', hint: 'CP932・業者向け' },
];

// プリセット・宛名・文字コードは端末に覚える（送付可だけ・担当名は毎回やり直す）
const SETTINGS_KEY = 'kyogofuku-meibo-export';
const loadSettings = () => {
    try { return JSON.parse(localStorage.getItem(SETTINGS_KEY)) || {}; } catch { return {}; }
};
const saved = loadSettings();
const presetKeys = () => Object.keys(config.value?.presets || {});
const preset = ref(presetKeys().includes(saved.preset) ? saved.preset : 'address');
const addressee = ref(saved.addressee === 'guardian' ? 'guardian' : 'self');
const encoding = ref(saved.encoding === 'cp932' ? 'cp932' : 'utf8');
const sendableOnly = ref(true);
const tantou = ref('');

watch([preset, addressee, encoding], () => {
    try {
        localStorage.setItem(SETTINGS_KEY, JSON.stringify({ preset: preset.value, addressee: addressee.value, encoding: encoding.value }));
    } catch { /* ignore */ }
});

const cols = useCsvColumns(
    'kyogofuku-meibo-export-columns',
    () => Object.keys(config.value?.columns || {}),
    () => config.value?.presets?.[preset.value]?.columns || [],
);

// プリセットを押すと、チェックをそのプリセットの列にする（そこから足し引きできる）
const choosePreset = (key) => {
    preset.value = key;
    cols.set(config.value.presets[key].columns);
};

const body = () => ({
    ids: props.ids,
    preset: preset.value,
    columns: cols.columns.value,
    addressee: addressee.value,
    encoding: encoding.value,
    sendable_only: sendableOnly.value,
    tantou: cols.columns.value.includes('tantou') ? tantou.value : '',
});

// 件数と Shift-JIS に無い字の数（開いたとき・設定を変えたとき）
const preview = ref(null);
const previewError = ref('');
let seq = 0;
const loadPreview = async () => {
    if (!props.open || !props.ids.length || !cols.columns.value.length) { preview.value = null; return; }
    const my = ++seq;
    previewError.value = '';
    try {
        const r = await props.api.exportPreview(body());
        if (my === seq) preview.value = r;
    } catch (e) {
        if (my === seq) { preview.value = null; previewError.value = `件数を数えられませんでした：${e.message}`; }
    }
};
const debouncedPreview = useDebounceFn(loadPreview, 300);
watch(() => props.open, (o) => { if (o) { preview.value = null; loadPreview(); } });
// 設定を変えたら数え直すまで件数を「…」にして、出力ボタンも止める（前の件数のまま出さない）
watch([preset, () => cols.columns.value, addressee, encoding, sendableOnly, tantou, () => props.ids.length], () => {
    preview.value = null;
    debouncedPreview();
});

const exporting = ref(false);
const canExport = computed(() => !exporting.value && cols.columns.value.length > 0 && preview.value?.count > 0);

const download = async () => {
    exporting.value = true;
    try {
        const { blob, count, fileName } = await props.api.exportCsv(body());
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = fileName;
        a.click();
        URL.revokeObjectURL(url);
        toast.success(`${num(count)}件の CSV を出力しました。`);
        emit('update:open', false);
    } catch (e) {
        toast.danger(`CSV を出力できませんでした：${e.message}`);
    } finally {
        exporting.value = false;
    }
};
</script>
