<?php

namespace Tests\Unit;

use App\Services\GoogleCalendarSyncService;
use PHPUnit\Framework\TestCase;

/**
 * Google カレンダーの色分け（振袖＝状態で色・袴＝緑・前撮り＝予約済みは青）
 */
class GoogleCalendarColorTest extends TestCase
{
    private GoogleCalendarSyncService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GoogleCalendarSyncService();
    }

    public function test_振袖の予約は今までどおり状態で色が変わる(): void
    {
        $this->assertSame('6', $this->service->calendarColorIdForReservation('確認中', false));
        $this->assertSame('6', $this->service->calendarColorIdForReservation('返信待ち', false));
        $this->assertSame('11', $this->service->calendarColorIdForReservation('対応完了済み', false));
        $this->assertSame('8', $this->service->calendarColorIdForReservation('未対応', false));
        $this->assertSame('8', $this->service->calendarColorIdForReservation(null, false));
    }

    public function test_袴の予約は状態にかかわらず緑(): void
    {
        foreach (['未対応', '確認中', '返信待ち', '対応完了済み', null] as $status) {
            $this->assertSame('10', $this->service->calendarColorIdForReservation($status, true), (string) $status);
        }
    }

    public function test_袴の予約は件名の先頭に状態を付ける(): void
    {
        $this->assertSame('【確認中】', $this->service->calendarSummaryPrefixForReservation('確認中', true));
        $this->assertSame('【返信待ち】', $this->service->calendarSummaryPrefixForReservation('返信待ち', true));
        $this->assertSame('【対応完了済み】', $this->service->calendarSummaryPrefixForReservation('対応完了済み', true));
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('未対応', true));
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation(null, true));
    }

    public function test_振袖の予約は件名に状態を付けない(): void
    {
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('確認中', false));
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('対応完了済み', false));
    }

    public function test_前撮りの枠は予約済みが青で空きはグレー(): void
    {
        $this->assertSame('9', $this->service->calendarColorIdForPhotoSlot(true));
        $this->assertSame('8', $this->service->calendarColorIdForPhotoSlot(false));
    }

    public function test_イベントに色を設定すると振袖も袴もその色になる(): void
    {
        foreach (['未対応', '確認中', '返信待ち', '対応完了済み', null] as $status) {
            $this->assertSame('3', $this->service->calendarColorIdForReservation($status, false, 3), (string) $status);
            $this->assertSame('7', $this->service->calendarColorIdForReservation($status, true, '7'), (string) $status);
        }
    }

    public function test_イベントの色が未設定や範囲外なら今までどおりの色(): void
    {
        foreach ([null, '', 0, 12, 'abc'] as $colorId) {
            $this->assertSame('6', $this->service->calendarColorIdForReservation('確認中', false, $colorId), var_export($colorId, true));
            $this->assertSame('10', $this->service->calendarColorIdForReservation('確認中', true, $colorId), var_export($colorId, true));
        }
    }

    public function test_色を設定した振袖は件名の先頭に状態の記号を付ける(): void
    {
        $this->assertSame('△ ', $this->service->calendarSummaryPrefixForReservation('未対応', false, 3));
        $this->assertSame('△ ', $this->service->calendarSummaryPrefixForReservation(null, false, 3));
        $this->assertSame('○ ', $this->service->calendarSummaryPrefixForReservation('確認中', false, 3));
        $this->assertSame('○ ', $this->service->calendarSummaryPrefixForReservation('返信待ち', false, 3));
        $this->assertSame('◎ ', $this->service->calendarSummaryPrefixForReservation('対応完了済み', false, 3));
    }

    public function test_色を設定していない振袖は記号を付けない(): void
    {
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('確認中', false, null));
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('対応完了済み', false, 0));
    }

    public function test_色を設定した袴は件名の状態が今までどおり(): void
    {
        $this->assertSame('【確認中】', $this->service->calendarSummaryPrefixForReservation('確認中', true, 3));
        $this->assertSame('【対応完了済み】', $this->service->calendarSummaryPrefixForReservation('対応完了済み', true, 3));
        $this->assertSame('', $this->service->calendarSummaryPrefixForReservation('未対応', true, 3));
    }
}
