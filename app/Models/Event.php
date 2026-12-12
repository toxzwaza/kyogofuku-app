<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Event extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'slug_aliases',
        'title',
        'description',
        'form_type',
        'start_at',
        'end_at',
        'is_public',
        'utm_analytics_enabled',
        'utm_analytics_sort_order',
        'gtm_id',
        'gtm_tag_id',
        'success_text',
        'ended_message_text',
        'schedule_mismatch_url',
        'cta_background_path',
        'cta_web_button_path',
        'cta_phone_button_path',
        'cta_web_button_enabled',
        'cta_phone_button_enabled',
        'cta_storage_disk',
        'background_color',
        'content_background_color',
        'background_image_enabled',
        'background_image_path',
        'background_image_storage_disk',
        'cta_color_type',
        'theme_color',
        'google_calendar_color_id',
        'lp_design_slug',
        'lp_theme_tokens',
        'form_schema',
        'thumbnail_media_file_id',
        'thumbnail_path',
        'thumbnail_storage_disk',
    ];

    protected $casts = [
        'start_at' => 'date',
        'end_at' => 'date',
        'is_public' => 'boolean',
        'utm_analytics_enabled' => 'boolean',
        'background_image_enabled' => 'boolean',
        'cta_web_button_enabled' => 'boolean',
        'cta_phone_button_enabled' => 'boolean',
        'slug_aliases' => 'array',
        'lp_theme_tokens' => 'array',
        'form_schema' => 'array',
        'google_calendar_color_id' => 'integer',
    ];

    protected $appends = [
        'cta_background_url',
        'cta_web_button_url',
        'cta_phone_button_url',
        'background_image_url',
        'thumbnail_url',
    ];

    /**
     * CTA画像のURLを取得（path が null のときは null）
     */
    private function getCtaUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }
        if (($this->cta_storage_disk ?? 'public') === 's3') {
            $path = str_replace('\\', '/', $path);
            return Storage::disk('s3_public')->url($path);
        }
        return asset('storage/' . $path);
    }

    public function getCtaBackgroundUrlAttribute(): ?string
    {
        return $this->getCtaUrl($this->cta_background_path);
    }

    public function getCtaWebButtonUrlAttribute(): ?string
    {
        return $this->getCtaUrl($this->cta_web_button_path);
    }

    public function getCtaPhoneButtonUrlAttribute(): ?string
    {
        return $this->getCtaUrl($this->cta_phone_button_path);
    }

    /**
     * LP背景画像のURLを取得
     */
    public function getBackgroundImageUrlAttribute(): ?string
    {
        $path = $this->background_image_path;
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }
        $disk = ($this->background_image_storage_disk ?? 'public') === 's3' ? 's3_public' : 'public';
        $path = str_replace('\\', '/', $path);
        return Storage::disk($disk)->url($path);
    }

    /**
     * サムネイル画像のURLを取得（外部HP連携API・Pick Up用）
     */
    public function getThumbnailUrlAttribute(): ?string
    {
        $path = $this->thumbnail_path;
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }
        $disk = ($this->thumbnail_storage_disk ?? 'public') === 's3' ? 's3_public' : 'public';
        $path = str_replace('\\', '/', $path);
        return Storage::disk($disk)->url($path);
    }

    /**
     * サムネイル MediaFile とのリレーション
     */
    public function thumbnailMediaFile()
    {
        return $this->belongsTo(MediaFile::class, 'thumbnail_media_file_id');
    }

    /**
     * イベント画像とのリレーション
     */
    public function images()
    {
        return $this->hasMany(EventImage::class)->orderBy('sort_order');
    }

    /**
     * 予約データとのリレーション
     */
    public function reservations()
    {
        return $this->hasMany(EventReservation::class);
    }

    /**
     * 予約枠とのリレーション
     */
    public function timeslots()
    {
        return $this->hasMany(EventTimeslot::class);
    }

    /**
     * GTMタグ（マスタ）。LP出力は gtm_id に写した値を使う
     */
    public function gtmTag()
    {
        return $this->belongsTo(GtmTag::class);
    }

    /**
     * 店舗との多対多リレーション
     */
    public function shops()
    {
        return $this->belongsToMany(Shop::class, 'event_shop');
    }

    /**
     * このスタッフが見られるイベントだけに絞る（店舗グループの確認。権限機能 段階2）。
     * User::canSeeReservation() と同じ決まり：店舗のどれか1つが見える店舗、または店舗の付いていないイベント。
     * 「全店舗グループを見る」人は絞らない。
     */
    public function scopeVisibleTo($query, ?User $user)
    {
        if (! $user || $user->canViewAllShopGroups()) {
            return $query;
        }

        $visible = $user->visibleShopIds();

        return $query->where(function ($q) use ($visible) {
            $q->whereHas('shops', fn ($s) => $s->withoutGlobalScope('visibleGroup')->whereIn('shops.id', $visible))
                ->orWhereDoesntHave('shops', fn ($s) => $s->withoutGlobalScope('visibleGroup'));
        });
    }

    /**
     * 会場との多対多リレーション
     */
    public function venues()
    {
        return $this->belongsToMany(Venue::class, 'event_venue');
    }

    /**
     * 資料との多対多リレーション
     */
    public function documents()
    {
        return $this->belongsToMany(Document::class, 'event_document');
    }

    /**
     * スライドショーとの多対多リレーション（中間テーブル: event_slideshow_positions）
     */
    public function slideshows()
    {
        return $this->belongsToMany(Slideshow::class, 'event_slideshow_positions')
            ->withPivot('position')
            ->withTimestamps();
    }

    /**
     * UTMトラッキングとのリレーション
     */
    public function utmTrackings()
    {
        return $this->hasMany(EventUtmTracking::class);
    }

    /** @var list<string> */
    public const TIMESLOT_RESERVATION_FORM_TYPES = ['reservation', 'reservation_hakama', 'reservation_hakama_fukui'];

    /** @var list<string> 袴予約系のフォーム種別（岡山・福井。フォーム内容は共通、ラベルのみ異なる） */
    public const HAKAMA_FORM_TYPES = ['reservation_hakama', 'reservation_hakama_fukui'];

    /** @var list<string> */
    public const FURISODE_CONSIDERING_PLAN_OPTIONS = [
        '振袖レンタルプラン',
        '振袖購入プラン',
        'ママ振りフォトプラン',
        'フォトレンタルプラン',
    ];

    /** @var list<string> */
    public const HAKAMA_CONSIDERING_PLAN_OPTIONS = [
        '上下フルセットプラン',
        '袴のみレンタルプラン',
    ];

    public function usesTimeslotReservation(): bool
    {
        return in_array($this->form_type, self::TIMESLOT_RESERVATION_FORM_TYPES, true);
    }

    /**
     * 袴予約系フォーム（岡山・福井）か
     */
    public function isHakamaReservation(): bool
    {
        return in_array($this->form_type, self::HAKAMA_FORM_TYPES, true);
    }

    /**
     * 袴フォームの「振袖利用」設問ラベル（岡山=好一／福井=平田）
     */
    public function furisodeUsageLabel(): string
    {
        return $this->form_type === 'reservation_hakama_fukui'
            ? '平田での振袖利用'
            : '好一での振袖利用';
    }

    /**
     * 有効な LP テンプレ slug（未設定・無効・フォーム種別不一致は null）
     */
    public function activeLpDesignSlug(): ?string
    {
        $slug = $this->lp_design_slug;
        if (!$slug || !$this->usesTimeslotReservation()) {
            return null;
        }

        $cfg = config('lp_designs.templates.'.$slug);
        if (!is_array($cfg)) {
            return null;
        }

        $allowedTypes = $cfg['allowed_form_types'] ?? null;
        if (is_array($allowedTypes) && $allowedTypes !== [] && !in_array($this->form_type, $allowedTypes, true)) {
            return null;
        }

        return $slug;
    }

    /**
     * Blade テンプレ方式の LP を使うか
     * config/lp_designs.php の templates.<slug>.render_type === 'blade' で判定
     */
    public function usesBladeLp(): bool
    {
        $slug = $this->lp_design_slug;
        if (!$slug) {
            return false;
        }
        return (config('lp_designs.templates.'.$slug.'.render_type') ?? 'inertia') === 'blade';
    }

    /**
     * Blade LP のビュー名（render_type=blade のときのみ有効）
     */
    public function bladeLpView(): ?string
    {
        if (!$this->usesBladeLp()) {
            return null;
        }
        $view = config('lp_designs.templates.'.$this->lp_design_slug.'.blade_view');
        return is_string($view) && $view !== '' ? $view : null;
    }

    /**
     * @return list<string>
     */
    public function consideringPlanOptions(): array
    {
        return $this->isHakamaReservation()
            ? self::HAKAMA_CONSIDERING_PLAN_OPTIONS
            : self::FURISODE_CONSIDERING_PLAN_OPTIONS;
    }
}

