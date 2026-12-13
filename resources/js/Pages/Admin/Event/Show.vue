<template>
    <Head title="イベント詳細" />

    <AdminLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-brand-text leading-tight">イベント詳細</h2>
                <ActionButton variant="back" label="イベント一覧に戻る" :href="backUrl || route('admin.events.index')" />
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <!-- 成功メッセージ -->
                <div v-if="$page.props.flash?.success" class="rounded-md bg-green-50 p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-green-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <div class="ml-3">
                            <p class="text-sm font-medium text-green-800">{{ $page.props.flash.success }}</p>
                        </div>
                    </div>
                </div>

                <!-- 操作ナビゲーション -->
                <div class="bg-brand-surface overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <EventNavigation 
                            :event="event" 
                            :show-url-button="true"
                            @url-modal-open="openUrlModal"
                        />
                    </div>
                </div>

                <!-- 基本情報 -->
                <div class="bg-brand-surface overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6">
                        <div class="space-y-6">
                            <div>
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg font-semibold">基本情報</h3>
                                    <button
                                        v-if="!isEditing"
                                        @click="startEdit"
                                        class="group relative inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                    >
                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                        編集
                                    </button>
                                </div>

                                <div v-if="!isEditing">
                                    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">ID</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ event.id }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">タイトル</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ event.title }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">スラッグ</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ event.slug }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">URLエイリアス</dt>
                                            <dd class="mt-1 text-sm text-brand-text">
                                                <span v-if="event.slug_aliases && event.slug_aliases.length">{{ event.slug_aliases.join(', ') }}</span>
                                                <span v-else class="text-brand-text-subtle">なし</span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">フォーム種別</dt>
                                            <dd class="mt-1">
                                                <span class="px-2 py-1 text-xs rounded-full" :class="{
                                                    'bg-blue-100 text-blue-800': event.form_type === 'reservation',
                                                    'bg-cyan-100 text-cyan-900': event.form_type === 'reservation_hakama' || event.form_type === 'reservation_hakama_fukui',
                                                    'bg-green-100 text-green-800': event.form_type === 'document',
                                                    'bg-purple-100 text-purple-800': event.form_type === 'contact',
                                                }">
                                                    {{ getFormTypeLabel(event.form_type) }}
                                                </span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">受付開始日</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ formatDate(event.start_at) }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">受付終了日</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ formatDate(event.end_at) }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">GTM ID</dt>
                                            <dd class="mt-1 text-sm text-brand-text">{{ event.gtm_id || '未設定' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">成功ページURLテキスト</dt>
                                            <dd class="mt-1 text-sm text-brand-text">
                                                <span v-if="event.success_text">{{ event.success_text }}</span>
                                                <span v-else class="text-brand-text-subtle">未設定</span>
                                            </dd>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <dt class="text-sm font-medium text-brand-text-muted">受付終了時メッセージ</dt>
                                            <dd class="mt-1 text-sm text-brand-text whitespace-pre-line">
                                                <span v-if="event.ended_message_text">{{ event.ended_message_text }}</span>
                                                <span v-else class="text-brand-text-subtle">未設定</span>
                                            </dd>
                                        </div>
                                        <div v-if="event.form_type === 'reservation'" class="sm:col-span-2">
                                            <dt class="text-sm font-medium text-brand-text-muted">「日程が合わない方はこちら」の行き先</dt>
                                            <dd class="mt-1 text-sm text-brand-text break-all">
                                                <a v-if="event.schedule_mismatch_url" :href="event.schedule_mismatch_url" target="_blank" rel="noopener" class="underline">{{ event.schedule_mismatch_url }}</a>
                                                <span v-else class="text-brand-text-subtle">未設定（予約フォームにリンクを出しません）</span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">公開状態</dt>
                                            <dd class="mt-1">
                                                <span class="px-2 py-1 text-xs rounded-full" :class="event.is_public ? 'bg-green-100 text-green-800' : 'bg-brand-surface-2 text-brand-text'">
                                                    {{ event.is_public ? '公開' : '非公開' }}
                                                </span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm font-medium text-brand-text-muted">UTM分析APIに含める</dt>
                                            <dd class="mt-1">
                                                <span class="px-2 py-1 text-xs rounded-full" :class="event.utm_analytics_enabled ? 'bg-indigo-100 text-indigo-800' : 'bg-brand-surface-2 text-brand-text'">
                                                    {{ event.utm_analytics_enabled ? 'ON' : 'OFF' }}
                                                </span>
                                            </dd>
                                        </div>
                                        <div class="sm:col-span-2">
                                            <dt class="text-sm font-medium text-brand-text-muted">サムネイル画像（外部HP Pick Up 用）</dt>
                                            <dd class="mt-1">
                                                <img
                                                    v-if="event.thumbnail_url"
                                                    :src="event.thumbnail_url"
                                                    alt="サムネイル"
                                                    class="w-40 h-28 object-cover rounded-md border border-brand-border"
                                                />
                                                <span v-else class="text-brand-text-subtle text-sm">未設定</span>
                                            </dd>
                                        </div>

                                    </dl>
                                </div>

                                <!-- 編集フォーム -->
                                <div v-else class="bg-brand-surface-2 rounded-lg p-4">
                                    <form @submit.prevent="updateEvent">
                                        <div class="space-y-4">
                                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">タイトル <span class="text-red-500">*</span></label>
                                                    <input
                                                        v-model="editForm.title"
                                                        type="text"
                                                        required
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    />
                                                    <div v-if="editForm.errors.title" class="mt-1 text-sm text-red-600">{{ editForm.errors.title }}</div>
                                                </div>

                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">スラッグ <span class="text-red-500">*</span></label>
                                                    <input
                                                        v-model="editForm.slug"
                                                        type="text"
                                                        required
                                                        @input="validateSlug"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        :class="slugError ? 'border-red-500' : ''"
                                                        placeholder="例: event-slug-2024"
                                                    />
                                                    <p class="mt-1 text-xs text-brand-text-muted">URLに使用される文字列です。英数字、ハイフン(-)、アンダースコア(_)のみ使用可能です。</p>
                                                    <div v-if="slugError" class="mt-1 text-sm text-red-600">{{ slugError }}</div>
                                                    <div v-if="editForm.errors.slug" class="mt-1 text-sm text-red-600">{{ editForm.errors.slug }}</div>
                                                </div>

                                                <div class="sm:col-span-2">
                                                    <label class="block text-sm font-medium text-brand-text mb-1">URLエイリアス</label>
                                                    <p class="mt-1 text-xs text-brand-text-muted mb-2">ここに登録したURL（/event/エイリアス）で来た人を、このイベントのURLへ転送（301・恒久）します。utm などのクエリは引き継ぎます。終了・非公開にした旧 LP のスラッグも登録できます（旧 LP から新しい LP へまとめるとき）。英数字、ハイフン(-)、アンダースコア(_)のみ使用可能です。</p>
                                                    <div
                                                        v-for="(alias, index) in editForm.slug_aliases"
                                                        :key="index"
                                                        class="flex gap-2 items-center mb-2"
                                                    >
                                                        <input
                                                            v-model="editForm.slug_aliases[index]"
                                                            type="text"
                                                            class="flex-1 rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                            placeholder="例: old-event-name"
                                                        />
                                                        <button
                                                            type="button"
                                                            @click="editForm.slug_aliases.splice(index, 1)"
                                                            class="px-3 py-1.5 text-sm text-red-600 hover:text-red-800 border border-red-300 rounded-md hover:bg-red-50"
                                                        >
                                                            削除
                                                        </button>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        @click="editForm.slug_aliases.push('')"
                                                        class="text-sm text-brand-primary hover:text-brand-primary-hover"
                                                    >
                                                        + エイリアスを追加
                                                    </button>
                                                    <template v-for="(_, index) in editForm.slug_aliases" :key="'err-' + index">
                                                        <div v-if="editForm.errors['slug_aliases.' + index]" class="mt-1 text-sm text-red-600">{{ editForm.errors['slug_aliases.' + index] }}</div>
                                                    </template>
                                                </div>

                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">フォーム種別 <span class="text-red-500">*</span></label>
                                                    <select
                                                        v-model="editForm.form_type"
                                                        required
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    >
                                                        <option value="reservation">振袖予約</option>
                                                        <option value="reservation_hakama">袴予約（岡山）</option>
                                                        <option value="reservation_hakama_fukui">袴予約（福井）</option>
                                                        <option value="document">資料請求</option>
                                                        <option value="contact">問い合わせ</option>
                                                    </select>
                                                    <div v-if="editForm.errors.form_type" class="mt-1 text-sm text-red-600">{{ editForm.errors.form_type }}</div>
                                                </div>

                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">受付開始日</label>
                                                    <input
                                                        v-model="editForm.start_at"
                                                        type="date"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    />
                                                    <div v-if="editForm.errors.start_at" class="mt-1 text-sm text-red-600">{{ editForm.errors.start_at }}</div>
                                                </div>

                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">受付終了日</label>
                                                    <input
                                                        v-model="editForm.end_at"
                                                        type="date"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    />
                                                    <div v-if="editForm.errors.end_at" class="mt-1 text-sm text-red-600">{{ editForm.errors.end_at }}</div>
                                                </div>

                                                <div>
                                                    <label class="flex items-center">
                                                        <input
                                                            v-model="editForm.is_public"
                                                            type="checkbox"
                                                            class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                        <span class="ml-2 text-sm text-brand-text">公開</span>
                                                    </label>
                                                </div>

                                                <div>
                                                    <label class="flex items-center">
                                                        <input
                                                            v-model="editForm.utm_analytics_enabled"
                                                            type="checkbox"
                                                            class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                        <span class="ml-2 text-sm text-brand-text">UTM分析APIに含める</span>
                                                    </label>
                                                    <p class="mt-1 text-xs text-brand-text-muted">ONにすると、流入経路分析APIの返却対象イベントになります。</p>
                                                </div>

                                                <GtmTagSelect v-model="editForm.gtm_tag_id" :gtm-tags="gtmTags" :shop-ids="editForm.shop_ids" :error="editForm.errors.gtm_tag_id" />

                                                <GoogleCalendarColorSelect v-model="editForm.google_calendar_color_id" :form-type="editForm.form_type" :error="editForm.errors.google_calendar_color_id" />

                                                <div>
                                                    <label class="block text-sm font-medium text-brand-text mb-1">成功ページURLテキスト</label>
                                                    <input
                                                        v-model="editForm.success_text"
                                                        type="text"
                                                        @input="validateSuccessText"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        :class="successTextError ? 'border-red-500' : ''"
                                                    />
                                                    <p class="mt-1 text-xs text-brand-text-muted">成功ページのURLに含めるテキストを入力してください（任意）。設定すると `/event/{event}/reserve/success/{text}` の形式になります。英数字、ハイフン、アンダースコアのみ使用可能です。</p>
                                                    <div v-if="successTextError" class="mt-1 text-sm text-red-600">{{ successTextError }}</div>
                                                    <div v-if="editForm.errors.success_text" class="mt-1 text-sm text-red-600">{{ editForm.errors.success_text }}</div>
                                                </div>

                                                <div class="sm:col-span-2">
                                                    <label class="block text-sm font-medium text-brand-text mb-1">受付終了時メッセージ</label>
                                                    <textarea
                                                        v-model="editForm.ended_message_text"
                                                        rows="3"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        placeholder="例: 次回の開催は未定です。"
                                                    ></textarea>
                                                    <p class="mt-1 text-xs text-brand-text-muted">公開ページで受付終了後に表示される「このイベントは〇月〇日をもって終了いたしました。」の下に、改行して赤色で表示されます。未入力の場合は表示しません。</p>
                                                    <div v-if="editForm.errors.ended_message_text" class="mt-1 text-sm text-red-600">{{ editForm.errors.ended_message_text }}</div>
                                                </div>

                                                <div v-if="editForm.form_type === 'reservation'" class="sm:col-span-2">
                                                    <label class="block text-sm font-medium text-brand-text mb-1">「日程が合わない方はこちら」の行き先URL</label>
                                                    <input
                                                        v-model="editForm.schedule_mismatch_url"
                                                        type="url"
                                                        inputmode="url"
                                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        placeholder="例: https://kyogofuku-event.com/event/reservation_store_kouichi"
                                                    />
                                                    <p class="mt-1 text-xs text-brand-text-muted">予約フォームの日時の下に「日程が合わない方はこちら」のリンクを出し、このURLへ案内します（通常フェアのページなど）。空欄ならリンクを出しません。</p>
                                                    <div v-if="editForm.errors.schedule_mismatch_url" class="mt-1 text-sm text-red-600">{{ editForm.errors.schedule_mismatch_url }}</div>
                                                </div>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">説明</label>
                                                <textarea
                                                    v-model="editForm.description"
                                                    rows="4"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                ></textarea>
                                                <div v-if="editForm.errors.description" class="mt-1 text-sm text-red-600">{{ editForm.errors.description }}</div>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-2">開催店舗</label>
                                                <div class="space-y-2 max-h-48 overflow-y-auto border border-brand-border rounded-md p-3">
                                                    <label
                                                        v-for="shop in allShops"
                                                        :key="shop.id"
                                                        class="flex items-center"
                                                    >
                                                        <input
                                                            type="checkbox"
                                                            :value="shop.id"
                                                            v-model="editForm.shop_ids"
                                                            class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                        <span class="ml-2 text-sm text-brand-text">{{ shop.name }}</span>
                                                    </label>
                                                </div>
                                                <div v-if="editForm.errors.shop_ids" class="mt-1 text-sm text-red-600">{{ editForm.errors.shop_ids }}</div>
                                            </div>

                                            <!-- サムネイル画像（外部HP連携用 / Pick Up セクション表示用） -->
                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-2">
                                                    サムネイル画像
                                                    <span class="ml-2 text-xs font-normal text-brand-text-muted">外部HP（Pick Up セクション）で使用</span>
                                                </label>
                                                <div v-if="thumbnailPreviewUrl" class="flex items-start space-x-4">
                                                    <img
                                                        :src="thumbnailPreviewUrl"
                                                        alt="サムネイルプレビュー"
                                                        class="w-40 h-28 object-cover rounded-md border border-brand-border"
                                                    />
                                                    <div class="flex flex-col space-y-2">
                                                        <button
                                                            type="button"
                                                            @click="showThumbnailPicker = true"
                                                            class="px-3 py-1.5 text-sm font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-md hover:bg-indigo-100"
                                                        >
                                                            変更
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="clearThumbnail"
                                                            class="px-3 py-1.5 text-sm font-medium text-red-600 border border-red-200 rounded-md hover:bg-red-50"
                                                        >
                                                            削除
                                                        </button>
                                                    </div>
                                                </div>
                                                <button
                                                    v-else
                                                    type="button"
                                                    @click="showThumbnailPicker = true"
                                                    class="px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800"
                                                >
                                                    サムネイル画像を選択
                                                </button>
                                                <div v-if="editForm.errors.thumbnail_media_file_id" class="mt-1 text-sm text-red-600">{{ editForm.errors.thumbnail_media_file_id }}</div>
                                                <div v-if="editForm.errors.thumbnail_path" class="mt-1 text-sm text-red-600">{{ editForm.errors.thumbnail_path }}</div>
                                            </div>

                                            <div class="flex justify-end space-x-3">
                                                <button
                                                    type="button"
                                                    @click="cancelEdit"
                                                    class="px-5 py-2.5 text-sm font-medium text-brand-text bg-brand-surface border border-brand-border rounded-lg shadow-sm hover:bg-brand-surface-2 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                >
                                                    キャンセル
                                                </button>
                                                <button
                                                    type="submit"
                                                    :disabled="editForm.processing"
                                                    class="px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:from-gray-400 disabled:to-gray-500 disabled:cursor-not-allowed transition-all duration-200"
                                                >
                                                    <span v-if="editForm.processing" class="inline-flex items-center">
                                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                        </svg>
                                                        更新中...
                                                    </span>
                                                    <span v-else class="inline-flex items-center">
                                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                        更新
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- 説明（編集モードでない場合のみ表示） -->
                            <div v-if="!isEditing && event.description">
                                <h3 class="text-lg font-semibold mb-4">説明</h3>
                                <div class="text-sm text-brand-text" v-html="event.description"></div>
                            </div>

                            <!-- 開催店舗（編集モードでない場合のみ表示） -->
                            <div v-if="!isEditing && event.shops && event.shops.length > 0">
                                <h3 class="text-lg font-semibold mb-4">開催店舗</h3>
                                <div class="space-y-2">
                                    <div v-for="shop in event.shops" :key="shop.id" class="text-sm text-brand-text">
                                        {{ shop.name }}
                                    </div>
                                </div>
                            </div>
                            <div v-if="!isEditing && (!event.shops || event.shops.length === 0)" class="text-sm text-brand-text-muted">
                                開催店舗が登録されていません。
                            </div>

                            <!-- 資料管理（資料請求フォームの場合のみ） -->
                            <div v-if="event.form_type === 'document'" class="border-t border-brand-border pt-6">
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg font-semibold">資料管理</h3>
                                    <button
                                        @click="showAddDocumentForm = !showAddDocumentForm"
                                        class="group relative inline-flex items-center px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                    >
                                        <svg v-if="!showAddDocumentForm" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                        </svg>
                                        <svg v-else class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                        {{ showAddDocumentForm ? 'キャンセル' : '資料を追加' }}
                                    </button>
                                </div>

                                <!-- 資料追加フォーム -->
                                <div v-if="showAddDocumentForm" class="mb-6 p-4 bg-brand-surface-2 rounded-lg">
                                    <form @submit.prevent="uploadDocument">
                                        <div class="space-y-4">
                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">資料名 <span class="text-red-500">*</span></label>
                                                <input
                                                    v-model="newDocument.name"
                                                    type="text"
                                                    required
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    placeholder="資料の名前を入力"
                                                />
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">説明</label>
                                                <textarea
                                                    v-model="newDocument.description"
                                                    rows="2"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    placeholder="資料の説明を入力（任意）"
                                                ></textarea>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">PDFファイル <span class="text-red-500">*</span></label>
                                                <input
                                                    ref="pdfFileInput"
                                                    type="file"
                                                    accept=".pdf"
                                                    @change="handlePdfFileChange"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                />
                                                <p class="mt-1 text-xs text-brand-text-muted">PDFファイル（最大10MB）</p>
                                                <div v-if="newDocument.pdfFile" class="mt-2 p-2 bg-brand-surface-2 rounded">
                                                    <p class="text-sm text-brand-text">{{ newDocument.pdfFile.name }}</p>
                                                    <button
                                                        type="button"
                                                        @click="removePdfFile"
                                                        class="mt-1 text-xs text-red-600 hover:text-red-800"
                                                    >
                                                        削除
                                                    </button>
                                                </div>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">サムネイル画像（任意）</label>
                                                <input
                                                    ref="thumbnailFileInput"
                                                    type="file"
                                                    accept="image/*"
                                                    @change="handleThumbnailFileChange"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                />
                                                <p class="mt-1 text-xs text-brand-text-muted">サムネイル画像（JPEG、PNG、GIF、最大2MB）</p>
                                                <div v-if="newDocument.thumbnailPreview" class="mt-2">
                                                    <img
                                                        :src="newDocument.thumbnailPreview"
                                                        alt="サムネイルプレビュー"
                                                        class="w-32 h-32 object-cover border border-brand-border rounded"
                                                    />
                                                    <button
                                                        type="button"
                                                        @click="removeThumbnailFile"
                                                        class="mt-1 text-xs text-red-600 hover:text-red-800"
                                                    >
                                                        削除
                                                    </button>
                                                </div>
                                            </div>

                                            <div class="flex justify-end space-x-3">
                                                <button
                                                    type="button"
                                                    @click="showAddDocumentForm = false"
                                                    class="px-5 py-2.5 text-sm font-medium text-brand-text bg-brand-surface border border-brand-border rounded-lg shadow-sm hover:bg-brand-surface-2 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                >
                                                    キャンセル
                                                </button>
                                                <button
                                                    type="submit"
                                                    :disabled="uploadingDocument || !newDocument.name || !newDocument.pdfFile"
                                                    class="px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:from-gray-400 disabled:to-gray-500 disabled:cursor-not-allowed transition-all duration-200"
                                                >
                                                    <span v-if="uploadingDocument" class="inline-flex items-center">
                                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                        </svg>
                                                        アップロード中...
                                                    </span>
                                                    <span v-else class="inline-flex items-center">
                                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                                        </svg>
                                                        追加
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <!-- 既存資料から選択（編集モードの場合のみ） -->
                                <div v-if="isEditing" class="mb-6 p-4 border border-brand-border rounded-lg">
                                    <h4 class="text-sm font-medium text-brand-text mb-3">既存資料から選択</h4>
                                    <div v-if="documents.length > 0" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                        <label
                                            v-for="document in documents"
                                            :key="document.id"
                                            class="relative cursor-pointer border-2 rounded-lg overflow-hidden transition-all"
                                            :class="editForm.document_ids.includes(document.id) ? 'border-indigo-500 bg-indigo-50' : 'border-brand-border hover:border-gray-400'"
                                        >
                                            <input
                                                type="checkbox"
                                                :value="document.id"
                                                v-model="editForm.document_ids"
                                                class="absolute top-2 right-2 w-5 h-5 text-brand-primary rounded border-brand-border focus:ring-brand-primary"
                                            />
                                            <div class="aspect-square bg-brand-surface-2 flex items-center justify-center">
                                                <img
                                                    v-if="document.thumbnail_url"
                                                    :src="document.thumbnail_url"
                                                    :alt="document.name"
                                                    class="w-full h-full object-cover"
                                                />
                                                <div v-else class="text-brand-text-subtle text-xs text-center p-2">
                                                    <svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                    </svg>
                                                    PDF
                                                </div>
                                            </div>
                                            <div class="p-2 bg-brand-surface">
                                                <p class="text-xs font-medium text-brand-text line-clamp-2">{{ document.name }}</p>
                                            </div>
                                        </label>
                                    </div>
                                    <p v-else class="text-sm text-brand-text-muted">既存の資料がありません</p>
                                    <div v-if="editForm.errors.document_ids" class="mt-1 text-sm text-red-600">{{ editForm.errors.document_ids }}</div>
                                </div>

                                <!-- 資料一覧 -->
                                <div v-if="event.documents && event.documents.length > 0" class="space-y-4">
                                    <div
                                        v-for="document in event.documents"
                                        :key="document.id"
                                        class="p-4 border border-brand-border rounded-lg"
                                    >
                                        <div v-if="!editingDocuments[document.id]">
                                            <div class="flex justify-between items-start">
                                                <div class="flex-1 flex items-start space-x-4">
                                                    <!-- サムネイル画像 -->
                                                    <div class="flex-shrink-0">
                                                        <div class="w-24 h-24 bg-brand-surface-2 rounded-lg overflow-hidden flex items-center justify-center">
                                                            <img
                                                                v-if="document.thumbnail_url"
                                                                :src="document.thumbnail_url"
                                                                :alt="document.name"
                                                                class="w-full h-full object-cover"
                                                            />
                                                            <div v-else class="text-brand-text-subtle text-xs text-center p-2">
                                                                <svg class="w-12 h-12 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                                </svg>
                                                                PDF
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <!-- 資料情報 -->
                                                    <div class="flex-1">
                                                        <h4 class="font-semibold text-brand-text">{{ document.name }}</h4>
                                                        <p v-if="document.description" class="text-sm text-brand-text-muted mt-1">{{ document.description }}</p>
                                                        <div class="mt-2 flex items-center space-x-4">
                                                            <div v-if="document.pdf_path" class="text-xs text-brand-text-muted">
                                                                PDF: あり
                                                            </div>
                                                            <div v-if="document.thumbnail_path" class="text-xs text-brand-text-muted">
                                                                サムネイル: あり
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="flex space-x-2 ml-4">
                                                    <button
                                                        @click="startEditDocument(document)"
                                                        class="group relative inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                    >
                                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                        </svg>
                                                        編集
                                                    </button>
                                                    <button
                                                        @click="deleteDocument(document.id)"
                                                        class="group relative inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-red-600 to-red-700 rounded-lg shadow-sm hover:from-red-700 hover:to-red-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-all duration-200"
                                                    >
                                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                        削除
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div v-else class="space-y-4">
                                            <form @submit.prevent="updateDocument(document.id)">
                                                <div class="space-y-3">
                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">資料名 <span class="text-red-500">*</span></label>
                                                        <input
                                                            v-model="editingDocumentForms[document.id].name"
                                                            type="text"
                                                            required
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">説明</label>
                                                        <textarea
                                                            v-model="editingDocumentForms[document.id].description"
                                                            rows="2"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        ></textarea>
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">PDFファイル（変更する場合のみ）</label>
                                                        <input
                                                            type="file"
                                                            accept=".pdf"
                                                            @change="(e) => editingDocumentForms[document.id].pdfFile = e.target.files[0]"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                        <p class="mt-1 text-xs text-brand-text-muted">PDFファイル（最大10MB）</p>
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">サムネイル画像（変更する場合のみ）</label>
                                                        <input
                                                            type="file"
                                                            accept="image/*"
                                                            @change="(e) => {
                                                                const file = e.target.files[0];
                                                                if (file) {
                                                                    editingDocumentForms[document.id].thumbnailFile = file;
                                                                    const reader = new FileReader();
                                                                    reader.onload = (ev) => {
                                                                        editingDocumentForms[document.id].thumbnailPreview = ev.target.result;
                                                                    };
                                                                    reader.readAsDataURL(file);
                                                                }
                                                            }"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                        <p class="mt-1 text-xs text-brand-text-muted">サムネイル画像（JPEG、PNG、GIF、最大2MB）</p>
                                                        <div v-if="editingDocumentForms[document.id].thumbnailPreview" class="mt-2">
                                                            <img
                                                                :src="editingDocumentForms[document.id].thumbnailPreview"
                                                                alt="サムネイルプレビュー"
                                                                class="w-32 h-32 object-cover border border-brand-border rounded"
                                                            />
                                                        </div>
                                                        <div v-if="document.thumbnail_path" class="mt-2">
                                                            <label class="flex items-center">
                                                                <input
                                                                    v-model="editingDocumentForms[document.id].removeThumbnail"
                                                                    type="checkbox"
                                                                    class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                                />
                                                                <span class="ml-2 text-sm text-brand-text">サムネイルを削除</span>
                                                            </label>
                                                        </div>
                                                    </div>

                                                    <div class="flex justify-end space-x-3">
                                                        <button
                                                            type="button"
                                                            @click="cancelEditDocument(document.id)"
                                                            class="px-5 py-2.5 text-sm font-medium text-brand-text bg-brand-surface border border-brand-border rounded-lg shadow-sm hover:bg-brand-surface-2 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                        >
                                                            キャンセル
                                                        </button>
                                                        <button
                                                            type="submit"
                                                            :disabled="editingDocumentForms[document.id].processing"
                                                            class="px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:from-gray-400 disabled:to-gray-500 disabled:cursor-not-allowed transition-all duration-200"
                                                        >
                                                            <span v-if="editingDocumentForms[document.id].processing" class="inline-flex items-center">
                                                                <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                                </svg>
                                                                更新中...
                                                            </span>
                                                            <span v-else class="inline-flex items-center">
                                                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                                </svg>
                                                                更新
                                                            </span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <div v-else class="text-sm text-brand-text-muted">
                                    資料が登録されていません。
                                </div>
                            </div>

                            <!-- 会場管理（予約フォームの場合のみ） -->
                            <div v-if="event.form_type === 'reservation' || event.form_type === 'reservation_hakama' || event.form_type === 'reservation_hakama_fukui'" class="border-t border-brand-border pt-6">
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg font-semibold">会場管理</h3>
                                    <button
                                        @click="showAddVenueForm = !showAddVenueForm"
                                        class="group relative inline-flex items-center px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                    >
                                        <svg v-if="!showAddVenueForm" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                        </svg>
                                        <svg v-else class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                        {{ showAddVenueForm ? 'キャンセル' : '会場を追加' }}
                                    </button>
                                </div>

                                <!-- 会場追加フォーム -->
                                <div v-if="showAddVenueForm" class="mb-6 p-4 bg-brand-surface-2 rounded-lg">
                                    <form @submit.prevent="addVenue">
                                        <div class="space-y-4">
                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">会場名 <span class="text-red-500">*</span></label>
                                                <input
                                                    v-model="newVenueForm.name"
                                                    type="text"
                                                    list="venue-list"
                                                    required
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                    placeholder="既存の会場を選択するか、新規会場名を入力"
                                                />
                                                <datalist id="venue-list">
                                                    <option v-for="venue in allVenues" :key="venue.id" :value="venue.name">
                                                        {{ venue.name }}
                                                    </option>
                                                </datalist>
                                                <div v-if="newVenueForm.errors.name" class="mt-1 text-sm text-red-600">{{ newVenueForm.errors.name }}</div>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">説明</label>
                                                <textarea
                                                    v-model="newVenueForm.description"
                                                    rows="2"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                ></textarea>
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">住所</label>
                                                <input
                                                    v-model="newVenueForm.address"
                                                    type="text"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                />
                                            </div>

                                            <div>
                                                <label class="block text-sm font-medium text-brand-text mb-1">電話番号</label>
                                                <input
                                                    v-model="newVenueForm.phone"
                                                    type="tel"
                                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                />
                                            </div>

                                            <div class="flex justify-end space-x-3">
                                                <button
                                                    type="button"
                                                    @click="showAddVenueForm = false"
                                                    class="px-5 py-2.5 text-sm font-medium text-brand-text bg-brand-surface border border-brand-border rounded-lg shadow-sm hover:bg-brand-surface-2 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                >
                                                    キャンセル
                                                </button>
                                                <button
                                                    type="submit"
                                                    :disabled="newVenueForm.processing"
                                                    class="px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:from-gray-400 disabled:to-gray-500 disabled:cursor-not-allowed transition-all duration-200"
                                                >
                                                    <span v-if="newVenueForm.processing" class="inline-flex items-center">
                                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                        </svg>
                                                        追加中...
                                                    </span>
                                                    <span v-else class="inline-flex items-center">
                                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                                        </svg>
                                                        追加
                                                    </span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>

                                <!-- 会場一覧 -->
                                <div v-if="event.venues && event.venues.length > 0" class="space-y-4">
                                    <div
                                        v-for="venue in event.venues"
                                        :key="venue.id"
                                        class="p-4 border border-brand-border rounded-lg"
                                    >
                                        <div v-if="!editingVenues[venue.id]">
                                            <div class="flex justify-between items-start">
                                                <div class="flex-1">
                                                    <h4 class="font-semibold text-brand-text">{{ venue.name }}</h4>
                                                    <p v-if="venue.description" class="text-sm text-brand-text-muted mt-1">{{ venue.description }}</p>
                                                    <p v-if="venue.address" class="text-sm text-brand-text-muted mt-1">{{ venue.address }}</p>
                                                    <p v-if="venue.phone" class="text-sm text-brand-text-muted mt-1">{{ venue.phone }}</p>
                                                    <span class="inline-block mt-2 px-2 py-1 text-xs rounded-full" :class="venue.is_active ? 'bg-green-100 text-green-800' : 'bg-brand-surface-2 text-brand-text'">
                                                        {{ venue.is_active ? '有効' : '無効' }}
                                                    </span>
                                                </div>
                                                <div class="flex space-x-2 ml-4">
                                                    <button
                                                        @click="startEditVenue(venue)"
                                                        class="group relative inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                    >
                                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                        </svg>
                                                        編集
                                                    </button>
                                                    <button
                                                        @click="deleteVenue(venue.id)"
                                                        class="group relative inline-flex items-center px-4 py-2 text-sm font-medium text-white bg-gradient-to-r from-red-600 to-red-700 rounded-lg shadow-sm hover:from-red-700 hover:to-red-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 transition-all duration-200"
                                                    >
                                                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                        </svg>
                                                        削除
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div v-else class="space-y-4">
                                            <form @submit.prevent="updateVenue(venue.id)">
                                                <div class="space-y-3">
                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">会場名 <span class="text-red-500">*</span></label>
                                                        <input
                                                            v-model="editingVenueForms[venue.id].name"
                                                            type="text"
                                                            required
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">説明</label>
                                                        <textarea
                                                            v-model="editingVenueForms[venue.id].description"
                                                            rows="2"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        ></textarea>
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">住所</label>
                                                        <input
                                                            v-model="editingVenueForms[venue.id].address"
                                                            type="text"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                    </div>

                                                    <div>
                                                        <label class="block text-sm font-medium text-brand-text mb-1">電話番号</label>
                                                        <input
                                                            v-model="editingVenueForms[venue.id].phone"
                                                            type="tel"
                                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                        />
                                                    </div>

                                                    <div>
                                                        <label class="flex items-center">
                                                            <input
                                                                v-model="editingVenueForms[venue.id].is_active"
                                                                type="checkbox"
                                                                class="rounded border-brand-border text-brand-primary shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                                            />
                                                            <span class="ml-2 text-sm text-brand-text">有効</span>
                                                        </label>
                                                    </div>

                                                    <div class="flex justify-end space-x-3">
                                                        <button
                                                            type="button"
                                                            @click="cancelEditVenue(venue.id)"
                                                            class="px-5 py-2.5 text-sm font-medium text-brand-text bg-brand-surface border border-brand-border rounded-lg shadow-sm hover:bg-brand-surface-2 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-all duration-200"
                                                        >
                                                            キャンセル
                                                        </button>
                                                        <button
                                                            type="submit"
                                                            :disabled="editingVenueForms[venue.id].processing"
                                                            class="px-5 py-2.5 text-sm font-medium text-white bg-gradient-to-r from-indigo-600 to-indigo-700 rounded-lg shadow-sm hover:from-indigo-700 hover:to-indigo-800 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:from-gray-400 disabled:to-gray-500 disabled:cursor-not-allowed transition-all duration-200"
                                                        >
                                                            <span v-if="editingVenueForms[venue.id].processing" class="inline-flex items-center">
                                                                <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                                                </svg>
                                                                更新中...
                                                            </span>
                                                            <span v-else class="inline-flex items-center">
                                                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                                </svg>
                                                                更新
                                                            </span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <div v-else class="text-sm text-brand-text-muted">
                                    会場が登録されていません。
                                </div>
                            </div>

                            <!-- 統計情報 -->
                            <div>
                                <h3 class="text-lg font-semibold mb-4">統計情報</h3>
                                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div>
                                        <dt class="text-sm font-medium text-brand-text-muted">画像数</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-brand-text">{{ event.images ? event.images.length : 0 }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-sm font-medium text-brand-text-muted">予約枠数</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-brand-text">{{ event.timeslots ? event.timeslots.length : 0 }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-sm font-medium text-brand-text-muted">予約数</dt>
                                        <dd class="mt-1 text-2xl font-semibold text-brand-text">{{ event.reservations ? event.reservations.length : 0 }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <!-- 流入経路別の予約者数（このイベントのみ・全期間・キャンセル除く） -->
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <h3 class="text-lg font-semibold">流入経路別の予約者数</h3>
                                    <span class="text-xs text-brand-text-muted flex items-center gap-1">
                                        <BarChart3 :size="12" />このイベントのみ・キャンセル除く
                                    </span>
                                </div>
                                <div v-if="utm_dist.length" class="overflow-x-auto rounded-lg border border-brand-border">
                                    <table class="min-w-full divide-y divide-brand-border">
                                        <thead class="bg-brand-surface-2">
                                            <tr>
                                                <th class="px-4 py-2.5 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">流入経路</th>
                                                <th class="px-4 py-2.5 text-right text-xs font-medium text-brand-text-muted uppercase tracking-wider">予約者数</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-brand-surface divide-y divide-brand-border">
                                            <tr
                                                v-for="row in utm_dist"
                                                :key="row.source"
                                                class="hover:bg-brand-surface-2 cursor-help focus:outline-none focus-visible:bg-brand-surface-2"
                                                tabindex="0"
                                                @mouseenter="showUtmTooltip(row.source, $event)"
                                                @mouseleave="scheduleHideUtmTooltip"
                                                @focus="showUtmTooltip(row.source, $event)"
                                                @blur="scheduleHideUtmTooltip"
                                            >
                                                <td class="px-4 py-2.5 text-sm text-brand-text">{{ row.source }}</td>
                                                <td class="px-4 py-2.5 text-sm text-brand-text text-right tabular-nums">{{ row.count }}</td>
                                            </tr>
                                        </tbody>
                                        <tfoot class="bg-brand-surface-2 border-t border-brand-border">
                                            <tr>
                                                <td class="px-4 py-2.5 text-sm font-semibold text-brand-text">合計</td>
                                                <td class="px-4 py-2.5 text-sm font-semibold text-brand-text text-right tabular-nums">{{ utmTotal }}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                                <div v-else class="h-32 flex items-center justify-center text-brand-text-muted text-sm">
                                    データがありません
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 流入経路別の予約者数：行ホバー時の予約者一覧ツールチップ（1つを使い回し、画面内に収まる位置へ固定表示） -->
        <Teleport to="body">
            <div
                v-if="utmTooltip.source !== null"
                role="tooltip"
                class="fixed z-50 w-80 rounded-md border border-brand-border bg-brand-surface shadow-lg text-xs text-brand-text"
                :style="{ left: utmTooltip.left + 'px', top: utmTooltip.top + 'px' }"
                @mouseenter="cancelHideUtmTooltip"
                @mouseleave="scheduleHideUtmTooltip"
            >
                <div class="px-3 py-2 border-b border-brand-border bg-brand-surface-2 rounded-t-md flex items-center justify-between">
                    <span class="font-semibold">{{ utmTooltip.source }}</span>
                    <span class="text-brand-text-muted tabular-nums">{{ utmTooltipMembers.length }}件</span>
                </div>
                <ul v-if="utmTooltipMembers.length" class="max-h-64 overflow-y-auto divide-y divide-brand-border">
                    <li
                        v-for="m in utmTooltipMembers"
                        :key="m.id"
                        class="px-3 py-1.5 flex items-start justify-between gap-3"
                    >
                        <span class="min-w-0">
                            <span class="block text-sm text-brand-text truncate">{{ m.name || '—' }}</span>
                            <span v-if="m.furigana" class="block text-[11px] text-brand-text-muted truncate">{{ m.furigana }}</span>
                        </span>
                        <span class="shrink-0 text-brand-text-muted whitespace-nowrap tabular-nums">{{ m.reservation_datetime || '—' }}</span>
                    </li>
                </ul>
                <div v-else class="px-3 py-3 text-brand-text-muted">該当する予約者がいません</div>
            </div>
        </Teleport>

        <!-- URL発行モーダル -->
        <transition name="modal">
            <div
                v-if="showUrlModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showUrlModal = false"
            >
                <div class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-gradient-to-r from-indigo-50 to-purple-50">
                        <h3 class="text-xl font-bold text-brand-text flex items-center gap-2">
                            <svg class="w-6 h-6 text-brand-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            URL発行
                        </h3>
                        <button
                            @click="showUrlModal = false"
                            class="text-brand-text-subtle hover:text-brand-text-muted hover:bg-brand-surface-2 rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- コンテンツ -->
                    <div class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <!-- UTMソース入力 -->
                            <div>
                                <label class="block text-sm font-medium text-brand-text mb-2">
                                    UTMソース
                                </label>
                                <input
                                    type="text"
                                    v-model="utmSourceInput"
                                    list="utm-sources-list"
                                    placeholder="UTMソースを入力または選択"
                                    class="w-full px-4 py-2 border border-brand-border rounded-lg focus:ring-brand-primary focus:border-brand-primary"
                                />
                                <datalist id="utm-sources-list">
                                    <option
                                        v-for="source in props.utmSources"
                                        :key="source.id"
                                        :value="source.name"
                                    />
                                </datalist>
                            </div>

                            <!-- URL発行ボタン -->
                            <div>
                                <button
                                    @click="generateUrl"
                                    :disabled="!utmSourceInput || isGeneratingUrl"
                                    class="w-full inline-flex items-center justify-center px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary disabled:bg-gray-400 disabled:cursor-not-allowed transition-colors"
                                >
                                    <svg v-if="isGeneratingUrl" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <svg v-else class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                    </svg>
                                    {{ isGeneratingUrl ? 'URL生成中...' : 'URL発行' }}
                                </button>
                            </div>

                            <!-- 生成されたURL表示 -->
                            <div v-if="generatedUrl">
                                <label class="block text-sm font-medium text-brand-text mb-2">
                                    生成されたURL
                                </label>
                                <div class="flex items-center gap-2">
                                    <input
                                        type="text"
                                        :value="generatedUrl"
                                        readonly
                                        class="flex-1 px-4 py-2 border border-brand-border rounded-lg bg-brand-surface-2 text-sm font-mono"
                                    />
                                    <button
                                        @click="copyToClipboard"
                                        class="inline-flex items-center px-4 py-2 bg-brand-primary text-white rounded-lg hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-brand-primary transition-colors"
                                    >
                                        <svg v-if="!copied" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                        </svg>
                                        <svg v-else class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                        </svg>
                                        {{ copied ? 'コピーしました' : 'コピー' }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <!-- サムネイル選択用 MediaPicker -->
        <MediaPicker
            :show="showThumbnailPicker"
            @close="showThumbnailPicker = false"
            @select="selectThumbnail"
        />
    </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import ActionButton from '@/Components/ActionButton.vue';
import EventNavigation from '@/Components/EventNavigation.vue';
import MediaPicker from '@/Components/MediaPicker.vue';
import { BarChart3 } from 'lucide-vue-next';
import GtmTagSelect from '@/Components/GtmTagSelect.vue';
import GoogleCalendarColorSelect from '@/Components/GoogleCalendarColorSelect.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import axios from 'axios';
import { formatDateJa, formatDateInputValueJa } from '@/utils/dateFormat';

const props = defineProps({
    event: Object,
    backUrl: String,
    allVenues: Array,
    allShops: Array,
    gtmTags: { type: Array, default: () => [] },
    allDocuments: Array,
    utmSources: Array,
    utm_dist: { type: Array, default: () => [] },
    utm_members: { type: Object, default: () => ({}) },
});

// 流入経路別の予約者数の合計（表の合計行用）
const utmTotal = computed(() => props.utm_dist.reduce((sum, row) => sum + Number(row.count || 0), 0));

// 流入経路の行ホバーで出す予約者一覧ツールチップ。
// 行の直下（下に収まらなければ直上）に固定表示し、横方向は画面内に収める。
// 一覧は最大高さ（max-h-64）で縦スクロールし、ツールチップ上にマウスが乗っている間は閉じない。
const UTM_TOOLTIP_WIDTH = 320;   // w-80
const UTM_TOOLTIP_MAX_HEIGHT = 300; // ヘッダー + max-h-64 の目安
const utmTooltip = reactive({ source: null, left: 0, top: 0 });
let utmTooltipHideTimer = null;
const utmTooltipMembers = computed(() => (utmTooltip.source === null ? [] : (props.utm_members[utmTooltip.source] || [])));
const cancelHideUtmTooltip = () => {
    if (utmTooltipHideTimer) {
        clearTimeout(utmTooltipHideTimer);
        utmTooltipHideTimer = null;
    }
};
const showUtmTooltip = (source, e) => {
    cancelHideUtmTooltip();
    const rect = e.currentTarget.getBoundingClientRect();
    const margin = 8;
    const spaceBelow = window.innerHeight - rect.bottom;
    const top = spaceBelow >= UTM_TOOLTIP_MAX_HEIGHT || rect.top < UTM_TOOLTIP_MAX_HEIGHT
        ? rect.bottom
        : Math.max(margin, rect.top - UTM_TOOLTIP_MAX_HEIGHT);
    const left = Math.min(Math.max(margin, rect.left + 16), window.innerWidth - UTM_TOOLTIP_WIDTH - margin);
    utmTooltip.source = source;
    utmTooltip.left = left;
    utmTooltip.top = top;
};
const scheduleHideUtmTooltip = () => {
    cancelHideUtmTooltip();
    utmTooltipHideTimer = setTimeout(() => { utmTooltip.source = null; }, 150);
};

const isEditing = ref(false);
const showAddVenueForm = ref(false);
const editingVenues = reactive({});
const editingVenueForms = reactive({});
const showAddDocumentForm = ref(false);
const editingDocuments = reactive({});
const editingDocumentForms = reactive({});
const documents = ref(props.allDocuments || []);
const successTextError = ref('');
const slugError = ref('');

// URL発行モーダル関連
const showUrlModal = ref(false);
const utmSourceInput = ref('');
const generatedUrl = ref('');
const copied = ref(false);
const isGeneratingUrl = ref(false);

// URLを生成
const generateUrl = async () => {
    if (!utmSourceInput.value || !utmSourceInput.value.trim()) {
        alert('UTMソースを入力してください。');
        return;
    }

    isGeneratingUrl.value = true;
    try {
        const response = await axios.post(route('admin.events.generate-url', props.event.id), {
            utm_source: utmSourceInput.value.trim(),
        });

        if (response.data.success) {
            generatedUrl.value = response.data.url;
        }
    } catch (error) {
        console.error('URLの生成に失敗しました:', error);
        alert('URLの生成に失敗しました。');
    } finally {
        isGeneratingUrl.value = false;
    }
};

// クリップボードにコピー
const copyToClipboard = async () => {
    if (!generatedUrl.value) {
        return;
    }
    try {
        await navigator.clipboard.writeText(generatedUrl.value);
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } catch (err) {
        console.error('クリップボードへのコピーに失敗しました:', err);
        alert('クリップボードへのコピーに失敗しました。');
    }
};

// モーダルを開いたときに選択をリセット
const openUrlModal = () => {
    utmSourceInput.value = '';
    generatedUrl.value = '';
    copied.value = false;
    showUrlModal.value = true;
};

// 資料一覧を更新
const refreshDocuments = async () => {
    try {
        const response = await axios.get(route('admin.documents.index'));
        documents.value = response.data || [];
    } catch (error) {
        console.error('資料一覧の取得に失敗しました:', error);
    }
};
const pdfFileInput = ref(null);
const thumbnailFileInput = ref(null);
const uploadingDocument = ref(false);
const newDocument = ref({
    name: '',
    description: '',
    pdfFile: null,
    thumbnailFile: null,
    thumbnailPreview: null,
});

const editForm = useForm({
    title: props.event.title,
    slug: props.event.slug || '',
    slug_aliases: Array.isArray(props.event.slug_aliases) ? [...props.event.slug_aliases] : [],
    description: props.event.description || '',
    form_type: props.event.form_type,
    start_at: formatDateInputValueJa(props.event.start_at),
    end_at: formatDateInputValueJa(props.event.end_at),
    is_public: props.event.is_public,
    utm_analytics_enabled: props.event.utm_analytics_enabled ?? false,
    shop_ids: props.event.shops ? props.event.shops.map(shop => shop.id) : [],
    document_ids: props.event.documents ? props.event.documents.map(doc => doc.id) : [],
    gtm_tag_id: props.event.gtm_tag_id ?? null,
    google_calendar_color_id: props.event.google_calendar_color_id ?? null,
    success_text: props.event.success_text || '',
    ended_message_text: props.event.ended_message_text || '',
    schedule_mismatch_url: props.event.schedule_mismatch_url || '',
    thumbnail_media_file_id: props.event.thumbnail_media_file_id || null,
    thumbnail_path: props.event.thumbnail_path || null,
    thumbnail_storage_disk: props.event.thumbnail_storage_disk || 'public',
});

// サムネイル選択用
const showThumbnailPicker = ref(false);
const thumbnailPreviewUrl = ref(props.event.thumbnail_url || null);

const selectThumbnail = (selectedMedia) => {
    if (selectedMedia && selectedMedia.length > 0) {
        const media = selectedMedia[0];
        editForm.thumbnail_media_file_id = media.id;
        editForm.thumbnail_path = media.path;
        editForm.thumbnail_storage_disk = media.storage_disk || 'public';
        thumbnailPreviewUrl.value = media.url;
    }
    showThumbnailPicker.value = false;
};

const clearThumbnail = () => {
    editForm.thumbnail_media_file_id = null;
    editForm.thumbnail_path = null;
    editForm.thumbnail_storage_disk = 'public';
    thumbnailPreviewUrl.value = null;
};

const newVenueForm = useForm({
    name: '',
    description: '',
    address: '',
    phone: '',
    is_active: true,
});

const addVenue = () => {
    // datalistから選択された既存会場かチェック
    const existingVenue = props.allVenues.find(v => v.name === newVenueForm.name);
    
    if (existingVenue) {
        // 既存会場を関連付け
        router.post(route('admin.events.venues.store', props.event.id), {
            venue_id: existingVenue.id,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                showAddVenueForm.value = false;
                newVenueForm.reset();
            },
        });
    } else if (newVenueForm.name) {
        // 新規会場を作成
        newVenueForm.post(route('admin.events.venues.store', props.event.id), {
            preserveScroll: true,
            onSuccess: () => {
                showAddVenueForm.value = false;
                newVenueForm.reset();
            },
        });
    }
};

const startEditVenue = (venue) => {
    editingVenues[venue.id] = true;
    editingVenueForms[venue.id] = useForm({
        name: venue.name,
        description: venue.description || '',
        address: venue.address || '',
        phone: venue.phone || '',
        is_active: venue.is_active,
    });
};

const cancelEditVenue = (venueId) => {
    editingVenues[venueId] = false;
    delete editingVenueForms[venueId];
};

const updateVenue = (venueId) => {
    editingVenueForms[venueId].transform((data) => ({
        ...data,
        _method: 'PUT',
    })).post(route('admin.venues.update', venueId), {
        preserveScroll: true,
        onSuccess: () => {
            editingVenues[venueId] = false;
            delete editingVenueForms[venueId];
        },
    });
};

const deleteVenue = (venueId) => {
    if (confirm('本当に削除しますか？')) {
        router.delete(route('admin.events.venues.destroy', [props.event.id, venueId]), {
            preserveScroll: true,
        });
    }
};

const startEdit = () => {
    isEditing.value = true;
    editForm.title = props.event.title;
    editForm.slug = props.event.slug || '';
    editForm.slug_aliases = Array.isArray(props.event.slug_aliases) ? [...props.event.slug_aliases] : [];
    editForm.description = props.event.description || '';
    editForm.form_type = props.event.form_type;
    editForm.start_at = formatDateInputValueJa(props.event.start_at);
    editForm.end_at = formatDateInputValueJa(props.event.end_at);
    editForm.is_public = props.event.is_public;
    editForm.utm_analytics_enabled = props.event.utm_analytics_enabled ?? false;
    editForm.shop_ids = props.event.shops ? props.event.shops.map(shop => shop.id) : [];
    editForm.document_ids = props.event.documents ? props.event.documents.map(doc => doc.id) : [];
    editForm.gtm_tag_id = props.event.gtm_tag_id ?? null;
    editForm.google_calendar_color_id = props.event.google_calendar_color_id ?? null;
    editForm.success_text = props.event.success_text || '';
    editForm.ended_message_text = props.event.ended_message_text || '';
    editForm.schedule_mismatch_url = props.event.schedule_mismatch_url || '';
    successTextError.value = '';
    slugError.value = '';
};

const cancelEdit = () => {
    isEditing.value = false;
    editForm.reset();
    editForm.clearErrors();
    successTextError.value = '';
    slugError.value = '';
};

// slugのバリデーション
const validateSlug = () => {
    slugError.value = '';
    
    if (!editForm.slug) {
        return;
    }
    
    // マルチバイト文字のチェック
    if (/[^\x00-\x7F]/.test(editForm.slug)) {
        slugError.value = 'スラッグには英数字、ハイフン、アンダースコアのみ使用できます。マルチバイト文字は使用できません。';
        return;
    }
    
    // 英数字、ハイフン、アンダースコアのみ許可
    if (!/^[a-zA-Z0-9_-]+$/.test(editForm.slug)) {
        slugError.value = 'スラッグには英数字、ハイフン(-)、アンダースコア(_)のみ使用できます。';
        return;
    }
};

// success_textのバリデーション
const validateSuccessText = () => {
    successTextError.value = '';
    
    if (!editForm.success_text) {
        return;
    }
    
    // マルチバイト文字のチェック
    if (/[^\x00-\x7F]/.test(editForm.success_text)) {
        successTextError.value = '成功ページURLテキストには英数字、ハイフン、アンダースコアのみ使用できます。マルチバイト文字は使用できません。';
        return;
    }
    
    // 英数字、ハイフン、アンダースコアのみ許可
    if (!/^[a-zA-Z0-9_-]+$/.test(editForm.success_text)) {
        successTextError.value = '成功ページURLテキストには英数字、ハイフン(-)、アンダースコア(_)のみ使用できます。';
        return;
    }
};

const updateEvent = () => {
    // slugのバリデーション
    validateSlug();
    if (slugError.value) {
        return;
    }
    
    // success_textのバリデーション
    validateSuccessText();
    if (successTextError.value) {
        return;
    }

    // slug_aliases: 空文字を除き重複を除去して送信
    const aliases = Array.isArray(editForm.slug_aliases)
        ? editForm.slug_aliases.map((a) => String(a).trim()).filter((a) => a !== '')
        : [];
    editForm.slug_aliases = [...new Set(aliases)];
    
    editForm.transform((data) => ({
        ...data,
        _method: 'PUT',
    })).post(route('admin.events.update', props.event.id), {
        preserveScroll: true,
        onSuccess: () => {
            isEditing.value = false;
            successTextError.value = '';
            slugError.value = '';
            // 資料一覧を更新
            refreshDocuments();
        },
    });
};

const getFormTypeLabel = (formType) => {
    const labels = {
        reservation: '振袖予約',
        reservation_hakama: '袴予約（岡山）',
        reservation_hakama_fukui: '袴予約（福井）',
        document: '資料請求',
        contact: '問い合わせ',
    };
    return labels[formType] || formType;
};

const formatDate = (date) => {
    if (!date) return '常時受付中';
    return formatDateJa(date);
};

// 資料管理機能
const handlePdfFileChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        newDocument.value.pdfFile = file;
    }
};

const removePdfFile = () => {
    newDocument.value.pdfFile = null;
    if (pdfFileInput.value) {
        pdfFileInput.value.value = '';
    }
};

const handleThumbnailFileChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        newDocument.value.thumbnailFile = file;
        const reader = new FileReader();
        reader.onload = (e) => {
            newDocument.value.thumbnailPreview = e.target.result;
        };
        reader.readAsDataURL(file);
    }
};

const removeThumbnailFile = () => {
    newDocument.value.thumbnailFile = null;
    newDocument.value.thumbnailPreview = null;
    if (thumbnailFileInput.value) {
        thumbnailFileInput.value.value = '';
    }
};

const uploadDocument = async () => {
    if (!newDocument.value.name || !newDocument.value.pdfFile) {
        return;
    }

    uploadingDocument.value = true;

    try {
        const formData = new FormData();
        formData.append('name', newDocument.value.name);
        formData.append('description', newDocument.value.description || '');
        formData.append('pdf_file', newDocument.value.pdfFile);
        
        if (newDocument.value.thumbnailFile) {
            formData.append('thumbnail_file', newDocument.value.thumbnailFile);
        }

        const response = await axios.post(route('admin.documents.store'), formData, {
            headers: {
                'Content-Type': 'multipart/form-data',
            },
        });

        if (response.data.success) {
            // 資料一覧を更新
            await refreshDocuments();
            // フォームに選択状態で追加
            if (!editForm.document_ids.includes(response.data.document.id)) {
                editForm.document_ids.push(response.data.document.id);
            }
            // フォームをリセット
            newDocument.value = {
                name: '',
                description: '',
                pdfFile: null,
                thumbnailFile: null,
                thumbnailPreview: null,
            };
            if (pdfFileInput.value) {
                pdfFileInput.value.value = '';
            }
            if (thumbnailFileInput.value) {
                thumbnailFileInput.value.value = '';
            }
            showAddDocumentForm.value = false;
        }
    } catch (error) {
        console.error('資料のアップロードに失敗しました:', error);
        alert('資料のアップロードに失敗しました。');
    } finally {
        uploadingDocument.value = false;
    }
};

const startEditDocument = (document) => {
    editingDocuments[document.id] = true;
    editingDocumentForms[document.id] = useForm({
        name: document.name,
        description: document.description || '',
        pdfFile: null,
        thumbnailFile: null,
        thumbnailPreview: document.thumbnail_url || null,
        removeThumbnail: false,
    });
};

const cancelEditDocument = (documentId) => {
    editingDocuments[documentId] = false;
    delete editingDocumentForms[documentId];
};

const updateDocument = async (documentId) => {
    const form = editingDocumentForms[documentId];
    
    try {
        const formData = new FormData();
        formData.append('name', form.name);
        formData.append('description', form.description || '');
        formData.append('_method', 'PUT');
        
        if (form.pdfFile) {
            formData.append('pdf_file', form.pdfFile);
        }
        
        if (form.thumbnailFile) {
            formData.append('thumbnail_file', form.thumbnailFile);
        }
        
        if (form.removeThumbnail) {
            formData.append('remove_thumbnail', '1');
        }

        const response = await axios.post(route('admin.documents.update', documentId), formData, {
            headers: {
                'Content-Type': 'multipart/form-data',
            },
        });

        if (response.data.success) {
            // 資料一覧を更新
            await refreshDocuments();
            // イベントの資料も更新
            const eventDocIndex = props.event.documents.findIndex(d => d.id === documentId);
            if (eventDocIndex !== -1) {
                props.event.documents[eventDocIndex] = response.data.document;
            }
            editingDocuments[documentId] = false;
            delete editingDocumentForms[documentId];
        }
    } catch (error) {
        console.error('資料の更新に失敗しました:', error);
        alert('資料の更新に失敗しました。');
    }
};

const deleteDocument = async (documentId) => {
    if (!confirm('本当に削除しますか？')) {
        return;
    }

    try {
        const response = await axios.delete(route('admin.documents.destroy', documentId));

        if (response.data.success) {
            // 資料一覧を更新
            await refreshDocuments();
            // フォームからも削除
            editForm.document_ids = editForm.document_ids.filter(id => id !== documentId);
            // イベントの資料からも削除
            if (props.event.documents) {
                props.event.documents = props.event.documents.filter(d => d.id !== documentId);
            }
        }
    } catch (error) {
        console.error('資料の削除に失敗しました:', error);
        alert('資料の削除に失敗しました。');
    }
};
</script>

<style scoped>
/* モーダルアニメーション */
.modal-enter-active,
.modal-leave-active {
  transition: opacity 0.1s ease;
}

.modal-enter-active .relative,
.modal-leave-active .relative {
  transition: transform 0.1s ease, opacity 0.1s ease;
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .relative,
.modal-leave-to .relative {
  transform: scale(0.98) translateY(-10px);
  opacity: 0;
}
</style>

