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

    /** 出所に R11 成人名簿を含む人（「/」区切りの文字列を前後の「/」つきで探す） */
    public function scopeFromR11(Builder $q): Builder
    {
        return $q->whereRaw("CONCAT('/', COALESCE(meibo_persons.source_versions, ''), '/') LIKE ?", ['%/' . self::R11_SOURCE . '/%']);
    }

    public function scopeNotFromR11(Builder $q): Builder
    {
        return $q->whereRaw("CONCAT('/', COALESCE(meibo_persons.source_versions, ''), '/') NOT LIKE ?", ['%/' . self::R11_SOURCE . '/%']);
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
        return in_array(self::R11_SOURCE, array_map('trim', explode('/', (string) $this->source_versions)), true);
    }
}
