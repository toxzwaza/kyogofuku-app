<?php

namespace App\Models\Meibo;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * 名簿の人に付けるラベル（「浴衣きっかけ」「R11成人顧客妹」など。名前は重ならない）。
 * 付いている人は meibo_label_person（note にその人へのひとこと）。
 */
class MeiboLabel extends Model
{
    use HasFactory;

    /** 浴衣から来た人（meibo:mark-yukata が付ける。note にきっかけの値） */
    public const YUKATA = '浴衣きっかけ';

    /** 11年成人顧客の妹（meibo:import-r11-imouto が付ける） */
    public const R11_IMOUTO = 'R11成人顧客妹';

    /** バッジの色（画面で選べる色） */
    public const COLORS = ['gray', 'red', 'orange', 'amber', 'green', 'teal', 'blue', 'indigo', 'purple', 'pink'];

    protected $table = 'meibo_labels';

    protected $fillable = ['name', 'color'];

    public function persons()
    {
        return $this->belongsToMany(MeiboPerson::class, 'meibo_label_person', 'label_id', 'person_id')->withPivot('note', 'created_at');
    }

    /** 名前で探し、無ければ作る */
    public static function findOrCreateByName(string $name, ?string $color = null): self
    {
        return self::firstOrCreate(['name' => $name], ['color' => $color]);
    }
}
