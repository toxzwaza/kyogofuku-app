<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\StaffSchedule;
use App\Services\GoogleCalendarSyncService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * イベントの「カレンダーの色」を変えたあと、そのイベントの先の日付の予約を Google カレンダーへ送り直す
 * （色と件名の先頭の記号を今の設定にそろえる）。
 * 対象は、予約日が今日以降で、すでに Google カレンダーに入っている予約の予定だけ。
 * 1件ずつ間を空けて送る。--dry-run は送らずに件数と一覧（個人名は出さない）だけを出す。
 */
class ResyncEventCalendarColors extends Command
{
    protected $signature = 'calendar:resync-event-colors
        {--event= : 対象のイベントID（必須）}
        {--dry-run : 送らずに件数と対象の一覧だけ出す}
        {--sleep=500 : 1件送るごとに待つ時間（ミリ秒）}';

    protected $description = 'イベントの先の日付の予約を Google カレンダーへ送り直し、色と件名の記号をそろえる';

    public function handle(GoogleCalendarSyncService $sync): int
    {
        $eventId = $this->option('event');
        if ($eventId === null || $eventId === '' || !ctype_digit((string) $eventId)) {
            $this->error('--event=イベントID を付けてください（例：--event=12）。');

            return self::INVALID;
        }

        $event = Event::find((int) $eventId);
        if (!$event) {
            $this->error("イベントID {$eventId} は見つかりません。");

            return self::INVALID;
        }
        if (!$event->usesTimeslotReservation()) {
            $this->error("イベントID {$event->id} は時間予約の種類（振袖・袴）ではないため、カレンダーに入る予約がありません。");

            return self::INVALID;
        }

        $colorId = GoogleCalendarSyncService::normalizeEventColorId($event->google_calendar_color_id);
        $this->info("イベント：{$event->id}「{$event->title}」／カレンダーの色：".($colorId ? "{$colorId}番" : '自動（今までどおり）'));

        $base = $this->baseQuery($event);
        $notSynced = (clone $base)->whereDoesntHave('googleCalendarEventSyncs')->count();
        $query = (clone $base)->whereHas('googleCalendarEventSyncs');
        $total = (clone $query)->count();

        $this->info("送り直す予定：{$total}件（今日以降の予約でカレンダーに入っているもの）");
        if ($notSynced > 0) {
            $this->line("（今日以降の予約でカレンダーにまだ入っていない予定 {$notSynced}件は対象外）");
        }

        if ($this->option('dry-run')) {
            $rows = (clone $query)
                ->with('reservation')
                ->withCount('googleCalendarEventSyncs')
                ->orderBy('start_at')
                ->get()
                ->map(fn (StaffSchedule $s) => [
                    $s->id,
                    $s->event_reservation_id,
                    optional($s->start_at)->format('Y-m-d H:i'),
                    $s->reservation?->status ?? '-',
                    $s->google_calendar_event_syncs_count,
                ]);
            if ($rows->isNotEmpty()) {
                $this->table(['予定ID', '予約ID', '日時', '状態', '送り先カレンダー数'], $rows->all());
            }
            $this->comment('--dry-run のため、Google カレンダーには何も送っていません。');

            return self::SUCCESS;
        }

        if ($total === 0) {
            return self::SUCCESS;
        }

        $sleepMs = max(0, (int) $this->option('sleep'));
        $done = 0;
        $failed = 0;
        $query->orderBy('id')->chunkById(50, function ($schedules) use ($sync, $sleepMs, &$done, &$failed) {
            foreach ($schedules as $schedule) {
                try {
                    // 状態を変えたときと同じ送り方（失敗した店舗はサービスの中でログと再送ジョブに回る）
                    $sync->syncScheduleToShopCalendarsOnUpdate($schedule);
                    $done++;
                } catch (\Throwable $e) {
                    $failed++;
                    Log::error('[calendar:resync-event-colors] 送り直せませんでした', [
                        'schedule_id' => $schedule->id,
                        'error' => $e->getMessage(),
                    ]);
                }
                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
            }
        });

        $this->info("送り直した予定：{$done}件".($failed ? "／送れなかった予定：{$failed}件（ログを見てください）" : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * このイベントの、予約日が今日以降・キャンセルでない予約の予定（Google に送る設定のもの）
     */
    private function baseQuery(Event $event): Builder
    {
        return StaffSchedule::query()
            ->whereNotNull('event_reservation_id')
            ->where('sync_to_google_calendar', true)
            ->whereHas('reservation', function ($q) use ($event) {
                $q->where('event_id', $event->id)
                    ->where('reservation_datetime', '>=', now()->startOfDay())
                    ->where(fn ($q) => $q->where('cancel_flg', false)->orWhereNull('cancel_flg'));
            });
    }
}
