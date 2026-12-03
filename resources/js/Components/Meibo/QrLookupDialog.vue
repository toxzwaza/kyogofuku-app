<template>
    <UiDialog :open="open" title="QRで探す" size="md" @update:open="close">
        <div class="space-y-4">
            <!-- カメラ（映すだけ。映像・写真はどこにも送らず保存もしない） -->
            <div v-if="cameraState !== 'off'" class="relative overflow-hidden rounded-soft-lg bg-sumi-950 aspect-[4/3]">
                <video ref="videoEl" class="h-full w-full object-cover" muted playsinline autoplay aria-label="カメラの映像" />
                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div class="h-2/3 aspect-square rounded-soft border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.25)]" />
                </div>
                <div class="absolute inset-x-0 bottom-0 bg-black/50 px-3 py-1.5 text-center text-xs text-white" aria-live="polite">
                    {{ cameraState === 'starting' ? 'カメラを準備しています...' : '宛名ラベルのQRを枠に入れてください' }}
                </div>
            </div>
            <p v-else class="text-sm text-brand-text-muted">
                宛名ラベルのQRをカメラで読むと、その人の詳細を開きます。カメラが使えないときは統合IDを入力して探せます。
            </p>

            <!-- 結果（見つからない・形が違う・読めない・カメラが使えない） -->
            <div v-if="message" role="alert" :data-kind="resultKind">
                <UiAlert variant="warning" :title="message.title">
                    <span class="text-xs leading-relaxed">{{ message.body }}</span>
                    <span v-if="readCode" class="mt-1 block text-xs tabular-nums">読んだ統合ID：{{ readCode }}</span>
                </UiAlert>
            </div>

            <div v-if="cameraState === 'off' && canUseCamera" class="flex justify-center">
                <UiButton variant="primary" @click="startCamera">
                    <template #leading><Camera :size="14" /></template>
                    {{ resultKind ? 'もう一度読む' : 'カメラで読む' }}
                </UiButton>
            </div>

            <!-- 手入力 -->
            <form class="flex items-end gap-2" @submit.prevent="submitManual">
                <UiFormField label="統合IDを入力して探す" class="flex-1">
                    <UiInput v-model="manual" placeholder="例：M000123" />
                </UiFormField>
                <UiButton type="submit" variant="ghost" :loading="looking" :disabled="!manual.trim()">
                    <template #leading><Search :size="14" /></template>
                    探す
                </UiButton>
            </form>
        </div>

        <template #footer>
            <UiButton variant="ghost" @click="close">閉じる</UiButton>
        </template>
    </UiDialog>
</template>

<script setup>
import { ref, computed, watch, nextTick, onBeforeUnmount, onMounted } from 'vue';
import { UiDialog, UiButton, UiInput, UiFormField, UiAlert } from '@/Components/UI';
import { Camera, Search } from 'lucide-vue-next';
import {
    parseMasterCode, createScanSession, startZxingReader, cameraSupport,
    lookupErrorKind, cameraErrorKind, RESULT_MESSAGES,
} from '@/services/meibo/qrLookup.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    api: { type: Object, required: true },
    // 試験で差し替える：カメラを開いて読み始める関数（既定は @zxing/browser）
    startReader: { type: Function, default: startZxingReader },
});
// found：見つかった 1 人（一覧の 1 行の形）。親が詳細を開く
const emit = defineEmits(['update:open', 'found']);

const videoEl = ref(null);
const cameraState = ref('off'); // off | starting | scanning
const resultKind = ref('');
const readCode = ref('');
const manual = ref('');
const looking = ref(false);
const canUseCamera = ref(true);

const message = computed(() => RESULT_MESSAGES[resultKind.value] || null);

const session = createScanSession({
    startReader: (video, onText) => props.startReader(video, onText),
    onCode: (text) => {
        cameraState.value = 'off';
        handleText(text, true);
    },
    onSlow: () => { resultKind.value = 'unreadable'; },
});

const stopCamera = () => {
    session.stop();
    cameraState.value = 'off';
};

const startCamera = async () => {
    resultKind.value = '';
    readCode.value = '';
    const support = cameraSupport();
    if (support !== 'ok') {
        canUseCamera.value = false;
        resultKind.value = support === 'insecure' ? 'insecure' : 'no_camera';
        return;
    }
    cameraState.value = 'starting';
    // ダイアログが開き切って <video> が置かれるのを待つ
    for (let i = 0; i < 5 && !videoEl.value; i++) await nextTick();
    if (!props.open || cameraState.value !== 'starting') return;
    try {
        await session.start(videoEl.value);
        if (session.running) cameraState.value = 'scanning';
    } catch (e) {
        stopCamera();
        const kind = cameraErrorKind(e);
        // カメラが無い・https でない：ボタンを出さず手入力だけにする（拒否は設定を変えて試し直せるので残す）
        if (kind === 'no_camera' || kind === 'insecure') canUseCamera.value = false;
        resultKind.value = kind;
    }
};

// 読んだ文字・入力した文字を確かめて照会する。形が違えば送らない（URL も開かない）
const handleText = async (text, fromCamera) => {
    const parsed = parseMasterCode(text);
    if (!parsed.ok) {
        readCode.value = '';
        resultKind.value = parsed.reason === 'url' ? 'url' : parsed.reason === 'empty' && fromCamera ? 'unreadable' : 'invalid_format';
        return;
    }
    resultKind.value = '';
    readCode.value = parsed.code;
    looking.value = true;
    try {
        const person = await props.api.lookupByCode(parsed.code);
        if (!props.open) return;
        emit('found', person);
        close();
    } catch (e) {
        resultKind.value = lookupErrorKind(e);
    } finally {
        looking.value = false;
    }
};

const submitManual = () => {
    stopCamera();
    handleText(manual.value, false);
};

function close() {
    stopCamera();
    emit('update:open', false);
}

// 開いたらカメラを開く・閉じたら必ず止める
watch(() => props.open, (isOpen) => {
    if (isOpen) {
        resultKind.value = '';
        readCode.value = '';
        manual.value = '';
        canUseCamera.value = true;
        startCamera();
    } else {
        stopCamera();
    }
}, { immediate: true });

// 別のタブ・アプリに切り替えたらカメラを止める（戻ったら「もう一度読む」で再開）
const onVisibility = () => {
    if (document.hidden && cameraState.value !== 'off') stopCamera();
};
onMounted(() => document.addEventListener('visibilitychange', onVisibility));
onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', onVisibility);
    stopCamera();
});
</script>
