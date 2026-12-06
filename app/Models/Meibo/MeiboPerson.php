<?php

namespace App\Models\Meibo;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * 名簿の1人（成人式 DM の宛先。顧客になる前の方の個人情報）。
 * 統合ID（master_code）は印刷済みの QR に入っているので振り直さない。
 */
class MeiboPerson extends Model
{
    use HasFactory;

    public const STATUSES = ['送付可', '未達', '停止'];

    /**
     * 統合ID の形（取り込み MeiboImporter と同じ：英数字・「_」「-」で、列の長さ 12 文字まで）。
     * 宛名ラベルの QR はこの文字列そのもの。QR の照会はこの形だけ受け付ける（URL などは弾く）
     */
    public const MASTER_CODE_PATTERN = '/^[A-Za-z0-9_-]{1,12}$/';

    public static function isMasterCode(mixed $code): bool
    {
        return is_string($code) && preg_match(self::MASTER_CODE_PATTERN, $code) === 1;
    }

    /** R11 成人名簿（2026-11-23 統合方針）の出所コード */
    public const R11_SOURCE = 'G_R11';

    /**
     * 出所コード → 画面・CSV で見せる短い名前（2026-12-06 村上さん決定）。
     * 画面の resources/js/services/meibo/constants.js の SOURCE_NAMES と同じ表にする（MeiboSourceNamesTest で突き合わせている）。
     * A〜F は名簿管理システムの build_master.py が付ける版、G_R11 は R11成人名簿、H_R11妹 は MeiboImoutoImporter が足す。
     * 年度はコードでは分からないので「成人式年」の列で見る
     */
    public const SOURCE_NAMES = [
        'A_旧' => '小学生名簿',
        'B_市単位' => '市単位',
        'C_R系' => '成人女性',
        'D_納品' => '納品',
        'E_年度別' => '年度別',
        'F_ガルミ' => 'ガルミ',
        'G_R11' => 'R11成人名簿',
        'H_R11妹' => 'R11妹',
    ];

    /**
     * 統合元版（"B_市単位/D_納品/G_R11" のような「/」区切り）→ コードの配列。
     * 半角の空白は除き、空・重なりは捨てる。大文字小文字はそのまま（SQL の SOURCE_SQL と同じ比べ方。画面の parseSources も同じ）
     *
     * @return string[]
     */
    public static function parseSources(?string $sourceVersions): array
    {
        return array_values(array_unique(array_filter(
            explode('/', str_replace(' ', '', (string) $sourceVersions)),
            fn ($s) => $s !== '',
        )));
    }

    /** 出所コード 1 つ → 短い名前。知らないコードはコードのまま */
    public static function sourceName(string $code): string
    {
        return self::SOURCE_NAMES[$code] ?? $code;
    }

    /** 統合元版 → 短い名前を「、」でつないだもの（CSV の「出所」列）。出所なしは空 */
    public static function sourceLabel(?string $sourceVersions): string
    {
        return implode('、', array_values(array_unique(array_map(
            [self::class, 'sourceName'], self::parseSources($sourceVersions),
        ))));
    }

    /** 統合元版に出所コード $code を含むか（「/」区切りの 1 つとして・大文字小文字も区別して比べる） */
    public static function sourcesInclude(?string $sourceVersions, string $code): bool
    {
        return in_array($code, self::parseSources($sourceVersions), true);
    }

    /** 統合元版に R11 成人名簿（G_R11）を含むか */
    public static function sourcesIncludeR11(?string $sourceVersions): bool
    {
        return self::sourcesInclude($sourceVersions, self::R11_SOURCE);
    }

    /**
     * SQL で「出所に ? のコードを含む」を見る式（? には "/コード/" を渡す）。
     * LIKE は「_」が 1 文字の何でもに当たり、照合順序で大文字小文字も区別しないため使わない（g_r11・GxR11 を R11 とみてしまう）。
     * 空白を除いた統合元版の前後に「/」を付け、バイト列として '/コード/' を探す（sourcesInclude と同じ判定）
     */
    private const SOURCE_SQL = "LOCATE(CAST(? AS BINARY), CAST(CONCAT('/', REPLACE(COALESCE(meibo_persons.source_versions, ''), ' ', ''), '/') AS BINARY)) > 0";

    /** SQL で「出所なし」（NULL・空・空白や「/」だけ）を見る式。parseSources が空になるときと同じ */
    private const NO_SOURCE_SQL = "REPLACE(REPLACE(COALESCE(meibo_persons.source_versions, ''), ' ', ''), '/', '') = ''";

    /**
     * 浴衣きっかけ（R11成人名簿の「ゆかたきっかけ」列）の値。ラベル「浴衣きっかけ」の note に入る。
     * 表記ゆれ（WEBサイト／Webサイト）はまとめる。「未記入」は浴衣に来てきっかけを書かなかった人（値のまま残す）
     */
    public const YUKATA_TRIGGERS = ['チラシ', 'SNS', '口コミ', 'Webサイト', 'チラシ・SNS', '未記入'];

    protected $table = 'meibo_persons';

    protected $fillable = [
        'master_code', 'pref', 'seijin_year', 'birth_fy', 'name', 'kana', 'birth_date', 'gender',
        'zip', 'address', 'tel', 'mobile', 'guardian_name', 'guardian_kana',
        'source_versions', 'merge_count', 'dm_status', 'dm_note',
    ];

    protected $casts = [
        'seijin_year' => 'integer',
        'birth_fy' => 'integer',
        'merge_count' => 'integer',
        'birth_date' => 'date',
    ];

    public function dmLogs()
    {
        return $this->hasMany(MeiboDmLog::class, 'person_id');
    }

    /** 出所にコード $code を含む人（sourcesInclude と同じ判定） */
    public function scopeFromSource(Builder $q, string $code): Builder
    {
        return $q->whereRaw(self::SOURCE_SQL, ['/' . $code . '/']);
    }

    /** 出所がない人（source_versions が NULL か空） */
    public function scopeWithoutSource(Builder $q): Builder
    {
        return $q->whereRaw(self::NO_SOURCE_SQL);
    }

    /** 出所に R11 成人名簿を含む人（sourcesIncludeR11 と同じ判定） */
    public function scopeFromR11(Builder $q): Builder
    {
        return $q->fromSource(self::R11_SOURCE);
    }

    /** 出所に R11 成人名簿を含まない人（出所なしもここに入る） */
    public function scopeNotFromR11(Builder $q): Builder
    {
        return $q->whereRaw('NOT (' . self::SOURCE_SQL . ')', ['/' . self::R11_SOURCE . '/']);
    }

    /** 付いているラベル（note はその人へのひとこと） */
    public function labels()
    {
        return $this->belongsToMany(MeiboLabel::class, 'meibo_label_person', 'person_id', 'label_id')->withPivot('note', 'created_at');
    }

    /** 渡したラベルのどれかが付いている人 */
    public function scopeWithAnyLabel(Builder $q, array $labelIds): Builder
    {
        return $q->whereExists(fn ($s) => $s->from('meibo_label_person as lp')
            ->whereColumn('lp.person_id', 'meibo_persons.id')
            ->whereIn('lp.label_id', $labelIds));
    }

    public function hasR11(): bool
    {
        return self::sourcesIncludeR11($this->source_versions);
    }
}
