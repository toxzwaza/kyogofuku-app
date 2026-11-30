<template>
    <Head :title="`顧客詳細 - ${customer.name}`" />

    <AdminLayout
        :breadcrumb="[
            { label: '顧客', href: route('admin.customers.index') },
            { label: '顧客一覧', href: route('admin.customers.index') },
            { label: customer.name || `#${customer.id}` },
        ]"
    >
        <UiPageHeader
            :title="`顧客詳細 - ${customer.name || `#${customer.id}`}`"
        >
            <template #actions>
                <UiButton variant="ghost" :href="route('admin.customers.index')">
                    <template #leading><ArrowLeft :size="14" /></template>
                    一覧に戻る
                </UiButton>
                <UiButton variant="danger" @click="openDeleteConfirmModal">
                    <template #leading><Trash2 :size="14" /></template>
                    削除
                </UiButton>
            </template>
        </UiPageHeader>

        <div>
            <div class="mx-auto">
                <div
                    v-if="$page.props.success"
                    class="mb-4 p-3 rounded bg-green-100 text-green-800 border border-green-200"
                >
                    {{ $page.props.success }}
                </div>

                <!-- 顧客サマリーパネル (Phase 4-C) -->
                <CustomerSummaryPanel :customer="customer" class="mb-6" />

                <UiTabs v-model="activeTab" :tabs="tabs">
                    <!-- 概要タブ: 顧客タグ・基本情報 -->
                    <template #overview>
                        <div class="space-y-4 max-w-3xl">
          <!-- 顧客タグ -->
          <UiCard variant="default" padding="md" class="overflow-visible">
            <template #header>
              <div class="flex items-center justify-between">
                <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                  <Tag :size="15" class="text-brand-primary" />
                  顧客タグ
                </h3>
                <UiButton variant="primary" size="sm" @click="openTagModal">
                  <template #leading><Plus :size="13" /></template>
                  タグを追加
                </UiButton>
              </div>
            </template>
            <div v-if="customer.tags && customer.tags.length > 0" class="flex flex-wrap gap-2">
              <div
                v-for="tag in customer.tags"
                :key="tag.id"
                role="button"
                tabindex="0"
                class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium cursor-pointer hover:ring-2 hover:ring-offset-1 hover:ring-brand-primary/40 transition-shadow"
                :class="{ 'relative group cursor-help': tag.pivot?.note }"
                :style="{
                  backgroundColor: tag.color ? tag.color + '20' : 'rgb(var(--color-surface-2) / 1)',
                  color: tag.color || 'rgb(var(--color-text-muted) / 1)',
                  border: `1px solid ${tag.color || 'rgb(var(--color-border) / 1)'}`,
                }"
                @click="openEditTagModal(tag)"
                @keydown.enter.prevent="openEditTagModal(tag)"
              >
                <span>{{ tag.name }}</span>
                <MessageSquare v-if="tag.pivot?.note" :size="12" class="ml-1 text-brand-text-subtle" />
                <div
                  v-if="tag.pivot?.note"
                  class="tag-note-tooltip absolute left-1/2 -translate-x-1/2 bottom-full mb-2 w-80 opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-200 z-[100] pointer-events-none"
                >
                  <div class="tag-note-tooltip__inner">
                    <div class="tag-note-tooltip__header">
                      <MessageSquare :size="13" class="text-ai-300" />
                      <span>タグ付け理由・補足</span>
                    </div>
                    <div class="tag-note-tooltip__body">
                      <p class="tag-note-tooltip__text">{{ tag.pivot.note }}</p>
                    </div>
                    <div class="tag-note-tooltip__arrow" aria-hidden="true"></div>
                  </div>
                </div>
                <button
                  type="button"
                  class="ml-2 text-brand-text-muted hover:text-brand-danger shrink-0"
                  title="タグを削除"
                  @click.stop="removeTag(tag.id)"
                >
                  <XIcon :size="13" />
                </button>
              </div>
            </div>
            <div v-else class="text-sm text-brand-text-muted">タグが設定されていません</div>
          </UiCard>

          <!-- 基本情報 -->
          <UiCard variant="default" padding="lg">
            <template #header>
              <div class="flex items-center justify-between flex-wrap gap-2">
                <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                  <User :size="15" class="text-brand-primary" />
                  基本情報
                </h3>
                <div class="flex items-center gap-2">
                  <UiButton variant="ghost" size="sm" :href="route('admin.customers.additional-info', customer.id)">
                    <template #leading><FileText :size="13" /></template>
                    追加情報
                  </UiButton>
                  <UiButton variant="primary" size="sm" @click="showEditCustomerModal = true">
                    <template #leading><Pencil :size="13" /></template>
                    編集
                  </UiButton>
                </div>
              </div>
            </template>

            <UiDetailSection title="プロフィール" :icon="UserCircle" :cols="2">
              <UiDetailField label="顧客名" :value="customer.name" :icon="User" highlight />
              <UiDetailField label="ふりがな" :value="customer.kana || '—'" :icon="Type" />
              <UiDetailField label="生年月日" :value="customer.birth_date || '—'" :icon="Cake" />
              <UiDetailField label="成人年度" :value="customer.coming_of_age_year || '—'" :icon="Sparkles" />
              <UiDetailField label="成人式エリア" :value="customer.ceremony_area?.name || '—'" :icon="MapPin" />
              <UiDetailField label="保護者名" :value="customer.guardian_name || '—'" :icon="Users" />
              <UiDetailField label="担当店舗" :value="customer.shop?.name || '—'" :icon="Building2" />
            </UiDetailSection>

            <UiDetailSection title="成人式情報" :icon="Sparkles" :cols="2">
              <UiDetailField label="仕度会場（推奨）" :value="customer.seijin_preparation_venue || '—'" :icon="MapPin" />
              <UiDetailField label="時間（推奨）" :value="customer.seijin_preparation_time || '—'" :icon="Clock" />
              <UiDetailField label="他店お支度" :value="customer.other_store_preparation ? 'あり' : 'なし'" :icon="Info" />
              <template v-if="customer.other_store_preparation">
                <UiDetailField label="美容室名（推奨）" :value="customer.other_store_salon_name || '—'" :icon="Building2" />
                <UiDetailField label="美容室 住所" :value="customer.other_store_salon_address || '—'" :icon="Home" />
                <UiDetailField label="美容室 電話" :value="customer.other_store_salon_phone || '—'" :icon="Phone" mono />
                <UiDetailField label="着物発送日" :value="customer.kimono_ship_date ? formatDateJa(customer.kimono_ship_date) : '—'" :icon="Clock" />
              </template>
            </UiDetailSection>

            <SeijinPrepPanel :customer-id="customer.id" :customer-shop-id="customer.shop_id" />

            <UiDetailSection title="連絡先" :icon="Phone" :cols="2">
              <UiDetailField label="電話番号" :value="customer.phone_number || '—'" :icon="Phone" mono />
              <UiDetailField label="メールアドレス" :value="customer.email || '—'" :icon="Mail" mono />
              <UiDetailField label="郵便番号" :value="formatPostalCode(customer.postal_code)" :icon="MapPin" />
              <UiDetailField label="住所" :value="customer.address || '—'" :icon="Home" :span="2" />
            </UiDetailSection>

            <UiDetailSection title="システム情報" :icon="Clock" :cols="2">
              <UiDetailField label="登録日" :value="formatDateTime(customer.created_at)" :icon="Clock" />
              <UiDetailField label="最終更新日" :value="formatDateTime(customer.updated_at)" :icon="Clock" />
            </UiDetailSection>

            <UiDetailSection v-if="customer.remarks" title="備考" :icon="FileText" :cols="1" tight>
              <div class="rounded-soft border border-brand-border bg-brand-surface-2 p-4">
                <p class="text-sm text-brand-text whitespace-pre-wrap leading-relaxed">{{ customer.remarks }}</p>
              </div>
            </UiDetailSection>
          </UiCard>
                        </div>
                    </template>

                    <!-- 詳細情報タブ: 追加情報・参加イベント・成約・制約・前撮り・顧客写真 -->
                    <template #info>
                        <div class="space-y-4 max-w-5xl">
                        <!-- 追加情報セクション（振袖アンケート）※customerの項目はcustomerから、それ以外はadditional_infoから表示 -->
                        <UiCard v-if="hasAdditionalInfo" variant="default" padding="lg">
                            <template #header>
                                <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                                    <ClipboardList :size="15" class="text-brand-primary" />
                                    追加情報（振袖アンケート）
                                </h3>
                            </template>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- 記入日（additional_info のみ） -->
                                <div v-if="formatAdditionalInfoDate(ai, 'entry_date')" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">記入日</label>
                                    <p class="text-base font-medium text-brand-text">{{ formatAdditionalInfoDate(ai, 'entry_date') }}</p>
                                </div>
                                <!-- お名前・ふりがな（お嬢様）＝ customer -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お名前（お嬢様）</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.name || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">ふりがな（お嬢様）</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.kana || '-' }}</p>
                                </div>
                                <!-- お名前・ふりがな（お母様）＝ customer -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お名前（お母様）</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.guardian_name || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">ふりがな（お母様）</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.guardian_name_kana || '-' }}</p>
                                </div>
                                <!-- お誕生日 ＝ customer -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お誕生日</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.birth_date || '-' }}</p>
                                </div>
                                <!-- 身長・足サイズ（additional_info のみ） -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">身長</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.height ? `${ai.height} cm` : '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">足サイズ</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.foot_size ? `${ai.foot_size} cm` : '-' }}</p>
                                </div>
                                <!-- 郵便番号・住所 ＝ customer -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">郵便番号</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.postal_code || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">ご住所</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.address || '-' }}</p>
                                </div>
                                <!-- お電話：ご自宅＝customer、お嬢様・お母様＝additional_info -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お電話</label>
                                    <div class="space-y-1 text-sm text-brand-text">
                                        <p v-if="customer.phone_number">ご自宅：{{ customer.phone_number }}</p>
                                        <p v-if="formatAdditionalInfoPhone(ai, 'phone_daughter')">お嬢様：{{ formatAdditionalInfoPhone(ai, 'phone_daughter') }}</p>
                                        <p v-if="formatAdditionalInfoPhone(ai, 'phone_mother')">お母様：{{ formatAdditionalInfoPhone(ai, 'phone_mother') }}</p>
                                        <p v-if="!customer.phone_number && !formatAdditionalInfoPhone(ai, 'phone_daughter') && !formatAdditionalInfoPhone(ai, 'phone_mother')">-</p>
                                    </div>
                                </div>
                                <!-- 好きな色・好きな事 -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">好きな色</label>
                                    <p class="text-base font-medium text-brand-text">{{ formatAdditionalInfoArray(ai.color) || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">好きな事</label>
                                    <p class="text-base font-medium text-brand-text">{{ formatAdditionalInfoArray(ai.hobby) || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">スポーツ（自由記入）</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.sports_detail || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お振袖の好きな柄やイメージ</label>
                                    <p class="text-base font-medium text-brand-text whitespace-pre-wrap">{{ ai.furisode_image || '-' }}</p>
                                </div>
                                <!-- 学生・ご希望 -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">卒業予定年度</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.graduation_year ? `${ai.graduation_year}年3月` : '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">卒業式にハカマ</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.hakama || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">購入／レンタル</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.plan || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">ママ振り・お振袖フォト</label>
                                    <p class="text-base font-medium text-brand-text">{{ formatAdditionalInfoArray(ai.option) || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">価格帯</label>
                                    <p class="text-base font-medium text-brand-text">{{ formatAdditionalInfoArray(ai.price) || '-' }}</p>
                                </div>
                                <!-- 進路・状況 -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">大学生（学校名）</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.university || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">短大・専門（学校名）</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.college || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">アルバイト</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.parttime || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">お勤め</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.work || '-' }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">その他（進路・状況）</label>
                                    <p class="text-base font-medium text-brand-text">{{ ai.other_status || '-' }}</p>
                                </div>
                                <!-- ご姉妹 -->
                                <div v-if="formatAdditionalInfoSisters(ai.sisters)" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">ご姉妹</label>
                                    <p class="text-base font-medium text-brand-text whitespace-pre-wrap">{{ formatAdditionalInfoSisters(ai.sisters) }}</p>
                                </div>
                                <!-- 来店動機 ＝ customer.visit_reasons（チェックボックス表示・予約フォームと同一項目） -->
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">ご来店の動機</label>
                                    <div class="space-y-2">
                                        <div
                                            v-for="reason in visitReasonOptions"
                                            :key="reason.value"
                                            class="flex items-center gap-2"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="isVisitReasonSelected(reason.value, customer.visit_reasons)"
                                                disabled
                                                class="rounded accent-gray-800 w-4 h-4"
                                            />
                                            <span class="text-sm font-medium text-brand-text">{{ reason.label }}</span>
                                            <span v-if="reason.value === 'その他' && getVisitReasonOtherText(customer.visit_reasons)" class="text-sm text-brand-text">（{{ getVisitReasonOtherText(customer.visit_reasons) }}）</span>
                                        </div>
                                        <p v-if="!hasAnyVisitReason(customer.visit_reasons)" class="text-sm text-brand-text-muted">-</p>
                                    </div>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-1">担当</label>
                                    <p class="text-base font-medium text-brand-text">{{ customer.staff_name || '-' }}</p>
                                </div>
                            </div>
                        </UiCard>

                <!-- 参加イベント -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                            <CalendarCheck :size="15" class="text-brand-primary" />
                            参加イベント
                        </h3>
                    </template>
                        <div v-if="eventReservationsList.length > 0" class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-brand-border">
                                <thead class="bg-brand-surface-2">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">予約ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">イベント名</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">予約日時</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">会場</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">担当者</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">ステータス</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">操作</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-brand-surface divide-y divide-brand-border">
                                    <tr
                                        v-for="reservation in eventReservationsList"
                                        :key="reservation.id"
                                        :class="{ 'bg-amber-50': reservation.cancel_flg }"
                                    >
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ reservation.id }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ reservation.event?.title || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ reservation.reservation_datetime ? formatDateTime(reservation.reservation_datetime) : '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ reservation.venue?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ getScheduleAssigneeNames(reservation) || '' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span
                                                v-if="reservation.cancel_flg"
                                                class="px-2 py-1 text-xs rounded-full bg-amber-100 text-amber-800"
                                            >
                                                キャンセル済み
                                            </span>
                                            <span
                                                v-else-if="reservation.status"
                                                class="px-2 py-1 text-xs rounded-full bg-brand-surface-2 text-brand-text"
                                            >
                                                {{ reservation.status }}
                                            </span>
                                            <span v-else class="text-brand-text-muted">-</span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <Link
                                                :href="route('admin.reservations.show', reservation.id)"
                                                class="inline-flex items-center gap-1 text-brand-primary hover:text-brand-primary-hover font-medium"
                                            >
                                                詳細
                                            </Link>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-center py-8 text-brand-text-muted">
                            参加イベントはありません
                        </div>
                </UiCard>

                <!-- お友達紹介 -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                            <Users :size="15" class="text-brand-primary" />
                            お友達紹介
                        </h3>
                    </template>
                    <div v-if="referredBy">
                        <div class="flex flex-wrap items-center gap-6">
                            <div>
                                <div class="text-xs text-brand-text-muted mb-1">紹介者（誰から紹介されたか）</div>
                                <Link
                                    v-if="referredBy.referrer_id"
                                    :href="route('admin.customers.show', referredBy.referrer_id)"
                                    class="text-brand-primary hover:underline font-medium text-sm"
                                >
                                    [{{ referredBy.referrer_id }}] {{ referredBy.referrer_name || '—' }}
                                </Link>
                                <span v-else class="text-sm text-brand-text-muted">—</span>
                            </div>
                            <div>
                                <div class="text-xs text-brand-text-muted mb-1">状態</div>
                                <span
                                    :class="referredBy.locked ? 'bg-green-100 text-green-900' : 'bg-amber-100 text-amber-900'"
                                    class="px-2 py-1 text-xs rounded-full"
                                >
                                    {{ referredBy.status_label }}
                                </span>
                            </div>
                            <div class="ml-auto">
                                <button
                                    v-if="!referredBy.locked && !referrerEditOpen"
                                    type="button"
                                    class="px-3 py-1.5 rounded-md text-sm border border-brand-border bg-brand-surface text-brand-text hover:bg-brand-surface-2"
                                    @click="referrerEditOpen = true"
                                >
                                    紹介者を変更
                                </button>
                                <span v-if="referredBy.locked" class="inline-flex items-center gap-1.5 text-xs text-brand-text-muted">
                                    <Lock :size="13" />
                                    ポイント反映済みのため変更できません
                                </span>
                            </div>
                        </div>
                        <div v-if="referrerEditOpen && !referredBy.locked" class="mt-5 border-t border-brand-border pt-4">
                            <label class="block text-xs font-medium text-brand-text mb-1">新しい紹介者を顧客名で検索</label>
                            <div class="relative max-w-md">
                                <input
                                    v-model="referrerSearchQuery"
                                    type="text"
                                    placeholder="顧客名を入力（2文字以上）"
                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    @input="onReferrerSearchInput"
                                />
                                <div
                                    v-if="referrerSearchResults.length"
                                    class="absolute z-20 mt-1 w-full bg-brand-surface border border-brand-border rounded-md shadow-lg max-h-64 overflow-auto"
                                >
                                    <button
                                        v-for="c in referrerSearchResults"
                                        :key="c.id"
                                        type="button"
                                        class="w-full text-left px-3 py-2 text-sm hover:bg-brand-surface-2"
                                        @click="selectReferrerCandidate(c)"
                                    >
                                        [{{ c.id }}] {{ c.name }}
                                        <span v-if="c.phone_number" class="text-brand-text-muted">／ {{ c.phone_number }}</span>
                                    </button>
                                </div>
                            </div>
                            <div v-if="selectedReferrer" class="mt-3 flex flex-wrap items-center gap-3">
                                <span class="text-sm">変更先：<b>[{{ selectedReferrer.id }}] {{ selectedReferrer.name }}</b></span>
                                <button
                                    type="button"
                                    :disabled="referrerSubmitting"
                                    class="px-3 py-1.5 rounded-md text-sm bg-brand-primary text-brand-on-primary hover:opacity-90 disabled:opacity-50"
                                    @click="submitReferrerChange"
                                >
                                    {{ referrerSubmitting ? '保存中…' : '変更を保存' }}
                                </button>
                                <button
                                    type="button"
                                    class="px-3 py-1.5 rounded-md text-sm border border-brand-border bg-brand-surface text-brand-text hover:bg-brand-surface-2"
                                    @click="cancelReferrerEdit"
                                >
                                    キャンセル
                                </button>
                            </div>
                            <div v-else class="mt-3">
                                <button
                                    type="button"
                                    class="px-3 py-1.5 rounded-md text-sm border border-brand-border bg-brand-surface text-brand-text hover:bg-brand-surface-2"
                                    @click="cancelReferrerEdit"
                                >
                                    閉じる
                                </button>
                            </div>
                            <p v-if="$page.props.errors?.referred_by" class="mt-2 text-sm text-red-600">{{ $page.props.errors.referred_by }}</p>
                        </div>
                    </div>
                    <div v-else class="text-center py-8 text-brand-text-muted">
                        お友達紹介の登録はありません
                    </div>
                </UiCard>

                <!-- 成約情報 -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <div class="flex items-center justify-between">
                            <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                                <Receipt :size="15" class="text-brand-primary" />
                                成約情報
                            </h3>
                            <UiButton variant="primary" size="sm" @click="openAddContractModal">
                                <template #leading><Plus :size="13" /></template>
                                成約追加
                            </UiButton>
                        </div>
                    </template>
                        <div v-if="customer.contracts && customer.contracts.length > 0" class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-brand-border">
                                <thead class="bg-brand-surface-2">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">成約ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">成約日</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">店舗</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">プラン</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">着物種別</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">ステータス</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">成約金額</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">安心保証</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">担当スタッフ</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">お仕度会場</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">お仕度日程</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">操作</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-brand-surface divide-y divide-brand-border">
                                    <tr
                                        v-for="contract in customer.contracts"
                                        :key="contract.id"
                                        :class="contract.deleted_at ? 'bg-brand-surface-2 opacity-75' : ''"
                                    >
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.id }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.contract_date }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.shop?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.plan?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.kimono_type }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span
                                                v-if="contract.deleted_at"
                                                class="px-2 py-1 text-xs rounded-full bg-gray-200 text-brand-text-muted"
                                            >
                                                無効
                                            </span>
                                            <span
                                                v-else
                                                class="px-2 py-1 text-xs rounded-full"
                                                :class="
                                                    (contract.status || '確定') === '確定'
                                                        ? 'bg-green-100 text-green-800'
                                                        : (contract.status || '') === 'キャンセル'
                                                            ? 'bg-brand-surface-2 text-brand-text'
                                                            : 'bg-amber-100 text-amber-800'
                                                "
                                            >
                                                {{ contract.status || '確定' }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.total_amount ? `¥${contract.total_amount.toLocaleString()}` : '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span
                                                class="px-2 py-1 text-xs rounded-full"
                                                :class="[
                                                    contract.warranty_flag ? 'bg-green-100 text-green-800' : 'bg-brand-surface-2 text-brand-text',
                                                    contract.deleted_at ? 'opacity-70' : ''
                                                ]"
                                            >
                                                {{ contract.warranty_flag ? 'あり' : 'なし' }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.user?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.preparation_venue || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm" :class="contract.deleted_at ? 'text-brand-text-muted' : 'text-brand-text'">{{ contract.preparation_date || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <button
                                                type="button"
                                                @click="openEditContractModal(contract)"
                                                class="text-brand-primary hover:text-brand-primary-hover font-medium"
                                            >
                                                編集
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-center py-8 text-brand-text-muted">
                            成約情報がありません
                        </div>
                </UiCard>

                <!-- 制約情報 -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <div class="flex items-center justify-between">
                            <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                                <Lock :size="15" class="text-brand-primary" />
                                制約情報
                            </h3>
                            <UiButton variant="primary" size="sm" :disabled="!constraintTemplatesList.length" @click="openAddConstraintModal">
                                <template #leading><Plus :size="13" /></template>
                                制約追加
                            </UiButton>
                        </div>
                    </template>
                    <div v-if="customerConstraintsList.length > 0" class="space-y-4">
                            <div
                                v-for="cc in customerConstraintsList"
                                :key="cc.id"
                                class="border border-brand-border rounded-lg p-4 bg-brand-surface-2/50"
                            >
                                <div class="flex justify-between items-start gap-3">
                                    <div class="min-w-0 flex-1">
                                        <p class="font-medium text-brand-text">{{ (cc.constraint_template || cc.constraintTemplate)?.name || '制約' }}</p>
                                        <p class="text-sm text-brand-text-muted mt-1">
                                            署名日: {{ cc.signed_at ? formatDateJa(cc.signed_at) : '-' }}
                                            <span v-if="cc.explainer_user || cc.explainerUser" class="ml-3">規約説明者: {{ (cc.explainer_user || cc.explainerUser)?.name }}</span>
                                        </p>
                                        <div
                                            v-if="cc.attachment_url"
                                            class="mt-2 flex flex-wrap items-center gap-3"
                                        >
                                            <a
                                                v-if="isConstraintAttachmentPdf(cc)"
                                                :href="cc.attachment_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 text-sm text-brand-primary hover:text-brand-primary-hover hover:underline"
                                            >
                                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                </svg>
                                                {{ cc.attachment_original_name || 'PDFを開く' }}
                                            </a>
                                            <a
                                                v-else
                                                :href="cc.attachment_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="block"
                                            >
                                                <img
                                                    :src="cc.attachment_url"
                                                    :alt="cc.attachment_original_name || '添付画像'"
                                                    class="h-20 max-w-[200px] object-contain border border-brand-border rounded bg-brand-surface"
                                                />
                                            </a>
                                        </div>
                                    </div>
                                    <div class="flex flex-col items-end gap-2 shrink-0">
                                        <img
                                            v-if="cc.signature_image"
                                            :src="cc.signature_image"
                                            alt="署名"
                                            class="h-10 w-24 object-contain border border-brand-border rounded"
                                        />
                                        <button
                                            type="button"
                                            @click="openEditConstraintModal(cc)"
                                            class="text-brand-primary hover:text-brand-primary-hover font-medium text-sm"
                                        >
                                            編集
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="text-center py-8 text-brand-text-muted">
                            制約情報がありません
                        </div>
                </UiCard>

                <!-- 前撮り情報 -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <div class="flex items-center justify-between">
                            <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                                <Camera :size="15" class="text-brand-primary" />
                                前撮り情報
                            </h3>
                            <UiButton variant="primary" size="sm" @click="openAddPhotoSlotModal">
                                <template #leading><Plus :size="13" /></template>
                                前撮り追加
                            </UiButton>
                        </div>
                    </template>

                        <div v-if="customer.photoSlots && customer.photoSlots.length > 0" class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-brand-border">
                                <thead class="bg-brand-surface-2">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">前撮り枠ID</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">詳細</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">前撮り会場</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">撮影日</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">撮影開始時刻</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">担当店舗</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">担当者</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">プラン</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">担当者用メモラベル</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">備考</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium text-brand-text-muted uppercase tracking-wider">操作</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-brand-surface divide-y divide-brand-border">
                                    <tr v-for="photoSlot in customer.photoSlots" :key="photoSlot.id">
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.id }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <span v-if="photoSlot.details_undecided" class="px-2 py-1 text-xs rounded-full bg-amber-100 text-amber-800">詳細未決定</span>
                                            <span v-else class="text-brand-text-muted">-</span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.details_undecided ? '未定' : (photoSlot.studio?.name || '-') }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.details_undecided ? '未定' : formatDateJa(photoSlot.shoot_date) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.details_undecided ? '未定' : formatTime(photoSlot.shoot_time) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">
                                            <span v-if="photoSlot.shops && photoSlot.shops.length > 0">
                                                <span v-for="(shop, index) in photoSlot.shops" :key="shop.id">
                                                    {{ shop.name }}<span v-if="index < photoSlot.shops.length - 1">, </span>
                                                </span>
                                            </span>
                                            <span v-else>-</span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.user?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.plan?.name || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-brand-text">{{ photoSlot.assignment_label || '-' }}</td>
                                        <td class="px-6 py-4 text-sm text-brand-text">{{ photoSlot.remarks || '-' }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                                            <button
                                                type="button"
                                                @click="openEditPhotoSlotModal(photoSlot)"
                                                class="text-brand-primary hover:text-brand-primary-hover font-medium"
                                            >
                                                編集
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-else class="text-center py-8 text-brand-text-muted">
                            前撮り情報がありません
                        </div>
                </UiCard>
                        </div>
                    </template>

                    <!-- 写真・アンケートタブ: 顧客写真・振袖アンケート -->
                    <template #photos>
                        <div class="space-y-4 max-w-4xl">
                <!-- 顧客写真 -->
                <UiCard variant="default" padding="lg">
                    <template #header>
                        <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                            <ImageIcon :size="15" class="text-brand-primary" />
                            顧客写真
                        </h3>
                    </template>
                        
                        <!-- 写真追加フォーム -->
                        <form @submit.prevent="storeCustomerPhoto" class="mb-6 p-4 bg-brand-surface-2 rounded-lg border border-brand-border">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-xs font-medium text-brand-text mb-1">
                                        写真種類 <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="photoForm.photo_type_id"
                                        required
                                        class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">選択してください</option>
                                        <option v-for="photoType in photoTypes" :key="photoType.id" :value="photoType.id">
                                            {{ photoType.name }}
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-brand-text mb-1">
                                        ファイル（画像・PDF） <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        ref="photoFileInputCamera"
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        class="hidden"
                                        @change="onPhotoFileChange"
                                    />
                                    <input
                                        ref="photoFileInputFile"
                                        type="file"
                                        accept="image/*,application/pdf"
                                        class="hidden"
                                        @change="onPhotoFileChange"
                                    />
                                    <div class="flex flex-nowrap gap-2">
                                        <button
                                            type="button"
                                            @click="openMediaLibrary"
                                            class="whitespace-nowrap inline-flex items-center gap-2 px-4 py-2 rounded-md border border-brand-border bg-brand-surface text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                                        >
                                            <svg class="w-5 h-5 text-brand-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H6a2 2 0 01-2-2V6z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14l2.5-3 2 2.5L14 11l2.5 3H8z" />
                                            </svg>
                                            メディアライブラリ
                                        </button>
                                        <button
                                            type="button"
                                            @click="photoFileInputCamera?.click()"
                                            class="whitespace-nowrap inline-flex items-center gap-2 px-4 py-2 rounded-md border border-brand-border bg-brand-surface text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                                        >
                                            <svg class="w-5 h-5 text-brand-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                            </svg>
                                            カメラで撮影
                                        </button>
                                        <button
                                            type="button"
                                            @click="photoFileInputFile?.click()"
                                            class="whitespace-nowrap inline-flex items-center gap-2 px-4 py-2 rounded-md border border-brand-border bg-brand-surface text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                                        >
                                            <svg class="w-5 h-5 text-brand-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                            </svg>
                                            ファイルを選択
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="mt-4">
                                <label class="block text-xs font-medium text-brand-text mb-1">
                                    備考
                                </label>
                                <textarea
                                    v-model="photoForm.remarks"
                                    rows="3"
                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    placeholder="写真に関する備考を入力"
                                ></textarea>
                            </div>
                            <!-- プレビュー画像 -->
                            <div v-if="photoPreview" class="mt-4">
                                <label class="block text-xs font-medium text-brand-text mb-2">
                                    プレビュー
                                </label>
                                <div
                                    class="relative inline-block w-32 h-32 rounded-lg overflow-hidden border border-brand-border bg-brand-surface-2 cursor-pointer group hover:border-indigo-500 transition-colors"
                                    @click="openUnsavedPhotoPreview"
                                >
                                    <img
                                        :src="photoPreview"
                                        alt="プレビュー"
                                        class="w-full h-full object-cover"
                                    />
                                </div>
                                <p class="mt-2 text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-md px-3 py-2">
                                    「写真を追加」ボタンを押して保存してください。
                                </p>
                            </div>
                            <!-- PDF 選択時プレビュー -->
                            <div v-else-if="isPdfSelected" class="mt-4">
                                <label class="block text-xs font-medium text-brand-text mb-2">
                                    選択中のファイル
                                </label>
                                <div class="inline-flex items-center gap-3 px-4 py-3 rounded-lg border border-brand-border bg-brand-surface-2">
                                    <svg class="w-8 h-8 text-red-600 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M6 2a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6H6zm7 1.5L18.5 9H13V3.5zM8.5 13h1.2c.9 0 1.5.6 1.5 1.5S10.6 16 9.7 16H9v1.5H8.5V13zm.5.9v1.2h.6c.4 0 .6-.2.6-.6s-.2-.6-.6-.6h-.6zm3.2-.9h1.1c1 0 1.7.8 1.7 2.2s-.7 2.3-1.7 2.3h-1.1V13zm.5.9v2.6h.5c.6 0 1-.5 1-1.4 0-.8-.4-1.3-1-1.3h-.5zm3.4-.9h2.2v.9h-1.7v1h1.5v.8h-1.5v1.8h-.5V13z"/>
                                    </svg>
                                    <span class="text-sm text-brand-text break-all">{{ pdfFileName }}</span>
                                </div>
                                <p class="mt-2 text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-md px-3 py-2">
                                    「写真を追加」ボタンを押して保存してください。
                                </p>
                            </div>
                            <div class="mt-4 flex justify-end">
                                <button
                                    type="submit"
                                    :disabled="photoForm.processing || mediaPhotoSubmitting || (!photoForm.photo && !selectedMediaFile)"
                                    class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    <span v-if="photoForm.processing || mediaPhotoSubmitting">アップロード中...</span>
                                    <span v-else>写真を追加</span>
                                </button>
                            </div>
                        </form>

                        <!-- メディアライブラリ選択モーダル -->
                        <div
                            v-if="showMediaLibraryModal"
                            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
                            @click.self="showMediaLibraryModal = false"
                        >
                            <div class="bg-brand-surface rounded-lg shadow-xl w-full max-w-4xl max-h-[85vh] flex flex-col">
                                <div class="flex items-center justify-between px-5 py-4 border-b border-brand-border">
                                    <h3 class="text-base font-semibold text-brand-text">メディアライブラリから選択</h3>
                                    <button type="button" class="text-brand-text-muted hover:text-brand-text" @click="showMediaLibraryModal = false">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                                <div class="px-5 py-3 border-b border-brand-border flex flex-wrap items-center gap-4">
                                    <div class="text-sm text-brand-text">
                                        タグ：<span class="font-semibold">{{ mediaLibrary.parentTag || 'タブレット画像' }}</span>（固定）
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <label class="text-xs text-brand-text-muted">配下タグ</label>
                                        <select
                                            v-model="mediaLibraryTagId"
                                            class="rounded-md border-brand-border text-sm focus:border-brand-primary focus:ring-brand-primary"
                                            @change="fetchMediaLibrary(1)"
                                        >
                                            <option value="">すべて</option>
                                            <option v-for="t in mediaLibrary.deviceTags" :key="t.id" :value="t.id">{{ t.name }}</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="flex-1 overflow-y-auto p-5">
                                    <p v-if="mediaLibraryLoading" class="text-center text-sm text-brand-text-muted py-10">読み込み中…</p>
                                    <template v-else>
                                        <p v-if="!mediaLibrary.deviceTags.length" class="text-center text-sm text-brand-text-muted py-10">
                                            「{{ mediaLibrary.parentTag }}」配下に {{ mediaLibrary.prefix }} から始まるタグがありません。
                                        </p>
                                        <p v-else-if="!mediaLibrary.mediaFiles?.data?.length" class="text-center text-sm text-brand-text-muted py-10">
                                            該当する画像がありません。
                                        </p>
                                        <div v-else class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
                                            <button
                                                v-for="m in mediaLibrary.mediaFiles.data"
                                                :key="m.id"
                                                type="button"
                                                class="group relative rounded-lg overflow-hidden border border-brand-border hover:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary"
                                                @click="selectMediaFromLibrary(m)"
                                            >
                                                <img :src="m.url" :alt="m.original_filename" loading="lazy" class="w-full h-28 object-cover" />
                                                <div class="absolute inset-x-0 bottom-0 bg-black/55 text-white text-[10px] px-1.5 py-1 truncate text-left">
                                                    {{ m.created_at }}
                                                </div>
                                            </button>
                                        </div>
                                    </template>
                                </div>
                                <div v-if="(mediaLibrary.mediaFiles?.last_page || 1) > 1" class="px-5 py-3 border-t border-brand-border flex items-center justify-center gap-3">
                                    <button
                                        type="button"
                                        :disabled="mediaLibrary.mediaFiles.current_page <= 1 || mediaLibraryLoading"
                                        class="px-3 py-1.5 rounded-md border border-brand-border text-sm disabled:opacity-40"
                                        @click="fetchMediaLibrary(mediaLibrary.mediaFiles.current_page - 1)"
                                    >
                                        前へ
                                    </button>
                                    <span class="text-xs text-brand-text-muted">{{ mediaLibrary.mediaFiles.current_page }} / {{ mediaLibrary.mediaFiles.last_page }}</span>
                                    <button
                                        type="button"
                                        :disabled="mediaLibrary.mediaFiles.current_page >= mediaLibrary.mediaFiles.last_page || mediaLibraryLoading"
                                        class="px-3 py-1.5 rounded-md border border-brand-border text-sm disabled:opacity-40"
                                        @click="fetchMediaLibrary(mediaLibrary.mediaFiles.current_page + 1)"
                                    >
                                        次へ
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- 写真一覧 -->
                        <div v-if="customer.photos && customer.photos.length > 0" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                            <div v-for="photo in customer.photos" :key="photo.id" class="relative group cursor-pointer" @click="openPhotoPreview(photo)">
                                <div class="aspect-square rounded-lg overflow-hidden border border-brand-border bg-brand-surface-2 hover:border-indigo-500 transition-colors relative">
                                    <div
                                        v-if="isPdfPhoto(photo)"
                                        class="w-full h-full flex flex-col items-center justify-center gap-2 bg-red-50 text-red-600"
                                    >
                                        <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 24 24">
                                            <path d="M6 2a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6H6zm7 1.5L18.5 9H13V3.5zM8.5 13h1.2c.9 0 1.5.6 1.5 1.5S10.6 16 9.7 16H9v1.5H8.5V13zm.5.9v1.2h.6c.4 0 .6-.2.6-.6s-.2-.6-.6-.6h-.6zm3.2-.9h1.1c1 0 1.7.8 1.7 2.2s-.7 2.3-1.7 2.3h-1.1V13zm.5.9v2.6h.5c.6 0 1-.5 1-1.4 0-.8-.4-1.3-1-1.3h-.5zm3.4-.9h2.2v.9h-1.7v1h1.5v.8h-1.5v1.8h-.5V13z"/>
                                        </svg>
                                        <span class="text-xs font-medium">PDF</span>
                                    </div>
                                    <img
                                        v-else
                                        :src="getPhotoUrl(photo)"
                                        :alt="photo.type?.name || '写真'"
                                        class="w-full h-full object-cover"
                                    />
                                    <div class="absolute top-1 right-1 flex gap-1 z-10">
                                        <button
                                            v-if="photo.storage_disk !== 's3'"
                                            type="button"
                                            class="w-7 h-7 flex items-center justify-center rounded-full bg-brand-primary text-white hover:bg-brand-primary shadow-md"
                                            title="S3 に移行"
                                            :disabled="migratingPhotoId === photo.id"
                                            @click.stop="migratePhotoToS3(photo)"
                                        >
                                            <svg v-if="migratingPhotoId !== photo.id" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                                            </svg>
                                            <span v-else class="text-xs">...</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="w-7 h-7 flex items-center justify-center rounded-full bg-red-500 text-white hover:bg-red-600 shadow-md"
                                            title="写真を削除"
                                            @click.stop="deleteCustomerPhoto(photo)"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                                <div class="mt-2 text-sm">
                                    <div class="font-medium text-brand-text">{{ photo.type?.name || '-' }}</div>
                                    <div v-if="photo.remarks" class="text-brand-text-muted text-xs mt-1 line-clamp-2">{{ photo.remarks }}</div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="text-center py-8 text-brand-text-muted">
                            写真がありません
                        </div>
                </UiCard>

                <!-- 振袖アンケート（顧客詳細からも取込・写真配置・削除が可能） -->
                <QuestionnaireBlock
                    route-base="admin.customers.questionnaire"
                    :owner-id="customer.id"
                    :photos="customer.photos || []"
                    :questionnaire="questionnaire"
                />
                        </div>
                    </template>

                    <!-- 連絡・メモタブ: LINE 連携・メッセージ・メモ -->
                    <template #comm>
                        <div class="space-y-4 max-w-4xl">
                        <CustomerLineSection :customer="customer" :shops="shops" />
                        <UiCard variant="default" padding="lg">
                            <template #header>
                                <h3 class="font-serif text-base font-semibold flex items-center gap-2 text-brand-text">
                                    <MessageSquare :size="15" class="text-brand-primary" />
                                    メモ
                                </h3>
                            </template>

                                <!-- メモ登録フォーム -->
                                <form @submit.prevent="submitNote" class="mb-6">
                                    <div>
                                        <label class="block text-sm font-medium text-brand-text mb-1">新しいメモ</label>
                                        <textarea
                                            v-model="noteForm.content"
                                            rows="4"
                                            required
                                            class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                            placeholder="メモを入力してください"
                                        ></textarea>
                                        <div v-if="noteForm.errors.content" class="mt-1 text-sm text-red-600">
                                            {{ noteForm.errors.content }}
                                        </div>
                                    </div>
                                    <button
                                        type="submit"
                                        :disabled="noteForm.processing"
                                        class="mt-2 w-full px-4 py-2 bg-brand-primary text-white rounded-md hover:bg-brand-primary-hover disabled:bg-gray-400"
                                    >
                                        {{ noteForm.processing ? "登録中..." : "メモを追加" }}
                                    </button>
                                </form>

                                <!-- メモ一覧（顧客メモ＋紐づく予約のメモを時系列で統合表示） -->
                                <div class="space-y-4">
                                    <div
                                        v-for="note in mergedNotes"
                                        :key="note.kind + '-' + note.id"
                                        class="border-b border-brand-border pb-4 last:border-b-0 last:pb-0"
                                    >
                                        <div class="flex justify-between items-start mb-2">
                                            <div>
                                                <p class="text-sm font-medium text-brand-text">
                                                    {{ note.user ? note.user.name : "不明" }}
                                                </p>
                                                <p class="text-xs text-brand-text-muted">
                                                    {{ formatDateTime(note.created_at) }}
                                                </p>
                                            </div>
                                            <button
                                                v-if="note.kind === 'customer'"
                                                type="button"
                                                @click="deleteNote(note.id)"
                                                class="text-red-600 hover:text-red-900 text-sm"
                                            >
                                                削除
                                            </button>
                                            <Link
                                                v-else-if="note.reservation"
                                                :href="route('admin.reservations.show', note.reservation.id)"
                                                class="text-xs text-brand-primary hover:underline shrink-0"
                                            >
                                                予約詳細を開く
                                            </Link>
                                        </div>
                                        <p class="text-sm text-brand-text whitespace-pre-wrap">
                                            {{ note.content }}
                                        </p>
                                    </div>
                                    <p v-if="mergedNotes.length === 0" class="text-sm text-brand-text-muted text-center py-4">
                                        メモがありません
                                    </p>
                                </div>
                        </UiCard>
                        </div>
                    </template>

                    <!-- クレジットタブ（旧：Dropbox の支払一覧表） -->
                    <template #credit>
                        <CustomerCreditPanel :customer-id="customer.id" :customer-name="customer.name" />
                    </template>

                    <!-- ポイント・ギフトタブ -->
                    <template #referral>
                        <CustomerReferralPanel :customer-id="customer.id" :referral="referral" :distributable-coupons="distributableCoupons" />
                    </template>
                </UiTabs>
            </div>
        </div>

        <!-- 基本情報編集モーダル -->
        <transition name="modal">
            <div
                v-if="showEditCustomerModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showEditCustomerModal = false"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="font-serif text-lg font-semibold text-brand-text flex items-center gap-2">
                            <Pencil :size="18" class="text-brand-primary" />
                            顧客情報編集
                        </h3>
                        <button
                            type="button"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                            @click="showEditCustomerModal = false"
                        >
                            <XIcon :size="18" />
                        </button>
                    </div>

                    <!-- コンテンツ（スクロール可能） -->
                    <form @submit.prevent="updateCustomer" class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="md:col-span-2">
                                    <p class="text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-3 flex items-center gap-2">
                                        <svg class="w-4 h-4 text-brand-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        基本情報
                                    </p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        顧客名 <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        v-model="customerForm.name"
                                        type="text"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        ふりがな
                                    </label>
                                    <input
                                        v-model="customerForm.kana"
                                        type="text"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        保護者名
                                    </label>
                                    <input
                                        v-model="customerForm.guardian_name"
                                        type="text"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        生年月日
                                    </label>
                                    <input
                                        v-model="customerForm.birth_date"
                                        type="date"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        成人年度
                                    </label>
                                    <input
                                        v-model.number="customerForm.coming_of_age_year"
                                        type="number"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        成人式エリア
                                    </label>
                                    <div class="flex gap-2 items-end">
                                        <div class="flex-1 min-w-0">
                                            <select
                                                v-model="editFormCeremonyPrefecture"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                                @change="customerForm.ceremony_area_id = null"
                                            >
                                                <option :value="null">選択してください</option>
                                                <option v-for="pref in ceremonyPrefectures" :key="pref" :value="pref">
                                                    {{ pref }}
                                                </option>
                                            </select>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <select
                                                v-model="customerForm.ceremony_area_id"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                                :disabled="!editFormCeremonyPrefecture"
                                            >
                                                <option :value="null">選択してください</option>
                                                <option v-for="area in editFormCeremonyAreasFiltered" :key="area.id" :value="area.id">
                                                    {{ area.name }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="md:col-span-2 border-t border-brand-border pt-4 mt-2">
                                    <p class="text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-3 flex items-center gap-2">
                                        <svg class="w-4 h-4 text-brand-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z" />
                                        </svg>
                                        成人式情報
                                    </p>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                仕度会場（推奨）
                                            </label>
                                            <input
                                                v-model="customerForm.seijin_preparation_venue"
                                                type="text"
                                                list="seijin-preparation-venue-datalist-customer-show"
                                                autocomplete="off"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                            <datalist id="seijin-preparation-venue-datalist-customer-show">
                                                <option
                                                    v-for="v in SEIJIN_PREPARATION_VENUE_OPTIONS"
                                                    :key="v"
                                                    :value="v"
                                                />
                                            </datalist>
                                        </div>
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                時間（推奨）
                                            </label>
                                            <input
                                                v-model="customerForm.seijin_preparation_time"
                                                type="text"
                                                placeholder="例) 10:00"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                        </div>
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                            <label class="flex items-center gap-2 text-sm font-medium text-brand-text cursor-pointer">
                                                <input
                                                    v-model="customerForm.other_store_preparation"
                                                    type="checkbox"
                                                    class="rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                                                />
                                                他店お支度
                                            </label>
                                        </div>
                                        <div
                                            class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4 transition-opacity"
                                            :class="{ 'opacity-50': !customerForm.other_store_preparation }"
                                        >
                                            <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                                <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                    美容室名（推奨）
                                                </label>
                                                <input
                                                    v-model="customerForm.other_store_salon_name"
                                                    type="text"
                                                    list="other-store-salon-name-datalist-customer-show"
                                                    autocomplete="off"
                                                    :disabled="!customerForm.other_store_preparation"
                                                    class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed"
                                                />
                                                <datalist id="other-store-salon-name-datalist-customer-show">
                                                    <option
                                                        v-for="n in otherStoreSalonNameOptions"
                                                        :key="n"
                                                        :value="n"
                                                    />
                                                </datalist>
                                            </div>
                                            <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                                <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                    着物発送日
                                                </label>
                                                <input
                                                    v-model="customerForm.kimono_ship_date"
                                                    type="date"
                                                    :disabled="!customerForm.other_store_preparation"
                                                    class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="md:col-span-2 border-t border-brand-border pt-4 mt-2">
                                    <p class="text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-3 flex items-center gap-2">
                                        <svg class="w-4 h-4 text-brand-primary shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                        </svg>
                                        連絡先情報
                                    </p>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                電話番号
                                            </label>
                                            <input
                                                v-model="customerForm.phone_number"
                                                type="tel"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                        </div>
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                メールアドレス
                                            </label>
                                            <input
                                                v-model="customerForm.email"
                                                type="email"
                                                autocomplete="email"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                        </div>
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                郵便番号
                                            </label>
                                            <input
                                                v-model="customerForm.postal_code"
                                                type="text"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                        </div>
                                        <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                            <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                                住所
                                            </label>
                                            <input
                                                v-model="customerForm.address"
                                                type="text"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            />
                                        </div>
                                    </div>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        備考
                                    </label>
                                    <textarea
                                        v-model="customerForm.remarks"
                                        rows="4"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    ></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- フッター -->
                        <div class="flex justify-end gap-2 mt-6 pt-4 border-t border-brand-border">
                            <UiButton variant="ghost" type="button" @click="showEditCustomerModal = false">
                                キャンセル
                            </UiButton>
                            <UiButton variant="primary" type="submit" :loading="customerForm.processing">
                                <template #leading><Pencil :size="13" /></template>
                                保存する
                            </UiButton>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <!-- 成約情報追加モーダル -->
        <transition name="modal">
            <div
                v-if="showAddContractModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showAddContractModal = false"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="font-serif text-lg font-semibold text-brand-text flex items-center gap-2">
                            <svg class="w-6 h-6 text-brand-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            成約情報追加
                        </h3>
                        <button
                            @click="showAddContractModal = false"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- コンテンツ（スクロール可能） -->
                    <form @submit.prevent="storeContract" class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        店舗 <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="contractForm.shop_id"
                                        required
                                        @change="onShopChange"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">選択してください</option>
                                        <option v-for="shop in shops" :key="shop.id" :value="shop.id">
                                            {{ shop.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        担当スタッフ
                                    </label>
                                    <select
                                        v-model="contractForm.user_id"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option :value="null">選択してください</option>
                                        <option v-for="user in shopUsers" :key="user.id" :value="user.id">
                                            {{ user.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        成約日 <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        v-model="contractForm.contract_date"
                                        type="date"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        着物種別 <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="contractForm.kimono_type"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">選択してください</option>
                                        <option value="振袖">振袖</option>
                                        <option value="袴">袴</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        ステータス <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="contractForm.status"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="保留">保留</option>
                                        <option value="確定">確定</option>
                                        <option value="キャンセル">キャンセル</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        成約金額（税込） <span class="text-red-500">*</span>
                                    </label>
                                    <input
                                        v-model.number="contractForm.total_amount"
                                        type="number"
                                        min="0"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                    <p v-if="contractForm.errors.total_amount" class="mt-1 text-xs text-red-600">{{ contractForm.errors.total_amount }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        プラン <span class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="contractForm.plan_id"
                                        required
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">選択してください</option>
                                        <option v-for="plan in plans" :key="plan.id" :value="plan.id">
                                            {{ plan.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        お仕度会場
                                    </label>
                                    <input
                                        v-model="contractForm.preparation_venue"
                                        type="text"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        お仕度日程
                                    </label>
                                    <input
                                        v-model="contractForm.preparation_date"
                                        type="date"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="flex items-center cursor-pointer">
                                        <input
                                            v-model="contractForm.warranty_flag"
                                            type="checkbox"
                                            class="w-4 h-4 rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                                        />
                                        <span class="ml-2 text-sm text-brand-text">安心保証</span>
                                    </label>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        備考
                                    </label>
                                    <textarea
                                        v-model="contractForm.remarks"
                                        rows="4"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    ></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- フッター -->
                        <div class="flex justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button
                                type="button"
                                @click="showAddContractModal = false"
                                class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                            >
                                キャンセル
                            </button>
                            <button
                                type="submit"
                                :disabled="contractForm.processing"
                                class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span v-if="contractForm.processing">追加中...</span>
                                <span v-else>追加</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <!-- 成約情報編集モーダル -->
        <transition name="modal">
            <div
                v-if="showEditContractModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showEditContractModal = false"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">成約情報編集</h3>
                        <button
                            @click="showEditContractModal = false"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <form @submit.prevent="updateContract" class="overflow-y-auto flex-1 px-6 py-5">
                        <div v-if="editingContract?.deleted_at" class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-800">
                            この成約は削除済み（無効）です。復元する場合は「更新」を押してください。データベースから完全に消す場合は「完全に削除」を押してください。
                        </div>
                        <div class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">店舗 <span class="text-red-500">*</span></label>
                                    <select v-model="editContractForm.shop_id" required @change="onEditContractShopChange" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option value="">選択してください</option>
                                        <option v-for="shop in shops" :key="shop.id" :value="shop.id">{{ shop.name }}</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">担当スタッフ</label>
                                    <select v-model="editContractForm.user_id" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option :value="null">選択してください</option>
                                        <option v-for="user in shopUsers" :key="user.id" :value="user.id">{{ user.name }}</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">成約日 <span class="text-red-500">*</span></label>
                                    <input v-model="editContractForm.contract_date" type="date" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm" />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">着物種別 <span class="text-red-500">*</span></label>
                                    <select v-model="editContractForm.kimono_type" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option value="">選択してください</option>
                                        <option value="振袖">振袖</option>
                                        <option value="袴">袴</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">ステータス <span class="text-red-500">*</span></label>
                                    <select v-model="editContractForm.status" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option value="保留">保留</option>
                                        <option value="確定">確定</option>
                                        <option value="キャンセル">キャンセル</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">成約金額（税込） <span class="text-red-500">*</span></label>
                                    <input v-model.number="editContractForm.total_amount" type="number" min="0" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm" />
                                    <p v-if="editContractForm.errors.total_amount" class="mt-1 text-xs text-red-600">{{ editContractForm.errors.total_amount }}</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">プラン <span class="text-red-500">*</span></label>
                                    <select v-model="editContractForm.plan_id" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option value="">選択してください</option>
                                        <option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }}</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">お仕度会場</label>
                                    <input v-model="editContractForm.preparation_venue" type="text" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm" />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">お仕度日程</label>
                                    <input v-model="editContractForm.preparation_date" type="date" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm" />
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="flex items-center cursor-pointer">
                                        <input v-model="editContractForm.warranty_flag" type="checkbox" class="w-4 h-4 rounded border-brand-border text-brand-primary focus:ring-brand-primary" />
                                        <span class="ml-2 text-sm text-brand-text">安心保証</span>
                                    </label>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">備考</label>
                                    <textarea v-model="editContractForm.remarks" rows="4" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="flex justify-between items-center space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <div class="flex items-center">
                                <button
                                    type="button"
                                    @click="deleteContractConfirm"
                                    :disabled="editContractForm.processing"
                                    :class="editingContract?.deleted_at
                                        ? 'px-4 py-2 bg-red-600 text-white rounded-md text-sm font-medium hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed'
                                        : 'px-4 py-2 border border-red-300 text-red-700 rounded-md text-sm font-medium hover:bg-red-50 disabled:opacity-50 disabled:cursor-not-allowed'"
                                >
                                    {{ editingContract?.deleted_at ? '完全に削除' : '削除' }}
                                </button>
                            </div>
                            <div class="flex space-x-3">
                                <button type="button" @click="showEditContractModal = false" class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2">キャンセル</button>
                                <button type="submit" :disabled="editContractForm.processing" class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed">
                                    <span v-if="editContractForm.processing">更新中...</span>
                                    <span v-else>更新</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <!-- 制約情報追加・編集モーダル -->
        <transition name="modal">
            <div
                v-if="showConstraintModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="closeConstraintModal"
            >
                <div class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col">
                    <div class="flex justify-between items-center px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">{{ editingConstraint ? '制約情報編集' : '制約追加 - 準備' }}</h3>
                        <button
                            @click="closeConstraintModal"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-6">
                            <!-- テンプレート選択（追加時のみ） -->
                            <div v-if="!editingConstraint" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                <label class="block text-sm font-medium text-brand-text mb-2">制約テンプレート <span class="text-red-500">*</span></label>
                                <select v-model="constraintForm.constraint_template_id" required class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                    <option value="">選択してください</option>
                                    <option v-for="t in constraintTemplatesList" :key="t.id" :value="t.id">{{ t.name }}</option>
                                </select>
                            </div>

                            <!-- 制約本文（マークダウン＋チェックボックス） -->
                            <div v-if="selectedConstraintTemplate" class="border border-brand-border rounded-lg p-4 max-h-80 overflow-y-auto">
                                <h4 class="text-sm font-semibold text-brand-text mb-3">{{ selectedConstraintTemplate.name }}</h4>
                                <div class="constraint-body prose prose-sm max-w-none text-brand-text">
                                    <ConstraintBodyWithChecks
                                        :body="selectedConstraintTemplate.body"
                                        :check-values="constraintForm.check_values"
                                        @update:check-values="(v) => constraintForm.check_values = v"
                                    />
                                </div>
                            </div>

                            <!-- 署名準備情報 -->
                            <div class="border-t pt-6 space-y-4">
                                <h4 class="text-sm font-semibold text-brand-text">署名準備情報</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-xs font-medium text-brand-text-muted mb-1">日付</label>
                                        <input
                                            v-model="constraintForm.signed_at"
                                            type="date"
                                            class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                        />
                                    </div>
                                    <div class="space-y-3">
                                        <div>
                                            <label class="block text-xs font-medium text-brand-text-muted mb-1">規約説明者（店舗）</label>
                                            <select
                                                v-model="constraintExplainerShopId"
                                                @change="onConstraintExplainerShopChange"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                            >
                                                <option value="">店舗を選択</option>
                                                <option v-for="s in constraintModalShops" :key="s.id" :value="s.id">{{ s.name }}</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-brand-text-muted mb-1">規約説明者（スタッフ）</label>
                                            <select
                                                v-model="constraintForm.explainer_user_id"
                                                class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                                :disabled="!constraintExplainerShopId"
                                            >
                                                <option :value="null">{{ constraintExplainerShopId ? 'スタッフを選択' : 'まず店舗を選択してください' }}</option>
                                                <option v-for="u in constraintModalStaff" :key="u.id" :value="u.id">{{ u.name }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <p v-if="constraintAttachmentFile" class="text-xs text-brand-text-muted">
                                    ※ファイルを選択した場合は「アップロード」で書面を登録します（署名用ページには進みません）。
                                </p>
                                <p v-else class="text-xs text-brand-text-muted">
                                    ※「準備完了」をクリックすると、署名用ページに移動します。署名はそちらで行います。
                                </p>
                            </div>

                            <!-- 添付ファイル（任意・署名準備情報の下） -->
                            <div class="border-t pt-6 space-y-3">
                                <h4 class="text-sm font-semibold text-brand-text">添付ファイル（任意）</h4>
                                <p class="text-xs text-brand-text-muted">
                                    署名済み書面のスキャン（画像・PDF）をあらかじめお持ちの場合はここで登録できます。
                                </p>
                                <input
                                    ref="constraintAttachmentInputRef"
                                    type="file"
                                    accept="image/*,.pdf,application/pdf"
                                    class="block w-full text-sm text-brand-text-muted file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-sm file:font-medium file:bg-brand-surface-2 file:text-brand-primary hover:file:bg-ai-100"
                                    @change="onConstraintAttachmentChange"
                                />
                                <p v-if="constraintAttachmentFile" class="text-xs text-brand-text-muted">
                                    選択中: {{ constraintAttachmentFile.name }}
                                    <button
                                        type="button"
                                        class="ml-2 text-brand-primary hover:underline"
                                        @click="clearConstraintAttachmentFile"
                                    >
                                        クリア
                                    </button>
                                </p>
                            </div>
                        </div>
                        <div class="flex justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button type="button" @click="closeConstraintModal" class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2">
                                キャンセル
                            </button>
                            <button
                                type="button"
                                @click="constraintPrimaryAction"
                                :disabled="!selectedConstraintTemplate"
                                class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {{ constraintPrimaryButtonLabel }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <!-- 制約添付の確認・編集モーダル -->
        <transition name="modal">
            <div
                v-if="showConstraintFileEditModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="closeConstraintFileEditModal"
            >
                <div class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
                    <div class="flex justify-between items-center px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">制約添付の確認・編集</h3>
                        <button
                            type="button"
                            @click="closeConstraintFileEditModal"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div v-if="constraintFileEditTarget" class="overflow-y-auto flex-1 px-6 py-5 space-y-5">
                        <p class="text-sm text-brand-text">
                            <span class="font-medium">{{ (constraintFileEditTarget.constraint_template || constraintFileEditTarget.constraintTemplate)?.name || '制約' }}</span>
                        </p>
                        <div v-if="constraintFileEditTarget.attachment_url" class="rounded-lg border border-brand-border p-4 bg-brand-surface-2">
                            <p class="text-xs font-medium text-brand-text-muted mb-2">現在の添付</p>
                            <a
                                v-if="isConstraintAttachmentPdf(constraintFileEditTarget)"
                                :href="constraintFileEditTarget.attachment_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-sm text-brand-primary hover:underline"
                            >
                                {{ constraintFileEditTarget.attachment_original_name || 'PDFを開く' }}
                            </a>
                            <a
                                v-else
                                :href="constraintFileEditTarget.attachment_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-block"
                            >
                                <img
                                    :src="constraintFileEditTarget.attachment_url"
                                    alt="添付"
                                    class="max-h-40 max-w-full object-contain rounded border bg-brand-surface"
                                />
                            </a>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-brand-text-muted mb-1">署名日</label>
                                <input
                                    v-model="constraintFileEditForm.signed_at"
                                    type="date"
                                    class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                />
                            </div>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-xs font-medium text-brand-text-muted mb-1">規約説明者（店舗）</label>
                                    <select
                                        v-model="constraintFileEditShopId"
                                        @change="onConstraintFileEditShopChange"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">店舗を選択</option>
                                        <option v-for="s in constraintFileEditModalShops" :key="s.id" :value="s.id">{{ s.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-brand-text-muted mb-1">規約説明者（スタッフ）</label>
                                    <select
                                        v-model="constraintFileEditForm.explainer_user_id"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                        :disabled="!constraintFileEditShopId"
                                    >
                                        <option :value="null">{{ constraintFileEditShopId ? 'スタッフを選択' : 'まず店舗を選択' }}</option>
                                        <option v-for="u in constraintFileEditStaff" :key="u.id" :value="u.id">{{ u.name }}</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-brand-text-muted mb-1">添付ファイルを差し替え（任意）</label>
                            <input
                                ref="constraintFileEditAttachmentInputRef"
                                type="file"
                                accept="image/*,.pdf,application/pdf"
                                class="block w-full text-sm text-brand-text-muted file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-sm file:font-medium file:bg-brand-surface-2 file:text-brand-primary"
                                @change="onConstraintFileEditAttachmentChange"
                            />
                            <p v-if="constraintFileEditNewFile" class="text-xs text-brand-text-muted mt-1">新規: {{ constraintFileEditNewFile.name }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2 pt-2 border-t border-brand-border">
                            <button
                                type="button"
                                @click="goToConstraintSignFromFileEdit"
                                class="px-3 py-2 text-sm font-medium text-brand-primary bg-brand-surface-2 rounded-lg hover:bg-ai-100"
                            >
                                署名ページで編集
                            </button>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 px-6 py-4 border-t border-brand-border bg-brand-surface-2">
                        <button
                            type="button"
                            @click="closeConstraintFileEditModal"
                            class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface"
                        >
                            キャンセル
                        </button>
                        <button
                            type="button"
                            @click="submitConstraintFileEdit"
                            :disabled="constraintFileEditSubmitting"
                            class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50"
                        >
                            {{ constraintFileEditSubmitting ? '更新中…' : '更新' }}
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- 前撮り情報追加モーダル -->
        <transition name="modal">
            <div
                v-if="showAddPhotoSlotModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showAddPhotoSlotModal = false"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="font-serif text-lg font-semibold text-brand-text flex items-center gap-2">
                            <svg class="w-6 h-6 text-brand-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            前撮り情報追加
                        </h3>
                        <button
                            @click="showAddPhotoSlotModal = false"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- コンテンツ（スクロール可能） -->
                    <form @submit.prevent="storePhotoSlot()" class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <div class="mb-4 p-4 bg-amber-50 rounded-lg border border-amber-200">
                                <label class="flex items-center cursor-pointer">
                                    <input
                                        v-model="photoSlotForm.details_undecided"
                                        type="checkbox"
                                        class="w-4 h-4 rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                                    />
                                    <span class="ml-2 text-sm font-medium text-brand-text">詳細未決定（担当店舗のみで仮登録）</span>
                                </label>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        担当店舗 <span v-if="photoSlotForm.details_undecided" class="text-red-500">*</span>
                                    </label>
                                    <select
                                        v-model="photoSlotForm.shop_id"
                                        @change="onPhotoSlotShopChange"
                                        :required="photoSlotForm.details_undecided"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option value="">選択してください</option>
                                        <option v-for="shop in shops" :key="shop.id" :value="shop.id">
                                            {{ shop.name }}
                                        </option>
                                    </select>
                                    <div v-if="photoSlotForm.errors.shop_id" class="mt-1 text-sm text-red-600">{{ photoSlotForm.errors.shop_id }}</div>
                                </div>
                                <div v-if="!photoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">会場 <span class="text-red-500">*</span></label>
                                    <select v-model="photoSlotForm.selected_studio_id" required :disabled="!photoSlotForm.shop_id" @change="onPhotoStudioSelected(photoSlotForm, null)" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed">
                                        <option value="">選択してください</option>
                                        <option v-for="studio in photoStudiosForAdd" :key="studio.id" :value="studio.id">{{ studio.name }}<template v-if="studio.is_active === false">（無効）</template></option>
                                    </select>
                                    <p v-if="!photoSlotForm.shop_id" class="mt-1 text-xs text-brand-text-muted">まず担当店舗を選択してください</p>
                                    <p v-else-if="!photoStudiosForAdd.length" class="mt-1 text-xs text-brand-text-muted">この担当店舗のグループで使えるスタジオがありません</p>
                                    <div v-if="photoSlotForm.errors.photo_studio_id" class="mt-1 text-sm text-red-600">{{ photoSlotForm.errors.photo_studio_id }}</div>
                                </div>
                                <div v-if="!photoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">撮影日 <span class="text-red-500">*</span></label>
                                    <select v-model="photoSlotForm.selected_date" required :disabled="!photoSlotForm.selected_studio_id || availabilityOf(photoSlotForm.selected_studio_id, null)?.loading" @change="photoSlotForm.selected_time = ''" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed">
                                        <option value="">{{ availabilityOf(photoSlotForm.selected_studio_id, null)?.loading ? '読み込み中…' : '選択してください' }}</option>
                                        <option v-for="d in photoDateOptions(photoSlotForm.selected_studio_id, null, photoSlotForm.selected_date)" :key="d.date" :value="d.date">{{ formatDateJa(d.date) }}（空き {{ d.free }}）</option>
                                    </select>
                                    <p v-if="!photoSlotForm.selected_studio_id" class="mt-1 text-xs text-brand-text-muted">まず会場を選択してください</p>
                                    <p v-else-if="availabilityOf(photoSlotForm.selected_studio_id, null)?.error" class="mt-1 text-xs text-red-600">{{ availabilityOf(photoSlotForm.selected_studio_id, null).error }}</p>
                                    <p v-else-if="availabilityOf(photoSlotForm.selected_studio_id, null)?.dates && !photoDateOptions(photoSlotForm.selected_studio_id, null, photoSlotForm.selected_date).length" class="mt-1 text-xs text-brand-text-muted">空きのある日がありません（今日から180日）</p>
                                    <div v-if="photoSlotForm.errors.shoot_date" class="mt-1 text-sm text-red-600">{{ photoSlotForm.errors.shoot_date }}</div>
                                </div>
                                <div v-if="!photoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">撮影時間 <span class="text-red-500">*</span></label>
                                    <p v-if="!photoSlotForm.selected_date" class="text-xs text-brand-text-muted">まず会場と撮影日を選択してください</p>
                                    <div v-else class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                                        <button
                                            v-for="t in photoTimeOptions(photoSlotForm.selected_studio_id, null, photoSlotForm.selected_date)"
                                            :key="t.time"
                                            type="button"
                                            :disabled="t.free === 0"
                                            @click="photoSlotForm.selected_time = t.time"
                                            :class="photoTimeChipClass(t, photoSlotForm.selected_time === t.time)"
                                        >
                                            <span class="block font-semibold">{{ t.time }}</span>
                                            <span class="block text-[11px]">{{ t.free === 0 ? '満員' : `空き ${t.free}／${t.capacity}` }}</span>
                                        </button>
                                    </div>
                                    <div v-if="photoSlotForm.errors.shoot_time" class="mt-1 text-sm text-red-600">{{ photoSlotForm.errors.shoot_time }}</div>
                                    <div v-if="photoSlotForm.errors.photo_slot_id" class="mt-1 text-sm text-red-600">{{ photoSlotForm.errors.photo_slot_id }}</div>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        担当者用メモラベル
                                    </label>
                                    <select
                                        v-model="photoSlotForm.assignment_label"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option :value="null">選択してください</option>
                                        <option value="動員">動員</option>
                                        <option value="岡山店 / F">岡山店 / F</option>
                                        <option value="城東店 / F">城東店 / F</option>
                                        <option value="引継ぎ / F">引継ぎ / F</option>
                                        <option value="EXPO / F">EXPO / F</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        担当者
                                    </label>
                                    <select
                                        v-model="photoSlotForm.user_id"
                                        :disabled="!photoSlotForm.shop_id"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed"
                                    >
                                        <option :value="null">選択してください</option>
                                        <option v-for="user in photoSlotShopUsers" :key="user.id" :value="user.id">
                                            {{ user.name }}
                                        </option>
                                    </select>
                                    <p v-if="!photoSlotForm.shop_id" class="mt-1 text-xs text-brand-text-muted">まず担当店舗を選択してください</p>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        プラン
                                    </label>
                                    <select
                                        v-model="photoSlotForm.plan_id"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    >
                                        <option :value="null">選択してください</option>
                                        <option v-for="plan in plans" :key="plan.id" :value="plan.id">
                                            {{ plan.name }}
                                        </option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">
                                        備考
                                    </label>
                                    <textarea
                                        v-model="photoSlotForm.remarks"
                                        rows="4"
                                        class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"
                                    ></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- エラーメッセージ表示 -->
                        <div v-if="Object.keys(photoSlotForm.errors).length > 0" class="mt-4 p-4 bg-red-50 border border-red-200 rounded-lg">
                            <div class="text-sm text-red-800">
                                <p class="font-semibold mb-2">以下のエラーが発生しました：</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li v-for="(error, key) in photoSlotForm.errors" :key="key">{{ error }}</li>
                                </ul>
                            </div>
                        </div>

                        <!-- 二重登録の確認 -->
                        <div v-if="photoSlotDuplicate" class="mt-4 p-4 bg-amber-50 border border-amber-300 rounded-lg text-sm text-amber-900" role="alertdialog">
                            <p class="font-semibold">この方は {{ photoSlotDuplicate.existingLabel }} に登録済みです。</p>
                            <p class="mt-1">{{ photoSlotDuplicate.target }} に変更しますか？</p>
                            <p class="mt-1 text-xs">変更すると、元の{{ photoSlotDuplicate.existing.details_undecided ? '日時未定の登録は消えます' : '枠は空きに戻ります' }}。</p>
                        </div>

                        <!-- フッター -->
                        <div v-if="photoSlotDuplicate" class="flex justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button
                                type="button"
                                @click="photoSlotDuplicate = null"
                                :disabled="photoSlotForm.processing"
                                class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                            >
                                キャンセル
                            </button>
                            <button
                                type="button"
                                @click="storePhotoSlot(photoSlotDuplicate.existing.id)"
                                :disabled="photoSlotForm.processing"
                                class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span v-if="photoSlotForm.processing">変更中...</span>
                                <span v-else>変更する</span>
                            </button>
                        </div>
                        <div v-else class="flex justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button
                                type="button"
                                @click="showAddPhotoSlotModal = false"
                                class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                            >
                                キャンセル
                            </button>
                            <button
                                type="submit"
                                :disabled="photoSlotForm.processing"
                                class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span v-if="photoSlotForm.processing">追加中...</span>
                                <span v-else>追加</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <!-- 前撮り情報編集モーダル -->
        <transition name="modal">
            <div
                v-if="showEditPhotoSlotModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showEditPhotoSlotModal = false"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">前撮り情報編集</h3>
                        <button
                            @click="showEditPhotoSlotModal = false"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <form @submit.prevent="updatePhotoSlot" class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <div class="mb-4 p-4 bg-amber-50 rounded-lg border border-amber-200">
                                <label class="flex items-center cursor-pointer">
                                    <input
                                        v-model="editPhotoSlotForm.details_undecided"
                                        type="checkbox"
                                        @change="onEditPhotoSlotDetailsUndecidedChange"
                                        class="w-4 h-4 rounded border-brand-border text-brand-primary focus:ring-brand-primary"
                                    />
                                    <span class="ml-2 text-sm font-medium text-brand-text">詳細未決定（担当店舗のみで仮登録）</span>
                                </label>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">担当店舗 <span class="text-red-500">*</span></label>
                                    <select v-model="editPhotoSlotForm.shop_id" required @change="onEditPhotoSlotShopChange" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option value="">選択してください</option>
                                        <option v-for="shop in shops" :key="shop.id" :value="shop.id">{{ shop.name }}</option>
                                    </select>
                                </div>
                                <div v-if="!editPhotoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">会場 <span class="text-red-500">*</span></label>
                                    <select v-model="editPhotoSlotForm.selected_studio_id" required :disabled="!editPhotoSlotForm.shop_id" @change="onPhotoStudioSelected(editPhotoSlotForm, editExcludeSlotId)" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed">
                                        <option value="">選択してください</option>
                                        <option v-for="studio in photoStudiosForEdit" :key="studio.id" :value="studio.id">{{ studio.name }}<template v-if="studio.is_active === false">（無効）</template></option>
                                    </select>
                                    <p v-if="!editPhotoSlotForm.shop_id" class="mt-1 text-xs text-brand-text-muted">まず担当店舗を選択してください</p>
                                    <p v-else-if="!photoStudiosForEdit.length" class="mt-1 text-xs text-brand-text-muted">この担当店舗のグループで使えるスタジオがありません</p>
                                    <div v-if="editPhotoSlotForm.errors.photo_studio_id" class="mt-1 text-sm text-red-600">{{ editPhotoSlotForm.errors.photo_studio_id }}</div>
                                </div>
                                <div v-if="!editPhotoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">撮影日 <span class="text-red-500">*</span></label>
                                    <select v-model="editPhotoSlotForm.selected_date" required :disabled="!editPhotoSlotForm.selected_studio_id || availabilityOf(editPhotoSlotForm.selected_studio_id, editExcludeSlotId)?.loading" @change="editPhotoSlotForm.selected_time = ''" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed">
                                        <option value="">{{ availabilityOf(editPhotoSlotForm.selected_studio_id, editExcludeSlotId)?.loading ? '読み込み中…' : '選択してください' }}</option>
                                        <option v-for="d in photoDateOptions(editPhotoSlotForm.selected_studio_id, editExcludeSlotId, editPhotoSlotForm.selected_date)" :key="d.date" :value="d.date">{{ formatDateJa(d.date) }}（空き {{ d.free }}）</option>
                                    </select>
                                    <p v-if="!editPhotoSlotForm.selected_studio_id" class="mt-1 text-xs text-brand-text-muted">まず会場を選択してください</p>
                                    <p v-else-if="availabilityOf(editPhotoSlotForm.selected_studio_id, editExcludeSlotId)?.error" class="mt-1 text-xs text-red-600">{{ availabilityOf(editPhotoSlotForm.selected_studio_id, editExcludeSlotId).error }}</p>
                                    <p v-else-if="availabilityOf(editPhotoSlotForm.selected_studio_id, editExcludeSlotId)?.dates && !photoDateOptions(editPhotoSlotForm.selected_studio_id, editExcludeSlotId, editPhotoSlotForm.selected_date).length" class="mt-1 text-xs text-brand-text-muted">空きのある日がありません（今日から180日）</p>
                                    <div v-if="editPhotoSlotForm.errors.shoot_date" class="mt-1 text-sm text-red-600">{{ editPhotoSlotForm.errors.shoot_date }}</div>
                                </div>
                                <div v-if="!editPhotoSlotForm.details_undecided" class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">撮影時間 <span class="text-red-500">*</span></label>
                                    <p v-if="!editPhotoSlotForm.selected_date" class="text-xs text-brand-text-muted">まず会場と撮影日を選択してください</p>
                                    <div v-else class="grid grid-cols-3 sm:grid-cols-5 gap-2">
                                        <button
                                            v-for="t in photoTimeOptions(editPhotoSlotForm.selected_studio_id, editExcludeSlotId, editPhotoSlotForm.selected_date)"
                                            :key="t.time"
                                            type="button"
                                            :disabled="t.free === 0"
                                            @click="editPhotoSlotForm.selected_time = t.time"
                                            :class="photoTimeChipClass(t, editPhotoSlotForm.selected_time === t.time)"
                                        >
                                            <span class="block font-semibold">{{ t.time }}</span>
                                            <span class="block text-[11px]">{{ t.free === 0 ? '満員' : `空き ${t.free}／${t.capacity}` }}</span>
                                        </button>
                                    </div>
                                    <div v-if="editPhotoSlotForm.errors.shoot_time" class="mt-1 text-sm text-red-600">{{ editPhotoSlotForm.errors.shoot_time }}</div>
                                    <div v-if="editPhotoSlotForm.errors.photo_slot_id" class="mt-1 text-sm text-red-600">{{ editPhotoSlotForm.errors.photo_slot_id }}</div>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">担当者用メモラベル</label>
                                    <select v-model="editPhotoSlotForm.assignment_label" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option :value="null">選択してください</option>
                                        <option value="動員">動員</option>
                                        <option value="岡山店 / F">岡山店 / F</option>
                                        <option value="城東店 / F">城東店 / F</option>
                                        <option value="引継ぎ / F">引継ぎ / F</option>
                                        <option value="EXPO / F">EXPO / F</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">担当者</label>
                                    <select v-model="editPhotoSlotForm.user_id" :disabled="!editPhotoSlotForm.shop_id" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm disabled:bg-brand-surface-2 disabled:cursor-not-allowed">
                                        <option :value="null">選択してください</option>
                                        <option v-for="user in photoSlotShopUsers" :key="user.id" :value="user.id">{{ user.name }}</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">プラン</label>
                                    <select v-model="editPhotoSlotForm.plan_id" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm">
                                        <option :value="null">選択してください</option>
                                        <option v-for="plan in plans" :key="plan.id" :value="plan.id">{{ plan.name }}</option>
                                    </select>
                                </div>
                                <div class="bg-brand-surface-2 rounded-lg p-4 border border-brand-border md:col-span-2">
                                    <label class="block text-xs font-semibold text-brand-text-muted uppercase tracking-wide mb-2">備考</label>
                                    <textarea v-model="editPhotoSlotForm.remarks" rows="4" class="w-full rounded-lg border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary text-sm"></textarea>
                                </div>
                            </div>
                        </div>
                        <!-- 前撮りの登録を解除（確認してから） -->
                        <div v-if="confirmingPhotoSlotRelease" class="mt-6 rounded-lg border border-orange-200 bg-orange-50 p-4">
                            <p class="text-sm font-semibold text-orange-900">前撮りの登録を解除しますか？</p>
                            <p class="mt-1 text-sm text-orange-900">
                                <template v-if="editingPhotoSlot && !editingPhotoSlot.details_undecided">
                                    {{ editingPhotoSlot.studio?.name }} {{ formatDateJa(editingPhotoSlot.shoot_date) }} {{ formatTime(editingPhotoSlot.shoot_time) }} の枠は空きに戻ります。
                                </template>
                                <template v-else>詳細未決定の登録を消します。</template>
                                {{ customer.name }} さんは「前撮り未登録」に戻り、Google カレンダーの予定も消えます。
                            </p>
                            <p v-if="photoSlotReleaseError" class="mt-2 text-sm text-red-700">{{ photoSlotReleaseError }}</p>
                            <div class="mt-3 flex justify-end gap-2">
                                <button type="button" :disabled="releasingPhotoSlot" @click="confirmingPhotoSlotRelease = false" class="px-3 py-1.5 border border-brand-border rounded-md text-sm font-medium text-brand-text bg-brand-surface hover:bg-brand-surface-2">やめる</button>
                                <button type="button" :disabled="releasingPhotoSlot" @click="releasePhotoSlot" class="px-3 py-1.5 bg-orange-500 text-white rounded-md text-sm font-medium hover:bg-orange-600 disabled:opacity-50">
                                    {{ releasingPhotoSlot ? '解除中...' : '解除する' }}
                                </button>
                            </div>
                        </div>
                        <div class="flex items-center justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button
                                v-if="!confirmingPhotoSlotRelease"
                                type="button"
                                @click="confirmingPhotoSlotRelease = true; photoSlotReleaseError = ''"
                                class="mr-auto px-4 py-2 border border-orange-300 rounded-md text-sm font-medium text-orange-700 hover:bg-orange-50"
                            >
                                前撮りの登録を解除
                            </button>
                            <button type="button" @click="showEditPhotoSlotModal = false" class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2">キャンセル</button>
                            <button type="submit" :disabled="editPhotoSlotForm.processing" class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed">
                                <span v-if="editPhotoSlotForm.processing">更新中...</span>
                                <span v-else>更新</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <!-- 写真プレビューモーダル（保存済み・未保存プレビュー共通） -->
        <transition name="modal">
            <div
                v-if="showPhotoPreviewModal && (selectedPhoto || showingUnsavedPhotoPreview)"
                class="fixed inset-0 bg-black bg-opacity-75 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="closePhotoPreviewModal"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl max-h-[90vh] overflow-hidden flex flex-col"
                    :class="(!showingUnsavedPhotoPreview && isPdfPhoto(selectedPhoto)) ? 'w-[95vw] max-w-6xl' : 'max-w-4xl'"
                >
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">
                            {{ showingUnsavedPhotoPreview ? 'プレビュー（未保存）' : (selectedPhoto?.type?.name || '写真') }}
                        </h3>
                        <button
                            @click="closePhotoPreviewModal"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                            title="閉じる"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- コンテンツ -->
                    <div class="overflow-y-auto flex-1 p-6">
                        <div class="text-center">
                            <iframe
                                v-if="!showingUnsavedPhotoPreview && isPdfPhoto(selectedPhoto)"
                                :src="getPhotoUrl(selectedPhoto)"
                                class="w-full h-[80vh] rounded-lg border border-brand-border bg-white"
                                title="PDF プレビュー"
                            ></iframe>
                            <img
                                v-else
                                :src="showingUnsavedPhotoPreview ? photoPreview : getPhotoUrl(selectedPhoto)"
                                :alt="showingUnsavedPhotoPreview ? 'プレビュー' : (selectedPhoto?.type?.name || '写真')"
                                class="max-w-full max-h-[70vh] mx-auto object-contain rounded-lg"
                            />
                        </div>
                        <div v-if="selectedPhoto?.remarks" class="mt-4 p-4 bg-brand-surface-2 rounded-lg">
                            <h4 class="text-sm font-semibold text-brand-text mb-2">備考</h4>
                            <p class="text-sm text-brand-text whitespace-pre-wrap">{{ selectedPhoto.remarks }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <!-- 手書きメモ用モーダル -->
        <transition name="modal">
            <div
                v-if="showPhotoMemoModal"
                class="fixed inset-0 bg-black bg-opacity-75 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="closePhotoMemoModal"
            >
                <div class="relative bg-brand-surface rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] overflow-hidden flex flex-col">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="text-xl font-bold text-brand-text">手書きメモを追加</h3>
                        <button
                            type="button"
                            @click="closePhotoMemoModal"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="flex-1 overflow-auto p-6 flex flex-col items-center">
                        <!-- ペン設定 -->
                        <div class="flex flex-wrap items-center gap-4 mb-4 w-full max-w-2xl">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium text-brand-text">色</span>
                                <div class="flex gap-1">
                                    <button
                                        v-for="c in photoMemoPenColors"
                                        :key="c.value"
                                        type="button"
                                        :title="c.name"
                                        class="w-8 h-8 rounded-full border-2 transition-transform hover:scale-110"
                                        :class="photoMemoPenColor === c.value ? 'border-gray-900 scale-110 ring-2 ring-offset-1 ring-gray-400' : 'border-brand-border'"
                                        :style="{ backgroundColor: c.value }"
                                        @click="photoMemoPenColor = c.value; applyPhotoMemoBrushStyle()"
                                    />
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-medium text-brand-text">太さ</span>
                                <select
                                    v-model.number="photoMemoPenWidth"
                                    class="rounded-md border-brand-border text-sm"
                                    @change="applyPhotoMemoBrushStyle()"
                                >
                                    <option :value="2">細い</option>
                                    <option :value="4">普通</option>
                                    <option :value="8">太い</option>
                                    <option :value="12">とても太い</option>
                                </select>
                            </div>
                        </div>
                        <!-- キャンバスラッパー: 明示的なサイズでイベントが確実に届くようにする -->
                        <div
                            ref="photoMemoCanvasWrap"
                            class="w-full bg-brand-surface-2 rounded-lg overflow-hidden"
                            style="width: 100%; height: 60vh; min-height: 320px; max-height: 70vh;"
                        >
                            <canvas ref="photoMemoCanvas" />
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-brand-border bg-brand-surface-2">
                        <button
                            type="button"
                            @click="skipPhotoMemo"
                            class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                        >
                            スキップ
                        </button>
                        <button
                            type="button"
                            @click="confirmPhotoMemo"
                            class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover"
                        >
                            確定
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- 削除確認モーダル -->
        <transition name="modal">
            <div
                v-if="showDeleteConfirmModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="showDeleteConfirmModal = false"
            >
                <div class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-md overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-gradient-to-r from-red-50 to-pink-50">
                        <h3 class="font-serif text-lg font-semibold text-brand-text flex items-center gap-2">
                            <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            顧客削除の確認
                        </h3>
                        <button
                            @click="showDeleteConfirmModal = false"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                    <div class="p-6">
                        <p class="text-brand-text mb-4">
                            「<span class="font-semibold">{{ customer.name }}</span>」を削除しますか？
                        </p>
                        <p class="text-sm text-red-600 mb-6">
                            この操作は取り消せません。関連する成約情報、前撮り情報、写真もすべて削除されます。
                        </p>
                        <div class="flex justify-end space-x-3">
                            <button
                                type="button"
                                @click="showDeleteConfirmModal = false"
                                class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                            >
                                キャンセル
                            </button>
                            <button
                                @click="deleteCustomer"
                                :disabled="deleteForm.processing"
                                class="px-4 py-2 bg-red-600 text-white rounded-md text-sm font-medium hover:bg-red-700 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span v-if="deleteForm.processing">削除中...</span>
                                <span v-else>削除する</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </transition>

        <!-- タグ追加・編集モーダル -->
        <transition name="modal">
            <div
                v-if="showTagModal"
                class="fixed inset-0 bg-black bg-opacity-50 overflow-y-auto z-50 flex items-center justify-center p-4"
                @click.self="closeTagModal"
            >
                <div
                    class="relative bg-brand-surface rounded-xl shadow-2xl w-full max-w-md max-h-[90vh] overflow-hidden flex flex-col"
                >
                    <!-- ヘッダー -->
                    <div class="flex items-center justify-between px-6 py-4 border-b border-brand-border bg-brand-surface-2">
                        <h3 class="font-serif text-lg font-semibold text-brand-text flex items-center gap-2">
                            <svg class="w-6 h-6 text-brand-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                            </svg>
                            {{ editingTag ? 'タグを編集' : 'タグを追加' }}
                        </h3>
                        <button
                            type="button"
                            @click="closeTagModal"
                            class="text-brand-text-muted hover:text-brand-text hover:bg-brand-surface rounded-full p-1 transition-colors"
                        >
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <!-- コンテンツ（スクロール可能） -->
                    <form @submit.prevent="attachTag" class="overflow-y-auto flex-1 px-6 py-5">
                        <div class="space-y-4">
                            <!-- 追加時: タグ選択 -->
                            <div v-if="!editingTag">
                                <label class="block text-sm font-medium text-brand-text mb-2">
                                    タグを選択 <span class="text-red-500">*</span>
                                </label>
                                <select
                                    v-model="tagForm.customer_tag_id"
                                    required
                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                >
                                    <option :value="null">選択してください</option>
                                    <option
                                        v-for="tag in availableTags"
                                        :key="tag.id"
                                        :value="tag.id"
                                    >
                                        {{ tag.name }}
                                    </option>
                                </select>
                                <div v-if="tagForm.errors.customer_tag_id" class="mt-1 text-sm text-red-600">
                                    {{ tagForm.errors.customer_tag_id }}
                                </div>
                            </div>
                            <!-- 編集時: 対象タグを表示 -->
                            <div v-else class="flex items-center gap-2">
                                <label class="text-sm font-medium text-brand-text shrink-0">編集対象タグ</label>
                                <span
                                    class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium"
                                    :style="{
                                        backgroundColor: editingTag.color ? editingTag.color + '20' : '#f3f4f620',
                                        color: editingTag.color || '#6b7280',
                                        border: `1px solid ${editingTag.color || '#e5e7eb'}`
                                    }"
                                >
                                    {{ editingTag.name }}
                                </span>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-brand-text mb-2">
                                    備考（タグ付与理由など）
                                </label>
                                <textarea
                                    v-model="tagForm.note"
                                    rows="3"
                                    class="w-full rounded-md border-brand-border shadow-sm focus:border-brand-primary focus:ring-brand-primary"
                                    placeholder="タグを付与した理由や補足情報を入力"
                                ></textarea>
                                <div v-if="tagForm.errors.note" class="mt-1 text-sm text-red-600">
                                    {{ tagForm.errors.note }}
                                </div>
                            </div>
                        </div>

                        <!-- フッター -->
                        <div class="flex justify-end space-x-3 mt-6 pt-4 border-t border-brand-border">
                            <button
                                type="button"
                                @click="closeTagModal"
                                class="px-4 py-2 border border-brand-border rounded-md text-sm font-medium text-brand-text hover:bg-brand-surface-2"
                            >
                                キャンセル
                            </button>
                            <button
                                type="submit"
                                :disabled="tagForm.processing"
                                class="px-4 py-2 bg-brand-primary text-white rounded-md text-sm font-medium hover:bg-brand-primary-hover disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span v-if="tagForm.processing">{{ editingTag ? '更新中...' : '追加中...' }}</span>
                                <span v-else>{{ editingTag ? '更新' : '追加' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>
    </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed, nextTick, watch, onBeforeUnmount } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import {
    UiPageHeader, UiButton, UiTabs, UiCard, UiBadge,
    UiDetailSection, UiDetailField,
} from '@/Components/UI';
import {
    ArrowLeft, Trash2, Plus, Tag, User, UserCircle, Type,
    Cake, Sparkles, MapPin, Users, Clock, FileText, Pencil,
    Phone, Mail, Home, Building2, Info, X as XIcon, MessageSquare,
    CalendarCheck, Receipt, Lock, Camera, Image as ImageIcon, Eye,
    ClipboardList,
} from 'lucide-vue-next';

// ?tab=credit などで開くタブを指定できる（クレジット一覧からの遷移用）
const initialTab = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
const activeTab = ref(['overview', 'info', 'photos', 'comm', 'referral', 'credit'].includes(initialTab) ? initialTab : 'overview');
const tabs = [
    { id: 'overview', label: '概要' },
    { id: 'info',     label: '詳細情報' },
    { id: 'photos',   label: '写真・アンケート' },
    { id: 'comm',     label: '連絡・メモ' },
    { id: 'referral', label: 'ポイント・ギフト' },
    { id: 'credit',   label: 'クレジット' },
];
import CustomerCreditPanel from '@/Components/Admin/CustomerCreditPanel.vue';
import SeijinPrepPanel from '@/Components/SeijinPrep/CustomerPanel.vue';
import CustomerSummaryPanel from '@/Components/Admin/CustomerSummaryPanel.vue';
import CustomerReferralPanel from '@/Components/Admin/CustomerReferralPanel.vue';
import ActionButton from '@/Components/ActionButton.vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { Canvas, FabricImage, PencilBrush } from 'fabric';
import ConstraintBodyWithChecks from '@/Components/ConstraintBodyWithChecks.vue';
import CustomerLineSection from '@/Components/Admin/CustomerLineSection.vue';
import QuestionnaireBlock from '@/Components/Questionnaire/QuestionnaireBlock.vue';
import { SEIJIN_PREPARATION_VENUE_OPTIONS } from '@/constants/seijinPreparationVenues.js';
import { formatDateJa, formatDateInputValueJa } from '@/utils/dateFormat';
import { countedPhotoSlots, photoSlotLabel, targetLabel } from '@/utils/photoSlotDuplicate';

const props = defineProps({
    customer: Object,
    questionnaire: {
        type: Object,
        default: null,
    },
    referral: {
        type: Object,
        default: () => ({}),
    },
    referredBy: {
        type: Object,
        default: null,
    },
    distributableCoupons: {
        type: Array,
        default: () => [],
    },
    notes: {
        type: Array,
        default: () => [],
    },
    reservationNotes: {
        type: Array,
        default: () => [],
    },
    ceremonyAreas: Array,
    shops: Array,
    plans: Array,
    users: Array,
    photoStudios: Array,
    photoTypes: Array,
    availablePhotoSlots: Array,
    userShops: Array,
    customerTags: Array,
    constraintTemplates: Array,
    otherStoreSalonNameOptions: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const currentUser = computed(() => page.props.auth?.user || null);

// 参加イベント（予約）一覧（snake_case / camelCase 両対応）
const eventReservationsList = computed(() => {
    const list = props.customer?.event_reservations ?? props.customer?.eventReservations;
    return Array.isArray(list) ? list : [];
});

// スケジュールから担当者名を取得（スケジュール未紐づけの場合は空文字）
const getScheduleAssigneeNames = (reservation) => {
    const schedule = reservation?.schedule;
    if (!schedule) return '';
    const users = schedule.participant_users ?? schedule.participantUsers;
    if (!Array.isArray(users) || users.length === 0) return '';
    return users.map((u) => u?.name).filter(Boolean).join('、');
};

// 成人式エリア：県の一覧（重複なし・ソート）
const ceremonyPrefectures = computed(() => {
    const areas = props.ceremonyAreas || [];
    const prefs = [...new Set(areas.map((a) => a.prefecture).filter(Boolean))];
    return prefs.sort((a, b) => (a || '').localeCompare(b || ''));
});
// 顧客編集フォーム用：選択された県に属する市のみ
const editFormCeremonyPrefecture = ref(null);
const editFormCeremonyAreasFiltered = computed(() => {
    const pref = editFormCeremonyPrefecture.value;
    if (!pref) return [];
    return (props.ceremonyAreas || []).filter((a) => a.prefecture === pref);
});

// モーダル表示フラグ
const showEditCustomerModal = ref(false);
const showAddContractModal = ref(false);
const showEditContractModal = ref(false);
const showAddPhotoSlotModal = ref(false);
const showEditPhotoSlotModal = ref(false);
const showPhotoPreviewModal = ref(false);
const showingUnsavedPhotoPreview = ref(false);
const showPhotoMemoModal = ref(false);
const showDeleteConfirmModal = ref(false);
const showTagModal = ref(false);
const editingTag = ref(null);
const showConstraintModal = ref(false);
const editingConstraint = ref(null);

// 手書きメモ用 Fabric
const photoMemoCanvasWrap = ref(null);
const photoMemoCanvas = ref(null);
const fabricCanvasRef = ref(null);

// ペン設定（色・太さ）
const photoMemoPenColors = [
    { name: '黒', value: '#000000' },
    { name: '赤', value: '#dc2626' },
    { name: '青', value: '#2563eb' },
    { name: '緑', value: '#16a34a' },
    { name: '黄', value: '#ca8a04' },
    { name: '白', value: '#ffffff' },
];
const photoMemoPenColor = ref('#000000');
const photoMemoPenWidth = ref(4);

// ペン設定を Fabric のブラシに反映
const applyPhotoMemoBrushStyle = () => {
    const canvas = fabricCanvasRef.value;
    if (canvas?.freeDrawingBrush) {
        canvas.freeDrawingBrush.color = photoMemoPenColor.value;
        canvas.freeDrawingBrush.width = photoMemoPenWidth.value;
    }
};

// 選択中の写真（プレビュー用）
const selectedPhoto = ref(null);

// 店舗に所属するユーザーリスト（成約用）
const shopUsers = ref([]);

// 前撮り追加用の店舗ユーザーリスト
const photoSlotShopUsers = ref([]);

// 写真プレビュー用URL
const photoPreview = ref(null);
// PDF を選択中かどうか（画像プレビュー不可のため別表示）
const isPdfSelected = ref(false);
// 選択中 PDF のファイル名
const pdfFileName = ref('');
// 写真用ファイル入力（カメラ・ファイル選択）
const photoFileInputCamera = ref(null);
const photoFileInputFile = ref(null);

// 顧客編集フォーム
const customerForm = useForm({
    name: props.customer.name || '',
    kana: props.customer.kana || '',
    guardian_name: props.customer.guardian_name || '',
    birth_date: props.customer.birth_date || '',
    coming_of_age_year: props.customer.coming_of_age_year || null,
    ceremony_area_id: props.customer.ceremony_area_id || null,
    seijin_preparation_venue: props.customer.seijin_preparation_venue || '',
    seijin_preparation_time: props.customer.seijin_preparation_time || '',
    other_store_preparation: Boolean(props.customer.other_store_preparation),
    other_store_salon_name: props.customer.other_store_salon_name || '',
    kimono_ship_date: props.customer.kimono_ship_date
        ? String(props.customer.kimono_ship_date).slice(0, 10)
        : '',
    phone_number: props.customer.phone_number || '',
    email: props.customer.email || '',
    postal_code: props.customer.postal_code || '',
    address: props.customer.address || '',
    remarks: props.customer.remarks || '',
});

watch(
    () => customerForm.other_store_preparation,
    (on) => {
        if (!on) {
            customerForm.other_store_salon_name = '';
            customerForm.kimono_ship_date = '';
        }
    },
);

// 制約テンプレート・顧客制約
const constraintForm = useForm({
    constraint_template_id: '',
    signed_at: '',
    signature_image: null,
    explainer_user_id: null,
    check_values: {},
});

const constraintTemplatesList = computed(() => props.constraintTemplates || []);
const customerConstraintsList = computed(() => {
    const list = props.customer?.constraints ?? [];
    return Array.isArray(list) ? list : [];
});
const selectedConstraintTemplate = computed(() => {
    const id = constraintForm.constraint_template_id;
    if (!id) return null;
    return constraintTemplatesList.value.find((t) => t.id == id) || null;
});
const constraintModalShops = computed(() => {
    const t = selectedConstraintTemplate.value;
    return t?.shops ?? [];
});

const constraintExplainerShopId = ref('');
const constraintModalStaff = ref([]);

const constraintAttachmentInputRef = ref(null);
const constraintAttachmentFile = ref(null);
const constraintPrimaryButtonLabel = computed(() =>
    constraintAttachmentFile.value ? 'アップロード' : '準備完了'
);

const isConstraintAttachmentPdf = (cc) => {
    const n = (cc?.attachment_original_name || '').toLowerCase();
    return n.endsWith('.pdf');
};

const onConstraintAttachmentChange = (e) => {
    const f = e.target.files?.[0];
    constraintAttachmentFile.value = f || null;
};

const clearConstraintAttachmentFile = () => {
    constraintAttachmentFile.value = null;
    if (constraintAttachmentInputRef.value) {
        constraintAttachmentInputRef.value.value = '';
    }
};

const submitConstraintWithAttachment = () => {
    if (!constraintForm.constraint_template_id || !constraintAttachmentFile.value) return;
    const fd = new FormData();
    fd.append('constraint_template_id', String(constraintForm.constraint_template_id));
    fd.append('signed_at', constraintForm.signed_at || '');
    if (constraintForm.explainer_user_id) {
        fd.append('explainer_user_id', String(constraintForm.explainer_user_id));
    }
    fd.append('check_values', JSON.stringify(constraintForm.check_values || {}));
    fd.append('attachment', constraintAttachmentFile.value);
    router.post(route('admin.customers.constraints.store', props.customer.id), fd, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            closeConstraintModal();
            clearConstraintAttachmentFile();
        },
    });
};

const constraintPrimaryAction = () => {
    if (constraintAttachmentFile.value) {
        submitConstraintWithAttachment();
    } else {
        goToConstraintSignPage();
    }
};

const showConstraintFileEditModal = ref(false);
const constraintFileEditTarget = ref(null);
const constraintFileEditForm = reactive({
    signed_at: '',
    explainer_user_id: null,
});
const constraintFileEditShopId = ref('');
const constraintFileEditStaff = ref([]);
const constraintFileEditNewFile = ref(null);
const constraintFileEditAttachmentInputRef = ref(null);
const constraintFileEditSubmitting = ref(false);

const constraintFileEditModalShops = computed(() => {
    const cc = constraintFileEditTarget.value;
    if (!cc) return [];
    const tid = cc.constraint_template_id ?? cc.constraintTemplate?.id;
    const tpl = constraintTemplatesList.value.find((t) => t.id == tid);
    return tpl?.shops ?? [];
});

const loadConstraintFileEditStaff = async (shopId) => {
    if (!shopId) {
        constraintFileEditStaff.value = [];
        constraintFileEditForm.explainer_user_id = null;
        return;
    }
    try {
        const response = await axios.get(route('admin.schedules.shop-users'), {
            params: { shop_id: shopId },
        });
        constraintFileEditStaff.value = response.data || [];
        if (
            constraintFileEditForm.explainer_user_id &&
            !constraintFileEditStaff.value.some((u) => u.id === constraintFileEditForm.explainer_user_id)
        ) {
            constraintFileEditForm.explainer_user_id = null;
        }
    } catch {
        constraintFileEditStaff.value = [];
        constraintFileEditForm.explainer_user_id = null;
    }
};

const onConstraintFileEditShopChange = () => {
    loadConstraintFileEditStaff(constraintFileEditShopId.value);
};

const onConstraintFileEditAttachmentChange = (e) => {
    const f = e.target.files?.[0];
    constraintFileEditNewFile.value = f || null;
};

const closeConstraintFileEditModal = () => {
    showConstraintFileEditModal.value = false;
    constraintFileEditTarget.value = null;
    constraintFileEditNewFile.value = null;
    constraintFileEditShopId.value = '';
    constraintFileEditStaff.value = [];
    if (constraintFileEditAttachmentInputRef.value) {
        constraintFileEditAttachmentInputRef.value.value = '';
    }
};

const openConstraintFileEditModal = async (cc) => {
    constraintFileEditTarget.value = cc;
    const signedAt = cc.signed_at
        ? formatDateInputValueJa(cc.signed_at)
        : getTodayDateString();
    constraintFileEditForm.signed_at = signedAt;
    constraintFileEditForm.explainer_user_id = cc.explainer_user_id ?? cc.explainerUserId ?? null;
    constraintFileEditNewFile.value = null;
    if (constraintFileEditAttachmentInputRef.value) {
        constraintFileEditAttachmentInputRef.value.value = '';
    }

    constraintFileEditShopId.value = '';
    constraintFileEditStaff.value = [];
    const explainerId = constraintFileEditForm.explainer_user_id;
    const shops = constraintFileEditModalShops.value;
    if (explainerId && shops.length) {
        for (const s of shops) {
            await loadConstraintFileEditStaff(s.id);
            if (constraintFileEditStaff.value.some((u) => u.id === explainerId)) {
                constraintFileEditShopId.value = s.id;
                break;
            }
        }
        if (constraintFileEditShopId.value) {
            await loadConstraintFileEditStaff(constraintFileEditShopId.value);
        }
    }

    showConstraintFileEditModal.value = true;
};

const submitConstraintFileEdit = () => {
    const cc = constraintFileEditTarget.value;
    if (!cc?.id) return;
    constraintFileEditSubmitting.value = true;
    const fd = new FormData();
    fd.append('_method', 'PUT');
    fd.append('signed_at', constraintFileEditForm.signed_at || '');
    if (constraintFileEditForm.explainer_user_id) {
        fd.append('explainer_user_id', String(constraintFileEditForm.explainer_user_id));
    }
    const cv = cc.check_values ?? cc.checkValues ?? {};
    fd.append('check_values', JSON.stringify(typeof cv === 'object' && cv !== null ? cv : {}));
    fd.append('return_to', 'show');
    if (constraintFileEditNewFile.value) {
        fd.append('attachment', constraintFileEditNewFile.value);
    }
    router.post(
        route('admin.customers.constraints.update', {
            customer: props.customer.id,
            customerConstraint: cc.id,
        }),
        fd,
        {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                constraintFileEditSubmitting.value = false;
            },
            onSuccess: () => {
                closeConstraintFileEditModal();
            },
        }
    );
};

const goToConstraintSignFromFileEdit = () => {
    const cc = constraintFileEditTarget.value;
    if (!cc) return;
    const tplId = cc.constraint_template_id ?? cc.constraintTemplate?.id ?? cc.constraintTemplateId;
    const checkValues = cc.check_values || cc.checkValues || {};
    const signedAt = cc.signed_at
        ? formatDateInputValueJa(cc.signed_at)
        : getTodayDateString();
    const explainerId = cc.explainer_user_id ?? cc.explainerUserId ?? '';
    closeConstraintFileEditModal();
    const params = new URLSearchParams({
        template_id: tplId,
        signed_at: signedAt,
        explainer_user_id: explainerId || '',
        check_values: JSON.stringify(checkValues),
        edit_id: cc.id,
    });
    router.visit(route('admin.customers.constraints.sign', props.customer.id) + '?' + params.toString());
};

const loadConstraintExplainerStaff = async (shopId) => {
    if (!shopId) {
        constraintModalStaff.value = [];
        constraintForm.explainer_user_id = null;
        return;
    }
    try {
        const response = await axios.get(route('admin.schedules.shop-users'), {
            params: { shop_id: shopId },
        });
        constraintModalStaff.value = response.data || [];
        if (constraintForm.explainer_user_id && !constraintModalStaff.value.some((u) => u.id === constraintForm.explainer_user_id)) {
            constraintForm.explainer_user_id = null;
        }
    } catch {
        constraintModalStaff.value = [];
        constraintForm.explainer_user_id = null;
    }
};

const onConstraintExplainerShopChange = () => {
    loadConstraintExplainerStaff(constraintExplainerShopId.value);
};

watch(selectedConstraintTemplate, () => {
    constraintExplainerShopId.value = '';
    constraintModalStaff.value = [];
    constraintForm.explainer_user_id = null;
}, { immediate: false });

// 成約追加フォーム
const contractForm = useForm({
    shop_id: '',
    plan_id: '',
    contract_date: '',
    kimono_type: '',
    status: '確定',
    warranty_flag: false,
    total_amount: null,
    preparation_venue: '',
    preparation_date: '',
    user_id: null,
    remarks: '',
});

// 店舗に所属するユーザーを取得
const loadShopUsers = async (shopId) => {
    if (!shopId) {
        shopUsers.value = [];
        contractForm.user_id = null;
        return;
    }
    
    try {
        const response = await axios.get(route('admin.schedules.shop-users'), {
            params: { shop_id: shopId }
        });
        shopUsers.value = response.data;
        
        // 選択されたユーザーが新しいリストに含まれていない場合はクリア
        if (contractForm.user_id && !shopUsers.value.some(u => u.id === contractForm.user_id)) {
            contractForm.user_id = null;
        }
    } catch (error) {
        console.error('店舗ユーザーの取得に失敗しました:', error);
        shopUsers.value = [];
    }
};

// 店舗変更時の処理
const onShopChange = async () => {
    await loadShopUsers(contractForm.shop_id);
};
const onEditContractShopChange = async () => {
    const shopId = editContractForm.shop_id;
    if (!shopId) {
        shopUsers.value = [];
        editContractForm.user_id = null;
        return;
    }
    await loadShopUsers(shopId);
    if (editContractForm.user_id && !shopUsers.value.some(u => u.id === editContractForm.user_id)) {
        editContractForm.user_id = null;
    }
};

// 成約追加モーダルを開く
const openAddContractModal = async () => {
    contractForm.reset();
    contractForm.status = '確定';
    // ログインユーザーの所属店舗をデフォルトで設定
    if (props.userShops && props.userShops.length > 0) {
        contractForm.shop_id = props.userShops[0].id;
        await loadShopUsers(props.userShops[0].id);
        // ログインユーザーをデフォルトで設定
        if (currentUser.value) {
            const userInShop = shopUsers.value.find(u => u.id === currentUser.value.id);
            if (userInShop) {
                contractForm.user_id = currentUser.value.id;
            }
        }
    }
    showAddContractModal.value = true;
};

// 成約編集モーダルを開く
const editingContract = ref(null);
const editContractForm = useForm({
    shop_id: '',
    plan_id: '',
    contract_date: '',
    kimono_type: '',
    status: '確定',
    warranty_flag: false,
    total_amount: null,
    preparation_venue: '',
    preparation_date: '',
    user_id: null,
    remarks: '',
});
const openEditContractModal = async (contract) => {
    editingContract.value = contract;
    editContractForm.reset();
    editContractForm.shop_id = contract.shop_id || '';
    editContractForm.plan_id = contract.plan_id || '';
    editContractForm.contract_date = contract.contract_date || '';
    editContractForm.kimono_type = contract.kimono_type || '';
    editContractForm.status = contract.status || '確定';
    editContractForm.warranty_flag = contract.warranty_flag || false;
    editContractForm.total_amount = contract.total_amount ?? null;
    editContractForm.preparation_venue = contract.preparation_venue || '';
    editContractForm.preparation_date = contract.preparation_date || '';
    editContractForm.user_id = contract.user_id ?? null;
    editContractForm.remarks = contract.remarks || '';
    await loadShopUsers(contract.shop_id);
    showEditContractModal.value = true;
};

// 前撮り追加フォーム
const photoSlotForm = useForm({
    details_undecided: false,
    shop_id: '',
    selected_studio_id: '',
    selected_date: '',
    selected_time: '',
    assignment_label: null,
    user_id: null,
    plan_id: null,
    remarks: '',
});

// 前撮り：スタジオの空き状況（スタジオを選んだときにサーバーへ取りに行く。どの席に入れるかはサーバーが決める）
const photoAvailability = ref({});
const availabilityKey = (studioId, excludeId) => `${studioId}:${excludeId || 0}`;
const availabilityOf = (studioId, excludeId) => (studioId ? photoAvailability.value[availabilityKey(studioId, excludeId)] || null : null);
const loadPhotoAvailability = async (studioId, excludeId = null) => {
    if (!studioId) return;
    const key = availabilityKey(studioId, excludeId);
    if (photoAvailability.value[key]?.dates) return;
    photoAvailability.value = { ...photoAvailability.value, [key]: { loading: true, dates: null, error: null } };
    try {
        const res = await axios.get(route('admin.photo-slots.availability'), {
            params: { studio: studioId, exclude_slot: excludeId || undefined },
        });
        photoAvailability.value = { ...photoAvailability.value, [key]: { loading: false, dates: res.data.dates, error: null } };
    } catch (e) {
        photoAvailability.value = { ...photoAvailability.value, [key]: { loading: false, dates: [], error: '空き状況を読み込めませんでした。' } };
    }
};
// 空きのある日（いま選んでいる日は、空きがなくても残す）
const photoDateOptions = (studioId, excludeId, keepDate = null) => {
    const a = availabilityOf(studioId, excludeId);
    if (!a?.dates) return [];
    return a.dates
        .map(d => ({ date: d.date, free: d.times.reduce((n, t) => n + t.free, 0) }))
        .filter(d => d.free > 0 || d.date === keepDate);
};
const photoTimeOptions = (studioId, excludeId, date) => {
    const a = availabilityOf(studioId, excludeId);
    return a?.dates?.find(d => d.date === date)?.times || [];
};
const photoTimeChipClass = (t, selected) => [
    'rounded-lg border px-2 py-2 text-center text-sm transition-colors',
    selected
        ? 'border-brand-primary bg-brand-primary text-white'
        : t.free === 0
            ? 'border-brand-border bg-brand-surface-2 text-brand-text-muted opacity-60 cursor-not-allowed'
            : 'border-brand-border bg-brand-surface text-brand-text hover:border-brand-primary',
];
// 担当店舗の店舗グループで使える有効なスタジオ（グループ未設定のスタジオはどこでも使える）
const studiosForShop = (shopId) => {
    if (!shopId) return [];
    const shop = (props.shops || []).find(sh => sh.id === Number(shopId));
    const group = shop?.group_key ?? null;
    return (props.photoStudios || []).filter(st =>
        st.is_active !== false && (!group || !st.shop_group || st.shop_group === group)
    );
};
const photoStudiosForAdd = computed(() => studiosForShop(photoSlotForm.shop_id));
const onPhotoStudioSelected = (form, excludeId) => {
    form.selected_date = '';
    form.selected_time = '';
    loadPhotoAvailability(form.selected_studio_id, excludeId);
};

// 担当店舗変更時の処理
const onPhotoSlotShopChange = async () => {
    // 新しい担当店舗のグループで使えないスタジオなら、会場・日付・時刻を選び直す
    if (!photoStudiosForAdd.value.some(st => st.id === Number(photoSlotForm.selected_studio_id))) {
        photoSlotForm.selected_studio_id = '';
        photoSlotForm.selected_date = '';
        photoSlotForm.selected_time = '';
    }
    
    // 担当者を取得
    if (photoSlotForm.shop_id) {
        await loadPhotoSlotShopUsers(photoSlotForm.shop_id);
    } else {
        photoSlotShopUsers.value = [];
        photoSlotForm.user_id = null;
    }
};
const onEditPhotoSlotShopChange = async () => {
    if (!photoStudiosForEdit.value.some(st => st.id === Number(editPhotoSlotForm.selected_studio_id))) {
        editPhotoSlotForm.selected_studio_id = '';
        editPhotoSlotForm.selected_date = '';
        editPhotoSlotForm.selected_time = '';
    }
    if (editPhotoSlotForm.shop_id) {
        await loadPhotoSlotShopUsers(editPhotoSlotForm.shop_id);
        if (editPhotoSlotForm.user_id && !photoSlotShopUsers.value.some(u => u.id === editPhotoSlotForm.user_id)) {
            editPhotoSlotForm.user_id = null;
        }
    } else {
        photoSlotShopUsers.value = [];
        editPhotoSlotForm.user_id = null;
    }
};

// 前撮り追加用の店舗ユーザーを取得
const loadPhotoSlotShopUsers = async (shopId) => {
    if (!shopId) {
        photoSlotShopUsers.value = [];
        photoSlotForm.user_id = null;
        return;
    }
    
    try {
        const response = await axios.get(route('admin.schedules.shop-users'), {
            params: { shop_id: shopId }
        });
        photoSlotShopUsers.value = response.data;
        
        // 選択されたユーザーが新しいリストに含まれていない場合はクリア
        if (photoSlotForm.user_id && !photoSlotShopUsers.value.some(u => u.id === photoSlotForm.user_id)) {
            photoSlotForm.user_id = null;
        }
    } catch (error) {
        console.error('店舗ユーザーの取得に失敗しました:', error);
        photoSlotShopUsers.value = [];
    }
};

// 顧客写真追加フォーム
const photoForm = useForm({
    photo_type_id: '',
    photo: null,
    remarks: '',
});

// ===== メディアライブラリからの写真選択 =====
const showMediaLibraryModal = ref(false);
const mediaLibraryLoading = ref(false);
const mediaLibraryTagId = ref('');
const mediaLibrary = ref({ parentTag: 'タブレット画像', prefix: '', deviceTags: [], mediaFiles: { data: [], current_page: 1, last_page: 1 } });
const selectedMediaFile = ref(null);
const mediaPhotoSubmitting = ref(false);

const fetchMediaLibrary = async (page = 1) => {
    mediaLibraryLoading.value = true;
    try {
        const params = new URLSearchParams();
        if (mediaLibraryTagId.value) params.set('tag_id', mediaLibraryTagId.value);
        params.set('page', String(page));
        const res = await fetch(route('admin.customers.media-library') + '?' + params.toString(), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        mediaLibrary.value = await res.json();
    } catch (e) {
        mediaLibrary.value = { parentTag: 'タブレット画像', prefix: '', deviceTags: [], mediaFiles: { data: [], current_page: 1, last_page: 1 } };
    } finally {
        mediaLibraryLoading.value = false;
    }
};

const openMediaLibrary = () => {
    showMediaLibraryModal.value = true;
    fetchMediaLibrary(1);
};

const selectMediaFromLibrary = (m) => {
    selectedMediaFile.value = m;
    // ファイル選択・カメラ撮影の状態はクリア（どちらか一方のみ有効）
    photoForm.photo = null;
    isPdfSelected.value = false;
    pdfFileName.value = '';
    photoPreview.value = m.url;
    showMediaLibraryModal.value = false;
    if (photoFileInputCamera.value) photoFileInputCamera.value.value = '';
    if (photoFileInputFile.value) photoFileInputFile.value.value = '';
};

// 写真ファイル選択時の処理
const onPhotoFileChange = (event) => {
    const file = event.target.files[0];
    if (file) {
        selectedMediaFile.value = null;
        photoForm.photo = file;
        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
        if (isPdf) {
            // PDF は画像プレビュー・手書きメモの対象外。ファイル名のみ表示
            isPdfSelected.value = true;
            pdfFileName.value = file.name;
            photoPreview.value = null;
        } else {
            // 画像はプレビュー用URLを生成後に手書きメモ用モーダルを開く
            isPdfSelected.value = false;
            pdfFileName.value = '';
            const reader = new FileReader();
            reader.onload = (e) => {
                photoPreview.value = e.target.result;
                showPhotoMemoModal.value = true;
            };
            reader.readAsDataURL(file);
        }
    } else {
        photoPreview.value = null;
        isPdfSelected.value = false;
        pdfFileName.value = '';
    }
};

// 写真プレビューを開く
const openPhotoPreview = (photo) => {
    selectedPhoto.value = photo;
    showingUnsavedPhotoPreview.value = false;
    showPhotoPreviewModal.value = true;
};

const openUnsavedPhotoPreview = () => {
    if (!photoPreview.value) return;
    selectedPhoto.value = null;
    showingUnsavedPhotoPreview.value = true;
    showPhotoPreviewModal.value = true;
};

const closePhotoPreviewModal = () => {
    showPhotoPreviewModal.value = false;
    selectedPhoto.value = null;
    showingUnsavedPhotoPreview.value = false;
};

// 写真URLを取得
const getPhotoUrl = (photo) => {
    if (!photo) return '';
    if (photo.url) return photo.url;
    return `/storage/${photo.file_path || ''}`;
};

// 写真が PDF かどうか（保存パスの拡張子で判定）
const isPdfPhoto = (photo) => {
    if (!photo) return false;
    return /\.pdf$/i.test(photo.file_path || '');
};

const migratingPhotoId = ref(null);
const migratePhotoToS3 = (photo) => {
    if (migratingPhotoId.value !== null) return;
    if (!confirm('この写真を S3 に移行しますか？')) return;
    migratingPhotoId.value = photo.id;
    router.post(route('admin.customers.photos.migrate-to-s3', { customer: props.customer.id, photo: photo.id }), {}, {
        preserveScroll: true,
        onFinish: () => { migratingPhotoId.value = null; },
    });
};

// 顧客写真を削除
const deleteCustomerPhoto = (photo) => {
    if (!confirm('この写真を削除しますか？')) return;
    router.delete(route('admin.customers.photos.destroy', { customer: props.customer.id, photo: photo.id }), {
        preserveScroll: true,
    });
};

// 写真追加フォームの状態をリセット
const resetPhotoFormState = () => {
    photoForm.reset();
    selectedMediaFile.value = null;
    photoPreview.value = null;
    isPdfSelected.value = false;
    pdfFileName.value = '';
    closePhotoPreviewModal();
    // ファイル入力もリセット
    if (photoFileInputCamera.value) photoFileInputCamera.value.value = '';
    if (photoFileInputFile.value) photoFileInputFile.value.value = '';
};

// 顧客写真追加
const storeCustomerPhoto = () => {
    // メディアライブラリ選択時はコピー登録エンドポイントへ
    if (selectedMediaFile.value) {
        mediaPhotoSubmitting.value = true;
        router.post(
            route('admin.customers.photos.from-media', props.customer.id),
            {
                media_file_id: selectedMediaFile.value.id,
                photo_type_id: photoForm.photo_type_id,
                remarks: photoForm.remarks,
            },
            {
                preserveScroll: true,
                onSuccess: () => resetPhotoFormState(),
                onFinish: () => { mediaPhotoSubmitting.value = false; },
            },
        );
        return;
    }

    if (!photoForm.photo) {
        return;
    }

    photoForm.post(route('admin.customers.photos.store', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => resetPhotoFormState(),
    });
};

// 手書きメモ用 Fabric Canvas の破棄
const disposePhotoMemoCanvas = () => {
    if (fabricCanvasRef.value) {
        fabricCanvasRef.value.dispose();
        fabricCanvasRef.value = null;
    }
};

// 手書きメモ用モーダルを閉じる
const closePhotoMemoModal = () => {
    disposePhotoMemoCanvas();
    showPhotoMemoModal.value = false;
};

// 手書きメモ用 Fabric Canvas の初期化
const initPhotoMemoCanvas = async () => {
    const wrap = photoMemoCanvasWrap.value;
    const canvasEl = photoMemoCanvas.value;
    const dataUrl = photoPreview.value;
    if (!wrap || !canvasEl || !dataUrl) return;

    disposePhotoMemoCanvas();

    // ラッパーの実サイズを取得（明示的 style で 60vh 等が効いた後の値）
    const w = Math.max(wrap.clientWidth || 600, 100);
    const h = Math.max(wrap.clientHeight || 400, 100);

    const canvas = new Canvas(canvasEl, {
        width: w,
        height: h,
        enableRetinaScaling: false,
    });
    fabricCanvasRef.value = canvas;

    try {
        const img = await FabricImage.fromURL(dataUrl);
        img.set({ selectable: false, evented: false });
        const scale = Math.min(w / (img.width || 1), h / (img.height || 1));
        img.scale(scale);
        img.set({ left: w / 2, top: h / 2, originX: 'center', originY: 'center' });
        canvas.add(img);
        canvas.sendObjectToBack(img);
        canvas.isDrawingMode = true;
        // Fabric 6 では freeDrawingBrush は自前で設定する必要がある
        const brush = new PencilBrush(canvas);
        canvas.freeDrawingBrush = brush;
        applyPhotoMemoBrushStyle();
        canvas.requestRenderAll();
    } catch (err) {
        console.error('画像の読み込みに失敗しました:', err);
        disposePhotoMemoCanvas();
    }
};

// 手書きメモを確定して写真を更新
const confirmPhotoMemo = () => {
    const canvas = fabricCanvasRef.value;
    if (!canvas) {
        closePhotoMemoModal();
        return;
    }
    // 描画モードを解除し、手書きパスをすべてキャンバスオブジェクトとして確定させる
    canvas.isDrawingMode = false;
    canvas.requestRenderAll();
    // 1フレーム待ってからエクスポート（Fabric の内部レンダー完了を待つ）
    requestAnimationFrame(() => {
        const dataUrl = canvas.toDataURL({ format: 'image/png' });
        try {
            fetch(dataUrl)
                .then((res) => res.blob())
                .then((blob) => {
                    const file = new File([blob], 'photo-with-memo.png', { type: 'image/png' });
                    photoForm.photo = file;
                    photoPreview.value = dataUrl;
                })
                .catch((err) => console.error('画像の出力に失敗しました:', err))
                .finally(() => closePhotoMemoModal());
        } catch (err) {
            console.error('画像の出力に失敗しました:', err);
            closePhotoMemoModal();
        }
    });
};

// 手書きメモをスキップ
const skipPhotoMemo = () => {
    closePhotoMemoModal();
};

// 手書きメモモーダル表示時に Fabric を初期化（レイアウト完了後に実行）
watch(showPhotoMemoModal, (visible) => {
    if (visible) {
        nextTick(() => {
            requestAnimationFrame(() => {
                requestAnimationFrame(() => initPhotoMemoCanvas());
            });
        });
    } else {
        disposePhotoMemoCanvas();
    }
});

onBeforeUnmount(() => {
    disposePhotoMemoCanvas();
});

// 顧客編集モーダルを開く
const openEditCustomerModal = () => {
    customerForm.name = props.customer.name || '';
    customerForm.kana = props.customer.kana || '';
    customerForm.guardian_name = props.customer.guardian_name || '';
    customerForm.birth_date = props.customer.birth_date || '';
    customerForm.coming_of_age_year = props.customer.coming_of_age_year || null;
    customerForm.ceremony_area_id = props.customer.ceremony_area_id || null;
    customerForm.seijin_preparation_venue = props.customer.seijin_preparation_venue || '';
    customerForm.seijin_preparation_time = props.customer.seijin_preparation_time || '';
    customerForm.other_store_preparation = Boolean(props.customer.other_store_preparation);
    customerForm.other_store_salon_name = props.customer.other_store_salon_name || '';
    customerForm.kimono_ship_date = formatDateInputValueJa(props.customer.kimono_ship_date);
    customerForm.phone_number = props.customer.phone_number || '';
    customerForm.email = props.customer.email || '';
    customerForm.postal_code = props.customer.postal_code || '';
    customerForm.address = props.customer.address || '';
    customerForm.remarks = props.customer.remarks || '';
    const areaId = props.customer.ceremony_area_id;
    const areas = props.ceremonyAreas || [];
    editFormCeremonyPrefecture.value = areaId ? (areas.find((a) => a.id == areaId)?.prefecture ?? null) : null;
    showEditCustomerModal.value = true;
};

// 顧客情報更新
const updateCustomer = () => {
    customerForm.put(route('admin.customers.update', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => {
            showEditCustomerModal.value = false;
        },
    });
};

// 成約情報追加
const storeContract = () => {
    contractForm.post(route('admin.customers.contracts.store', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => {
            showAddContractModal.value = false;
            contractForm.reset();
            shopUsers.value = [];
        },
    });
};

// 制約モーダル
const getTodayDateString = () => formatDateInputValueJa(new Date().toISOString());

const openAddConstraintModal = () => {
    editingConstraint.value = null;
    constraintForm.reset();
    constraintForm.constraint_template_id = constraintTemplatesList.value[0]?.id ?? '';
    constraintForm.signed_at = getTodayDateString();
    constraintForm.check_values = {};
    constraintForm.signature_image = null;
    constraintExplainerShopId.value = '';
    constraintModalStaff.value = [];
    clearConstraintAttachmentFile();
    showConstraintModal.value = true;
};

const openEditConstraintModal = (cc) => {
    if (cc.attachment_url || cc.attachment_path) {
        openConstraintFileEditModal(cc);
        return;
    }
    // 編集時は署名ページへ直接遷移
    const tplId = cc.constraint_template_id ?? cc.constraintTemplateId;
    const checkValues = cc.check_values || cc.checkValues || {};
    const signedAt = cc.signed_at ? formatDateInputValueJa(cc.signed_at) : getTodayDateString();
    const explainerId = cc.explainer_user_id ?? cc.explainerUserId ?? '';

    // 署名ページへ遷移（編集の場合も同じページで既存情報を表示）
    const params = new URLSearchParams({
        template_id: tplId,
        signed_at: signedAt,
        explainer_user_id: explainerId || '',
        check_values: JSON.stringify(checkValues),
        edit_id: cc.id,
    });
    router.visit(route('admin.customers.constraints.sign', props.customer.id) + '?' + params.toString());
};

const closeConstraintModal = () => {
    showConstraintModal.value = false;
    editingConstraint.value = null;
    clearConstraintAttachmentFile();
};

const goToConstraintSignPage = () => {
    if (!constraintForm.constraint_template_id) return;

    const params = new URLSearchParams({
        template_id: constraintForm.constraint_template_id,
        signed_at: constraintForm.signed_at || getTodayDateString(),
        explainer_user_id: constraintForm.explainer_user_id || '',
        check_values: JSON.stringify(constraintForm.check_values || {}),
    });

    closeConstraintModal();
    router.visit(route('admin.customers.constraints.sign', props.customer.id) + '?' + params.toString());
};

// 成約情報更新
const updateContract = () => {
    if (!editingContract.value) return;
    editContractForm.transform((data) => {
        const t = { ...data };
        t.warranty_flag = !!t.warranty_flag;
        t._method = 'PUT';
        return t;
    }).post(route('admin.customers.contracts.update', { customer: props.customer.id, contract: editingContract.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            showEditContractModal.value = false;
            editingContract.value = null;
        },
    });
};

// 成約情報削除（論理削除、または削除済みの場合は物理削除）
const deleteContractConfirm = () => {
    if (!editingContract.value) return;
    const isTrashed = !!editingContract.value.deleted_at;
    const message = isTrashed
        ? 'この成約情報をデータベースから完全に削除します。復元できません。よろしいですか？'
        : 'この成約情報を削除してもよろしいですか？\n（論理削除のため、一覧には無効として表示され、編集から復元できます）';
    if (!window.confirm(message)) return;
    router.delete(route('admin.customers.contracts.destroy', { customer: props.customer.id, contract: editingContract.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            showEditContractModal.value = false;
            editingContract.value = null;
        },
    });
};

// 前撮り編集モーダルを開く
const editingPhotoSlot = ref(null);
const editPhotoSlotForm = useForm({
    details_undecided: false,
    shop_id: '',
    selected_studio_id: '',
    selected_date: '',
    selected_time: '',
    assignment_label: null,
    user_id: null,
    plan_id: null,
    remarks: '',
});
// 編集用：いまの席は空きとして数える（同じ時刻のまま担当などを直せるように）
const editExcludeSlotId = computed(() => {
    const cur = editingPhotoSlot.value;
    return cur && !cur.details_undecided ? cur.id : null;
});
// 編集用のスタジオ：担当店舗のグループの有効なスタジオ＋いま入っているスタジオ（無効になっていても残す）
const photoStudiosForEdit = computed(() => {
    const list = studiosForShop(editPhotoSlotForm.shop_id);
    const cur = editingPhotoSlot.value;
    if (cur?.photo_studio_id && !list.some(st => st.id === cur.photo_studio_id)) {
        const st = (props.photoStudios || []).find(x => x.id === cur.photo_studio_id);
        if (st) return [...list, st];
    }
    return list;
});
// 前撮りの登録を解除（枠は空きに戻り、お客様は前撮り未登録に戻る。予定・Google カレンダーの予定も消える）
const confirmingPhotoSlotRelease = ref(false);
const releasingPhotoSlot = ref(false);
const photoSlotReleaseError = ref('');
const releasePhotoSlot = () => {
    if (!editingPhotoSlot.value) return;
    releasingPhotoSlot.value = true;
    photoSlotReleaseError.value = '';
    router.delete(route('admin.customers.photo-slots.release', { customer: props.customer.id, photoSlot: editingPhotoSlot.value.id }), {
        preserveScroll: true,
        onSuccess: (page) => {
            // 権限などで解除できなかったときは back() で errors が返る
            const err = page.props.errors?.error;
            if (err) {
                photoSlotReleaseError.value = err;
                return;
            }
            showEditPhotoSlotModal.value = false;
            confirmingPhotoSlotRelease.value = false;
            editingPhotoSlot.value = null;
        },
        onError: (errs) => {
            photoSlotReleaseError.value = Object.values(errs || {}).flat().join(' ') || '解除できませんでした。';
        },
        onFinish: () => { releasingPhotoSlot.value = false; },
    });
};
const openEditPhotoSlotModal = async (photoSlot) => {
    confirmingPhotoSlotRelease.value = false;
    photoSlotReleaseError.value = '';
    editingPhotoSlot.value = photoSlot;
    editPhotoSlotForm.reset();
    photoAvailability.value = {};
    editPhotoSlotForm.details_undecided = !!photoSlot.details_undecided;
    editPhotoSlotForm.shop_id = (photoSlot.shops && photoSlot.shops[0]) ? photoSlot.shops[0].id : '';
    editPhotoSlotForm.assignment_label = photoSlot.assignment_label ?? null;
    editPhotoSlotForm.user_id = photoSlot.user_id ?? null;
    editPhotoSlotForm.plan_id = photoSlot.plan_id ?? null;
    editPhotoSlotForm.remarks = photoSlot.remarks || '';
    if (!photoSlot.details_undecided && photoSlot.studio && photoSlot.shoot_date && photoSlot.shoot_time) {
        editPhotoSlotForm.selected_studio_id = photoSlot.photo_studio_id || photoSlot.studio.id || '';
        editPhotoSlotForm.selected_date = (photoSlot.shoot_date || '').slice(0, 10);
        editPhotoSlotForm.selected_time = (photoSlot.shoot_time || '').slice(0, 5);
        loadPhotoAvailability(editPhotoSlotForm.selected_studio_id, photoSlot.id);
    } else {
        editPhotoSlotForm.selected_studio_id = '';
        editPhotoSlotForm.selected_date = '';
        editPhotoSlotForm.selected_time = '';
    }
    if (editPhotoSlotForm.shop_id) {
        await loadPhotoSlotShopUsers(editPhotoSlotForm.shop_id);
    } else {
        photoSlotShopUsers.value = [];
    }
    showEditPhotoSlotModal.value = true;
};
const onEditPhotoSlotDetailsUndecidedChange = () => {
    if (editPhotoSlotForm.details_undecided) {
        editPhotoSlotForm.selected_studio_id = '';
        editPhotoSlotForm.selected_date = '';
        editPhotoSlotForm.selected_time = '';
    }
};

// 前撮り追加モーダルを開く
const openAddPhotoSlotModal = async () => {
    photoSlotForm.details_undecided = false;
    // ログインユーザーの所属店舗をデフォルトで設定
    if (props.userShops && props.userShops.length > 0) {
        photoSlotForm.shop_id = props.userShops[0].id;
        await loadPhotoSlotShopUsers(props.userShops[0].id);
    } else {
        photoSlotForm.shop_id = '';
    }
    
    // その他のフィールドをリセット
    photoSlotForm.selected_studio_id = '';
    photoSlotForm.selected_date = '';
    photoSlotForm.selected_time = '';
    photoSlotForm.assignment_label = null;
    photoSlotForm.user_id = null;
    photoSlotForm.plan_id = null;
    photoSlotForm.remarks = '';
    
    photoAvailability.value = {};
    showAddPhotoSlotModal.value = true;
};

// 前撮り情報更新
const updatePhotoSlot = () => {
    if (!editingPhotoSlot.value) return;
    editPhotoSlotForm.transform((data) => {
        const t = { ...data };
        t.details_undecided = !!t.details_undecided;
        t.shop_id = t.shop_id || null;
        t.assignment_label = t.assignment_label || null;
        t.user_id = t.user_id || null;
        t.plan_id = t.plan_id || null;
        if (!t.details_undecided) {
            t.photo_studio_id = t.selected_studio_id || null;
            t.shoot_date = t.selected_date || null;
            t.shoot_time = t.selected_time || null;
        }
        delete t.selected_studio_id;
        delete t.selected_date;
        delete t.selected_time;
        t._method = 'PUT';
        return t;
    }).post(route('admin.customers.photo-slots.update', { customer: props.customer.id, photoSlot: editingPhotoSlot.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            showEditPhotoSlotModal.value = false;
            editingPhotoSlot.value = null;
        },
    });
};

// 前撮り：二重登録の確認（もう登録のある人に追加しようとしたとき）。OK なら今の登録から移す
const photoSlotDuplicate = ref(null); // { existing, target }
watch(
    () => [showAddPhotoSlotModal.value, photoSlotForm.details_undecided, photoSlotForm.selected_studio_id, photoSlotForm.selected_date, photoSlotForm.selected_time],
    () => { photoSlotDuplicate.value = null; }
);

// 前撮り情報追加
const storePhotoSlot = (replaceId = null) => {
    if (replaceId === null) {
        const counted = countedPhotoSlots(props.customer.photoSlots);
        const f = photoSlotForm;
        const isSame = (s) => f.details_undecided
            ? s.details_undecided
            : (!s.details_undecided && Number(s.photo_studio_id) === Number(f.selected_studio_id)
                && String(s.shoot_date).slice(0, 10) === f.selected_date && String(s.shoot_time).slice(0, 5) === f.selected_time);
        // 1件だけなら確認を出す（2件以上・同じ時刻はサーバーの説明をそのまま出す）
        if (counted.length === 1 && !isSame(counted[0])) {
            photoSlotDuplicate.value = {
                existing: counted[0],
                existingLabel: photoSlotLabel(counted[0]),
                target: f.details_undecided ? '日時未定' : targetLabel(f.selected_date, f.selected_time),
            };
            return;
        }
    }
    // フォームデータを変換（空文字列をnullに変換、不要なフィールドを削除）
    photoSlotForm.transform((data) => {
        const transformed = { ...data };
        transformed.details_undecided = !!transformed.details_undecided;
        transformed.shop_id = transformed.shop_id || null;
        transformed.assignment_label = transformed.assignment_label || null;
        transformed.user_id = transformed.user_id || null;
        transformed.plan_id = transformed.plan_id || null;
        // 送るのはスタジオ・日付・時刻。どの席に入れるかはサーバーが決める
        if (!transformed.details_undecided) {
            transformed.photo_studio_id = transformed.selected_studio_id || null;
            transformed.shoot_date = transformed.selected_date || null;
            transformed.shoot_time = transformed.selected_time || null;
        }
        delete transformed.selected_studio_id;
        delete transformed.selected_date;
        delete transformed.selected_time;
        transformed.replace_photo_slot_id = replaceId;
        return transformed;
    }).post(route('admin.customers.photo-slots.store', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => {
            showAddPhotoSlotModal.value = false;
            photoSlotDuplicate.value = null;
            photoSlotForm.reset();
            // リセット後、デフォルト店舗を再設定
            if (props.userShops && props.userShops.length > 0) {
                photoSlotForm.shop_id = props.userShops[0].id;
            }
        },
        onError: (errors) => {
            photoSlotDuplicate.value = null;
            console.error('前撮り情報追加エラー:', errors);
        },
    });
};

// 日付と時刻をフォーマット（例: 2024年1月1日 14:30）
const formatDateTime = (dateTimeString) => {
    if (!dateTimeString) return '-';
    const date = new Date(dateTimeString);
    return date.toLocaleString('ja-JP', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

// 郵便番号を XXX-XXXX 形式で表示
const formatPostalCode = (val) => {
    if (!val) return '-';
    const digits = String(val).replace(/-/g, '').replace(/\D/g, '').slice(0, 7);
    if (digits.length === 7) return digits.slice(0, 3) + '-' + digits.slice(3, 7);
    return digits || '-';
};

// 追加情報（振袖アンケート）の表示用
const ai = computed(() => props.customer?.additional_info ?? {});
const hasAdditionalInfo = computed(() => {
    const a = props.customer?.additional_info;
    return a && typeof a === 'object' && Object.keys(a).length > 0;
});
const formatAdditionalInfoDate = (data, type) => {
    if (!data) return '';
    const prefix = type === 'entry_date' ? 'entry_date' : 'birth';
    const y = data[`${prefix}_year`];
    const m = data[`${prefix}_month`];
    const d = data[`${prefix}_day`];
    if (!y && !m && !d) return '';
    return [y, m, d].filter(Boolean).join('年') + (d ? '日' : '');
};
const formatAdditionalInfoPhone = (data, prefix) => {
    if (!data) return '';
    const a = data[`${prefix}_1`];
    const b = data[`${prefix}_2`];
    const c = data[`${prefix}_3`];
    if (!a && !b && !c) return '';
    return [a, b, c].filter(Boolean).join('－');
};
const formatAdditionalInfoArray = (arr) => {
    if (!Array.isArray(arr) || arr.length === 0) return '';
    return arr.filter(Boolean).join('、');
};
const formatAdditionalInfoSisters = (sisters) => {
    if (!Array.isArray(sisters) || sisters.length === 0) return '';
    return sisters
        .filter(s => s?.name || s?.year || s?.month || s?.day)
        .map(s => {
            const parts = [s.name].filter(Boolean);
            const y = s.year || s.month || s.day ? [s.year, s.month, s.day].filter(Boolean).join('年') + (s.day ? '日' : '') + '生' : '';
            if (y) parts.push(y);
            return parts.join(' ');
        })
        .join('\n');
};

// 来店動機の選択肢（Event/ReservationForm と同一）
const visitReasonOptions = [
    { value: '紹介', label: '紹介' },
    { value: 'DM・カタログ', label: 'DM・カタログ' },
    { value: 'SNS・WEB広告', label: 'SNS・WEB広告' },
    { value: 'その他', label: 'その他(テキスト入力)' },
];

const isVisitReasonSelected = (value, visitReasons) => {
    if (!Array.isArray(visitReasons)) return false;
    if (value === 'その他') {
        return visitReasons.some(r => typeof r === 'string' && r.startsWith('その他('));
    }
    if (value === 'SNS・WEB広告') {
        return visitReasons.some(r => r === 'SNS・WEB広告' || r === 'SNS広告(Instaなど)' || r === 'WEB広告');
    }
    return visitReasons.includes(value);
};

const getVisitReasonOtherText = (visitReasons) => {
    if (!Array.isArray(visitReasons)) return '';
    const other = visitReasons.find(r => typeof r === 'string' && r.startsWith('その他('));
    if (!other) return '';
    const m = other.match(/^その他\((.+)\)$/);
    return m && m[1] ? m[1] : '';
};

const hasAnyVisitReason = (visitReasons) => {
    if (!Array.isArray(visitReasons) || visitReasons.length === 0) return false;
    return visitReasons.some(Boolean);
};

// 時刻をフォーマット（例: 14:30）
const formatTime = (timeString) => {
    if (!timeString) return '-';
    // time型は"HH:MM:SS"形式で来る可能性があるので、最初の5文字（HH:MM）を取得
    if (timeString.length >= 5) {
        return timeString.substring(0, 5);
    }
    return timeString;
};

// メモフォーム
const noteForm = useForm({
    content: '',
});

// 顧客メモ＋紐づく予約のメモを時系列（新しい順）で統合表示する。
// 予約メモは参照専用（kind: 'reservation'）で削除ボタンの代わりに予約詳細リンクを出す。
const mergedNotes = computed(() => [
    ...props.notes.map((n) => ({ ...n, kind: 'customer' })),
    ...props.reservationNotes.map((n) => ({ ...n, kind: 'reservation' })),
].sort((a, b) => new Date(b.created_at) - new Date(a.created_at)));

const submitNote = () => {
    noteForm.post(route('admin.customers.notes.store', props.customer.id), {
        onSuccess: () => {
            noteForm.reset();
        },
    });
};

const deleteNote = (noteId) => {
    if (confirm('このメモを削除しますか？')) {
        router.delete(route('admin.customers.notes.destroy', noteId));
    }
};

// 削除フォーム
const deleteForm = useForm({});

// タグ追加フォーム
const tagForm = useForm({
    customer_tag_id: null,
    note: '',
});

// 利用可能なタグ（既に紐づいているタグを除外）
const availableTags = computed(() => {
    if (!props.customerTags) return [];
    const assignedTagIds = props.customer.tags?.map(tag => tag.id) || [];
    return props.customerTags.filter(tag => !assignedTagIds.includes(tag.id));
});

// タグ追加・編集モーダルを閉じる
const closeTagModal = () => {
    showTagModal.value = false;
    editingTag.value = null;
    tagForm.reset();
};

// タグ追加モーダルを開く
const openTagModal = () => {
    editingTag.value = null;
    tagForm.reset();
    showTagModal.value = true;
};

// タグ編集モーダルを開く（タグクリック時）
const openEditTagModal = (tag) => {
    editingTag.value = tag;
    tagForm.customer_tag_id = tag.id;
    tagForm.note = tag.pivot?.note ?? '';
    tagForm.clearErrors();
    showTagModal.value = true;
};

// タグを追加または更新
const attachTag = () => {
    tagForm.post(route('admin.customers.attach-tag', props.customer.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeTagModal();
        },
    });
};

// タグを削除
const removeTag = (tagId) => {
    if (confirm('このタグを削除しますか？')) {
        router.delete(route('admin.customers.detach-tag', [props.customer.id, tagId]), {
            preserveScroll: true,
        });
    }
};

// 削除確認モーダルを開く
const openDeleteConfirmModal = () => {
    showDeleteConfirmModal.value = true;
};

// 顧客を削除
const deleteCustomer = () => {
    deleteForm.delete(route('admin.customers.destroy', props.customer.id), {
        onSuccess: () => {
            showDeleteConfirmModal.value = false;
        },
    });
};

// ===== お友達紹介ブロック：紹介者の変更（ポイント反映前のみ） =====
const referrerEditOpen = ref(false);
const referrerSearchQuery = ref('');
const referrerSearchResults = ref([]);
const selectedReferrer = ref(null);
const referrerSubmitting = ref(false);
let referrerSearchTimer = null;

const cancelReferrerEdit = () => {
    referrerEditOpen.value = false;
    referrerSearchQuery.value = '';
    referrerSearchResults.value = [];
    selectedReferrer.value = null;
};

const onReferrerSearchInput = () => {
    clearTimeout(referrerSearchTimer);
    selectedReferrer.value = null;
    const q = referrerSearchQuery.value.trim();
    if (q.length < 2) {
        referrerSearchResults.value = [];
        return;
    }
    referrerSearchTimer = setTimeout(async () => {
        try {
            const res = await fetch(route('admin.customers.search') + '?name=' + encodeURIComponent(q), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            const data = await res.json();
            // 本人は紹介者に選べない
            referrerSearchResults.value = (data.customers || []).filter((c) => c.id !== props.customer.id);
        } catch (e) {
            referrerSearchResults.value = [];
        }
    }, 300);
};

const selectReferrerCandidate = (c) => {
    selectedReferrer.value = c;
    referrerSearchQuery.value = c.name;
    referrerSearchResults.value = [];
};

const submitReferrerChange = () => {
    if (!selectedReferrer.value || referrerSubmitting.value) return;
    referrerSubmitting.value = true;
    router.patch(
        route('admin.customers.referred-by.update', props.customer.id),
        { referrer_customer_id: selectedReferrer.value.id },
        {
            preserveScroll: true,
            onSuccess: () => cancelReferrerEdit(),
            onFinish: () => { referrerSubmitting.value = false; },
        },
    );
};
</script>

<style scoped>
.modal-enter-active, .modal-leave-active {
    transition: opacity 0.3s ease;
}

.modal-enter-from, .modal-leave-to {
    opacity: 0;
}

/* タグ付け理由・補足ツールチップ（おしゃれ表示・改行反映・overflow の外でも表示） */
.tag-note-tooltip__inner {
    position: relative;
    width: 100%;
    background: linear-gradient(145deg, rgba(30, 41, 59, 0.98) 0%, rgba(15, 23, 42, 0.99) 100%);
    backdrop-filter: blur(12px);
    border-radius: 12px;
    box-shadow:
        0 25px 50px -12px rgba(0, 0, 0, 0.35),
        0 0 0 1px rgba(255, 255, 255, 0.06) inset,
        0 0 0 1px rgba(99, 102, 241, 0.2);
    overflow: hidden;
}

.tag-note-tooltip__header {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.625rem 1rem;
    background: linear-gradient(90deg, rgba(99, 102, 241, 0.2) 0%, transparent 100%);
    border-bottom: 1px solid rgba(148, 163, 184, 0.2);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.025em;
    color: rgba(203, 213, 225, 0.95);
}

.tag-note-tooltip__body {
    padding: 1rem 1.25rem;
    max-height: 12rem;
    overflow-y: auto;
}

.tag-note-tooltip__text {
    margin: 0;
    font-size: 0.875rem;
    line-height: 1.6;
    color: rgba(226, 232, 240, 0.95);
    white-space: pre-wrap;
    word-break: break-word;
}

.tag-note-tooltip__arrow {
    position: absolute;
    left: 50%;
    top: 100%;
    transform: translateX(-50%);
    width: 0;
    height: 0;
    border: 8px solid transparent;
    border-top-color: rgba(15, 23, 42, 0.99);
    filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.2));
}
</style>

