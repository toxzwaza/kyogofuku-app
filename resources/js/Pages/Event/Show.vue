<template>
    <Head :title="`${event.title}｜${brand.name}`">
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin="anonymous" />
        <link
            href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;700;900&family=Zen+Old+Mincho:wght@400;700;900&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div
        class="min-h-screen relative event-show-pastel-root"
        :class="{ 'lp-has-theme': !!event.theme_color }"
        :style="{ backgroundColor: lpBackground(event.background_color, '#fbf6ee'), ...themeVars }"
    >
        <!-- 背景画像（LP設定で有効かつアップロード済みの場合のみ表示） -->
        <div
            v-if="event.background_image_enabled && event.background_image_url"
            class="fixed inset-0 z-0 opacity-30 bg-cover bg-center bg-no-repeat"
            :style="{ backgroundImage: `url(${event.background_image_url})` }"
        ></div>

        <!-- 星キラキラ（低頻度） -->
        <div class="lp-sparkle" aria-hidden="true">
            <span v-for="n in 24" :key="n" class="lp-sparkle__dot"></span>
        </div>

        <!-- 固定ヘッダー（左ロゴ・右ハンバーガー） -->
        <header v-show="!showReservationForm" class="lp-header">
            <a :href="brand.siteUrl || '#'" class="lp-header__logo" :aria-label="`${brand.name} 公式サイト`">
                <img :src="brand.logo" :alt="brand.name" />
            </a>
            <button
                type="button"
                class="lp-header__burger"
                :class="{ 'is-open': menuOpen }"
                :aria-expanded="menuOpen ? 'true' : 'false'"
                aria-label="メニュー"
                @click="menuOpen = !menuOpen"
            >
                <span></span><span></span><span></span>
            </button>
        </header>

        <!-- フルスクリーンメニュー -->
        <Transition name="lp-menu">
            <nav v-if="menuOpen" class="lp-menu">
                <div class="lp-menu__list">
                    <a class="lp-menu__item" :href="brand.catalogUrl" target="_blank" rel="noopener" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg></span>
                        カタログ請求
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <button type="button" class="lp-menu__item" @click="openReservationFromMenu">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg></span>
                        WEB来店予約
                        <span class="lp-menu__arrow">›</span>
                    </button>
                    <a class="lp-menu__item" :href="brand.instagramUrl" target="_blank" rel="noopener" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor" stroke="none"/></svg></span>
                        Instagram
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a class="lp-menu__item" :href="`tel:${brand.tel}`" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg></span>
                        TELお問い合わせ
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a class="lp-menu__item" :href="brand.lineUrl" target="_blank" rel="noopener" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.477 2 2 5.737 2 10.345c0 4.13 3.58 7.59 8.414 8.244.328.07.774.216.887.496.102.253.067.65.033.906l-.144.86c-.044.253-.202.99.867.54 1.07-.45 5.77-3.4 7.872-5.82C21.49 13.95 22 12.22 22 10.344 22 5.737 17.523 2 12 2z"/></svg></span>
                        LINE友達登録
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a v-if="brand.shopUrl" class="lp-menu__item" :href="brand.shopUrl" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><circle cx="12" cy="11" r="3"/></svg></span>
                        店舗情報
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a v-if="brand.rentalUrl" class="lp-menu__item" :href="brand.rentalUrl" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 3l2 4-3 14h16L17 7l2-4-7 3-7-3z"/></svg></span>
                        レンタル
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a v-if="brand.faqUrl" class="lp-menu__item" :href="brand.faqUrl" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></span>
                        よくある質問
                        <span class="lp-menu__arrow">›</span>
                    </a>
                    <a v-if="brand.siteUrl" class="lp-menu__item" :href="brand.siteUrl" @click="menuOpen = false">
                        <span class="lp-menu__icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10"/></svg></span>
                        {{ brand.name }} 公式サイト
                        <span class="lp-menu__arrow">›</span>
                    </a>
                </div>
            </nav>
        </Transition>
        
        <!-- ローディング画面 -->
        <div v-if="isLoading" class="fixed inset-0 z-50 flex items-center justify-center" :style="{ backgroundColor: lpBackground(event.background_color, '#fbf6ee') }">
            <div class="text-center">
                <!-- ローディングスピナー -->
                <div class="relative w-20 h-20 mx-auto mb-6">
                    <div class="absolute inset-0 border-4 border-pink-200 rounded-full"></div>
                    <div class="absolute inset-0 border-4 border-pink-600 rounded-full border-t-transparent animate-spin"></div>
                    <div class="absolute inset-2 border-4 border-rose-200 rounded-full"></div>
                    <div class="absolute inset-2 border-4 border-rose-500 rounded-full border-t-transparent animate-spin" style="animation-direction: reverse; animation-duration: 1.5s;"></div>
                </div>
                <!-- ローディングテキスト -->
                <p class="text-pink-600 text-lg font-medium animate-pulse">読み込み中...</p>
            </div>
        </div>
        
        <!-- コンテンツ -->
        <Transition
            enter-active-class="transition-all duration-1000 ease-out"
            enter-from-class="opacity-0 translate-y-6 scale-98"
            enter-to-class="opacity-100 translate-y-0 scale-100"
        >
            <div 
                v-if="!isLoading" 
                class="relative z-10"
                style="padding-top: 56px"
            >
        <!-- イベント画像とスライドショー（縦並び） -->
        <div v-if="!showSuccess" class="w-full md:flex md:justify-center">
            <div
                class="w-full md:max-w-2xl event-content-column"
                :style="{ backgroundColor: lpBackground(event.content_background_color, 'transparent') }"
            >
                <template v-for="(group, gIndex) in groupedItems" :key="`group-${gIndex}`">
                    <!-- 連続する画像は1枚の「カード」としてまとめて表示（統一感のための額装） -->
                    <div v-if="group.type === 'imageGroup'" class="lp-media-card">
                        <div
                            v-for="(item, index) in group.items"
                            :key="`image-${item.id || index}`"
                            :style="(item.data.margin_top_px != null || item.data.margin_bottom_px != null) ? { marginTop: item.data.margin_top_px != null ? `${item.data.margin_top_px}px` : undefined, marginBottom: item.data.margin_bottom_px != null ? `${item.data.margin_bottom_px}px` : undefined } : undefined"
                            :class="imageActionOf(item) ? ['lp-img-action', `lp-img-action--${imageActionOf(item).type}`] : undefined"
                            :role="imageActionOf(item)?.type === 'reserve' ? 'button' : undefined"
                            :tabindex="imageActionOf(item)?.type === 'reserve' ? 0 : undefined"
                            :aria-label="imageActionOf(item)?.type === 'reserve' ? `${ctaInlineLabel}（予約フォームを開く）` : undefined"
                            @click="imageActionOf(item)?.type === 'reserve' && openReservationFromImage()"
                            @keydown.enter.prevent="imageActionOf(item)?.type === 'reserve' && openReservationFromImage()"
                            @keydown.space.prevent="imageActionOf(item)?.type === 'reserve' && openReservationFromImage()"
                        >
                            <!-- WebPパスが存在する場合（新規アップロード画像）のみ<picture>要素を使用 -->
                            <picture v-if="item.data.webp_path">
                                <source 
                                    :srcset="item.data.webp_path" 
                                    type="image/webp"
                                />
                                <img
                                    :src="item.data.path"
                                    :alt="item.data.alt || event.title"
                                    :width="item.data.width || undefined"
                                    :height="item.data.height || undefined"
                                    class="w-full object-cover md:mx-auto"
                                    :loading="gIndex === 0 && index === 0 ? 'eager' : 'lazy'"
                                    :fetchpriority="gIndex === 0 && index === 0 ? 'high' : undefined"
                                />
                            </picture>
                            <!-- WebPパスが存在しない場合（既存画像）は通常の<img>要素 -->
                            <img
                                v-else
                                :src="item.data.path"
                                :alt="item.data.alt || event.title"
                                :width="item.data.width || undefined"
                                :height="item.data.height || undefined"
                                class="w-full object-cover md:mx-auto"
                                :loading="gIndex === 0 && index === 0 ? 'eager' : 'lazy'"
                                :fetchpriority="gIndex === 0 && index === 0 ? 'high' : undefined"
                            />
                            <!-- 画像の中の会場を押すと Google マップ（config/lp_event_overrides.php） -->
                            <template v-if="imageActionOf(item)?.type === 'map_areas'">
                                <a
                                    v-for="(area, aIndex) in imageActionOf(item).areas"
                                    :key="`map-area-${aIndex}`"
                                    class="lp-img-action__area"
                                    :href="area.url"
                                    target="_blank"
                                    rel="noopener"
                                    :aria-label="area.label"
                                    :style="{ left: `${area.left}%`, top: `${area.top}%`, width: `${area.width}%`, height: `${area.height}%` }"
                                ></a>
                            </template>
                        </div>
                    </div>
                    <!-- スライドショー -->
                    <div v-else-if="group.type === 'slideshow'" class="lp-media-card lp-media-card--slideshow">
                        <Slideshow 
                            :images="group.data.images" 
                            :type="group.data.type"
                            :autoplay="group.data.autoplay_enabled"
                            :interval="group.data.autoplay_interval"
                            :fullscreen="group.data.fullscreen"
                        />
                    </div>
                    <!-- CTAボタン（予約フォームを開く） -->
                    <div v-else-if="group.type === 'cta_button'" class="cta-button-wrap py-8 px-4">
                        <div class="cta-inline-container">
                            <button
                                type="button"
                                :class="['cta-inline-button', `cta-inline-button--${event.cta_color_type || 'red'}`]"
                                @click="showReservationForm = true"
                            >
                                <span class="cta-inline-button__shine" aria-hidden="true"></span>
                                <span class="cta-inline-button__content">
                                    <span class="cta-inline-button__icon">
                                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                    </span>
                                    <span class="cta-inline-button__label">{{ ctaInlineLabel }}</span>
                                </span>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- 開催会場（予約フォームの場合のみ） -->
        <div v-if="isTimeslotReservationForm && venues && venues.length > 0 && !showSuccess" :class="['max-w-4xl mx-auto px-5 py-10', !isEnded && !showSuccess ? 'pb-32' : '']">
            <h2 class="lp-venue-heading">開催会場</h2>
            <div class="lp-venue-list">
                <section v-for="venue in venues" :key="venue.id" class="lp-venue">
                    <img
                        v-if="venue.image_url"
                        :src="venue.image_url"
                        :alt="venue.name"
                        class="lp-venue__photo"
                        loading="lazy"
                    />
                    <h3 class="lp-venue__name">{{ venue.name }}</h3>
                    <div v-if="venue.description" class="lp-venue__desc" v-html="venue.description"></div>

                    <!-- 開催日チップ -->
                    <div v-if="formatVenueDates(venue.dates).length > 0" class="lp-venue__dates">
                        <span
                            v-for="(block, blockIdx) in formatVenueDates(venue.dates)"
                            :key="blockIdx"
                            class="lp-venue__date-chip"
                        >
                            <span class="lp-venue__date-month">{{ block.monthLabel }}/</span>{{ block.dayParts.join('・') }}
                        </span>
                    </div>

                    <ul class="lp-venue__meta">
                        <li v-if="venue.address">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                            <span>{{ venue.address }}</span>
                        </li>
                        <li v-if="venue.phone">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                            <a :href="`tel:${venue.phone}`">{{ venue.phone }}</a>
                        </li>
                    </ul>

                    <div v-if="venue.address && googleMapsEmbedApiKey" class="lp-venue__map">
                        <iframe
                            :src="getVenueMapEmbedUrl(venue.address)"
                            width="100%"
                            height="100%"
                            style="border:0"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                            loading="lazy"
                            title="会場の地図"
                        />
                    </div>
                </section>
            </div>
        </div>

        <!-- イベント情報（予約フォーム以外の場合、または成功ページ表示時） -->
        <div v-if="!isTimeslotReservationForm || showSuccess" class="max-w-4xl mx-auto px-4 py-8">
            <h1 v-if="!showSuccess" class="event-show-page-title text-3xl font-bold mb-4">{{ event.title }}</h1>
            <div v-if="event.description && !showSuccess" class="text-gray-700 mb-8" v-html="event.description"></div>

            <!-- 店舗情報 -->
            <!-- <div v-if="shops && shops.length > 0" class="mb-8">
                <h2 class="text-xl font-semibold mb-4">開催店舗</h2>
                <div class="space-y-4">
                    <div v-for="shop in shops" :key="shop.id" class="bg-white p-4 rounded-lg shadow flex items-start space-x-4">
                        <div v-if="shop.image_url" class="flex-shrink-0">
                            <img
                                :src="shop.image_url"
                                :alt="shop.name"
                                class="w-24 h-24 object-cover rounded"
                            />
                        </div>
                        <div class="flex-1">
                            <p class="font-semibold">{{ shop.name }}</p>
                            <p v-if="shop.address" class="text-sm text-gray-600">{{ shop.address }}</p>
                            <p v-if="shop.phone" class="text-sm text-gray-600">{{ shop.phone }}</p>
                        </div>
                    </div>
                </div>
            </div> -->

            <!-- フォーム表示 -->
            <div v-if="currentStep === 'form' && !showSuccess" class="event-show-inline-form-panel p-6 sm:p-8">
                <component
                    :is="formComponent"
                    :event="event"
                    :shops="shops"
                    :selected-timeslot="selectedTimeslot"
                    :documents="documents"
                    @confirm="handleConfirm"
                />
            </div>

            <!-- 確認ページ表示 -->
            <div v-if="currentStep === 'confirm' && confirmFormData && !showSuccess" class="event-show-inline-form-panel p-6 sm:p-8">
                <component
                    :is="confirmComponent"
                    :event="event"
                    :form-data="confirmFormData"
                    :venues="venues"
                    @back="onConfirmBack"
                />
            </div>

            <!-- 送信完了（PastelFestReserve 同系の rv-complete は embed で表示。二重カードにならないようラッパーを分岐） -->
            <div
                v-if="(currentStep === 'success' || showSuccess) && successPayload"
                :class="embedPastelReserveUi ? 'event-show-success-pastel' : 'event-show-inline-form-panel p-6 sm:p-8'"
            >
                <component
                    :is="successComponent"
                    :form-data="successPayload"
                    :event="event"
                    :venues="venues"
                    @close="handleSuccessClose"
                />
            </div>
        </div>

        <!-- イベント終了メッセージ -->
        <div v-if="isEnded" class="fixed inset-0 z-50 flex items-center justify-center" style="background-color: rgba(0, 0, 0, 0.7);">
            <div class="bg-white rounded-lg shadow-xl p-8 max-w-md mx-4 text-center">
                <p class="text-xl font-semibold text-gray-800">
                    このイベントは{{ endDate }}をもって終了いたしました。
                </p>
                <p v-if="event.ended_message_text" class="mt-4 text-base text-red-600 whitespace-pre-line">{{ event.ended_message_text }}</p>
                <!-- 終了後に来た人（検索・広告・GBP）が迷わないよう、通年の店舗予約と公式サイトへ案内する -->
                <div v-if="brand.storeReservationUrl || brand.siteUrl" class="mt-6 flex flex-col gap-3">
                    <a v-if="brand.storeReservationUrl" :href="brand.storeReservationUrl" class="event-ended-link event-ended-link--primary block rounded-full px-6 py-3 font-semibold text-white" style="background-color:#c0567a;">店舗での来店予約はこちら</a>
                    <a v-if="brand.siteUrl" :href="brand.siteUrl" class="event-ended-link block rounded-full border px-6 py-3 font-semibold text-gray-700" style="border-color:#c0567a;">{{ brand.name }} 公式サイトへ</a>
                </div>
            </div>
        </div>

        <!-- 固定ボタン（予約フォームの場合のみ、かつ終了していない場合、かつ成功ページ表示時ではない場合） -->
        <!-- WEB予約・電話予約の有効フラグで表示制御。片方無効ならもう片方が flex-1 で全幅。両方無効なら非表示 -->
        <div
            v-if="isTimeslotReservationForm && !isEnded && !showSuccess && !isLoading && !showReservationForm && (event.cta_web_button_enabled || event.cta_phone_button_enabled)"
            :class="[
                'event-show-fixed-cta fixed bottom-0 left-0 right-0 z-50 p-4',
                !event.cta_background_url && 'event-show-fixed-cta--pastel-fallback',
            ]"
            :style="event.cta_background_url
                ? { backgroundImage: `url(${event.cta_background_url})`, backgroundSize: '100% 100%', backgroundRepeat: 'no-repeat' }
                : undefined"
        >
            <div class="max-w-4xl md:max-w-xl mx-auto flex gap-3">
                <!-- ichinoya風フラットCTA（画像ボタンは廃止しテキストボタン化） -->
                <button
                    v-if="event.cta_web_button_enabled"
                    @click="showReservationForm = true"
                    :class="['lp-fixed-cta lp-fixed-cta--web flex-1', { 'lp-fixed-cta--long': isLongFixedCtaLabel }]"
                >
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    {{ fixedCtaWebLabel }}
                </button>
                <a
                    v-if="event.cta_phone_button_enabled"
                    :href="`tel:${shops && shops.length > 0 ? shops[0].phone : ''}`"
                    class="lp-fixed-cta lp-fixed-cta--tel flex-1"
                >
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    電話で予約
                </a>
            </div>
        </div>

        <!-- 予約フォームモーダル（PastelFestReserve と同系の rv-header / ステップ / rv-panel） -->
        <div
            v-if="showReservationForm && isTimeslotReservationForm && !isEnded && !showSuccess"
            class="event-show-reserve-backdrop fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-3"
            style="background-color: rgba(92, 74, 90, 0.45);"
            @click.self="closeForm"
        >
            <div
                class="event-show-reserve-modal lp-pastel-root lp-reserve-page flex flex-col w-full max-w-lg sm:max-w-xl md:max-w-2xl overflow-hidden border border-[var(--pink-pale)] shadow-2xl"
                style="border-radius: var(--radius-soft, 20px)"
                @click.stop
            >
                <header class="rv-header shrink-0">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="event-show-modal-heading">{{ event.title }}</p>
                            <p class="event-show-modal-kicker">WEB予約</p>
                        </div>
                        <button
                            type="button"
                            class="shrink-0 -mt-1 -mr-1 p-2 rounded-full transition-colors text-[var(--text-light)] hover:text-[var(--pink)] hover:bg-[var(--pink-mist)]"
                            aria-label="閉じる"
                            @click="closeForm"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </header>

                <div class="rv-main min-h-0 flex-1 overflow-y-auto">
                    <div class="rv-container">
                        <div class="rv-steps">
                            <div :class="step1Class">
                                <span class="rv-step-num">1</span>
                                <span class="rv-step-label">会場・日時</span>
                            </div>
                            <div class="rv-step-line" :class="{ done: line12Done }"></div>
                            <div :class="step2Class">
                                <span class="rv-step-num">2</span>
                                <span class="rv-step-label">お客様情報</span>
                            </div>
                            <div class="rv-step-line" :class="{ done: line23Done }"></div>
                            <div :class="step3Class">
                                <span class="rv-step-num">3</span>
                                <span class="rv-step-label">確認</span>
                            </div>
                        </div>

                        <div id="reserveForm" class="mt-4">
                            <div v-show="currentStep === 'form'" class="rv-panel">
                                <component
                                    :is="formComponent"
                                    :event="event"
                                    :shops="shops"
                                    :venues="venues"
                                    :timeslots="timeslots"
                                    :selected-timeslot="selectedTimeslot"
                                    :from-admin="fromAdmin"
                                    :embed-pastel-reserve="embedPastelReserveUi"
                                    @confirm="handleConfirm"
                                    @timeslot-selected="selectTimeslot"
                                />
                            </div>

                            <div v-if="currentStep === 'confirm' && confirmFormData" class="rv-panel">
                                <h2 class="rv-panel-title">ご予約内容の確認</h2>
                                <component
                                    :is="confirmComponent"
                                    :event="event"
                                    :form-data="confirmFormData"
                                    :venues="venues"
                                    :from-admin="fromAdmin"
                                    :embed-pastel-reserve="embedPastelReserveUi"
                                    @back="onConfirmBack"
                                />
                            </div>

                            <div v-if="currentStep === 'success' && successPayload">
                                <component
                                    :is="successComponent"
                                    :form-data="successPayload"
                                    :event="event"
                                    :venues="venues"
                                    omit-step-indicator
                                    @close="handleSuccessClose"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
            </div>
        </Transition>
    </div>
</template>

<script setup>
import { ref, computed, defineAsyncComponent, nextTick, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Slideshow from '@/Components/Slideshow.vue';
import '../../../lp_design/reserve.css';
import './event-show-pastel.css';
import './Lp/pastel-reserve-inertia.css';
import { isHakamaForm, isTimeslotReservationForm as isTimeslotReservationFormType } from '@/utils/formTypes';
import { backToReserveForm } from '@/utils/reserveConfirmBack';

const props = defineProps({
    event: Object,
    images: Array,
    slideshowPositions: {
        type: Object,
        default: () => ({}),
    },
    slideshows: {
        type: Object,
        default: () => ({}),
    },
    timeslots: Array,
    shops: Array,
    venues: Array,
    documents: Array,
    isEnded: Boolean,
    endDate: String,
    canReserve: Boolean,
    showSuccess: {
        type: Boolean,
        default: false,
    },
    successFormData: {
        type: Object,
        default: null,
    },
    ctaButtonPositions: {
        type: Array,
        default: () => [],
    },
    // ブランド（好一／平田）の表示用の値。正本は config/brands.php（App\Support\LpBrand）
    lpBrand: {
        type: Object,
        default: null,
    },
    // イベントごとの出し分け（予約ボタンの文言・画像を押したときの動き）。正本は config/lp_event_overrides.php
    lpOverrides: {
        type: Object,
        default: null,
    },
    // 予約完了の計測用データ（完了直後の1回だけサーバーから渡る。個人情報は含まない）
    reservationTracking: {
        type: Object,
        default: null,
    },
});

/** 振袖予約・袴予約（岡山・福井）＝タイムスロット型の公開フォーム */
const isTimeslotReservationForm = computed(() => isTimeslotReservationFormType(props.event?.form_type));

const embedPastelReserveUi = computed(() => isTimeslotReservationForm.value);

const selectedTimeslot = ref(null);
const showReservationForm = ref(false);

// 予約ボタンの文言（既定）。イベントごとに変えるときは config/lp_event_overrides.php
const INLINE_CTA_LABEL = '空き状況を確認して予約';
const FIXED_CTA_WEB_LABEL = '空きを見て予約';
const ctaInlineLabel = computed(() => props.lpOverrides?.ctaInlineLabel || INLINE_CTA_LABEL);
const fixedCtaWebLabel = computed(() => props.lpOverrides?.ctaFixedLabel || FIXED_CTA_WEB_LABEL);
// 長い文言（「空き状況を確認して予約」など）はスマホで2行に折れるので、文字を少し詰めて1行に収める
const isLongFixedCtaLabel = computed(() => fixedCtaWebLabel.value.length > 8);

// 画像を押したときの動き（{ type: 'reserve' } か { type: 'map_areas', areas: [...] }）。無ければ null
const imageActionOf = (item) => props.lpOverrides?.imageActions?.[String(item?.data?.id)] || null;
const openReservationFromImage = () => {
    if (!isTimeslotReservationForm.value || props.isEnded) return;
    showReservationForm.value = true;
};

const onConfirmBack = (field) => backToReserveForm(currentStep, field);
const currentStep = ref(props.showSuccess ? 'success' : 'form'); // 'form', 'confirm', 'success'
const confirmFormData = ref(props.successFormData || null);
const isLoading = ref(false);

const successPayload = computed(() => confirmFormData.value ?? props.successFormData ?? null);

const line12Done = computed(() => currentStep.value !== 'form' || !!selectedTimeslot.value);
const line23Done = computed(() => currentStep.value === 'confirm' || currentStep.value === 'success');

const step1Class = computed(() => {
    const base = 'rv-step';
    if (currentStep.value === 'form') return `${base} active`;
    return `${base} done`;
});

const step2Class = computed(() => {
    const base = 'rv-step';
    // 段階表示: 日時を選んでお客様情報が開いたらアクティブ化
    if (currentStep.value === 'form') {
        return selectedTimeslot.value ? `${base} pastel-secondary-active` : base;
    }
    return `${base} done`;
});

const step3Class = computed(() => {
    const base = 'rv-step';
    if (currentStep.value === 'confirm') return `${base} active`;
    if (currentStep.value === 'success') return `${base} done`;
    return base;
});

/** Google Maps Embed API キー（開催会場マップ用） */
const googleMapsEmbedApiKey = import.meta.env.VITE_GOOGLE_MAPS_EMBED_API_KEY || '';

/**
 * 会場住所から Google Maps Embed iframe の URL を生成
 * @param {string} address - 住所
 * @returns {string}
 */
function getVenueMapEmbedUrl(address) {
  if (!address || !googleMapsEmbedApiKey) return '';
  const q = encodeURIComponent(address);
  return `https://www.google.com/maps/embed/v1/place?key=${googleMapsEmbedApiKey}&q=${q}`;
}

/**
 * 会場の開催日リストを表示用にフォーマット
 * ルール: 月を大きく表示し「/」で区切り、2日連続は「〇, 〇」、3日以上連続は「〇 ~ 〇」、月をまたぐ場合は改行して月ごとに表示
 * 当日より前の日付は除外する（当日以降のみ表示）
 * @param {string[]} dateStrings - 'Y-m-d' 形式の日付配列
 * @returns {{ monthLabel: string, dayParts: string[] }[]}
 */
function formatVenueDates(dateStrings) {
  if (!dateStrings || dateStrings.length === 0) return [];
  const now = new Date();
  const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
  const sorted = [...dateStrings].sort().filter((d) => d >= todayStr);
  if (sorted.length === 0) return [];
  const byMonth = {};
  for (const d of sorted) {
    const [y, m] = d.split('-');
    const key = `${y}-${m}`;
    if (!byMonth[key]) byMonth[key] = [];
    byMonth[key].push(parseInt(d.split('-')[2], 10));
  }
  const monthOrder = Object.keys(byMonth).sort();
  return monthOrder.map((key) => {
    const [y, m] = key.split('-');
    const monthNum = parseInt(m, 10);
    const monthLabel = `${monthNum}月`;
    const days = byMonth[key].sort((a, b) => a - b);
    const ranges = [];
    let start = days[0];
    let end = days[0];
    for (let i = 1; i < days.length; i++) {
      if (days[i] === end + 1) {
        end = days[i];
      } else {
        ranges.push({ start, end });
        start = days[i];
        end = days[i];
      }
    }
    ranges.push({ start, end });
    const dayParts = ranges.map(({ start: s, end: e }) => {
      if (s === e) return String(s);
      if (e === s + 1) return `${s}, ${e}`;
      return `${s} ~ ${e}`;
    });
    return { monthLabel, dayParts };
  });
}

// 初回表示は即時（isLoading は false のまま）。ローディングは Inertia のページ遷移時のみ使用


// Inertia.jsのページ遷移時のローディング管理
router.on('start', () => {
    isLoading.value = true;
});

router.on('finish', async () => {
    // 少し遅延させてスムーズに表示
    setTimeout(async () => {
        await nextTick();
        isLoading.value = false;
    }, 300);
});

// URLパラメータからfrom_adminとtimeslot_idを取得
const urlParams = new URLSearchParams(window.location.search);
const fromAdmin = urlParams.get('from_admin') === '1';
const urlTimeslotId = urlParams.get('timeslot_id');

// 管理画面からのアクセスの場合、予約フォームを自動的に開く（成功ページ表示時は開かない）
if (fromAdmin && isTimeslotReservationForm.value && !props.isEnded && !props.showSuccess) {
    showReservationForm.value = true;
    
    // URLパラメータから予約枠を取得して選択
    if (urlTimeslotId && props.timeslots) {
        const timeslotFromUrl = props.timeslots.find(t => t.id == urlTimeslotId);
        if (timeslotFromUrl) {
            selectedTimeslot.value = timeslotFromUrl;
        }
    }
}

// 成功ページ表示時はモーダルを閉じる
if (props.showSuccess) {
    showReservationForm.value = false;
}

const formComponent = computed(() => {
    const formType = props.event.form_type;
    if (formType === 'reservation') {
        return defineAsyncComponent(() => import('./Forms/ReservationForm.vue'));
    } else if (isHakamaForm(formType)) {
        return defineAsyncComponent(() => import('./Forms/HakamaReservationForm.vue'));
    } else if (formType === 'document') {
        return defineAsyncComponent(() => import('./Forms/DocumentForm.vue'));
    } else if (formType === 'contact') {
        return defineAsyncComponent(() => import('./Forms/ContactForm.vue'));
    }
    return null;
});

const confirmComponent = computed(() => {
    const formType = props.event.form_type;
    if (formType === 'reservation' || isHakamaForm(formType)) {
        return defineAsyncComponent(() => import('./Forms/ConfirmReservation.vue'));
    } else if (formType === 'document') {
        return defineAsyncComponent(() => import('./Forms/ConfirmDocument.vue'));
    } else if (formType === 'contact') {
        return defineAsyncComponent(() => import('./Forms/ConfirmContact.vue'));
    }
    return null;
});

const successComponent = computed(() => {
    const formType = props.event.form_type;
    if (formType === 'reservation' || isHakamaForm(formType)) {
        return defineAsyncComponent(() => import('./Forms/SuccessReservation.vue'));
    } else if (formType === 'document') {
        return defineAsyncComponent(() => import('./Forms/SuccessDocument.vue'));
    } else if (formType === 'contact') {
        return defineAsyncComponent(() => import('./Forms/SuccessContact.vue'));
    }
    return null;
});

const selectTimeslot = (timeslot) => {
    selectedTimeslot.value = timeslot;
};

const formatDateTime = (datetime) => {
    const date = new Date(datetime);
    return date.toLocaleString('ja-JP', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getRemainingCapacity = (timeslot) => {
    // 残枠数の計算はサーバー側で行うため、ここでは簡易的に表示
    return timeslot.remaining_capacity || 0;
};

const handleConfirm = (formData) => {
    // from_adminフラグをformDataに追加
    confirmFormData.value = {
        ...formData,
        from_admin: fromAdmin,
    };
    currentStep.value = 'confirm';
};

const handleSuccessClose = () => {
    // 送信完了後、イベントページに戻る
    router.visit(route('event.show', props.event.slug));
};

const closeForm = () => {
    showReservationForm.value = false;
    selectedTimeslot.value = null;
    currentStep.value = 'form';
    confirmFormData.value = null;
};

// CTAボタンを表示するか（タイムスロット型予約かつ終了前かつ成功画面でない）
const showCtaButtons = computed(() => (
    isTimeslotReservationForm.value && !props.isEnded && !props.showSuccess
));

// 画像とスライドショーとCTAボタンを順序付けして配列化
const displayItems = computed(() => {
    const items = [];
    const positions = props.slideshowPositions || {};
    const slideshows = props.slideshows || {};
    const images = props.images || [];
    const ctaPositions = Array.isArray(props.ctaButtonPositions) ? props.ctaButtonPositions : [];
    const showCta = showCtaButtons.value;

    // 最初の画像の前にスライドショーがある場合（複数対応）
    if (positions['0'] && Array.isArray(positions['0'])) {
        positions['0']
            .sort((a, b) => a.sort_order - b.sort_order)
            .forEach((posData) => {
                if (slideshows[posData.slideshow_id]) {
                    items.push({
                        type: 'slideshow',
                        id: `slideshow-0-${posData.slideshow_id}`,
                        data: slideshows[posData.slideshow_id],
                    });
                }
            });
    }
    // 最初の画像の前にCTAボタン
    if (showCta && ctaPositions.includes(0)) {
        items.push({ type: 'cta_button', id: 'cta-0' });
    }

    // 画像とスライドショーを交互に配置
    images.forEach((image, index) => {
        // 画像を追加
        items.push({
            type: 'image',
            id: `image-${image.id}`,
            data: image,
            originalIndex: index,
        });

        // この画像の後にスライドショーがある場合（複数対応）
        const position = index + 1;
        if (positions[position.toString()] && Array.isArray(positions[position.toString()])) {
            positions[position.toString()]
                .sort((a, b) => a.sort_order - b.sort_order)
                .forEach((posData) => {
                    if (slideshows[posData.slideshow_id]) {
                        items.push({
                            type: 'slideshow',
                            id: `slideshow-${position}-${posData.slideshow_id}`,
                            data: slideshows[posData.slideshow_id],
                        });
                    }
                });
        }
        // この画像の後にCTAボタン
        if (showCta && ctaPositions.includes(position)) {
            items.push({ type: 'cta_button', id: `cta-${position}` });
        }
    });

    return items;
});

// 連続する画像を1グループにまとめる（カード化しても分割画像が泣き別れしないように）
// 背景色: 未設定・白（旧デフォルト保存値）は統一生成りトーンへフォールバック
const lpBackground = (color, fallback) => {
    if (!color) return fallback;
    const c = String(color).trim().toLowerCase();
    if (c === '#ffffff' || c === '#fff' || c === 'white' || c === 'rgb(255, 255, 255)') return fallback;
    return color;
};

// テーマカラー（管理画面で1色設定→CTA・ナビ・予約フォームに波及）
const themeVars = computed(() => {
    const c = props.event?.theme_color;
    if (!c) return {};
    return {
        '--lp-theme': c,
        '--lp-theme-dark': `color-mix(in srgb, ${c} 72%, #000)`,
        '--lp-theme-light': `color-mix(in srgb, ${c} 55%, #fff)`,
        // 予約フォーム（rv-*）が参照する既存変数も上書き
        '--pink': c,
        '--pink-soft': `color-mix(in srgb, ${c} 55%, #fff)`,
        '--pink-pale': `color-mix(in srgb, ${c} 16%, #fff)`,
        '--pink-mist': `color-mix(in srgb, ${c} 8%, #fff)`,
        '--blush': `color-mix(in srgb, ${c} 4%, #fff)`,
        '--shadow-soft': `0 4px 28px color-mix(in srgb, ${c} 12%, transparent)`,
        '--shadow-dreamy': `0 8px 40px color-mix(in srgb, ${c} 14%, transparent)`,
    };
});

// ヘッダーメニュー開閉
const menuOpen = ref(false);

// ヘッダー・メニューのブランド出し分け
// 対象店舗に福井店を含むイベントは京呉服平田（福井）、それ以外は京呉服好一（岡山）
const BRANDS = {
    kouichi: {
        name: '京呉服 好一',
        logo: '/storage/logo/logo_b.png',
        tel: '0862421529',
        catalogUrl: 'https://kyogofuku-kouichi.com/request',
        instagramUrl: 'https://www.instagram.com/kouichi_furisode/',
    },
    hirata: {
        name: '京呉服 平田',
        logo: '/storage/logo/logo_hirata_b.png',
        tel: '0776341529',
        catalogUrl: 'https://fukui.kyogofuku-hirata.jp/request',
        instagramUrl: 'https://www.instagram.com/kyogofuku_hirata/',
    },
};
const isFukuiEvent = computed(() => (props.shops || []).some((shop) => (shop?.name || '').includes('福井')));
// サーバーの lpBrand（config/brands.php）を優先し、無いときだけ従来の判定に戻す
const brand = computed(() => {
    const fallback = isFukuiEvent.value ? BRANDS.hirata : BRANDS.kouichi;
    if (!props.lpBrand) {
        return { ...fallback, lineUrl: 'https://lin.ee/R7RUNlX' };
    }
    return {
        ...fallback,
        ...Object.fromEntries(Object.entries(props.lpBrand).filter(([, v]) => v !== null && v !== '')),
    };
});

// 予約完了を GTM（dataLayer）に送る。サーバーが1回だけ渡すので再読み込みでは二重に数えない
const pushedReservationIds = new Set();
watch(
    () => props.reservationTracking,
    (tracking) => {
        if (typeof window === 'undefined' || !tracking || pushedReservationIds.has(tracking.reservation_id)) {
            return;
        }
        pushedReservationIds.add(tracking.reservation_id);
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ ...tracking });
    },
    { immediate: true },
);

// 予約フォーム表示中はメニューを閉じ、背面スクロールをロック
watch(() => showReservationForm.value, (open) => {
    if (open) menuOpen.value = false;
    document.body.style.overflow = open ? 'hidden' : '';
});
const openReservationFromMenu = () => {
    menuOpen.value = false;
    showReservationForm.value = true;
};

const groupedItems = computed(() => {
    const groups = [];
    for (const item of displayItems.value) {
        if (item.type === 'image') {
            const last = groups[groups.length - 1];
            const hasTopGap = item.data?.margin_top_px > 0;
            const prevHasBottomGap = last?.type === 'imageGroup'
                && last.items[last.items.length - 1]?.data?.margin_bottom_px > 0;
            // 余白設定(>0)はセクション区切りの意図なのでカードも分割する
            if (last && last.type === 'imageGroup' && !hasTopGap && !prevHasBottomGap) {
                last.items.push(item);
            } else {
                groups.push({ type: 'imageGroup', items: [item] });
            }
        } else {
            groups.push(item);
        }
    }
    return groups;
});

</script>

<style scoped>
/* 公開ページのコンテンツカラム（画像・スライドショー等のラッパー） */
.event-content-column {
    box-shadow: var(--shadow-soft, 0 4px 28px rgba(232, 114, 154, 0.1));
}

/* LP全体の星キラキラ（低頻度）・画像・スライドショーの上に表示 */
.lp-sparkle {
    position: fixed;
    inset: 0;
    z-index: 20;
    pointer-events: none;
    overflow: hidden;
}

.lp-sparkle__dot {
    position: absolute;
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.85);
    box-shadow: 0 0 6px 1px rgba(255, 255, 255, 0.6);
    animation: lp-twinkle 14s ease-in-out infinite;
}

/* 散らばり位置（%） */
.lp-sparkle__dot:nth-child(1) { left: 8%; top: 12%; animation-delay: 0s; }
.lp-sparkle__dot:nth-child(2) { left: 92%; top: 8%; animation-delay: 1.2s; }
.lp-sparkle__dot:nth-child(3) { left: 15%; top: 45%; animation-delay: 2.8s; }
.lp-sparkle__dot:nth-child(4) { left: 88%; top: 38%; animation-delay: 0.5s; }
.lp-sparkle__dot:nth-child(5) { left: 6%; top: 78%; animation-delay: 4s; }
.lp-sparkle__dot:nth-child(6) { left: 94%; top: 72%; animation-delay: 3.2s; }
.lp-sparkle__dot:nth-child(7) { left: 28%; top: 22%; animation-delay: 5.5s; }
.lp-sparkle__dot:nth-child(8) { left: 72%; top: 55%; animation-delay: 6.8s; }
.lp-sparkle__dot:nth-child(9) { left: 45%; top: 8%; animation-delay: 1.8s; }
.lp-sparkle__dot:nth-child(10) { left: 52%; top: 88%; animation-delay: 7.5s; }
.lp-sparkle__dot:nth-child(11) { left: 3%; top: 32%; animation-delay: 9s; }
.lp-sparkle__dot:nth-child(12) { left: 97%; top: 62%; animation-delay: 4.5s; }
.lp-sparkle__dot:nth-child(13) { left: 38%; top: 65%; animation-delay: 10.2s; }
.lp-sparkle__dot:nth-child(14) { left: 62%; top: 18%; animation-delay: 2.2s; }
.lp-sparkle__dot:nth-child(15) { left: 22%; top: 85%; animation-delay: 8.2s; }
.lp-sparkle__dot:nth-child(16) { left: 78%; top: 28%; animation-delay: 11s; }
.lp-sparkle__dot:nth-child(17) { left: 12%; top: 58%; animation-delay: 5s; }
.lp-sparkle__dot:nth-child(18) { left: 85%; top: 82%; animation-delay: 12.5s; }
.lp-sparkle__dot:nth-child(19) { left: 55%; top: 42%; animation-delay: 3.5s; }
.lp-sparkle__dot:nth-child(20) { left: 35%; top: 35%; animation-delay: 6.2s; }
.lp-sparkle__dot:nth-child(21) { left: 68%; top: 68%; animation-delay: 9.8s; }
.lp-sparkle__dot:nth-child(22) { left: 18%; top: 5%; animation-delay: 13s; }
.lp-sparkle__dot:nth-child(23) { left: 82%; top: 92%; animation-delay: 7s; }
.lp-sparkle__dot:nth-child(24) { left: 48%; top: 58%; animation-delay: 11.8s; }

@keyframes lp-twinkle {
    0% { opacity: 0; transform: scale(0.6); }
    2% { opacity: 0.9; transform: scale(1); }
    6% { opacity: 0.9; transform: scale(1); }
    18% { opacity: 0; transform: scale(0.75); }
    100% { opacity: 0; transform: scale(0.6); }
}

.cta-inline-container {
    max-width: 20rem;
    margin-left: auto;
    margin-right: auto;
}

.cta-inline-button {
    --cta-shadow-base: rgba(190, 18, 60, 0.35);
    --cta-shadow-float: rgba(190, 18, 60, 0.4);
    position: relative;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem 1.75rem;
    border-radius: 1.5rem;
    font-weight: 700;
    font-size: 1.25rem;
    color: #fff;
    border: none;
    cursor: pointer;
    overflow: hidden;
    transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.35s ease, filter 0.35s ease;
    background-size: 200% 200%;
    animation:
        cta-gradient-shift 8s ease infinite,
        cta-float 2.8s ease-in-out infinite;
}

.cta-inline-button:hover {
    transform: scale(1.06) translateY(-2px);
    filter: brightness(1.08);
    animation-play-state: paused;
}

.cta-inline-button:active {
    transform: scale(0.98) translateY(0);
}

/* CTA色プリセット（background / box-shadow を選択色に合わせ、アニメーション内の影は --cta-shadow-* で各色に合致） */
.cta-inline-button--red {
    --cta-shadow-base: rgba(190, 18, 60, 0.35);
    --cta-shadow-float: rgba(190, 18, 60, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #b91c3a 0%, #dc2626 35%, #e11d48 70%, #f472b6 100%);
}
.cta-inline-button--red:hover { box-shadow: 0 12px 28px -4px rgba(190, 18, 60, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--red:active { box-shadow: 0 2px 10px rgba(190, 18, 60, 0.3); }

.cta-inline-button--pink {
    --cta-shadow-base: rgba(190, 24, 93, 0.35);
    --cta-shadow-float: rgba(190, 24, 93, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #be185d 0%, #db2777 35%, #ec4899 70%, #f9a8d4 100%);
}
.cta-inline-button--pink:hover { box-shadow: 0 12px 28px -4px rgba(190, 24, 93, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--pink:active { box-shadow: 0 2px 10px rgba(190, 24, 93, 0.3); }

.cta-inline-button--rose {
    --cta-shadow-base: rgba(225, 29, 72, 0.35);
    --cta-shadow-float: rgba(225, 29, 72, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #e11d48 0%, #f43f5e 35%, #fb7185 70%, #fecdd3 100%);
}
.cta-inline-button--rose:hover { box-shadow: 0 12px 28px -4px rgba(225, 29, 72, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--rose:active { box-shadow: 0 2px 10px rgba(225, 29, 72, 0.3); }

.cta-inline-button--orange {
    --cta-shadow-base: rgba(234, 88, 12, 0.35);
    --cta-shadow-float: rgba(234, 88, 12, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #c2410c 0%, #ea580c 35%, #f97316 70%, #fdba74 100%);
}
.cta-inline-button--orange:hover { box-shadow: 0 12px 28px -4px rgba(234, 88, 12, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--orange:active { box-shadow: 0 2px 10px rgba(234, 88, 12, 0.3); }

.cta-inline-button--amber {
    --cta-shadow-base: rgba(217, 119, 6, 0.35);
    --cta-shadow-float: rgba(217, 119, 6, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #b45309 0%, #d97706 35%, #f59e0b 70%, #fcd34d 100%);
}
.cta-inline-button--amber:hover { box-shadow: 0 12px 28px -4px rgba(217, 119, 6, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--amber:active { box-shadow: 0 2px 10px rgba(217, 119, 6, 0.3); }

.cta-inline-button--purple {
    --cta-shadow-base: rgba(124, 58, 237, 0.35);
    --cta-shadow-float: rgba(124, 58, 237, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #6d28d9 0%, #7c3aed 35%, #8b5cf6 70%, #c4b5fd 100%);
}
.cta-inline-button--purple:hover { box-shadow: 0 12px 28px -4px rgba(124, 58, 237, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--purple:active { box-shadow: 0 2px 10px rgba(124, 58, 237, 0.3); }

.cta-inline-button--violet {
    --cta-shadow-base: rgba(139, 92, 246, 0.35);
    --cta-shadow-float: rgba(139, 92, 246, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #5b21b6 0%, #7c3aed 35%, #8b5cf6 70%, #a78bfa 100%);
}
.cta-inline-button--violet:hover { box-shadow: 0 12px 28px -4px rgba(139, 92, 246, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--violet:active { box-shadow: 0 2px 10px rgba(139, 92, 246, 0.3); }

.cta-inline-button--indigo {
    --cta-shadow-base: rgba(99, 102, 241, 0.35);
    --cta-shadow-float: rgba(99, 102, 241, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #4338ca 0%, #4f46e5 35%, #6366f1 70%, #a5b4fc 100%);
}
.cta-inline-button--indigo:hover { box-shadow: 0 12px 28px -4px rgba(99, 102, 241, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--indigo:active { box-shadow: 0 2px 10px rgba(99, 102, 241, 0.3); }

.cta-inline-button--blue {
    --cta-shadow-base: rgba(37, 99, 235, 0.35);
    --cta-shadow-float: rgba(37, 99, 235, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #1d4ed8 0%, #2563eb 35%, #3b82f6 70%, #93c5fd 100%);
}
.cta-inline-button--blue:hover { box-shadow: 0 12px 28px -4px rgba(37, 99, 235, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--blue:active { box-shadow: 0 2px 10px rgba(37, 99, 235, 0.3); }

.cta-inline-button--sky {
    --cta-shadow-base: rgba(14, 165, 233, 0.35);
    --cta-shadow-float: rgba(14, 165, 233, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #0369a1 0%, #0ea5e9 35%, #38bdf8 70%, #7dd3fc 100%);
}
.cta-inline-button--sky:hover { box-shadow: 0 12px 28px -4px rgba(14, 165, 233, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--sky:active { box-shadow: 0 2px 10px rgba(14, 165, 233, 0.3); }

.cta-inline-button--cyan {
    --cta-shadow-base: rgba(6, 182, 212, 0.35);
    --cta-shadow-float: rgba(6, 182, 212, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #0e7490 0%, #06b6d4 35%, #22d3ee 70%, #67e8f9 100%);
}
.cta-inline-button--cyan:hover { box-shadow: 0 12px 28px -4px rgba(6, 182, 212, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--cyan:active { box-shadow: 0 2px 10px rgba(6, 182, 212, 0.3); }

.cta-inline-button--teal {
    --cta-shadow-base: rgba(20, 184, 166, 0.35);
    --cta-shadow-float: rgba(20, 184, 166, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #0f766e 0%, #14b8a6 35%, #2dd4bf 70%, #5eead4 100%);
}
.cta-inline-button--teal:hover { box-shadow: 0 12px 28px -4px rgba(20, 184, 166, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--teal:active { box-shadow: 0 2px 10px rgba(20, 184, 166, 0.3); }

.cta-inline-button--green {
    --cta-shadow-base: rgba(22, 163, 74, 0.35);
    --cta-shadow-float: rgba(22, 163, 74, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #15803d 0%, #16a34a 35%, #22c55e 70%, #86efac 100%);
}
.cta-inline-button--green:hover { box-shadow: 0 12px 28px -4px rgba(22, 163, 74, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--green:active { box-shadow: 0 2px 10px rgba(22, 163, 74, 0.3); }

.cta-inline-button--emerald {
    --cta-shadow-base: rgba(16, 185, 129, 0.35);
    --cta-shadow-float: rgba(16, 185, 129, 0.4);
    box-shadow:
        0 4px 14px 0 var(--cta-shadow-base),
        0 0 0 1px rgba(255, 255, 255, 0.15) inset,
        0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    background: linear-gradient(145deg, #047857 0%, #10b981 35%, #34d399 70%, #6ee7b7 100%);
}
.cta-inline-button--emerald:hover { box-shadow: 0 12px 28px -4px rgba(16, 185, 129, 0.45), 0 0 0 1px rgba(255, 255, 255, 0.2) inset; }
.cta-inline-button--emerald:active { box-shadow: 0 2px 10px rgba(16, 185, 129, 0.3); }

.cta-inline-button__shine {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        115deg,
        transparent 30%,
        rgba(255, 255, 255, 0.25) 45%,
        rgba(255, 255, 255, 0.4) 50%,
        rgba(255, 255, 255, 0.25) 55%,
        transparent 70%
    );
    transform: translateX(-100%) skewX(-18deg);
    pointer-events: none;
    /* 約4秒周期でシャインが自動スウェップ（約0.7秒で通過） */
    animation: cta-shine-auto 4s ease-in-out infinite;
}

.cta-inline-button:hover .cta-inline-button__shine {
    /* ホバー時も同じスウェップを実行（1回だけ） */
    animation: cta-shine-hover 0.65s ease forwards;
}

@keyframes cta-shine-auto {
    0% { transform: translateX(-100%) skewX(-18deg); }
    17% { transform: translateX(100%) skewX(-18deg); }
    17.01% { transform: translateX(-100%) skewX(-18deg); }
    100% { transform: translateX(-100%) skewX(-18deg); }
}

@keyframes cta-shine-hover {
    0% { transform: translateX(-100%) skewX(-18deg); }
    100% { transform: translateX(100%) skewX(-18deg); }
}

.cta-inline-button__content {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.125rem;
}

.cta-inline-button__icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.25rem;
    height: 2.25rem;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.25);
    backdrop-filter: blur(4px);
    animation: cta-icon-float 2.2s ease-in-out infinite;
}

.cta-inline-button__icon svg {
    width: 1.25rem;
    height: 1.25rem;
}

.cta-inline-button__label {
    font-size: 1.25rem;
    letter-spacing: 0.05em;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.15);
    animation: cta-label-subtle 3s ease-in-out infinite;
}

.cta-inline-button__sub {
    font-size: 0.7rem;
    font-weight: 600;
    opacity: 0.95;
    letter-spacing: 0.08em;
    animation: cta-sub-subtle 3.2s ease-in-out infinite;
}

@keyframes cta-gradient-shift {
    0%, 100% { background-position: 0% 50%; }
    50% { background-position: 100% 50%; }
}

/* ボタン全体のゆるやかな浮き上がり＋影の呼吸（影色は各モディファイアの --cta-shadow-* を使用） */
@keyframes cta-float {
    0%, 100% {
        transform: translateY(0);
        box-shadow:
            0 4px 14px 0 var(--cta-shadow-base),
            0 0 0 1px rgba(255, 255, 255, 0.15) inset,
            0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    }
    50% {
        transform: translateY(-4px);
        box-shadow:
            0 10px 24px -2px var(--cta-shadow-float),
            0 0 0 1px rgba(255, 255, 255, 0.15) inset,
            0 1px 0 0 rgba(255, 255, 255, 0.2) inset;
    }
}

/* アイコンの軽い上下＋拡縮 */
@keyframes cta-icon-float {
    0%, 100% { transform: translateY(0) scale(1); }
    50% { transform: translateY(-2px) scale(1.08); }
}

/* ラベルのごくわずかな透明度の揺らぎ */
@keyframes cta-label-subtle {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.92; }
}

/* サブテキストのわずかな透明度の揺らぎ（位相をずらす） */
@keyframes cta-sub-subtle {
    0%, 100% { opacity: 0.95; }
    50% { opacity: 0.78; }
}

/* 画像を押したときの動き（config/lp_event_overrides.php のイベントだけ） */
.lp-img-action {
    position: relative;
}
.lp-img-action--reserve {
    cursor: pointer;
    -webkit-tap-highlight-color: transparent;
}
.lp-img-action--reserve:focus-visible {
    outline: 3px solid var(--lp-theme, #c0567a);
    outline-offset: -3px;
}
.lp-img-action__area {
    position: absolute;
    display: block;
    z-index: 2;
    border-radius: 10px;
    -webkit-tap-highlight-color: rgba(255, 255, 255, 0.25);
}
.lp-img-action__area:focus-visible {
    outline: 3px solid var(--lp-theme, #c0567a);
    outline-offset: 2px;
}

/* 固定バーの WEB 予約ボタン：長い文言のときは、電話ボタンより少し広くして文字を詰める（1行に収める） */
.lp-fixed-cta--long {
    flex: 1.35 1 0%;
    gap: 5px;
    font-size: clamp(12px, 3.5vw, 15px);
    letter-spacing: 0;
    white-space: nowrap;
}
.lp-fixed-cta--long svg {
    width: 16px;
    height: 16px;
    flex-shrink: 0;
}
</style>

