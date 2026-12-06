<?php

namespace Tests\Unit\Meibo;

use App\Models\Meibo\MeiboPerson;
use App\Services\Meibo\MeiboQuery;
use PHPUnit\Framework\TestCase;

/**
 * 名簿の出所（統合元版）の短い名前と R11 の判定。
 * 画面（resources/js/services/meibo/constants.js の SOURCE_NAMES）とサーバー（MeiboPerson::SOURCE_NAMES）の表が同じかも見る。
 */
class MeiboSourceNamesTest extends TestCase
{
    public function test_real_codes_have_short_names(): void
    {
        $this->assertSame([
            'A_旧' => '小学生名簿',
            'B_市単位' => '市単位',
            'C_R系' => '成人女性',
            'D_納品' => '納品',
            'E_年度別' => '年度別',
            'F_ガルミ' => 'ガルミ',
            'G_R11' => 'R11成人名簿',
            'H_R11妹' => 'R11妹',
        ], MeiboPerson::SOURCE_NAMES);
    }

    public function test_screen_table_matches_server_table(): void
    {
        $js = file_get_contents(dirname(__DIR__, 3) . '/resources/js/services/meibo/constants.js');
        $this->assertSame(1, preg_match('/export const SOURCE_NAMES = \{(.*?)\};/su', $js, $m), 'constants.js に SOURCE_NAMES が無い');
        preg_match_all("/^\s*'?([^'\s:]+)'?\s*:\s*'([^']*)',?\s*$/mu", $m[1], $pairs, PREG_SET_ORDER);
        $table = [];
        foreach ($pairs as [, $code, $name]) {
            $table[$code] = $name;
        }
        $this->assertSame(MeiboPerson::SOURCE_NAMES, $table);
        // 絞り込みの「出所なし」の値も同じ
        $this->assertSame(1, preg_match("/export const SOURCE_NONE = '([^']*)';/u", $js, $none));
        $this->assertSame(MeiboQuery::SOURCE_NONE, $none[1]);
    }

    public function test_source_label_joins_names_and_keeps_unknown_codes(): void
    {
        $this->assertSame('市単位、納品、R11成人名簿', MeiboPerson::sourceLabel('B_市単位/D_納品/G_R11'));
        $this->assertSame('R11成人名簿、R11妹', MeiboPerson::sourceLabel('G_R11/H_R11妹'));
        // 知らないコードはコードのまま。空白・空の区切り・重なりは除く
        $this->assertSame('小学生名簿、G_R07', MeiboPerson::sourceLabel(' A_旧 //G_R07/A_旧'));
        $this->assertSame('', MeiboPerson::sourceLabel(null));
        $this->assertSame('', MeiboPerson::sourceLabel(''));
    }

    public function test_r11_is_an_exact_case_sensitive_code(): void
    {
        $this->assertTrue(MeiboPerson::sourcesIncludeR11('G_R11'));
        $this->assertTrue(MeiboPerson::sourcesIncludeR11('B_市単位/ G_R11 /H_R11妹'));
        foreach (['G_R110', 'g_r11', 'GxR11', 'H_R11妹', 'XG_R11', '', null] as $s) {
            $this->assertFalse(MeiboPerson::sourcesIncludeR11($s), var_export($s, true));
        }
    }
}
