<template>
    <form
        novalidate
        @submit.prevent="submit"
        @focusin="onFocusIn"
        @focusout="onFocusOut"
        :class="[
            embedPastelReserve ? 'pastel-reserve-embed' : '',
            embedPastelReserve ? 'space-y-6' : 'space-y-6 sm:space-y-8',
        ]"
    >
        <!-- イベント情報（LP 予約ページでは非表示・reserve.html と二重にならないように） -->
        <div v-if="!embedPastelReserve" class="mb-6 sm:mb-8">
            <div class="bg-gradient-to-r from-pink-50 to-rose-50 rounded-xl sm:rounded-2xl p-4 sm:p-5 lg:p-6 mb-4 sm:mb-6 border border-pink-100">
                <h1 class="text-3xl font-bold mb-4 text-gray-800">{{ event.title }}</h1>
                <div v-if="event.description" class="text-gray-700 leading-relaxed" v-html="event.description"></div>
            </div>

            <!-- 開催会場 -->
            <div v-if="eventVenues && eventVenues.length > 0" class="mb-8">
                <h2 class="text-xl font-semibold mb-4 flex items-center text-gray-800">
                    <svg class="w-5 h-5 mr-2 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                    </svg>
                    開催会場
                </h2>
                <div class="space-y-6">
                    <div v-for="venue in eventVenues" :key="venue.id" class="bg-white border border-gray-200 rounded-xl shadow-md hover:shadow-lg transition-shadow duration-300 overflow-hidden">
                        <!-- 画像とテキストのグリッドレイアウト -->
                        <div class="md:flex">
                            <!-- テキスト情報（左側または上側） -->
                            <div class="flex-1 p-6">
                                <h3 class="font-bold text-xl text-gray-900 mb-3">{{ venue.name }}</h3>
                                
                                <div v-if="venue.description" class="text-sm text-gray-700 mb-4 leading-relaxed" v-html="venue.description"></div>
                                
                                <div class="space-y-3">
                                    <!-- 住所 -->
                                    <div v-if="venue.address" class="flex items-start space-x-3">
                                        <div class="flex-shrink-0 mt-0.5">
                                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                        </div>
                                        <p class="text-sm text-gray-700 flex-1">{{ venue.address }}</p>
                                    </div>
                                    
                                    <!-- 電話番号 -->
                                    <div v-if="venue.phone" class="flex items-center space-x-3">
                                        <div class="flex-shrink-0">
                                            <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                            </svg>
                                        </div>
                                        <a :href="`tel:${venue.phone}`" class="text-sm text-indigo-600 hover:text-indigo-800 font-medium">
                                            {{ venue.phone }}
                                        </a>
                                    </div>

                                    <!-- 開催日時（目立つ表示） -->
                                    <div v-if="venue.dates && venue.dates.length > 0" class="mt-4 pt-4 border-t border-rose-100">
                                        <div class="flex items-start gap-3 rounded-lg bg-rose-50/80 px-4 py-3">
                                            <div class="flex-shrink-0 mt-0.5">
                                                <svg class="w-5 h-5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                </svg>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-xs font-bold text-rose-600 uppercase tracking-wider mb-2">開催日</p>
                                                <div class="space-y-2">
                                                    <div
                                                        v-for="(block, blockIdx) in formatVenueDates(venue.dates)"
                                                        :key="blockIdx"
                                                        class="flex flex-wrap items-baseline gap-x-1.5"
                                                    >
                                                        <span class="text-2xl font-bold tabular-nums text-rose-700 tracking-tight">{{ block.monthLabel }}</span>
                                                        <span class="text-rose-400 font-medium select-none text-lg">/</span>
                                                        <span class="text-base font-semibold tabular-nums text-gray-800">{{ block.dayParts.join(', ') }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- 画像（右側または下側） -->
                            <div v-if="venue.image_url" class="md:w-1/2 lg:w-2/5 flex-shrink-0">
                                <img
                                    :src="venue.image_url"
                                    :alt="venue.name"
                                    class="w-full h-full object-cover"
                                />
                            </div>
                        </div>
                        <!-- Googleマップ（住所とAPIキーがある場合のみ） -->
                        <div v-if="venue.address && googleMapsEmbedApiKey" class="border-t border-gray-100">
                            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider px-6 pt-4 pb-2">地図</p>
                            <div class="w-full aspect-video max-h-64 px-6 pb-4">
                                <iframe
                                    :src="getVenueMapEmbedUrl(venue.address)"
                                    width="100%"
                                    height="100%"
                                    style="border:0"
                                    referrerpolicy="no-referrer-when-downgrade"
                                    allowfullscreen
                                    loading="lazy"
                                    class="rounded-lg"
                                    title="会場の地図"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- 会場選択 -->
        <div v-if="eventVenues && eventVenues.length > 0" class="mb-8">
            <h2 class="text-xl font-semibold mb-4 flex items-center text-gray-800">
                <svg class="w-5 h-5 mr-2 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                ご来店会場 <span class="text-red-500 ml-1">*</span>
            </h2>
            <!-- 会場ごとの空き具合（〇 空きあり／△ 残りわずか／× 満席）。押すと会場を選ぶ -->
            <div class="rv-venue-options" role="radiogroup" aria-label="ご来店会場">
                <button
                    v-for="venue in eventVenues"
                    :key="venue.id"
                    type="button"
                    role="radio"
                    :aria-checked="form.venue_id == venue.id ? 'true' : 'false'"
                    :class="[
                        'rv-venue-option',
                        `rv-venue-option--${venueAvailability(venue.id).status}`,
                        form.venue_id == venue.id ? 'is-selected' : '',
                    ]"
                    @click="selectVenue(venue)"
                >
                    <span class="rv-venue-option__main">
                        <span class="rv-venue-option__name">{{ venue.name }}</span>
                        <span v-if="venueDateLabel(venue)" class="rv-venue-option__dates">{{ venueDateLabel(venue) }}</span>
                    </span>
                    <span class="rv-venue-option__status">
                        <span class="rv-venue-option__mark" aria-hidden="true">{{ AVAILABILITY_LABELS[venueAvailability(venue.id).status].mark }}</span>
                        <span class="rv-venue-option__label">{{ AVAILABILITY_LABELS[venueAvailability(venue.id).status].label }}</span>
                    </span>
                </button>
            </div>
            <p class="rv-venue-legend">〇 空きあり　△ 残りわずか　× 満席</p>
        </div>

        <!-- 予約可能な日時 -->
        <div class="mb-8">
            <h2 class="text-xl font-semibold mb-4 flex items-center text-gray-800">
                <svg class="w-5 h-5 mr-2 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                予約可能な日時
            </h2>
            <p v-if="!form.venue_id" class="rv-guide-text">{{ GUIDE_TEXTS.chooseVenue }}</p>
            <div v-else-if="filteredTimeslots && filteredTimeslots.length === 0" class="mb-4 p-4 bg-gray-50 border-l-4 border-gray-400 rounded-lg">
                <p class="text-gray-600">選択された会場には開催日時がありません。</p>
            </div>
            <div v-else-if="filteredTimeslots && filteredTimeslots.length > 0">
                <p v-if="!internalSelectedTimeslot" class="rv-guide-text">{{ GUIDE_TEXTS.chooseTimeslot }}</p>
                <div class="space-y-8">
                    <div
                        v-for="date in sortedGroupedTimeslotDates"
                        :key="date"
                        class="border-b border-gray-200 pb-8 last:border-b-0 last:pb-0"
                    >
                        <h3 class="text-lg font-semibold mb-4 text-gray-800 flex items-center">
                            <svg class="w-5 h-5 mr-2 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            {{ formatDateJaWithWeekday(date) }}
                        </h3>
                        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
                                <button
                                    type="button"
                                    v-for="timeslot in groupedTimeslots[date]"
                                    :key="timeslot.id"
                                    :disabled="getRemainingCapacity(timeslot) === 0"
                                    @click="getRemainingCapacity(timeslot) > 0 && selectTimeslot(timeslot)"
                                    :class="[
                                        'p-4 rounded-xl border-2 transition-all duration-200 text-left',
                                        getRemainingCapacity(timeslot) === 0
                                            ? 'border-gray-200 bg-gray-100 text-gray-400 cursor-not-allowed opacity-75'
                                            : [
                                                'transform hover:scale-105 hover:shadow-md',
                                                internalSelectedTimeslot?.id === timeslot.id
                                                    ? 'border-pink-500 bg-gradient-to-br from-pink-50 to-rose-50 shadow-md ring-2 ring-pink-200'
                                                    : 'border-gray-200 hover:border-pink-300 bg-white hover:bg-pink-50'
                                            ]
                                    ]"
                                >
                                <!-- バッジ（受付終了 / 残りわずか / ねらい目） -->
                                <div v-if="getRemainingCapacity(timeslot) === 0 || getTimeslotBadge(timeslot)" class="mb-2 flex flex-wrap gap-1">
                                    <span
                                        v-if="getRemainingCapacity(timeslot) === 0"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold shadow-sm bg-gradient-to-r from-gray-400 to-gray-500 text-white ring-1 ring-gray-400/50"
                                    >
                                        <span class="mr-1">🔒</span>受付終了
                                    </span>
                                    <span
                                        v-else-if="getTimeslotBadge(timeslot) === 'nokori_wazuka'"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold shadow-sm bg-gradient-to-r from-rose-400 to-pink-500 text-white ring-1 ring-rose-300/50"
                                    >
                                        <span class="mr-1">✨</span>残りわずか
                                    </span>
                                    <span
                                        v-else-if="getTimeslotBadge(timeslot) === 'nerai_me'"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold shadow-sm bg-gradient-to-r from-amber-300 to-yellow-400 text-amber-900 ring-1 ring-amber-400/50"
                                    >
                                        <span class="mr-1">★</span>ねらい目
                                    </span>
                                </div>
                                <p class="font-bold text-base mb-1" :class="getRemainingCapacity(timeslot) === 0 ? 'text-gray-500' : 'text-gray-800'">{{ formatTime(timeslot.start_at) }}</p>
                                <p class="text-xs flex items-center" :class="getRemainingCapacity(timeslot) === 0 ? 'text-gray-400' : 'text-gray-600'">
                                    <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                    </svg>
                                    <template v-if="getRemainingCapacity(timeslot) === 0">満枠</template>
                                    <template v-else>残り{{ getRemainingCapacity(timeslot) }}枠</template>
                                </p>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 空きが少ない・満席の会場では電話を目立たせる -->
            <div
                v-if="form.venue_id && selectedVenuePhone && ['few', 'full'].includes(selectedVenueAvailability.status)"
                :class="['rv-phone-callout', `rv-phone-callout--${selectedVenueAvailability.status}`]"
            >
                <p class="rv-phone-callout__lead">
                    {{ selectedVenueAvailability.status === 'full' ? GUIDE_TEXTS.phoneLeadFull : GUIDE_TEXTS.phoneLeadFew }}
                </p>
                <a :href="`tel:${selectedVenuePhone.replace(/[^0-9+]/g, '')}`" class="rv-phone-callout__button">
                    <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    <span class="rv-phone-callout__button-text">
                        <span class="rv-phone-callout__button-label">お電話でご予約</span>
                        <span class="rv-phone-callout__button-number">{{ selectedVenuePhone }}</span>
                    </span>
                </a>
            </div>

            <!-- 日程が合わない方 → 通常フェアなど（イベントの管理画面で URL を入れたときだけ出す） -->
            <p v-if="scheduleMismatchUrl" class="rv-schedule-mismatch">
                <a :href="scheduleMismatchUrl" target="_blank" rel="noopener">日程が合わない方はこちら</a>
            </p>
        </div>

        <!-- 段階表示: LPモーダルでは日時選択後にお客様情報を開く（v-showで入力値は保持） -->
        <div
            v-show="!embedPastelReserve || internalSelectedTimeslot"
            ref="customerInfoSection"
            class="rv-customer-info"
            :class="[
                'rv-reveal',
                embedPastelReserve
                    ? 'pastel-customer-flat space-y-4 sm:space-y-6'
                    : 'bg-white rounded-xl sm:rounded-2xl p-4 sm:p-5 lg:p-6 border border-gray-200 shadow-sm space-y-4 sm:space-y-6',
            ]"
        >
            <h3 class="text-lg sm:text-xl font-semibold mb-4 sm:mb-6 text-gray-800 flex items-center border-b border-gray-200 pb-3 sm:pb-4">
                <svg class="w-6 h-6 mr-2 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                </svg>
                お客様情報
            </h3>
            
            <div v-if="internalSelectedTimeslot" class="ux-selected-card" data-ux="selected-card">
                <div class="ux-selected-card__body">
                    <p class="ux-selected-card__label">ご予約の日時</p>
                    <p class="ux-selected-card__date">{{ formatDateTime(internalSelectedTimeslot.start_at) }}</p>
                    <p v-if="selectedVenue" class="ux-selected-card__venue">{{ selectedVenue.name }}</p>
                </div>
                <button type="button" class="ux-selected-card__change" @click="changeTimeslot">変更</button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div data-field="name">
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        お名前 <span class="text-red-500 ml-1">*</span>
                    </label>
                    <input
                        v-model="form.name"
                        type="text"
                        autocomplete="name"
                        enterkeyhint="next"
                        @blur="touch('name')"
                        :class="fieldClass('name')"
                        required
                        class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                        placeholder="山田 花子"
                    />
                    <p v-if="fieldError('name')" class="ux-field-error">{{ fieldError('name') }}</p>
                </div>

                <div data-field="furigana">
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z" />
                        </svg>
                        フリガナ <span class="text-red-500 ml-1">*</span>
                    </label>
                    <input
                        v-model="form.furigana"
                        type="text"
                        enterkeyhint="next"
                        @blur="touch('furigana')"
                        :class="fieldClass('furigana')"
                        required
                        class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                        placeholder="ヤマダ ハナコ"
                    />
                <p v-if="fieldError('furigana')" class="ux-field-error">{{ fieldError('furigana') }}</p>
                </div>
            </div>

            <div data-field="email">
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                    </svg>
                    メールアドレス <span class="text-red-500 ml-1">*</span>
                </label>
                <input
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    inputmode="email"
                    enterkeyhint="next"
                    @blur="touch('email')"
                    :class="fieldClass('email')"
                    required
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    placeholder="example@email.com"
                />
                <p v-if="fieldError('email')" class="ux-field-error">{{ fieldError('email') }}</p>
            </div>

            <div data-field="phone">
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                    </svg>
                    電話番号 <span class="text-red-500 ml-1">*</span>
                </label>
                <input
                    v-model="form.phone"
                    type="tel"
                    autocomplete="tel"
                    inputmode="tel"
                    enterkeyhint="next"
                    @blur="touch('phone')"
                    :class="fieldClass('phone')"
                    required
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    placeholder="090-1234-5678"
                />
                <p v-if="fieldError('phone')" class="ux-field-error">{{ fieldError('phone') }}</p>
            </div>

            <div data-field="has_visited_before">
                <label class="block text-sm font-semibold text-gray-700 mb-3">過去当店のご来店はありますか</label>
                <div class="flex space-x-6">
                    <label class="flex items-center cursor-pointer group">
                        <input
                            v-model="form.has_visited_before"
                            type="radio"
                            :value="false"
                            class="w-5 h-5 rounded-full border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-2 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">なし</span>
                    </label>
                    <label class="flex items-center cursor-pointer group">
                        <input
                            v-model="form.has_visited_before"
                            type="radio"
                            :value="true"
                            class="w-5 h-5 rounded-full border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-2 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">あり</span>
                    </label>
                </div>
            </div>

            <div data-field="postal_code">
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    郵便番号 <span class="text-red-500 ml-1">*</span>
                </label>
                <input
                    v-model="form.postal_code"
                    type="text"
                    autocomplete="postal-code"
                    inputmode="numeric"
                    enterkeyhint="next"
                    @input="onPostalInput"
                    :class="fieldClass('postal_code')"
                    required
                    placeholder="例: 700-0012"
                    @blur="touch('postal_code'); searchAddress()"
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                />
                <p v-if="fieldError('postal_code')" class="ux-field-error">{{ fieldError('postal_code') }}</p>
                <p v-if="addressFilled" class="ux-field-ok">住所を入れました。番地・建物名を足してください</p>
                <p class="mt-1 text-xs text-gray-500">郵便番号を入力すると住所が自動で入力されます</p>
            </div>

            <div data-field="address">
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    住所 <span class="text-red-500 ml-1">*</span>
                </label>
                <input
                    v-model="form.address"
                    type="text"
                    autocomplete="street-address"
                    enterkeyhint="next"
                    @blur="touch('address')"
                    :class="fieldClass('address')"
                    required
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    placeholder="岡山県岡山市北区〇〇町1-2-3"
                />
                <p v-if="fieldError('address')" class="ux-field-error">{{ fieldError('address') }}</p>
                <p class="mt-1.5 flex items-center gap-1.5 rounded-md bg-amber-50 px-2.5 py-1.5 text-sm font-medium text-amber-800 border border-amber-300">
                    <svg class="w-4 h-4 flex-shrink-0 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    番地・建物名までご入力ください
                </p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div data-field="birth_date">
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        生年月日 <span class="text-red-500 ml-1">*</span>
                    </label>
                    <div class="ux-birth" role="group" aria-label="生年月日">
                        <select v-model="birthYear" autocomplete="bday-year" aria-label="年" :class="['ux-birth__year', fieldClass('birth_date')]" @blur="birthYear && birthMonth && birthDay && touch('birth_date')">
                            <option value="">年</option>
                            <option v-for="o in BIRTH_YEAR_OPTIONS" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <select v-model="birthMonth" autocomplete="bday-month" aria-label="月" :class="['ux-birth__month', fieldClass('birth_date')]">
                            <option value="">月</option>
                            <option v-for="m in 12" :key="m" :value="String(m)">{{ m }}月</option>
                        </select>
                        <select v-model="birthDay" autocomplete="bday-day" aria-label="日" :class="['ux-birth__day', fieldClass('birth_date')]">
                            <option value="">日</option>
                            <option v-for="d in birthDayCount" :key="d" :value="String(d)">{{ d }}日</option>
                        </select>
                    </div>
                <p v-if="fieldError('birth_date')" class="ux-field-error">{{ fieldError('birth_date') }}</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                        成人式予定年月
                    </label>
                    <input
                        v-model="form.seijin_year"
                        type="text"
                        class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                        placeholder="例: 2021年度"
                    />
                </div>
            </div>

            <div v-if="false" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                        </svg>
                        学校名
                    </label>
                    <input
                        v-model="form.school_name"
                        type="text"
                        class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    />
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                        <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                        </svg>
                        担当者指名
                    </label>
                    <input
                        v-model="form.staff_name"
                        type="text"
                        class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                        placeholder="担当者名"
                    />
                </div>
            </div>

            <details class="ux-optional" data-ux="optional" data-field="optional">
                <summary class="ux-optional__summary">
                    <span>任意の項目（来店のきっかけ・ご希望のプランなど）</span>
                    <span class="ux-optional__hint">入力しなくてもご予約いただけます</span>
                </summary>
                <div class="ux-optional__body space-y-6">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-3 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                    来店動機
                </label>
                <div class="space-y-3">
                    <label
                        v-for="reason in visitReasonOptions"
                        :key="reason.value"
                        class="flex items-center p-3 rounded-lg border-2 border-gray-200 hover:border-pink-300 hover:bg-pink-50 transition-all duration-200 cursor-pointer group"
                    >
                        <input
                            type="checkbox"
                            :value="reason.value"
                            v-model="form.visit_reasons"
                            class="w-5 h-5 rounded border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-3 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">{{ reason.label }}</span>
                    </label>
                    <div v-if="form.visit_reasons && form.visit_reasons.includes('その他')" class="ml-8 mt-3">
                        <input
                            v-model="form.visit_reason_other"
                            type="text"
                            placeholder="その他の内容を入力してください"
                            class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                        />
                    </div>
                </div>
            </div>

            <div v-if="false">
                <label class="block text-sm font-semibold text-gray-700 mb-3 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    駐車場利用
                </label>
                <div class="flex space-x-6">
                    <label class="flex items-center cursor-pointer group">
                        <input
                            v-model="form.parking_usage"
                            type="radio"
                            value="なし"
                            class="w-5 h-5 rounded-full border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-2 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">なし</span>
                    </label>
                    <label class="flex items-center cursor-pointer group">
                        <input
                            v-model="form.parking_usage"
                            type="radio"
                            value="あり"
                            class="w-5 h-5 rounded-full border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-2 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">あり</span>
                    </label>
                </div>
            </div>

            <div v-if="false && form.parking_usage === 'あり'">
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                    </svg>
                    駐車台数
                </label>
                <input
                    v-model="form.parking_car_count"
                    type="number"
                    min="1"
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    placeholder="1"
                />
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-3 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    検討中のプラン
                </label>
                <div class="space-y-3">
                    <label
                        v-for="plan in availablePlans"
                        :key="plan"
                        class="flex items-center p-3 rounded-lg border-2 border-gray-200 hover:border-pink-300 hover:bg-pink-50 transition-all duration-200 cursor-pointer group"
                    >
                        <input
                            type="checkbox"
                            :value="plan"
                            v-model="form.considering_plans"
                            class="w-5 h-5 rounded border-2 border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200"
                        />
                        <span class="ml-3 text-sm text-gray-700 font-medium group-hover:text-pink-600 transition-colors">{{ plan }}</span>
                    </label>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    ご紹介者様お名前
                </label>
                <input
                    v-model="form.referred_by_name"
                    type="text"
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4"
                    placeholder="紹介者様のお名前"
                />
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2 flex items-center">
                    <svg class="w-4 h-4 mr-1 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                    </svg>
                    お問い合わせ内容
                </label>
                <textarea
                    v-model="form.inquiry_message"
                    rows="4"
                    class="w-full rounded-lg border-2 border-gray-300 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200 transition-all duration-200 py-3 px-4 resize-none"
                    placeholder="お問い合わせ内容をご記入ください"
                ></textarea>
            </div>

                </div>
            </details>

            <div class="pt-6 border-t border-gray-200" data-field="privacy_agreed">
                <label :class="['flex items-start cursor-pointer ux-privacy', privacyError ? 'ux-privacy--error' : '']" tabindex="-1">
                    <input
                        v-model="form.privacy_agreed"
                        type="checkbox"
                        class="mt-1 rounded border-gray-300 text-pink-600 shadow-sm focus:border-pink-500 focus:ring-2 focus:ring-pink-200"
                        @change="touch('privacy_agreed')"
                    />
                    <span class="ml-2 text-sm text-gray-700">個人情報の取り扱いに同意する</span>
                </label>
                <p v-if="privacyError" class="ux-field-error">確認へ進むには、同意にチェックを入れてください</p>
            </div>

            <!-- 確認ボタン：LP の予約モーダルでは画面下に固定（スマホで文字を入力中は隠す） -->
            <div :class="['pt-6', embedPastelReserve ? 'ux-submit-bar' : '', embedPastelReserve && keyboardOpen ? 'is-keyboard-open' : '']" data-ux="submit-bar">
                <button
                    type="submit"
                    :disabled="!internalSelectedTimeslot || processing"
                    :class="['w-full bg-gradient-to-r from-pink-600 to-rose-600 text-white py-4 px-6 rounded-xl font-semibold text-lg shadow-lg hover:shadow-xl hover:from-pink-700 hover:to-rose-700 transition-all duration-200 disabled:bg-gray-400 disabled:cursor-not-allowed disabled:shadow-none flex items-center justify-center', remainingRequired > 0 ? 'is-incomplete' : 'is-ready']"
                >
                    {{ submitLabel }}
                </button>
            </div>
        </div>
    </form>
</template>

<script setup>
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { formatDateJaWithWeekday } from '@/utils/dateFormat';

const props = defineProps({
    event: Object,
    shops: Array,
    venues: Array,
    timeslots: Array,
    selectedTimeslot: Object,
    fromAdmin: {
        type: Boolean,
        default: false,
    },
    /** Event/Lp/PastelFestReserve 用（reserve.html デザインに合わせる） */
    embedPastelReserve: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['submitted', 'timeslot-selected', 'confirm']);

const internalSelectedTimeslot = ref(props.selectedTimeslot || null);
const customerInfoSection = ref(null);

// URLパラメータから予約枠を取得して自動選択（timeslot_idのみ）
const urlParams = new URLSearchParams(window.location.search);
if (props.timeslots && props.timeslots.length > 0) {
    const urlTimeslotId = urlParams.get('timeslot_id');
    
    if (urlTimeslotId) {
        // timeslot_idが指定されている場合、そのIDで直接検索
        const matchingTimeslot = props.timeslots.find(t => t.id == urlTimeslotId);
        if (matchingTimeslot) {
            internalSelectedTimeslot.value = matchingTimeslot;
        }
    }
}

// 会場を取得（コントローラーでソート済みの venues を優先＝予約枠の最終日が直近の順）
const eventVenues = computed(() => {
    if (props.venues && props.venues.length > 0) {
        return props.venues;
    }
    if (props.event?.venues && props.event.venues.length > 0) {
        return props.event.venues;
    }
    return [];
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
 */
function formatVenueDates(dateStrings) {
    if (!dateStrings || dateStrings.length === 0) return [];
    const sorted = [...dateStrings].sort();
    const byMonth = {};
    for (const d of sorted) {
        const [y, m] = d.split('-');
        const key = `${y}-${m}`;
        if (!byMonth[key]) byMonth[key] = [];
        byMonth[key].push(parseInt(d.split('-')[2], 10));
    }
    const monthOrder = Object.keys(byMonth).sort();
    return monthOrder.map((key) => {
        const [, m] = key.split('-');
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

// 選択された会場でフィルタリングされた予約枠
const filteredTimeslots = computed(() => {
    if (!props.timeslots || props.timeslots.length === 0) return [];
    if (!form.venue_id) return [];
    
    return props.timeslots.filter(timeslot => {
        // venue_idがnullの場合は、すべての会場で利用可能とみなす（後方互換性のため）
        // venue_idが設定されている場合は、選択された会場と一致するもののみ
        return !timeslot.venue_id || timeslot.venue_id == form.venue_id;
    });
});

// 予約枠を日付ごとにグループ化（日付昇順）
const groupedTimeslots = computed(() => {
    if (!filteredTimeslots.value || filteredTimeslots.value.length === 0) return {};
    const sorted = [...filteredTimeslots.value].sort(
        (a, b) => new Date(a.start_at) - new Date(b.start_at)
    );
    const groups = {};
    sorted.forEach(timeslot => {
        const date = new Date(timeslot.start_at);
        const dateKey = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        if (!groups[dateKey]) {
            groups[dateKey] = [];
        }
        groups[dateKey].push(timeslot);
    });
    // 各日付の枠を時間順にソート
    Object.keys(groups).forEach(dateKey => {
        groups[dateKey].sort((a, b) => new Date(a.start_at) - new Date(b.start_at));
    });
    return groups;
});

// 日付キーを昇順で並べた配列（表示順のため）
const sortedGroupedTimeslotDates = computed(() => {
    return Object.keys(groupedTimeslots.value).sort();
});

const selectTimeslot = async (timeslot) => {
    internalSelectedTimeslot.value = timeslot;
    emit('timeslot-selected', timeslot);
    
    // お客様情報セクションまでスクロール
    await nextTick();
    if (customerInfoSection.value) {
        customerInfoSection.value.scrollIntoView({ 
            behavior: 'smooth', 
            block: 'start' 
        });
    }
};

const formatTime = (datetime) => {
    const date = new Date(datetime);
    return date.toLocaleTimeString('ja-JP', {
        hour: '2-digit',
        minute: '2-digit',
    });
};

const getRemainingCapacity = (timeslot) => {
    return timeslot.remaining_capacity ?? 0;
};

/** 残りわずか: 残り1〜2枠 */
const isNokoriWazuka = (timeslot) => {
    const remaining = getRemainingCapacity(timeslot);
    return remaining >= 1 && remaining <= 2;
};

/** ねらい目: 残り3枠以上 かつ 予約率40%以上70%未満 */
const isNeraiMe = (timeslot) => {
    const remaining = getRemainingCapacity(timeslot);
    const capacity = timeslot.capacity ?? 0;
    if (remaining < 3 || capacity <= 0) return false;
    const reserved = capacity - remaining;
    const rate = reserved / capacity;
    return rate >= 0.4 && rate < 0.7;
};

/** 表示するバッジ種別（残りわずか優先） */
const getTimeslotBadge = (timeslot) => {
    if (isNokoriWazuka(timeslot)) return 'nokori_wazuka';
    if (isNeraiMe(timeslot)) return 'nerai_me';
    return null;
};

/**
 * 予約フォームの案内文（文言は仮置き。ここを変えれば両 LP に効く）
 * ボタンに見えないよう、枠や警告アイコンを付けずに文字だけで出す
 */
const GUIDE_TEXTS = {
    chooseVenue: '上の会場からお選びください。',
    chooseTimeslot: 'ご希望の時間をお選びください。',
    phoneLeadFew: '残りわずかです。お電話でもご予約いただけます。',
    phoneLeadFull: 'この会場のWEB予約は満席です。空き状況はお電話でお問い合わせください。',
};

/** 会場の空き具合の表示（〇△×） */
const AVAILABILITY_LABELS = {
    available: { mark: '〇', label: '空きあり' },
    few: { mark: '△', label: '残りわずか' },
    full: { mark: '×', label: '満席' },
};

/**
 * 「残りわずか」とみなす目安：残りの枠の合計がこの数以下、または定員の合計に対する残りの割合がこの値以下
 * （枠の定員は 2 前後のことが多いので、件数と割合の両方で見る）
 */
const FEW_REMAINING_MAX = 3;
const FEW_REMAINING_RATIO = 0.3;

/** 会場ごとの残り枠（公開中・今日以降の枠だけがサーバーから来る） */
const venueAvailabilityMap = computed(() => {
    const map = {};
    const timeslots = props.timeslots || [];
    for (const venue of eventVenues.value) {
        let remaining = 0;
        let capacity = 0;
        for (const t of timeslots) {
            // venue_id が無い枠は全会場で使える（filteredTimeslots と同じ扱い）
            if (t.venue_id && t.venue_id != venue.id) continue;
            remaining += getRemainingCapacity(t);
            capacity += Math.max(0, t.capacity ?? 0);
        }
        let status = 'available';
        if (remaining <= 0) {
            status = 'full';
        } else if (remaining <= FEW_REMAINING_MAX || (capacity > 0 && remaining / capacity <= FEW_REMAINING_RATIO)) {
            status = 'few';
        }
        map[venue.id] = { status, remaining, capacity };
    }
    return map;
});

const venueAvailability = (venueId) => venueAvailabilityMap.value[venueId] || { status: 'full', remaining: 0, capacity: 0 };

const selectedVenue = computed(() => eventVenues.value.find(v => v.id == form.venue_id) || null);

const selectedVenueAvailability = computed(() => venueAvailability(form.venue_id));

/** 電話の案内先：会場の電話番号 → なければイベントの最初の店舗 */
const selectedVenuePhone = computed(() => {
    return selectedVenue.value?.phone || props.shops?.[0]?.phone || '';
});

/** 「日程が合わない方はこちら」の行き先（管理画面のイベント設定。空なら出さない） */
const scheduleMismatchUrl = computed(() => {
    const url = (props.event?.schedule_mismatch_url || '').trim();
    return /^https?:\/\//i.test(url) ? url : '';
});

/** 会場の選択肢に添える開催日（例「12/19・20」「12/26〜28」） */
const venueDateLabel = (venue) => {
    return formatVenueDates(venue.dates)
        .map(block => `${block.monthLabel.replace('月', '/')}${block.dayParts.join('・').replace(/, /g, '・').replace(/ ~ /g, '〜')}`)
        .join(' / ');
};

const selectVenue = (venue) => {
    form.venue_id = venue.id;
};

// URLパラメータからフォームの初期値を取得
const getUrlParam = (key, defaultValue = '') => {
    return urlParams.has(key) ? urlParams.get(key) : defaultValue;
};

const getUrlParamArray = (key, defaultValue = []) => {
    if (urlParams.has(key)) {
        const value = urlParams.get(key);
        return value.split(',').map(p => p.trim()).filter(p => p);
    }
    return defaultValue;
};

// 生年月日から「成人式の年度（開催年）」を返す
// 仕様：その人が「20歳になる年」の翌年（1月開催）を成人式年度とみなす
// 例: 2000-08-19 -> 2021, 2000-03-09 -> 2020（早生まれ）
const getSeijinshikiYear = (birthdate) => {
    const d = birthdate instanceof Date ? new Date(birthdate) : new Date(String(birthdate));
    if (Number.isNaN(d.getTime())) {
        return null;
    }
    const y = d.getFullYear();
    const m = d.getMonth() + 1;
    const day = d.getDate();
    const turning20 = y + 20;
    const isEarly = (m < 4) || (m === 4 && day === 1);
    return isEarly ? turning20 : turning20 + 1;
};

// 生年月日を YYYY-MM-DD に正規化（数字8桁の場合はハイフンを補完）
const normalizeBirthDate = (value) => {
    if (!value || typeof value !== 'string') return value;
    const digits = value.replace(/\D/g, '');
    if (digits.length === 8) {
        return `${digits.slice(0, 4)}-${digits.slice(4, 6)}-${digits.slice(6, 8)}`;
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(value.trim())) return value.trim();
    return value;
};

// seijin_yearをサーバー送信用に正規化（"2021年度" → 2021、空はnull）
const normalizeSeijinYearForSubmit = (value) => {
    if (value === null || value === undefined || value === '') return null;
    if (typeof value === 'number' && Number.isInteger(value) && value >= 2000 && value <= 2100) return value;
    const str = String(value).trim();
    const match = str.match(/^(\d{4})年度?$/);
    if (match) return parseInt(match[1], 10);
    const num = parseInt(str.replace(/\D/g, ''), 10);
    if (!isNaN(num) && num >= 2000 && num <= 2100) return num;
    return null;
};

// URLパラメータから生年月日と成人式予定年を取得
const urlBirthDate = getUrlParam('birth_date', '');
const urlSeijinYear = urlParams.has('seijin_year') ? parseInt(urlParams.get('seijin_year'), 10) : null;

// URLパラメータから成人式予定年が取得できない場合、生年月日から計算
let initialSeijinYear = urlSeijinYear !== null ? `${urlSeijinYear}年度` : '';
if (!initialSeijinYear && urlBirthDate) {
    const calculated = getSeijinshikiYear(normalizeBirthDate(urlBirthDate));
    if (calculated !== null) initialSeijinYear = `${calculated}年度`;
}

console.log('[デバッグ] URLパラメータから取得:', {
    urlBirthDate,
    urlSeijinYear,
    initialSeijinYear,
    calculatedFromBirthDate: !urlSeijinYear && urlBirthDate
});

const form = useForm({
    name: getUrlParam('name', ''),
    email: getUrlParam('email', ''),
    phone: getUrlParam('phone', ''),
    reservation_datetime: '',
    venue_id: null,
    has_visited_before: urlParams.has('has_visited_before') ? urlParams.get('has_visited_before') === 'true' : false,
    postal_code: getUrlParam('postal_code', ''),
    address: getUrlParam('address', ''),
    birth_date: urlBirthDate,
    seijin_year: initialSeijinYear,
    referred_by_name: getUrlParam('referred_by_name', ''),
    line_referral_id: getUrlParam('line_ref', '') || null,
    furigana: getUrlParam('furigana', ''),
    school_name: '',
    staff_name: '',
    visit_reasons: [],
    visit_reason_other: '',
    parking_usage: '',
    parking_car_count: null,
    considering_plans: getUrlParamArray('considering_plans', []),
    heard_from: '',
    inquiry_message: getUrlParam('inquiry_message', ''),
    privacy_agreed: true,
});

console.log('[デバッグ] フォーム初期値:', {
    birth_date: form.birth_date,
    seijin_year: form.seijin_year
});

// 検討中のプランの選択肢
const availablePlans = [
    '振袖レンタルプラン',
    '振袖購入プラン',
    'ママ振りフォトプラン',
    'フォトレンタルプラン',
];

// 来店動機の選択肢
const visitReasonOptions = [
    { value: '紹介', label: '紹介' },
    { value: 'DM・カタログ', label: 'DM・カタログ' },
    { value: 'SNS・WEB広告', label: 'SNS・WEB広告' },
    { value: 'その他', label: 'その他(テキスト入力)' },
];

// 生年月日の変更を監視して、成人式予定年を自動計算して入力
watch(() => form.birth_date, (newBirthDate) => {
    if (newBirthDate) {
        const normalized = normalizeBirthDate(newBirthDate);
        const calculatedYear = getSeijinshikiYear(normalized);
        if (calculatedYear !== null) {
            form.seijin_year = `${calculatedYear}年度`;
        }
    }
});

// 会場が一つしかない場合はデフォルトで選択
watch(() => eventVenues.value, (newVenues) => {
    if (newVenues && newVenues.length === 1 && !form.venue_id) {
        // 会場が一つしかない場合は自動選択
        form.venue_id = newVenues[0].id;
    }
}, { immediate: true });

// 予約枠が選択された場合、会場を自動選択
watch(() => internalSelectedTimeslot.value, (newTimeslot) => {
    if (newTimeslot) {
        // 予約枠から会場IDを取得して自動選択
        if (newTimeslot.venue_id && !form.venue_id) {
            const venue = eventVenues.value.find(v => v.id === newTimeslot.venue_id);
            if (venue) {
                form.venue_id = venue.id;
            }
        }
        
        // start_atをY-m-d H:i:s形式の文字列に変換
        const date = new Date(newTimeslot.start_at);
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        const hours = String(date.getHours()).padStart(2, '0');
        const minutes = String(date.getMinutes()).padStart(2, '0');
        const seconds = String(date.getSeconds()).padStart(2, '0');
        form.reservation_datetime = `${year}-${month}-${day} ${hours}:${minutes}:${seconds}`;
    }
}, { immediate: true });

// 会場が変更された場合、選択されている予約枠をクリア（予約枠の会場と一致しない場合のみ）
watch(() => form.venue_id, (newVenueId, oldVenueId) => {
    // 初期化時はスキップ
    if (oldVenueId === undefined) return;
    
    // 予約枠が選択されている場合、会場が一致しない場合は予約枠をクリア
    if (internalSelectedTimeslot.value) {
        const timeslotVenueId = internalSelectedTimeslot.value.venue_id;
        // 予約枠に会場IDが設定されている場合、選択された会場と一致しない場合はクリア
        if (timeslotVenueId && timeslotVenueId != newVenueId) {
            internalSelectedTimeslot.value = null;
            form.reservation_datetime = '';
        }
    }
});

const processing = ref(false);

const searchAddress = async () => {
    if (!form.postal_code) return;
    const postalCode = form.postal_code.replace(/-/g, '');
    if (!/^\d{7}$/.test(postalCode)) return;
    try {
        const response = await axios.get(route('api.postal-code.search'), {
            params: { postal_code: postalCode },
        });
        if (response.data.address) {
            form.address = response.data.address;
        }
    } catch (error) {
        if (error.response?.data?.error) {
            console.warn('住所の取得に失敗しました:', error.response.data.error);
        } else if (error.message) {
            console.error('住所の取得に失敗しました:', error.message);
        }
    }
};

// ===== 入力のしやすさ（欄を離れたときに確かめる・ゆるく受け付ける）=====
// 全角数字・いろいろなハイフンは受け付け、欄を離れたときに半角へ直す。半角カナは全角に、ひらがなはカタカナに直す
const toHalfWidthDigits = (v) => String(v ?? '').replace(/[０-９]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0xfee0));
const HYPHEN_LIKE = /[‐‑‒–—―−ー－ｰ]/g;
const normalizeNumberLike = (v) => toHalfWidthDigits(v).replace(HYPHEN_LIKE, '-').replace(/[\s　]/g, '');
const normalizeEmail = (v) => String(v ?? '').normalize('NFKC').replace(/[\s　]/g, '');
const normalizeFurigana = (v) => String(v ?? '')
    .normalize('NFKC')
    .replace(/[ぁ-ゖ]/g, (c) => String.fromCharCode(c.charCodeAt(0) + 0x60))
    .replace(/[\s　]+/g, ' ')
    .trim();
const digitsOf = (v) => normalizeNumberLike(v).replace(/[^0-9]/g, '');

// 欄を離れたときに見た目の値も直す（送る値の形は今までと同じ文字列）
const NORMALIZERS = {
    name: (v) => String(v ?? '').trim(),
    furigana: normalizeFurigana,
    email: normalizeEmail,
    phone: (v) => normalizeNumberLike(v).replace(/[^0-9+\-()]/g, ''),
    postal_code: (v) => normalizeNumberLike(v).replace(/[^0-9-]/g, ''),
    address: (v) => String(v ?? '').trim(),
};

// 管理画面から入れるとき（fromAdmin）は形のチェックをせず、空かどうかだけを見る
const checkFormat = !props.fromAdmin;
const isValidDate = (v) => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v ?? ''));
    if (!m) return false;
    const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    return d.getFullYear() === Number(m[1]) && d.getMonth() === Number(m[2]) - 1 && d.getDate() === Number(m[3]);
};
const VALIDATORS = {
    name: (v) => (String(v ?? '').trim() ? '' : 'お名前を入力してください'),
    furigana: (v) => {
        const n = normalizeFurigana(v);
        if (!n) return 'フリガナを入力してください';
        return !checkFormat || /^[ァ-ヶー・ ー]+$/.test(n) ? '' : 'カタカナかひらがなで入力してください';
    },
    email: (v) => {
        const n = normalizeEmail(v);
        if (!n) return 'メールアドレスを入力してください';
        return !checkFormat || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(n) ? '' : 'メールアドレスの形をご確認ください（例：hanako@example.com）';
    },
    phone: (v) => {
        const raw = normalizeNumberLike(v);
        const d = digitsOf(v);
        if (!d) return '電話番号を入力してください';
        if (!checkFormat) return '';
        return /^0\d{9,10}$/.test(d) || (raw.startsWith('+') && d.length >= 10) ? '' : '電話番号は 0 から始まる10〜11桁でご入力ください';
    },
    postal_code: (v) => {
        const d = digitsOf(v);
        if (!d) return '郵便番号を入力してください';
        return !checkFormat || d.length === 7 ? '' : '郵便番号は7桁でご入力ください';
    },
    address: (v) => (String(v ?? '').trim() ? '' : '住所を入力してください'),
    birth_date: (v) => (!v ? '生年月日を選んでください' : (isValidDate(normalizeBirthDate(String(v))) ? '' : '生年月日をご確認ください')),
};
const touched = ref({});
const touch = (key) => {
    if (NORMALIZERS[key] && form[key]) {
        const n = NORMALIZERS[key](form[key]);
        if (n !== form[key]) form[key] = n;
    }
    touched.value = { ...touched.value, [key]: true };
};
const fieldError = (key) => (touched.value[key] ? VALIDATORS[key](form[key]) : '');
const fieldClass = (key) => {
    if (!touched.value[key]) return '';
    return VALIDATORS[key](form[key]) ? 'ux-input--error' : 'ux-input--ok';
};
const REQUIRED_KEYS = ['name', 'furigana', 'email', 'phone', 'postal_code', 'address', 'birth_date'];
// ボタンに出す「あと◯項目」。個人情報の同意も数える
const remainingRequired = computed(() =>
    REQUIRED_KEYS.filter((k) => !!VALIDATORS[k](form[k])).length + (form.privacy_agreed ? 0 : 1),
);
const privacyError = computed(() => touched.value.privacy_agreed && !form.privacy_agreed);
const submitLabel = computed(() => {
    if (processing.value) return '確認中...';
    return remainingRequired.value > 0 ? `確認へ進む（あと${remainingRequired.value}項目）` : '入力内容を確認する';
});

const addressFilled = ref(false);
const onPostalInput = async () => {
    const d = digitsOf(form.postal_code);
    if (d.length === 7) {
        const before = form.address;
        await searchAddress();
        addressFilled.value = !!form.address && form.address !== before;
    }
};

// ===== 生年月日（年・月・日を選ぶ）。そろったら form.birth_date に YYYY-MM-DD を入れる（成人式の年度は今までの watch で計算）=====
const thisYear = new Date().getFullYear();
const toWareki = (y) => {
    if (y >= 2019) return `令和${y - 2018 === 1 ? '元' : y - 2018}年`;
    if (y >= 1989) return `平成${y - 1988 === 1 ? '元' : y - 1988}年`;
    return `昭和${y - 1925}年`;
};
const BIRTH_YEAR_OPTIONS = Array.from({ length: thisYear - 10 - 1940 + 1 }, (_, i) => {
    const y = thisYear - 10 - i;
    return { value: String(y), label: `${y}年（${toWareki(y)}）` };
});
const initialBirth = (() => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(normalizeBirthDate(String(form.birth_date || '')) || '');
    return m ? { y: m[1], m: String(Number(m[2])), d: String(Number(m[3])) } : { y: '', m: '', d: '' };
})();
const birthYear = ref(initialBirth.y);
const birthMonth = ref(initialBirth.m);
const birthDay = ref(initialBirth.d);
const birthDayCount = computed(() => {
    if (!birthMonth.value) return 31;
    const y = Number(birthYear.value) || 2000; // 年が未選択なら閏年として扱い 2/29 も出す
    return new Date(y, Number(birthMonth.value), 0).getDate();
});
watch([birthYear, birthMonth, birthDay], ([y, m, d]) => {
    if (d && Number(d) > birthDayCount.value) {
        birthDay.value = '';
        return;
    }
    if (y && m && d) {
        form.birth_date = `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
        touch('birth_date');
    } else {
        form.birth_date = '';
    }
});

// ===== 画面下に固定した確認ボタン：スマホで文字を入力中（キーボードが出ている間）は隠して入力欄と重ならないようにする =====
const keyboardOpen = ref(false);
const isTextEntry = (el) =>
    !!el && (el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && !['checkbox', 'radio', 'button', 'submit'].includes(el.type)));
const isCoarsePointer = () => typeof window !== 'undefined' && window.matchMedia?.('(pointer: coarse)').matches;
const onFocusIn = (e) => {
    if (isCoarsePointer() && isTextEntry(e.target)) keyboardOpen.value = true;
};
const onFocusOut = () => {
    // 次の欄へ移るときに帯がちらつかないよう少し待つ
    setTimeout(() => {
        if (!isTextEntry(document.activeElement)) keyboardOpen.value = false;
    }, 120);
};
let baseViewportHeight = 0;
const onViewportResize = () => {
    const vv = window.visualViewport;
    if (!vv || !isCoarsePointer()) return;
    baseViewportHeight = Math.max(baseViewportHeight, vv.height);
    // 画面の高さが 3/4 より縮んだらキーボードが出ているとみなす（Android はフォーカスが残ったまま閉じることがある）
    keyboardOpen.value = vv.height < baseViewportHeight * 0.75 && isTextEntry(document.activeElement);
};
onMounted(() => {
    window.visualViewport?.addEventListener('resize', onViewportResize);
});
onBeforeUnmount(() => {
    window.visualViewport?.removeEventListener('resize', onViewportResize);
});

const changeTimeslot = () => {
    const el = document.querySelector('.rv-venue-options') || document.querySelector('form');
    el?.scrollIntoView({ behavior: 'smooth', block: 'start' });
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

const submit = () => {
    if (!internalSelectedTimeslot.value) {
        alert('予約日時を選択してください。');
        return;
    }
    REQUIRED_KEYS.forEach(touch);
    touch('privacy_agreed');
    if (remainingRequired.value > 0) {
        nextTick(() => {
            const el = document.querySelector('.ux-input--error, .ux-privacy--error');
            el?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (el && typeof el.focus === 'function' && !isCoarsePointer()) el.focus({ preventScroll: true });
        });
        return;
    }

    // 送信前に生年月日を YYYY-MM-DD に正規化
    form.birth_date = normalizeBirthDate(form.birth_date);

    // 確認ページに遷移（seijin_yearはサーバーが期待する整数形式に変換）
    emit('confirm', {
        ...form.data(),
        reservation_datetime: form.reservation_datetime,
        timeslot_id: internalSelectedTimeslot.value.id, // 予約枠IDを追加
        from_admin: props.fromAdmin,
        seijin_year: normalizeSeijinYearForSubmit(form.seijin_year),
    });
};
</script>


<style scoped>
/* 色・角丸は pastel-reserve-inertia.css の --rv-* を使う（LP 以外で使われるときは右の値になる） */

/* ---- 会場の選択肢（空き具合つき） ---- */
.rv-venue-options {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.rv-venue-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    width: 100%;
    min-height: 64px;
    padding: 12px 16px;
    text-align: left;
    background: #fff;
    border: 1px solid var(--rv-line-strong, #c4c9d0);
    border-radius: var(--rv-radius, 12px);
    transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
}
.rv-venue-option:hover:not(.rv-venue-option--full) {
    border-color: var(--rv-primary, #8a3b57);
}
.rv-venue-option.is-selected {
    border-color: var(--rv-primary, #8a3b57);
    background: var(--rv-primary-soft, #fdf3f6);
    box-shadow: 0 0 0 3px var(--rv-primary-ring, rgba(232, 114, 154, 0.28));
}
.rv-venue-option:focus-visible {
    outline: 3px solid var(--rv-primary-ring, rgba(232, 114, 154, 0.4));
    outline-offset: 2px;
}
.rv-venue-option__main {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.rv-venue-option__name {
    font-size: 16px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--rv-ink, #1f2328);
    overflow-wrap: anywhere;
}
.rv-venue-option__dates {
    font-size: 13px;
    line-height: 1.4;
    color: var(--rv-sub, #646b75);
}
.rv-venue-option__status {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex-shrink: 0;
    min-height: 28px;
    padding: 4px 8px;
    border-radius: 9999px;
    font-size: 13px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.rv-venue-option__mark {
    font-size: 14px;
}
.rv-venue-option--available .rv-venue-option__status {
    color: var(--rv-primary, #8a3b57);
    background: var(--rv-primary-soft, #fdf3f6);
}
.rv-venue-option--few .rv-venue-option__status {
    color: var(--rv-accent, #8a6116);
    background: var(--rv-accent-soft, #fbf6ea);
}
.rv-venue-option--full {
    background: var(--rv-surface, #f6f6f7);
    border-color: var(--rv-line, #e4e6ea);
}
.rv-venue-option--full .rv-venue-option__name,
.rv-venue-option--full .rv-venue-option__dates {
    color: #8b929c;
}
.rv-venue-option--full .rv-venue-option__status {
    color: #5b626c;
    background: #eceef1;
}
.rv-venue-legend {
    margin-top: 8px;
    font-size: 13px;
    color: var(--rv-sub, #646b75);
}

/* 案内文（ボタンに見えないよう枠・背景なし） */
.rv-guide-text {
    margin: 0 0 16px;
    font-size: 14px;
    line-height: 1.6;
    color: var(--rv-sub, #646b75);
}

/* ---- 電話の案内（残りわずか・満席の会場）：差し色 ---- */
.rv-phone-callout {
    margin-top: 24px;
    padding: 16px;
    border-radius: var(--rv-radius-lg, 16px);
    border: 1px solid var(--rv-accent-line, #e8d6a8);
    background: var(--rv-accent-soft, #fbf6ea);
}
.rv-phone-callout__lead {
    margin: 0 0 16px;
    font-size: 14px;
    font-weight: 700;
    line-height: 1.6;
    color: var(--rv-ink, #1f2328);
}
.rv-phone-callout__button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 56px;
    padding: 8px 16px;
    border-radius: var(--rv-radius, 12px);
    background: var(--rv-accent, #8a6116);
    color: #fff;
    text-decoration: none;
    transition: filter 0.15s ease;
}
.rv-phone-callout__button:hover {
    filter: brightness(0.92);
}
.rv-phone-callout__button svg {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
}
.rv-phone-callout__button-text {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    line-height: 1.3;
}
.rv-phone-callout__button-label {
    font-size: 16px;
    font-weight: 700;
}
.rv-phone-callout__button-number {
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.04em;
}

/* ---- 日程が合わない方はこちら（44px の押せる高さ） ---- */
.rv-schedule-mismatch {
    margin-top: 16px;
    text-align: center;
}
.rv-schedule-mismatch a {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    padding: 0 8px;
    font-size: 15px;
    font-weight: 700;
    color: var(--rv-primary, #8a3b57);
    text-decoration: underline;
    text-decoration-thickness: 1px;
    text-underline-offset: 4px;
}
.rv-schedule-mismatch a::after {
    content: '›';
    margin-left: 4px;
    text-decoration: none;
}

/* 枠を選んで自動スクロールしたとき、見出しがモーダル上の帯に隠れないよう少し手前で止める */
.rv-customer-info {
    scroll-margin-top: 1.5rem;
}

/* ---- 選んだ日時のカード（入力中も上に固定） ---- */
.ux-selected-card {
    position: sticky;
    top: 0;
    z-index: 5;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 12px 16px;
    background: var(--rv-primary-soft, #fdf3f6);
    border: 1px solid var(--rv-primary-line, #f0bccd);
    border-radius: var(--rv-radius, 12px);
    box-shadow: 0 4px 12px -8px rgba(31, 35, 40, 0.25);
}
.ux-selected-card__body {
    min-width: 0;
}
.ux-selected-card__label {
    font-size: 12px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--rv-primary, #8a3b57);
}
.ux-selected-card__date {
    margin-top: 2px;
    font-size: 16px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--rv-ink, #1f2328);
}
.ux-selected-card__venue {
    font-size: 13px;
    line-height: 1.4;
    color: var(--rv-text, #3d4450);
}
.ux-selected-card__change {
    flex-shrink: 0;
    min-width: 64px;
    min-height: 44px;
    padding: 0 16px;
    font-size: 14px;
    font-weight: 700;
    color: var(--rv-primary, #8a3b57);
    background: #fff;
    border: 1px solid var(--rv-primary-line, #f0bccd);
    border-radius: var(--rv-radius, 12px);
}

/* ---- 入力チェックの表示 ---- */
.ux-input--error,
.lp-pastel-root .pastel-reserve-embed input.ux-input--error,
.lp-pastel-root .pastel-reserve-embed select.ux-input--error {
    border-color: var(--rv-error, #b42318) !important;
    background-color: var(--rv-error-soft, #fef3f2) !important;
}
.ux-field-error {
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.5;
    color: var(--rv-error, #b42318);
    font-weight: 600;
}
.ux-field-ok {
    margin-top: 8px;
    font-size: 13px;
    line-height: 1.5;
    color: var(--rv-primary, #8a3b57);
    font-weight: 600;
}
.ux-privacy--error span {
    color: var(--rv-error, #b42318) !important;
}

/* ---- 生年月日（年・月・日） ---- */
.ux-birth {
    display: grid;
    grid-template-columns: minmax(0, 2.2fr) minmax(0, 1fr) minmax(0, 1fr);
    gap: 8px;
}
.ux-birth select {
    width: 100%;
    min-width: 0;
    padding-right: 32px !important;
}

/* ---- 任意の項目（たたむ） ---- */
.ux-optional {
    border: 1px solid var(--rv-line, #e4e6ea);
    border-radius: var(--rv-radius, 12px);
    background: #fff;
}
.ux-optional__summary {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 56px;
    justify-content: center;
    padding: 12px 16px 12px 44px;
    position: relative;
    cursor: pointer;
    list-style: none;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.4;
    color: var(--rv-ink, #1f2328);
}
.ux-optional__summary::-webkit-details-marker { display: none; }
.ux-optional__summary::before {
    content: '+';
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    width: 20px;
    height: 20px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    font-size: 16px;
    line-height: 1;
    color: #fff;
    background: var(--rv-primary, #8a3b57);
}
.ux-optional[open] .ux-optional__summary::before { content: '−'; }
.ux-optional__hint {
    font-size: 13px;
    font-weight: 400;
    color: var(--rv-sub, #646b75);
}
.ux-optional__body {
    padding: 8px 16px 24px;
    border-top: 1px solid var(--rv-line, #e4e6ea);
}

/* ---- 確認ボタンを画面下に固定（スクロールする入れ物 .rv-main の下端） ---- */
.ux-submit-bar {
    position: sticky;
    bottom: 0;
    z-index: 6;
    margin: 0 -24px -32px;
    padding: 16px 24px calc(16px + env(safe-area-inset-bottom, 0px)) !important;
    background: rgba(255, 255, 255, 0.96);
    border-top: 1px solid var(--rv-line, #e4e6ea);
    box-shadow: 0 -8px 16px -12px rgba(31, 35, 40, 0.25);
    transition: transform 0.2s ease, opacity 0.2s ease;
}
@media (max-width: 639px) {
    .event-show-reserve-modal .ux-submit-bar {
        margin: 0 -16px -32px;
        padding-left: 16px !important;
        padding-right: 16px !important;
    }
}
@media (max-width: 600px) {
    .reserve-page .ux-submit-bar {
        margin: 0 -18px -24px;
        padding-left: 18px !important;
        padding-right: 18px !important;
    }
}
/* スマホで文字を入力中はキーボードと重ならないよう隠す */
.ux-submit-bar.is-keyboard-open {
    position: static;
    box-shadow: none;
    border-top: none;
    background: transparent;
}
</style>
