<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentImage;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventReservation;
use App\Models\GtmTag;
use App\Models\Shop;
use App\Models\UtmSource;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Http\Controllers\Concerns\ResolvesUiView;
use Inertia\Inertia;

class EventController extends Controller
{
    use ResolvesUiView;

    /**
     * イベント一覧を表示
     */
    public function index(Request $request)
    {
        $currentUser = $request->user();
        $currentUserShops = $currentUser->shops()->withPivot('main')->get();
        
        // デフォルト店舗を取得（メイン店舗、なければ最初の店舗）
        $defaultShop = $currentUserShops->firstWhere('pivot.main', true) ?? $currentUserShops->first();
        $defaultShopId = $defaultShop ? $defaultShop->id : null;
        
        $query = Event::with(['shops']);

        // フォーム種別でフィルタリング
        if ($request->filled('form_type')) {
            $query->where('form_type', $request->form_type);
        }

        // 店舗でフィルタリング（デフォルトはログインユーザーのメイン店舗）
        $shopId = $request->filled('shop_id') ? $request->shop_id : $defaultShopId;
        if ($shopId) {
            $query->whereHas('shops', function($q) use ($shopId) {
                $q->where('shops.id', $shopId);
            });
        }

        // 公開状態でフィルタリング（デフォルトは公開中）
        $publicStatus = $request->filled('public_status') ? $request->public_status : 'active';
        $today = now()->startOfDay();
        
        if ($publicStatus === 'active') {
            // 公開中：is_public = 1 かつ (end_atがnull または end_at >= 今日)
            $query->where('is_public', true)
                ->where(function($q) use ($today) {
                    $q->whereNull('end_at')
                      ->orWhere('end_at', '>=', $today);
                });
        } elseif ($publicStatus === 'ended') {
            // 受付終了：is_public = 1 かつ end_at < 今日
            $query->where('is_public', true)
                ->whereNotNull('end_at')
                ->where('end_at', '<', $today);
        } elseif ($publicStatus === 'private') {
            // 非公開：is_public = 0
            $query->where('is_public', false);
        }
        // 'all'の場合はフィルタリングしない

        // 一覧表示用の集計：予約者数（キャンセル除く）と予約枠の合計（有効な枠）
        $query->withCount(['reservations as reservations_count' => fn ($q) => $q->where('cancel_flg', false)])
            ->withSum(['timeslots as capacity_total' => fn ($q) => $q->where('is_active', true)], 'capacity');

        // 表示順: 直近のものから降順（受付開始が新しい順）。常時受け付け（start_at null）は末尾。
        $events = $query
            ->orderByRaw('start_at IS NULL') // start_at が null（常時受付）を末尾へ
            ->orderByDesc('start_at')
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $shops = Shop::where('is_active', true)->get();

        // 詳細画面の「イベント一覧に戻る」で同じ絞り込み・ページに戻れるよう保存する
        // （公開状態は「すべて」も明示して保存。省略すると既定の「公開中」に戻ってしまうため）
        session(['admin.events.index_query' => array_filter([
            'form_type' => $request->form_type,
            'shop_id' => $request->shop_id,
            'public_status' => $publicStatus,
            'page' => $request->integer('page') > 1 ? $request->integer('page') : null,
        ], fn ($v) => filled($v))]);

        return Inertia::render($this->viewFor('Admin/Event/Index'), [
            'events' => $events,
            'shops' => $shops,
            'filters' => [
                'form_type' => $request->form_type ?? '',
                'shop_id' => $shopId,
                'public_status' => $publicStatus,
            ],
        ]);
    }

    /**
     * イベント追加フォームを表示（複製時は copy_from で複製元を渡す）
     */
    public function create(Request $request)
    {
        $shops = Shop::where('is_active', true)->get();
        $venues = Venue::where('is_active', true)->get();
        $documents = Document::orderBy('created_at', 'desc')->get();

        $copySourceEvent = null;
        if ($request->filled('copy_from')) {
            $source = Event::with(['shops', 'venues', 'documents', 'images'])
                ->findOrFail($request->copy_from);

            $slug = $source->slug . '-copy';
            $counter = 1;
            while (Event::where('slug', $slug)->exists()) {
                $slug = $source->slug . '-copy-' . $counter;
                $counter++;
            }

            $copySourceEvent = [
                'id' => $source->id,
                'title' => $source->title,
                'description' => $source->description ?? '',
                'form_type' => $source->form_type,
                'start_at' => $source->start_at?->format('Y-m-d'),
                'end_at' => $source->end_at?->format('Y-m-d'),
                'is_public' => $source->is_public,
                'gtm_tag_id' => $source->gtm_tag_id,
                'google_calendar_color_id' => $source->google_calendar_color_id,
                'success_text' => $source->success_text ?? '',
                'ended_message_text' => $source->ended_message_text ?? '',
                'slug_aliases' => $source->slug_aliases ?? [],
                'slug' => $slug,
                'shop_ids' => $source->shops->pluck('id')->values()->all(),
                'venue_ids' => $source->venues->pluck('id')->values()->all(),
                'document_ids' => $source->documents->pluck('id')->values()->all(),
                'images' => $source->images->map(fn ($img) => [
                    'id' => $img->id,
                    'path' => $img->path,
                    'webp_path' => $img->webp_path,
                    'alt' => $img->alt,
                    'sort_order' => $img->sort_order,
                ])->values()->all(),
                'slideshow_positions' => DB::table('event_slideshow_positions')
                    ->where('event_id', $source->id)
                    ->orderBy('position')
                    ->orderBy('sort_order')
                    ->get()
                    ->map(fn ($row) => [
                        'position' => $row->position,
                        'sort_order' => $row->sort_order,
                        'slideshow_id' => $row->slideshow_id,
                    ])
                    ->all(),
            ];
        }

        return Inertia::render($this->viewFor('Admin/Event/Create'), [
            'shops' => $shops,
            'gtmTags' => GtmTag::options(),
            'venues' => $venues,
            'documents' => $documents,
            'copySourceEvent' => $copySourceEvent,
        ]);
    }

    /**
     * イベントを保存
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'required|string|max:255|regex:/^[a-zA-Z0-9_-]+$/|unique:events,slug',
            'slug_aliases' => 'nullable|array',
            'slug_aliases.*' => [
                'string',
                'max:255',
                'regex:/^[a-zA-Z0-9_-]+$/',
                function (string $attribute, $value, \Closure $fail) use ($request) {
                    if (strtolower($value) === strtolower($request->input('slug'))) {
                        $fail('エイリアスはメインのスラッグと同じにできません。');
                        return;
                    }
                    // 非公開イベント（終了した旧 LP など）の slug は、今の LP の別URLとして使える
                    // （公開イベントの slug が先に見つかるので、公開中のイベントとはぶつからない）
                    if (Event::where('slug', $value)->where('is_public', true)->exists()) {
                        $fail('このエイリアスは既に公開中の他のイベントのスラッグとして使用されています。');
                        return;
                    }
                    if (Event::whereJsonContains('slug_aliases', $value)->exists()) {
                        $fail('このエイリアスは既に他のイベントで使用されています。');
                        return;
                    }
                },
            ],
            'description' => 'nullable|string',
            'form_type' => 'required|in:reservation,reservation_hakama,reservation_hakama_fukui,document,contact',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'is_public' => 'boolean',
            'gtm_tag_id' => ['nullable', 'exists:gtm_tags,id', $this->gtmTagKindRule()],
            'google_calendar_color_id' => 'nullable|integer|between:1,11',
            'success_text' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
            'shop_ids' => 'nullable|array',
            'shop_ids.*' => 'exists:shops,id',
            'venue_ids' => 'nullable|array',
            'venue_ids.*' => 'exists:venues,id',
            'new_venue_name' => 'nullable|string|max:255',
            'new_venue_description' => 'nullable|string',
            'new_venue_address' => 'nullable|string|max:255',
            'new_venue_phone' => 'nullable|string|max:255',
            'document_ids' => 'nullable|array',
            'document_ids.*' => 'exists:documents,id',
            'copy_from' => 'nullable|exists:events,id',
        ]);

        // date型なのでそのまま使用（datetime-localの場合はT以降を削除）
        if ($request->has('start_at') && $request->start_at) {
            $validated['start_at'] = explode('T', $request->start_at)[0];
        }
        if ($request->has('end_at') && $request->end_at) {
            $validated['end_at'] = explode('T', $request->end_at)[0];
        }

        // slugが重複している場合は、自動的に番号を追加
        $slug = $validated['slug'];
        $counter = 1;
        while (Event::where('slug', $slug)->exists()) {
            $slug = $validated['slug'] . '-' . $counter;
            $counter++;
        }
        $validated['slug'] = $slug;

        $validated['is_public'] = $request->has('is_public') ? $request->is_public : true;

        // slug_aliases: 空文字を除き重複を除去して正規化
        if (isset($validated['slug_aliases'])) {
            $validated['slug_aliases'] = array_values(array_unique(array_filter(
                array_map('trim', $validated['slug_aliases']),
                fn ($v) => $v !== ''
            )));
        } else {
            $validated['slug_aliases'] = null;
        }

        $validated['gtm_id'] = $this->gtmIdFor($validated['gtm_tag_id'] ?? null);

        $event = Event::create($validated);

        // 店舗を関連付け
        if ($request->filled('shop_ids') && !empty($request->shop_ids)) {
            $event->shops()->attach($request->shop_ids);
        }

        // 予約フォームの場合、会場を関連付け
        if ($event->usesTimeslotReservation()) {
            // 既存の会場を関連付け
            if ($request->has('venue_ids')) {
                $event->venues()->attach($request->venue_ids);
            }

            // 新規会場を作成して関連付け
            if ($request->has('new_venue_name') && $request->new_venue_name) {
                $venue = Venue::create([
                    'name' => $request->new_venue_name,
                    'description' => $request->new_venue_description,
                    'address' => $request->new_venue_address,
                    'phone' => $request->new_venue_phone,
                    'is_active' => true,
                ]);
                $event->venues()->attach($venue->id);
            }
        }

        // 資料請求フォームの場合、資料を関連付け
        if ($event->form_type === 'document' && $request->has('document_ids')) {
            $event->documents()->attach($request->document_ids);
        }

        // 複製時：画像（同一 path 参照）とスライドショー位置を引き継ぐ（ファイルは複製しない）
        if ($request->filled('copy_from')) {
            $sourceImages = EventImage::where('event_id', $request->copy_from)
                ->orderBy('sort_order')
                ->get();
            foreach ($sourceImages as $img) {
                EventImage::create([
                    'event_id' => $event->id,
                    'path' => $img->path,
                    'storage_disk' => $img->storage_disk ?? 'public',
                    'webp_path' => $img->webp_path,
                    'alt' => $img->alt,
                    'sort_order' => $img->sort_order,
                ]);
            }

            $sourcePositions = DB::table('event_slideshow_positions')
                ->where('event_id', $request->copy_from)
                ->orderBy('position')
                ->orderBy('sort_order')
                ->get();
            foreach ($sourcePositions as $row) {
                DB::table('event_slideshow_positions')->insert([
                    'event_id' => $event->id,
                    'slideshow_id' => $row->slideshow_id,
                    'position' => $row->position,
                    'sort_order' => $row->sort_order,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return redirect()->route('admin.events.index')
            ->with('success', 'イベントを追加しました。');
    }

    /**
     * イベント詳細を表示
     */
    public function show(Event $event)
    {
        $event->load(['shops', 'images', 'timeslots', 'reservations', 'venues', 'documents']);
        $allVenues = Venue::where('is_active', true)->get();
        $allShops = Shop::where('is_active', true)->get();
        $allDocuments = Document::orderBy('created_at', 'desc')->get();
        $utmSources = UtmSource::where('is_active', true)->orderBy('sort_order')->get();

        // このイベントの流入経路（utm_source）別の予約者数（全期間・キャンセル除く）
        // オーバービューと同じ集計ロジック（EventReservation::utmSourceDistribution）を使用
        $utmDist = EventReservation::utmSourceDistribution($event->reservations());

        // 流入経路ごとの予約者（ツールチップ用）。上の集計と同じ条件（キャンセル除く・空は「（直接・不明）」）で、
        // 既にロード済みの $event->reservations から作るので追加クエリは発生しない。受付日時の新しい順。
        $utmMembers = $event->reservations
            ->where('cancel_flg', false)
            ->sortByDesc('created_at')
            ->groupBy(fn ($r) => $r->utmSourceLabel())
            ->map(fn ($rows) => $rows->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name ?: ($r->form_data['name'] ?? ''),
                'furigana' => $r->furigana ?: ($r->form_data['furigana'] ?? ''),
                'reservation_datetime' => $r->reservation_datetime,
            ])->values()->all())
            ->all();

        return Inertia::render($this->viewFor('Admin/Event/Show'), [
            'event' => $event,
            'allVenues' => $allVenues,
            'allShops' => $allShops,
            'gtmTags' => GtmTag::options($event->gtm_tag_id),
            'allDocuments' => $allDocuments,
            'utmSources' => $utmSources,
            'utm_dist' => $utmDist,
            'utm_members' => $utmMembers,
            'backUrl' => route('admin.events.index', session('admin.events.index_query', [])),
        ]);
    }

    /**
     * イベントで選べるのは kind = event のタグだけ（社内共通・HP用は台帳のみ）。
     * 保存済みのタグ（$currentId）はそのまま保存できるようにする
     */
    private function gtmTagKindRule(?int $currentId = null): \Closure
    {
        return function ($attribute, $value, $fail) use ($currentId) {
            if (! $value || (int) $value === $currentId) {
                return;
            }
            $kind = GtmTag::whereKey($value)->value('kind');
            if ($kind !== null && $kind !== 'event') {
                $fail('このGTMタグはイベントでは選べません（種類がイベント以外）。');
            }
        };
    }

    /**
     * 選択したGTMタグのIDを返す（LP出力用に events.gtm_id へ写す値）
     */
    private function gtmIdFor($gtmTagId): ?string
    {
        return $gtmTagId ? GtmTag::find($gtmTagId)?->gtm_id : null;
    }

    /**
     * UTMソース付きURLを生成（存在しないソースは追加）
     */
    public function generateUrl(Request $request, Event $event)
    {
        $request->validate([
            'utm_source' => 'required|string|max:255',
        ]);

        $utmSourceName = $request->input('utm_source');
        
        // 既存のソースを検索（名前で検索、大文字小文字を区別しない）
        $utmSource = UtmSource::whereRaw('LOWER(name) = ?', [strtolower($utmSourceName)])->first();
        
        // 存在しない場合は新規作成
        if (!$utmSource) {
            $maxSortOrder = UtmSource::max('sort_order') ?? 0;
            $utmSource = UtmSource::create([
                'name' => $utmSourceName,
                'is_active' => true,
                'sort_order' => $maxSortOrder + 1,
            ]);
        }

        // URLを生成
        $baseUrl = route('event.show', $event->slug);
        $url = $baseUrl . '?utm_source=' . urlencode($utmSource->name);

        return response()->json([
            'success' => true,
            'url' => $url,
            'utm_source' => $utmSource,
        ]);
    }

    /**
     * イベントを更新
     */
    public function update(Request $request, Event $event)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'slug' => 'required|string|max:255|regex:/^[a-zA-Z0-9_-]+$/|unique:events,slug,' . $event->id,
            'slug_aliases' => 'nullable|array',
            'slug_aliases.*' => [
                'string',
                'max:255',
                'regex:/^[a-zA-Z0-9_-]+$/',
                function (string $attribute, $value, \Closure $fail) use ($request, $event) {
                    if (strtolower($value) === strtolower($request->input('slug'))) {
                        $fail('エイリアスはメインのスラッグと同じにできません。');
                        return;
                    }
                    // 非公開イベント（終了した旧 LP など）の slug は、今の LP の別URLとして使える
                    // （公開イベントの slug が先に見つかるので、公開中のイベントとはぶつからない）
                    if (Event::where('slug', $value)->where('id', '!=', $event->id)->where('is_public', true)->exists()) {
                        $fail('このエイリアスは既に公開中の他のイベントのスラッグとして使用されています。');
                        return;
                    }
                    if (Event::where('id', '!=', $event->id)->whereJsonContains('slug_aliases', $value)->exists()) {
                        $fail('このエイリアスは既に他のイベントで使用されています。');
                        return;
                    }
                },
            ],
            'description' => 'nullable|string',
            'form_type' => 'required|in:reservation,reservation_hakama,reservation_hakama_fukui,document,contact',
            'start_at' => 'nullable|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'is_public' => 'boolean',
            'gtm_tag_id' => ['nullable', 'exists:gtm_tags,id', $this->gtmTagKindRule($event->gtm_tag_id)],
            // 送らない更新（旧画面のまま保存など）では今の色を変えない（validate は送られた項目だけを返す）
            'google_calendar_color_id' => 'sometimes|nullable|integer|between:1,11',
            'success_text' => 'nullable|string|max:255|regex:/^[a-zA-Z0-9_-]+$/',
            'ended_message_text' => 'nullable|string|max:1000',
            // 予約フォームの「日程が合わない方はこちら」の行き先。送らない更新（旧画面など）では今の値を変えない
            'schedule_mismatch_url' => ['sometimes', 'nullable', 'url', 'regex:/^https?:\/\//i', 'max:1024'],
            'utm_analytics_enabled' => 'boolean',
            'shop_ids' => 'nullable|array',
            'shop_ids.*' => 'exists:shops,id',
            'document_ids' => 'nullable|array',
            'document_ids.*' => 'exists:documents,id',
            'thumbnail_media_file_id' => 'nullable|integer|exists:media_files,id',
            'thumbnail_path' => 'nullable|string|max:1024',
            'thumbnail_storage_disk' => 'nullable|in:public,s3',
        ]);

        // date型なのでそのまま使用（datetime-localの場合はT以降を削除）
        if ($request->has('start_at') && $request->start_at) {
            $validated['start_at'] = explode('T', $request->start_at)[0];
        }
        if ($request->has('end_at') && $request->end_at) {
            $validated['end_at'] = explode('T', $request->end_at)[0];
        }

        $validated['is_public'] = $request->has('is_public') ? $request->is_public : true;

        // slug_aliases: 空文字を除き重複を除去して正規化
        if (array_key_exists('slug_aliases', $validated)) {
            $validated['slug_aliases'] = array_values(array_unique(array_filter(
                array_map('trim', $validated['slug_aliases'] ?? []),
                fn ($v) => $v !== ''
            )));
            if (empty($validated['slug_aliases'])) {
                $validated['slug_aliases'] = null;
            }
        }

        $validated['utm_analytics_enabled'] = $request->has('utm_analytics_enabled') ? $request->utm_analytics_enabled : false;

        // gtm_tag_id を送らない更新（旧画面のまま保存など）ではLPのGTMを変えない
        if (array_key_exists('gtm_tag_id', $validated)) {
            $validated['gtm_id'] = $this->gtmIdFor($validated['gtm_tag_id']);
        }

        $event->update($validated);

        // 店舗の関連付けを更新
        if ($request->has('shop_ids')) {
            $event->shops()->sync($request->shop_ids);
        } else {
            $event->shops()->detach();
        }

        // 資料請求フォームの場合、資料の関連付けを更新
        if ($event->form_type === 'document') {
            if ($request->has('document_ids')) {
                $event->documents()->sync($request->document_ids);
            } else {
                $event->documents()->detach();
            }
        } else {
            // フォームタイプが変更された場合、資料の関連付けを削除
            $event->documents()->detach();
        }

        return redirect()->route('admin.events.show', $event->id)
            ->with('success', 'イベントを更新しました。');
    }

    /**
     * 資料を作成
     */
    public function storeDocument(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'pdf_file' => 'required|file|mimes:pdf|max:10240',
            'thumbnail_file' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        // PDFファイルを保存
        $pdfPath = $request->file('pdf_file')->store('documents', 'public');
        
        // サムネイル画像を保存（オプション）
        $thumbnailPath = null;
        if ($request->hasFile('thumbnail_file')) {
            $thumbnailPath = $request->file('thumbnail_file')->store('documents/thumbnails', 'public');
        }

        $document = Document::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'pdf_path' => $pdfPath,
            'thumbnail_path' => $thumbnailPath,
        ]);

        return response()->json([
            'success' => true,
            'document' => $document->load(['events']),
        ]);
    }

    /**
     * 資料の画像順序を更新
     */
    public function updateDocumentImageOrder(Request $request, Document $document)
    {
        $validated = $request->validate([
            'image_ids' => 'required|array',
            'image_ids.*' => 'exists:document_images,id',
        ]);

        foreach ($validated['image_ids'] as $index => $imageId) {
            DocumentImage::where('id', $imageId)
                ->where('document_id', $document->id)
                ->update(['sort_order' => $index]);
        }

        return response()->json([
            'success' => true,
            'document' => $document->load(['events', 'images']),
        ]);
    }

    /**
     * 資料を更新
     */
    public function updateDocument(Request $request, Document $document)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'pdf_file' => 'nullable|file|mimes:pdf|max:10240',
            'thumbnail_file' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ];

        // PDFファイルを更新（オプション）
        if ($request->hasFile('pdf_file')) {
            // 古いPDFを削除
            if ($document->pdf_path && Storage::disk('public')->exists($document->pdf_path)) {
                Storage::disk('public')->delete($document->pdf_path);
            }
            $updateData['pdf_path'] = $request->file('pdf_file')->store('documents', 'public');
        }

        // サムネイル画像を更新（オプション）
        if ($request->hasFile('thumbnail_file')) {
            // 古いサムネイルを削除
            if ($document->thumbnail_path && Storage::disk('public')->exists($document->thumbnail_path)) {
                Storage::disk('public')->delete($document->thumbnail_path);
            }
            $updateData['thumbnail_path'] = $request->file('thumbnail_file')->store('documents/thumbnails', 'public');
        } elseif ($request->has('remove_thumbnail')) {
            // サムネイル削除リクエスト
            if ($document->thumbnail_path && Storage::disk('public')->exists($document->thumbnail_path)) {
                Storage::disk('public')->delete($document->thumbnail_path);
            }
            $updateData['thumbnail_path'] = null;
        }

        $document->update($updateData);

        return response()->json([
            'success' => true,
            'document' => $document->load(['events']),
        ]);
    }

    /**
     * 資料を削除
     */
    public function destroyDocument(Document $document)
    {
        // 古いPDFを削除
        if ($document->pdf_path && Storage::disk('public')->exists($document->pdf_path)) {
            Storage::disk('public')->delete($document->pdf_path);
        }

        // 古いサムネイルを削除
        if ($document->thumbnail_path && Storage::disk('public')->exists($document->thumbnail_path)) {
            Storage::disk('public')->delete($document->thumbnail_path);
        }

        $document->delete();

        return response()->json([
            'success' => true,
        ]);
    }

    /**
     * 資料一覧を取得
     */
    public function getDocuments()
    {
        $documents = Document::orderBy('created_at', 'desc')->get();
        return response()->json($documents);
    }

    /**
     * 資料を表示（turn.js用）
     */
    public function showDocument(Document $document)
    {
        $document->load('images');
        return Inertia::render('Document/Show', [
            'document' => $document,
        ]);
    }

    /**
     * 資料の画像一覧を取得（API）
     */
    public function getDocumentImages(Document $document)
    {
        $images = $document->images()->orderBy('sort_order')->get()->map(function ($image) {
            return [
                'id' => $image->id,
                'image_path' => $image->image_path,
                'image_url' => $image->image_url,
                'sort_order' => $image->sort_order,
            ];
        });
        return response()->json($images);
    }
}

