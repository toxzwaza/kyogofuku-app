<template>
    <div 
        class="w-full slideshow-container" 
        :class="{ 'slideshow-fullscreen': fullscreen }"
        :style="{ '--slide-interval': interval + 'ms' }"
    >
        <!-- マーキー（横流しフィルムストリップ・ichinoya風）1スライドショー=1レーン -->
        <!--
            画像には width/height 属性（実寸。無ければ仮の 2:3）を付け、読み込み前から帯の幅が決まるようにする。
            動きは JS（Web Animations API）が帯の幅を px で測って一定の速さで流す（marqueeSetup 参照）。
            JS が動かない環境では CSS アニメーション（従来どおり）で流れる。
        -->
        <div v-if="isMarquee && images && images.length > 0" class="lp-marquee">
            <div class="lp-marquee__lane" :class="{ 'lp-marquee__lane--static': reducedMotion }">
                <div
                    ref="marqueeStripRef"
                    class="lp-marquee__strip"
                    :class="{
                        'lp-marquee__strip--reverse': type === 'marquee_reverse',
                        'lp-marquee__strip--js': marqueeJsControlled,
                    }"
                    :style="{ animationDuration: `${images.length * 6}s` }"
                >
                    <img
                        v-for="(image, i) in marqueeImages"
                        :key="`m-${i}`"
                        :src="image.path"
                        :alt="image.alt || 'スライドショー画像'"
                        :width="marqueeImageSize(image).width"
                        :height="marqueeImageSize(image).height"
                        :aria-hidden="i >= images.length ? 'true' : undefined"
                        decoding="async"
                    />
                </div>
            </div>
        </div>

        <swiper
            v-else-if="images && images.length > 0"
            ref="swiperRef"
            :modules="modules"
            :slides-per-view="1"
            :space-between="0"
            :effect="type"
            :autoplay="autoplayConfig"
            :pagination="{ clickable: true, dynamicBullets: true }"
            :navigation="false"
            :loop="images.length > 1"
            :speed="animationDuration"
            :fadeEffect="type === 'fade' ? effectConfig : undefined"
            :cubeEffect="type === 'cube' ? effectConfig : undefined"
            :coverflowEffect="type === 'coverflow' ? effectConfig : undefined"
            class="slideshow-swiper"
            @slideChange="onSlideChange"
            @click="openModal"
        >
            <swiper-slide
                v-for="(image, index) in images"
                :key="`slide-${image.id || index}`"
                class="slideshow-slide"
            >
                <div class="slideshow-image-wrapper">
                    <img
                        :src="image.path"
                        :alt="image.alt || 'スライドショー画像'"
                        :class="[
                            'slideshow-image',
                            type === 'fade' ? 'animation-zoom-out' : ''
                        ]"
                        @animationend="onAnimationEnd"
                    />
                </div>
            </swiper-slide>
        </swiper>

        <!-- オートプレイ進行バー（スライド切替ごとにリスタート） -->
        <div
            v-if="!isMarquee && autoplay && images && images.length > 1"
            :key="`progress-${currentSlideIndex}`"
            class="slideshow-progress"
            aria-hidden="true"
        >
            <div class="slideshow-progress__bar"></div>
        </div>

        <!-- 拡大アイコン（リキッドスタイル） -->
        <button
            v-if="!isMarquee && images && images.length > 0"
            type="button"
            class="slideshow-expand-btn"
            @click="openModal"
            aria-label="画像を拡大して表示"
        >
            <svg class="slideshow-expand-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
            </svg>
        </button>
    </div>

    <!-- 画像拡大モーダル -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showModal && currentModalImage"
                class="slideshow-modal-overlay"
                @click.self="closeModal"
                @keydown.esc="closeModal"
                role="dialog"
                aria-modal="true"
                :aria-label="currentModalImage.alt || '画像を拡大表示'"
            >
                <div ref="panzoomParentRef" class="slideshow-modal-panzoom-parent">
                    <div ref="panzoomElemRef" class="slideshow-modal-panzoom-elem">
                        <img
                            :src="currentModalImage.path"
                            :alt="currentModalImage.alt || 'スライドショー画像'"
                            class="slideshow-modal-img"
                            @click.stop
                        />
                    </div>
                </div>
                <button
                    type="button"
                    class="slideshow-modal-close-btn"
                    @click="closeModal"
                    aria-label="閉じる"
                >
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import { computed, ref, watch, nextTick, onMounted, onUnmounted } from 'vue';
import { Swiper, SwiperSlide } from 'swiper/vue';
import { Autoplay, Pagination, EffectFade, EffectCube, EffectCoverflow } from 'swiper/modules';

// Import Swiper styles
import 'swiper/css';
import 'swiper/css/pagination';
import 'swiper/css/effect-fade';
import 'swiper/css/effect-cube';
import 'swiper/css/effect-coverflow';

// Panzoom for modal image zoom (transform-origin 50% 50% で中央基準、contain で枠内に制限)
import Panzoom from '@panzoom/panzoom';

const props = defineProps({
    images: {
        type: Array,
        required: true,
    },
    type: {
        type: String,
        default: 'fade', // 'fade', 'slide', 'cube', 'coverflow', 'marquee'
    },
    autoplay: {
        type: Boolean,
        default: true,
    },
    interval: {
        type: Number,
        default: 5000,
    },
    fullscreen: {
        type: Boolean,
        default: true,
    },
});

const modules = computed(() => {
    const baseModules = [Pagination];
    
    if (props.type === 'fade') {
        baseModules.push(EffectFade);
    } else if (props.type === 'cube') {
        baseModules.push(EffectCube);
    } else if (props.type === 'coverflow') {
        baseModules.push(EffectCoverflow);
    }
    // 'slide'はデフォルトのエフェクトなので、特別なモジュールは不要
    
    if (props.autoplay) {
        baseModules.push(Autoplay);
    }
    
    return baseModules;
});

const animationDuration = computed(() => {
    if (props.type === 'fade') {
        return 1500;
    }
    return 600;
});

const swiperRef = ref(null);
const currentSlideIndex = ref(0);

const isMarquee = computed(() => props.type === 'marquee' || props.type === 'marquee_reverse');
const isAnimating = ref(false);
const showModal = ref(false);

// ===== マーキー（横流し） =====
// 画像の寸法がデータに無いときの仮の寸法（LP の写真の多くが 667×1000 の縦長）。
// width/height 属性はブラウザ上で `aspect-ratio: auto 幅/高さ` になり、読み込み後は実際の比率に置き換わる。
const MARQUEE_FALLBACK_SIZE = { width: 667, height: 1000 };
// 速さ：帯の高さ 1px あたり 0.1176px/秒（PC 260px → 約30.6px/秒、スマホ 210px → 約24.7px/秒）。
// 667×1000 の写真1枚ぶん（余白込み）を約6秒で流す、従来の見た目の速さに合わせている。
const MARQUEE_SPEED_PER_HEIGHT = 0.1176;
// 画像がそろうのを待つ上限（回線が遅くても、この時間が過ぎたら決まっている幅で流し始める）
const MARQUEE_READY_TIMEOUT_MS = 4000;

const marqueeStripRef = ref(null);
// Web Animations API が使えるブラウザでは最初から JS で動かす（CSS アニメーションは止める）
const marqueeJsControlled = ref(typeof Element !== 'undefined' && typeof Element.prototype.animate === 'function');
const reducedMotion = ref(false);

const marqueeImages = computed(() => {
    if (!props.images) return [];
    // 動きを減らす設定のときは流さないので、2周ぶん並べる必要がない
    return reducedMotion.value ? props.images : [...props.images, ...props.images];
});

const marqueeImageSize = (image) => {
    const w = Number(image?.width);
    const h = Number(image?.height);
    if (w > 0 && h > 0) return { width: w, height: h };
    return MARQUEE_FALLBACK_SIZE;
};

let marqueeAnimation = null;
let marqueeResizeObserver = null;
let marqueeMotionQuery = null;
let marqueeReadyTimer = null;
let marqueeRaf = 0;
let marqueeMetrics = { distance: 0, duration: 0 };
let marqueeSetupToken = 0;

// 帯の1周ぶんの距離（px）：2周目の先頭の画像と1周目の先頭の画像の位置の差。transform の影響を受けない。
const measureMarqueeDistance = (strip) => {
    const imgs = strip.querySelectorAll('img');
    const n = props.images?.length || 0;
    if (!n || imgs.length < n * 2) return 0;
    return imgs[n].getBoundingClientRect().left - imgs[0].getBoundingClientRect().left;
};

// いまの位置（1周の中の何 px 目か。0〜distance）
const currentMarqueeOffset = (strip) => {
    const t = getComputedStyle(strip).transform;
    if (!t || t === 'none') return 0;
    return -new DOMMatrixReadOnly(t).m41;
};

// 帯の幅を測り、px/秒が一定になるようにアニメーションを（作り直して）流す。位置は引き継ぐので跳ばない。
const startOrUpdateMarquee = () => {
    const strip = marqueeStripRef.value;
    if (!strip || reducedMotion.value) return;
    const distance = measureMarqueeDistance(strip);
    if (!(distance > 0)) return;
    const laneHeight = strip.querySelector('img')?.getBoundingClientRect().height || 210;
    const speed = laneHeight * MARQUEE_SPEED_PER_HEIGHT;
    const duration = (distance / speed) * 1000;
    if (
        marqueeAnimation
        && Math.abs(distance - marqueeMetrics.distance) < 0.5
        && Math.abs(duration - marqueeMetrics.duration) < 1
    ) {
        return;
    }

    let offset = marqueeAnimation ? currentMarqueeOffset(strip) : 0;
    offset = ((offset % distance) + distance) % distance;
    const reverse = props.type === 'marquee_reverse';

    marqueeAnimation?.cancel();
    const keyframes = reverse
        ? [{ transform: `translateX(${-distance}px)` }, { transform: 'translateX(0px)' }]
        : [{ transform: 'translateX(0px)' }, { transform: `translateX(${-distance}px)` }];
    marqueeAnimation = strip.animate(keyframes, { duration, iterations: Infinity, easing: 'linear' });
    const progress = reverse ? (distance - offset) / distance : offset / distance;
    marqueeAnimation.currentTime = (progress % 1) * duration;
    marqueeMetrics = { distance, duration };
};

const scheduleMarqueeUpdate = () => {
    if (marqueeRaf) cancelAnimationFrame(marqueeRaf);
    marqueeRaf = requestAnimationFrame(() => {
        marqueeRaf = 0;
        // 画像がそろう前（待ち時間中）は動かし始めない
        if (marqueeAnimation) startOrUpdateMarquee();
    });
};

const teardownMarquee = () => {
    marqueeSetupToken++;
    marqueeAnimation?.cancel();
    marqueeAnimation = null;
    marqueeMetrics = { distance: 0, duration: 0 };
    marqueeResizeObserver?.disconnect();
    marqueeResizeObserver = null;
    if (marqueeReadyTimer) clearTimeout(marqueeReadyTimer);
    marqueeReadyTimer = null;
    if (marqueeRaf) cancelAnimationFrame(marqueeRaf);
    marqueeRaf = 0;
};

const setupMarquee = async () => {
    teardownMarquee();
    const token = marqueeSetupToken;
    if (!isMarquee.value || reducedMotion.value) return;
    await nextTick();
    if (token !== marqueeSetupToken) return;
    const strip = marqueeStripRef.value;
    if (!strip || typeof strip.animate !== 'function') {
        marqueeJsControlled.value = false; // 古いブラウザは CSS アニメーションのまま
        return;
    }
    marqueeJsControlled.value = true;

    // 画像がそろうのを待つ（失敗した画像も「そろった」扱い。上限 MARQUEE_READY_TIMEOUT_MS）
    const imgs = [...strip.querySelectorAll('img')];
    const loaded = Promise.all(imgs.map((img) => (
        img.complete
            ? Promise.resolve()
            : new Promise((resolve) => {
                img.addEventListener('load', resolve, { once: true });
                img.addEventListener('error', resolve, { once: true });
            })
    )));
    const timeout = new Promise((resolve) => {
        marqueeReadyTimer = setTimeout(resolve, MARQUEE_READY_TIMEOUT_MS);
    });
    await Promise.race([loaded, timeout]);
    if (token !== marqueeSetupToken) return; // 待っている間に作り直された

    startOrUpdateMarquee();
    if (typeof ResizeObserver !== 'undefined') {
        // 画像の読み込み（仮の比率→実際の比率）・PC/スマホの切り替えで幅が変わったら測り直す
        marqueeResizeObserver = new ResizeObserver(scheduleMarqueeUpdate);
        marqueeResizeObserver.observe(strip);
    }
};

const onReducedMotionChange = (e) => {
    reducedMotion.value = e.matches;
    setupMarquee();
};

watch(
    () => [props.type, props.images],
    () => { if (isMarquee.value) setupMarquee(); else teardownMarquee(); },
);

const currentModalImage = computed(() => {
    if (!props.images || props.images.length === 0) return null;
    const idx = currentSlideIndex.value % props.images.length;
    return props.images[idx];
});

const openModal = (_swiper, event) => {
    // ページネーションドットのクリックはスライド変更のみでモーダルを開かない
    if (event?.target?.closest?.('.swiper-pagination')) return;
    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
};

const panzoomParentRef = ref(null);
const panzoomElemRef = ref(null);
let panzoomInstance = null;

const initPanzoom = () => {
    const parent = panzoomParentRef.value;
    const elem = panzoomElemRef.value;
    if (!parent || !elem) return;
    if (panzoomInstance) {
        panzoomInstance.destroy();
        panzoomInstance = null;
    }
    panzoomInstance = Panzoom(elem, {
        minScale: 0.5,
        maxScale: 15,
        cursor: 'grab',
        startScale: 1,
    });
    parent.addEventListener('wheel', panzoomInstance.zoomWithWheel, { passive: false });
};

const destroyPanzoom = () => {
    const parent = panzoomParentRef.value;
    if (panzoomInstance) {
        if (parent) parent.removeEventListener('wheel', panzoomInstance.zoomWithWheel);
        panzoomInstance.destroy();
        panzoomInstance = null;
    }
};

watch(showModal, async (visible) => {
    if (visible) {
        await nextTick();
        initPanzoom();
    } else {
        destroyPanzoom();
    }
});

const onEscapeKey = (e) => {
    if (e.key === 'Escape' && showModal.value) {
        closeModal();
    }
};


const onSlideChange = (swiper) => {
    currentSlideIndex.value = swiper.realIndex;
    isAnimating.value = true;
    
    if (props.type === 'fade') {
        // アニメーションをリセットして再実行
        setTimeout(() => {
            const activeSlide = swiper.slides[swiper.activeIndex];
            if (activeSlide) {
                const image = activeSlide.querySelector('.slideshow-image');
                if (image) {
                    // アニメーションをリセット
                    image.classList.remove('animation-zoom-out');
                    // 再フローをトリガーしてアニメーションを再適用
                    void image.offsetWidth;
                    image.classList.add('animation-zoom-out');
                }
            }
        }, 100);
    }
};

const effectConfig = computed(() => {
    if (props.type === 'cube') {
        return {
            shadow: true,
            slideShadows: true,
            shadowOffset: 20,
            shadowScale: 0.94,
        };
    } else if (props.type === 'coverflow') {
        return {
            rotate: 50,
            stretch: 0,
            depth: 100,
            modifier: 1,
            slideShadows: true,
        };
    } else if (props.type === 'fade') {
        return {
            crossFade: true,
        };
    }
    return {};
});

const onAnimationEnd = (event) => {
    // アニメーション完了時の処理（必要に応じて使用可能）
    if (event.animationName === 'zoomOut') {
        isAnimating.value = false;
    }
};

const autoplayConfig = computed(() => {
    if (props.autoplay && props.images.length > 1) {
        return {
            delay: props.interval,
            disableOnInteraction: false,
            pauseOnMouseEnter: true,
        };
    }
    return false;
});

// 初期化時に最初のスライドのアニメーションを開始
onMounted(() => {
    if (props.images && props.images.length > 0) {
        isAnimating.value = true;
        currentSlideIndex.value = 0;
    }
    window.addEventListener('keydown', onEscapeKey);

    if (typeof window.matchMedia === 'function') {
        marqueeMotionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
        reducedMotion.value = marqueeMotionQuery.matches;
        marqueeMotionQuery.addEventListener?.('change', onReducedMotionChange);
    }
    if (isMarquee.value) setupMarquee();
});

onUnmounted(() => {
    window.removeEventListener('keydown', onEscapeKey);
    destroyPanzoom();
    marqueeMotionQuery?.removeEventListener?.('change', onReducedMotionChange);
    teardownMarquee();
});

</script>

<style scoped>
.slideshow-container {
    position: relative;
    overflow: hidden;
}

/* 拡大アイコン（リキッドスタイル・明暗どちらの背景でも見やすい） */
.slideshow-expand-btn {
    position: absolute;
    top: 12px;
    right: 12px;
    z-index: 10;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    padding: 0;
    border: none;
    border-radius: 50%;
    cursor: pointer;
    color: rgba(255, 255, 255, 0.98);
    background: rgba(0, 0, 0, 0.35);
    backdrop-filter: blur(12px) saturate(180%);
    -webkit-backdrop-filter: blur(12px) saturate(180%);
    box-shadow:
        0 4px 20px rgba(0, 0, 0, 0.35),
        0 0 0 1px rgba(0, 0, 0, 0.2),
        inset 0 1px 0 rgba(255, 255, 255, 0.15);
    border: 1px solid rgba(255, 255, 255, 0.25);
    transition: transform 0.2s ease, opacity 0.2s ease, background 0.2s ease;
}

.slideshow-expand-btn:hover {
    background: rgba(0, 0, 0, 0.5);
    transform: scale(1.08);
    opacity: 1;
    box-shadow:
        0 6px 24px rgba(0, 0, 0, 0.4),
        0 0 0 1px rgba(0, 0, 0, 0.25),
        inset 0 1px 0 rgba(255, 255, 255, 0.2);
}

.slideshow-expand-btn:active {
    transform: scale(0.96);
}

.slideshow-expand-icon {
    width: 22px;
    height: 22px;
}

.slideshow-swiper {
    width: 100%;
    height: 100%;
}

.slideshow-image-wrapper {
    width: 100%;
    height: 100%;
    overflow: hidden;
    position: relative;
}

.slideshow-image {
    min-height: 300px;
    max-height: 800px;
    object-fit: cover;
    width: 100%;
    height: 100%;
    display: block;
    will-change: transform;
}

.slideshow-fullscreen .slideshow-image {
    min-height: 100vh;
    max-height: 100vh;
}

/* ズームアウトアニメーション（引く） */
.slideshow-image.animation-zoom-out {
    animation: zoomOut 5s ease-out forwards;
    transform-origin: center center;
}

@keyframes zoomOut {
    0% {
        transform: scale(1.2);
    }
    100% {
        transform: scale(1);
    }
}

/* フェードエフェクトと組み合わせるために、スライドの初期状態も設定 */
.slideshow-slide {
    opacity: 0;
    transition: opacity 1.5s ease-in-out;
}

.slideshow-slide.swiper-slide-active {
    opacity: 1;
}

/* ページネーション（ドット）のスタイル */
.slideshow-swiper :deep(.swiper-pagination) {
    bottom: 20px;
}

.slideshow-swiper :deep(.swiper-pagination-bullet) {
    width: 10px;
    height: 10px;
    background: #ffffff;
    box-shadow: 0 0 0 1px color-mix(in srgb, var(--lp-theme, #c96f4a) 50%, transparent);
    opacity: 0.65;
    transition: all 0.3s ease;
}

.slideshow-swiper :deep(.swiper-pagination-bullet-active) {
    opacity: 1;
    background: linear-gradient(135deg, var(--lp-theme, #c96f4a), var(--lp-theme-light, #d9a441));
    box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.85);
}

/* モバイル対応 */
@media (max-width: 640px) {
    .slideshow-image {
        min-height: 200px;
    }
    
    .slideshow-fullscreen .slideshow-image {
        min-height: 100vh;
    }
}

/* モーダルオーバーレイ（画面いっぱい） */
.slideshow-modal-overlay {
    position: fixed;
    inset: 0;
    z-index: 100;
    background-color: rgba(0, 0, 0, 0.7);
    min-height: 100vh;
    min-height: 100dvh;
}

/* Panzoom 親（画面いっぱい、中央に画像を配置） */
.slideshow-modal-panzoom-parent {
    position: fixed;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

/* Panzoom 適用要素（画像のラッパー、常に中央に配置） */
.slideshow-modal-panzoom-elem {
    display: flex;
    align-items: center;
    justify-content: center;
}

/* モーダル内画像（横に余白を持たせてすっきり表示） */
.slideshow-modal-img {
    max-width: calc(100vw - 2.5rem);
    max-height: calc(100vh - 2.5rem);
    width: auto;
    height: auto;
    object-fit: contain;
    border-radius: 0.5rem;
    box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    display: block;
}

/* モーダル閉じるボタン（リキッドスタイル・拡大アイコンと統一） */
.slideshow-modal-close-btn {
    position: fixed;
    top: 0.5rem;
    right: 0.5rem;
    z-index: 200;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    padding: 0;
    color: rgba(255, 255, 255, 0.98);
    background: rgba(0, 0, 0, 0.35);
    backdrop-filter: blur(12px) saturate(180%);
    -webkit-backdrop-filter: blur(12px) saturate(180%);
    box-shadow:
        0 4px 20px rgba(0, 0, 0, 0.35),
        0 0 0 1px rgba(0, 0, 0, 0.2),
        inset 0 1px 0 rgba(255, 255, 255, 0.15);
    border: 1px solid rgba(255, 255, 255, 0.25);
    border-radius: 50%;
    cursor: pointer;
    transition: transform 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
}
.slideshow-modal-close-btn:hover {
    background: rgba(0, 0, 0, 0.5);
    transform: scale(1.08);
    box-shadow:
        0 6px 24px rgba(0, 0, 0, 0.4),
        0 0 0 1px rgba(0, 0, 0, 0.25),
        inset 0 1px 0 rgba(255, 255, 255, 0.2);
}
.slideshow-modal-close-btn:active {
    transform: scale(0.96);
}

/* ===== 2026-10 統一デザイン: 進行バー＋金ドット ===== */
.slideshow-progress {
    position: absolute;
    left: 12%;
    right: 12%;
    bottom: 7px;
    height: 3px;
    background: rgba(255, 255, 255, 0.4);
    border-radius: 2px;
    overflow: hidden;
    z-index: 12;
    pointer-events: none;
}
.slideshow-progress__bar {
    height: 100%;
    width: 100%;
    background: linear-gradient(90deg, var(--lp-theme, #c96f4a), var(--lp-theme-light, #d9a441));
    transform-origin: left center;
    animation: slideshow-progress-fill var(--slide-interval, 5000ms) linear forwards;
}
@keyframes slideshow-progress-fill {
    from { transform: scaleX(0); }
    to { transform: scaleX(1); }
}

/* ===== マーキースライダー（ichinoya風・横流しフィルムストリップ） ===== */
.lp-marquee {
    padding: 16px 0;
    overflow: hidden;
}
.lp-marquee__lane { overflow: hidden; }
.lp-marquee__lane + .lp-marquee__lane { margin-top: 10px; }
.lp-marquee__strip {
    display: flex;
    width: max-content;
    animation: lp-marquee-scroll 60s linear infinite;
    will-change: transform;
}
.lp-marquee__strip--reverse { animation-direction: reverse; }
/* JS（Web Animations API）が px で流しているときは CSS アニメーションを止める */
.lp-marquee__strip--js { animation: none; }
/* 動きを減らす設定：流さず、指で横にスクロールして見られるようにする */
.lp-marquee__lane--static {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}
.lp-marquee__lane--static::-webkit-scrollbar { display: none; }
.lp-marquee__lane--static .lp-marquee__strip { animation: none; }
@media (prefers-reduced-motion: reduce) {
    .lp-marquee__strip { animation: none; }
}
.lp-marquee__strip img {
    height: 210px;
    width: auto;
    border-radius: 10px;
    margin: 0 5px;
    object-fit: cover;
    display: block;
    box-shadow: 0 4px 12px -4px rgba(46, 46, 79, 0.18);
}
@keyframes lp-marquee-scroll {
    from { transform: translateX(0); }
    to { transform: translateX(-50%); }
}
@media (min-width: 768px) {
    .lp-marquee__strip img { height: 260px; }
}
</style>
