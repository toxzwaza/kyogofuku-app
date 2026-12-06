<?php

namespace Tests\Unit\Meibo;

use App\Services\Meibo\LabelPdf;
use PHPUnit\Framework\TestCase;

/**
 * 宛名ラベルの差出人ブロックの位置（実物で下端ぎりぎりだったため 1mm 上げた）。
 */
class LabelPdfLayoutTest extends TestCase
{
    /** 区切り線（面の上端から mm）。LabelPdf::draw() と同じ値 */
    private const RULE_Y = 40.6;

    public function test_sender_block_is_lifted_1mm_from_original_position(): void
    {
        $this->assertSame(1.0, LabelPdf::SENDER_LIFT);
        $this->assertEqualsWithDelta(43.7, LabelPdf::SENDER_ADDRESS_Y, 1e-9);
        $this->assertEqualsWithDelta(48.0, LabelPdf::SENDER_COMPANY_Y, 1e-9);
    }

    public function test_sender_block_keeps_margin_to_bottom_edge_and_rule(): void
    {
        // 会社名（8.4pt）のベースラインから下端まで 2.5mm 以上あける
        $this->assertGreaterThanOrEqual(2.5, LabelPdf::LH - LabelPdf::SENDER_COMPANY_Y);

        // 住所（7.4pt）の字の上端（ベースラインから約 1 字ぶん上）が区切り線に重ならない
        $addressTop = LabelPdf::SENDER_ADDRESS_Y - LabelPdf::pt(7.4);
        $this->assertGreaterThan(self::RULE_Y, $addressTop);

        // 住所と会社名の行が重ならない
        $this->assertGreaterThan(LabelPdf::pt(8.4), LabelPdf::SENDER_COMPANY_Y - LabelPdf::SENDER_ADDRESS_Y);
    }

    public function test_sheet_layout_is_unchanged(): void
    {
        $this->assertSame([2, 5, 86.4, 50.8, 21.2, 18.6], [
            LabelPdf::COLS, LabelPdf::ROWS, LabelPdf::LW, LabelPdf::LH, LabelPdf::M_TOP, LabelPdf::M_LEFT,
        ]);
    }
}
