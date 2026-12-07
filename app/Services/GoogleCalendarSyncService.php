<?php

namespace App\Services;

use App\Models\GoogleCalendarEventSync;
use App\Models\Shop;
use App\Models\StaffSchedule;
use Google\Client as GoogleClient;
use Google\Service\Calendar;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Calendar\EventSource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

class GoogleCalendarSyncService
{
    /**
     * スケジュールを参加者が所属する店舗のGoogleカレンダーに同期
     */
    public function syncScheduleToShopCalendars(StaffSchedule $schedule): void
    {
        if (!$schedule->sync_to_google_calendar) {
            Log::info('[GoogleCalendar] sync_to_google_calendar=false のためスキップ', ['schedule_id' => $schedule->id]);
            return;
        }

        Log::info('[GoogleCalendar] syncScheduleToShopCalendars 開始', [
            'schedule_id' => $schedule->id,
            'schedule_title' => $schedule->title,
        ]);

        $shopsToSync = $this->getShopsForSchedule($schedule);

        Log::info('[GoogleCalendar] 同期対象店舗数', [
            'schedule_id' => $schedule->id,
            'shops_count' => count($shopsToSync),
            'shop_ids' => collect($shopsToSync)->pluck('id')->toArray(),
        ]);

        if (empty($shopsToSync)) {
            Log::warning('[GoogleCalendar] 同期対象店舗なし（担当者の所属店舗がない、またはGOOGLE_CALENDAR_REFRESH_TOKEN未設定の可能性）', [
                'schedule_id' => $schedule->id,
            ]);
        }

        foreach ($shopsToSync as $shop) {
            try {
                Log::info('[GoogleCalendar] 店舗カレンダーへ同期実行', [
                    'schedule_id' => $schedule->id,
                    'shop_id' => $shop->id,
                    'shop_name' => $shop->name,
                ]);
                $this->syncToShopCalendar($schedule, $shop);
                Log::info('[GoogleCalendar] 同期成功', ['schedule_id' => $schedule->id, 'shop_id' => $shop->id]);
            } catch (\Throwable $e) {
                Log::error('[GoogleCalendar] 同期失敗', [
                    'schedule_id' => $schedule->id,
                    'shop_id' => $shop->id,
                    'error' => $e->getMessage(),
                ]);
                try {
                    \App\Jobs\SyncToGoogleCalendarJob::dispatch($schedule, 'sync');
                } catch (\Throwable $jobEx) {
                    Log::warning('[GoogleCalendar] リトライジョブの投入に失敗（スケジュール作成は継続）', [
                        'error' => $jobEx->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * 参加者変更時の差分を反映
     */
    public function syncScheduleToShopCalendarsOnUpdate(StaffSchedule $schedule): void
    {
        if (!$schedule->sync_to_google_calendar) {
            $this->removeFromShopCalendarsIfSynced($schedule);
            return;
        }

        // DBから最新のスケジュールを再取得（participantUsers()->sync() 後に update() が呼ばれるが、
        //  Observer 発火時点で $schedule の participantUsers は古いキャッシュの可能性があるため）
        $schedule = StaffSchedule::with('participantUsers.shops')->findOrFail($schedule->id);

        $shopsToSync = $this->getShopsForSchedule($schedule);
        $targetShopIds = collect($shopsToSync)->pluck('id')->toArray();
        $existingSyncs = GoogleCalendarEventSync::where('staff_schedule_id', $schedule->id)->get();

        foreach ($existingSyncs as $sync) {
            if (!in_array($sync->shop_id, $targetShopIds)) {
                $this->deleteFromShopCalendar($sync);
                $sync->delete();
            } else {
                try {
                    $sync->load('shop');
                    $this->syncToShopCalendar($schedule, $sync->shop);
                } catch (\Throwable $e) {
                    Log::error('Google Calendar update failed', [
                        'schedule_id' => $schedule->id,
                        'shop_id' => $sync->shop_id,
                        'error' => $e->getMessage(),
                    ]);
                    try {
                        \App\Jobs\SyncToGoogleCalendarJob::dispatch($schedule, 'sync');
                    } catch (\Throwable $jobEx) {
                        Log::warning('[GoogleCalendar] リトライジョブの投入に失敗', ['error' => $jobEx->getMessage()]);
                    }
                }
            }
        }

        foreach ($shopsToSync as $shop) {
            $hasSync = $existingSyncs->contains('shop_id', $shop->id);
            if (!$hasSync) {
                try {
                    $this->syncToShopCalendar($schedule, $shop);
                } catch (\Throwable $e) {
                    Log::error('Google Calendar insert failed', [
                        'schedule_id' => $schedule->id,
                        'shop_id' => $shop->id,
                        'error' => $e->getMessage(),
                    ]);
                    try {
                        \App\Jobs\SyncToGoogleCalendarJob::dispatch($schedule, 'sync');
                    } catch (\Throwable $jobEx) {
                        Log::warning('[GoogleCalendar] リトライジョブの投入に失敗', ['error' => $jobEx->getMessage()]);
                    }
                }
            }
        }
    }

    /**
     * sync_to_google_calendar をオフにした場合、Googleカレンダーから削除して同期レコードを消去
     */
    public function removeFromShopCalendarsIfSynced(StaffSchedule $schedule): void
    {
        $syncs = GoogleCalendarEventSync::where('staff_schedule_id', $schedule->id)->get();
        foreach ($syncs as $sync) {
            try {
                $this->deleteFromShopCalendar($sync);
            } catch (\Throwable $e) {
                Log::error('[GoogleCalendar] 同期解除時の削除失敗', [
                    'schedule_id' => $schedule->id,
                    'shop_id' => $sync->shop_id,
                    'error' => $e->getMessage(),
                ]);
            }
            $sync->delete();
        }
    }

    /**
     * スケジュールを店舗のGoogleカレンダーから削除
     */
    public function deleteFromShopCalendars(StaffSchedule $schedule): void
    {
        $syncs = GoogleCalendarEventSync::where('staff_schedule_id', $schedule->id)->get();

        foreach ($syncs as $sync) {
            try {
                $this->deleteFromShopCalendar($sync);
            } catch (\Throwable $e) {
                Log::error('Google Calendar delete failed', [
                    'schedule_id' => $schedule->id,
                    'shop_id' => $sync->shop_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        // 同期レコードは schedule 削除時の cascade で削除される
    }

    /**
     * refresh トークンを定期的に使用して6ヶ月未使用による失効を防ぐ
     * （週1回のスケジュール実行用。トークン未設定時は false、成功時は true）
     */
    public function keepRefreshTokenAlive(): bool
    {
        $refreshToken = config('services.google.calendar_refresh_token');
        if (empty($refreshToken)) {
            Log::warning('[GoogleCalendar] GOOGLE_CALENDAR_REFRESH_TOKEN が未設定のためスキップ');

            return false;
        }

        try {
            $client = $this->createAuthenticatedClient();
            $service = new Calendar($client);

            // 軽い API 呼び出しでトークンを使用（6ヶ月未使用の失効を防ぐ）
            $service->calendarList->listCalendarList(['maxResults' => 1]);

            Log::info('[GoogleCalendar] トークン維持処理が成功しました');

            return true;
        } catch (\Throwable $e) {
            Log::error('[GoogleCalendar] トークン維持処理が失敗しました', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 担当者の所属店舗を取得（.env の GOOGLE_CALENDAR_REFRESH_TOKEN を使用して同期）
     * 戻り値: Shop[]
     */
    protected function getShopsForSchedule(StaffSchedule $schedule): array
    {
        $refreshToken = config('services.google.calendar_refresh_token');
        if (empty($refreshToken)) {
            Log::warning('[GoogleCalendar] GOOGLE_CALENDAR_REFRESH_TOKEN が未設定です', ['schedule_id' => $schedule->id]);
            return [];
        }

        $schedule->load(['participantUsers.shops']);
        $participants = $schedule->participantUsers;

        Log::info('[GoogleCalendar] getShopsForSchedule 担当者情報', [
            'schedule_id' => $schedule->id,
            'participants_count' => $participants->count(),
            'participant_ids' => $participants->pluck('id')->toArray(),
            'participant_names' => $participants->pluck('name')->toArray(),
        ]);

        if ($participants->isEmpty()) {
            if ($schedule->event_reservation_id) {
                $schedule->loadMissing('reservation.event');
                $event = $schedule->reservation?->event;
                if ($event) {
                    $hostShops = $event->shops()
                        ->where('shops.is_active', true)
                        ->get();
                    $deduped = $this->dedupeShopsByGoogleCalendarId($hostShops->all());
                    Log::info('[GoogleCalendar] 予約スケジュール: 担当者0人のためイベント開催店舗で同期（カレンダーID単位で重複除去）', [
                        'schedule_id' => $schedule->id,
                        'event_id' => $event->id,
                        'shop_ids' => collect($deduped)->pluck('id')->toArray(),
                    ]);

                    return $deduped;
                }
            }
            Log::warning('[GoogleCalendar] 担当者が0人（担当者を追加すると同期されます）', ['schedule_id' => $schedule->id]);

            return [];
        }

        $shopsMap = [];
        foreach ($participants as $user) {
            foreach ($user->shops as $shop) {
                if (!$shop->is_active) {
                    continue;
                }
                // google_calendar_id が空の店舗は同期対象外（primary への意図しないフォールバックを防ぐ）
                if (trim((string) $shop->google_calendar_id) === '') {
                    continue;
                }
                $shopsMap[$shop->id] = $shop;
            }
        }

        return $this->dedupeShopsByGoogleCalendarId(array_values($shopsMap));
    }

    /**
     * shops.google_calendar_id が同一の店舗は先頭1件のみ残す（同一カレンダーへの二重同期を防ぐ）
     *
     * @param  Shop[]  $shops
     * @return Shop[]
     */
    protected function dedupeShopsByGoogleCalendarId(array $shops): array
    {
        $seen = [];
        $out = [];
        foreach ($shops as $shop) {
            $key = $this->normalizeShopGoogleCalendarKey($shop);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $shop;
        }

        return $out;
    }

    protected function normalizeShopGoogleCalendarKey(Shop $shop): string
    {
        $id = $shop->google_calendar_id;
        if ($id === null || trim((string) $id) === '') {
            return 'primary';
        }

        return trim((string) $id);
    }

    /** Google Calendar のイベント colorId（1–11） */
    public const COLOR_TANGERINE = '6';  // オレンジ：振袖の確認中・返信待ち
    public const COLOR_TOMATO = '11';    // 赤：振袖の対応完了済み
    public const COLOR_GRAPHITE = '8';   // グレー：振袖のその他・前撮りの空き枠
    public const COLOR_BASIL = '10';     // 緑：袴の予約
    public const COLOR_BLUEBERRY = '9';  // 青：前撮りの予約済み枠

    /** 振袖の状態を件名の先頭で見せる記号（イベントに色を設定したとき。色で状態が分からなくなるため） */
    public const MARK_OTHER = '△';     // 今までのグレー：未対応・その他
    public const MARK_CHECKING = '○';  // 今までのオレンジ：確認中・返信待ち
    public const MARK_DONE = '◎';      // 今までの赤：対応完了済み

    /**
     * イベントに設定した Google カレンダーの色（1〜11）。未設定・範囲外は null（＝今までどおりの自動の色）
     */
    public static function normalizeEventColorId(mixed $colorId): ?int
    {
        if ($colorId === null || $colorId === '' || !is_numeric($colorId)) {
            return null;
        }
        $id = (int) $colorId;

        return ($id >= 1 && $id <= 11) ? $id : null;
    }

    /**
     * 予約に対応する Google Calendar イベント colorId（1–11）
     * イベントに色を設定してあればその色（振袖も袴も）。
     * 設定がなければ今までどおり：袴は状態にかかわらず緑（状態は件名の先頭で見せる）。振袖は状態で色を変える。
     */
    public function calendarColorIdForReservation(?string $status, bool $isHakama, mixed $eventColorId = null): string
    {
        $eventColorId = self::normalizeEventColorId($eventColorId);
        if ($eventColorId !== null) {
            return (string) $eventColorId;
        }

        if ($isHakama) {
            return self::COLOR_BASIL;
        }

        return match ($status) {
            '確認中', '返信待ち' => self::COLOR_TANGERINE,
            '対応完了済み' => self::COLOR_TOMATO,
            default => self::COLOR_GRAPHITE,
        };
    }

    /**
     * 前撮り枠の colorId：予約済みは青、空きはグレー
     */
    public function calendarColorIdForPhotoSlot(bool $booked): string
    {
        return $booked ? self::COLOR_BLUEBERRY : self::COLOR_GRAPHITE;
    }

    /**
     * 予約の件名の先頭に付ける状態
     * - 袴：色が緑（またはイベントの色）だけで状態が分からないため【状態】。未対応・その他は付けない（色の設定に関係なく今までどおり）
     * - 振袖でイベントに色を設定したとき：色で状態が分からなくなるため記号＋半角スペース（△ 未対応・その他／○ 確認中・返信待ち／◎ 対応完了済み）
     * - 振袖で色を設定していないとき：付けない（状態は色で見せる。今までどおり）
     */
    public function calendarSummaryPrefixForReservation(?string $status, bool $isHakama, mixed $eventColorId = null): string
    {
        if ($isHakama) {
            return match ($status) {
                '確認中', '返信待ち', '対応完了済み' => "【{$status}】",
                default => '',
            };
        }

        if (self::normalizeEventColorId($eventColorId) === null) {
            return '';
        }

        $mark = match ($status) {
            '確認中', '返信待ち' => self::MARK_CHECKING,
            '対応完了済み' => self::MARK_DONE,
            default => self::MARK_OTHER,
        };

        return $mark.' ';
    }

    /**
     * 特定店舗のカレンダーにスケジュールを同期
     */
    protected function syncToShopCalendar(StaffSchedule $schedule, Shop $shop): void
    {
        $client = $this->createAuthenticatedClient();
        $service = new Calendar($client);

        $calendarId = $shop->google_calendar_id ?: 'primary';

        $existingSync = GoogleCalendarEventSync::where('staff_schedule_id', $schedule->id)
            ->where('shop_id', $shop->id)
            ->first();

        $event = $this->buildCalendarEvent($schedule);

        if ($existingSync && $existingSync->google_calendar_id !== $calendarId) {
            try {
                $service->events->delete(
                    $existingSync->google_calendar_id,
                    $existingSync->google_event_id
                );
            } catch (\Throwable $e) {
                Log::warning('[GoogleCalendar] 旧カレンダーのイベント削除に失敗（続行）', [
                    'schedule_id' => $schedule->id,
                    'shop_id' => $shop->id,
                    'old_calendar_id' => $existingSync->google_calendar_id,
                    'old_event_id' => $existingSync->google_event_id,
                    'error' => $e->getMessage(),
                ]);
            }
            $existingSync->delete();
            $existingSync = null;
        }

        if ($existingSync) {
            $service->events->update(
                $existingSync->google_calendar_id,
                $existingSync->google_event_id,
                $event
            );
        } else {
            $createdEvent = $service->events->insert($calendarId, $event);
            GoogleCalendarEventSync::create([
                'staff_schedule_id' => $schedule->id,
                'shop_id' => $shop->id,
                'google_event_id' => $createdEvent->getId(),
                'google_calendar_id' => $calendarId,
            ]);
        }
    }

    /**
     * 特定店舗のカレンダーからイベントを削除
     */
    protected function deleteFromShopCalendar(GoogleCalendarEventSync $sync): void
    {
        if (empty(config('services.google.calendar_refresh_token'))) {
            return;
        }

        $client = $this->createAuthenticatedClient();
        $service = new Calendar($client);

        $service->events->delete(
            $sync->google_calendar_id,
            $sync->google_event_id
        );
    }

    /**
     * Google API クライアントを生成（.env の GOOGLE_CALENDAR_REFRESH_TOKEN を使用）
     */
    protected function createAuthenticatedClient(): GoogleClient
    {
        $refreshToken = config('services.google.calendar_refresh_token');
        if (empty($refreshToken)) {
            throw new \RuntimeException('GOOGLE_CALENDAR_REFRESH_TOKEN が設定されていません。');
        }

        $client = new GoogleClient();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setScopes([
            \Google\Service\Calendar::CALENDAR,
        ]);

        // ローカル環境で SSL 証明書エラー (cURL error 60) を回避
        if (config('app.env') === 'local') {
            $client->setHttpClient(new \GuzzleHttp\Client(['verify' => false]));
        }

        $client->refreshToken($refreshToken);

        return $client;
    }

    /**
     * StaffSchedule から Google Calendar Event オブジェクトを構築
     */
    protected function buildCalendarEvent(StaffSchedule $schedule): Event
    {
        $event = new Event();
        $event->setSummary($schedule->title);

        $descriptionParts = [];

        // 担当者（schedule_participants）を説明の先頭に目立つ形で表示
        // 前撮り由来（photo_slot_id 付き）は担当者表示を省略
        $schedule->loadMissing('participantUsers');
        if ($schedule->participantUsers->isNotEmpty() && empty($schedule->photo_slot_id)) {
            $descriptionParts[] = '【担当者】' . $schedule->participantUsers->pluck('name')->join('、');
            $descriptionParts[] = '';
        }

        if ($schedule->description) {
            $descriptionParts[] = $schedule->description;
            $descriptionParts[] = '';
        }

        // 予約由来のスケジュールの場合、予約詳細URLを追加・ステータスに応じた色
        if ($schedule->event_reservation_id) {
            $schedule->loadMissing('reservation.event');
            $reservation = $schedule->reservation;
            if ($reservation) {
                $isHakama = (bool) $reservation->event?->isHakamaReservation();
                $eventColorId = $reservation->event?->google_calendar_color_id;
                $event->setColorId($this->calendarColorIdForReservation($reservation->status, $isHakama, $eventColorId));
                $prefix = $this->calendarSummaryPrefixForReservation($reservation->status, $isHakama, $eventColorId);
                if ($prefix !== '') {
                    $event->setSummary($prefix . $schedule->title);
                }
            }

            $reservationUrl = URL::route('admin.reservations.show', $schedule->event_reservation_id, ['absolute' => true]);
            $descriptionParts[] = '';
            $descriptionParts[] = '予約詳細: ' . $reservationUrl;

            // Googleカレンダーにソースリンクを設定（クリックで予約詳細を開く）
            $source = new EventSource();
            $source->setTitle('予約詳細');
            $source->setUrl($reservationUrl);
            $event->setSource($source);
        }

        // 前撮り由来のスケジュールの場合、タイトル・詳細・色を設定
        if ($schedule->photo_slot_id) {
            $schedule->loadMissing('photoSlot.studio', 'photoSlot.customer');
            $slot = $schedule->photoSlot;
            $customer = $slot?->customer;
            $studioName = $slot?->studio?->name ? trim($slot->studio->name) : '会場未定';

            if ($customer) {
                // 予約済み: ブルーベリー（青）+ 顧客情報
                $event->setSummary("[前撮り] {$customer->name}（{$studioName}）");
            } else {
                // 未予約: グラファイト（グレー）
                $event->setSummary("[前撮り] 未予約（{$studioName}）");
            }
            $event->setColorId($this->calendarColorIdForPhotoSlot((bool) $customer));

            $descriptionParts[] = '';
            $descriptionParts[] = '【スタジオ】' . $studioName;
            $start = $schedule->start_at?->format('Y-m-d H:i');
            $end = $schedule->end_at?->format('H:i');
            $descriptionParts[] = '【時間】' . ($start ? $start . ($end ? ' 〜 ' . $end : '') : '未定');

            if ($customer) {
                $descriptionParts[] = '';
                $descriptionParts[] = '【顧客情報】';
                $descriptionParts[] = '  氏名: ' . $customer->name;
                if (!empty($customer->guardian_name)) $descriptionParts[] = '  保護者: ' . $customer->guardian_name;
                if (!empty($customer->phone_number)) $descriptionParts[] = '  電話: ' . $customer->phone_number;
                if (!empty($customer->email)) $descriptionParts[] = '  メール: ' . $customer->email;
                if (!empty($customer->postal_code)) $descriptionParts[] = '  〒' . $customer->postal_code;
                if (!empty($customer->address)) $descriptionParts[] = '  住所: ' . $customer->address;
            }

            $photoSlotUrl = URL::route('admin.photo-slots.index', [], true);
            $descriptionParts[] = '';
            $descriptionParts[] = '前撮り枠詳細: ' . $photoSlotUrl;
            if ($customer) {
                $customerUrl = URL::route('admin.customers.show', $customer->id, true);
                $descriptionParts[] = '顧客詳細: ' . $customerUrl;
            }

            $source = new EventSource();
            $source->setTitle('前撮り枠詳細');
            $source->setUrl($photoSlotUrl);
            $event->setSource($source);
        }

        if (!empty($descriptionParts)) {
            $event->setDescription(implode("\n", $descriptionParts));
        }

        if ($schedule->all_day) {
            $start = new EventDateTime();
            $start->setDate($schedule->start_at->format('Y-m-d'));
            $event->setStart($start);

            $end = new EventDateTime();
            $endAt = $schedule->end_at ?? $schedule->start_at;
            $endDate = $endAt->copy()->addDay()->format('Y-m-d');
            $end->setDate($endDate);
            $event->setEnd($end);
        } else {
            $start = new EventDateTime();
            $start->setDateTime($schedule->start_at->toRfc3339String());
            $start->setTimeZone('Asia/Tokyo');
            $event->setStart($start);

            $end = new EventDateTime();
            $endAt = $schedule->end_at ?? $schedule->start_at->copy()->addHour();
            $end->setDateTime($endAt->toRfc3339String());
            $end->setTimeZone('Asia/Tokyo');
            $event->setEnd($end);
        }

        return $event;
    }
}
