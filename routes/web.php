<?php

use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\AttendanceController as AdminAttendanceController;
use App\Http\Controllers\Admin\AttendanceLeaveController as AdminAttendanceLeaveController;
use App\Http\Controllers\Admin\AttendancePayrollSettingController as AdminAttendancePayrollSettingController;
use App\Http\Controllers\Admin\AttendancePayrollSimulatorController as AdminAttendancePayrollSimulatorController;
use App\Http\Controllers\Admin\CompanyCalendarController as AdminCompanyCalendarController;
use App\Http\Controllers\Admin\ConstraintTemplateController as AdminConstraintTemplateController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\CustomerExportController;
use App\Http\Controllers\Admin\CustomerQuestionnaireController as AdminCustomerQuestionnaireController;
use App\Http\Controllers\Admin\DeviceRegistrationController as AdminDeviceRegistrationController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\Admin\CustomerLineMessageController;
use App\Http\Controllers\Admin\CustomerTagController as AdminCustomerTagController;
use App\Http\Controllers\Admin\StageSettingController as AdminStageSettingController;
use App\Http\Controllers\Admin\ReferralController as AdminReferralController;
use App\Http\Controllers\Admin\GiftCardController as AdminGiftCardController;
use App\Http\Controllers\Admin\PointOperationController as AdminPointOperationController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\GtmTagController as AdminGtmTagController;
use App\Http\Controllers\Admin\CustomerCouponController as AdminCustomerCouponController;
use App\Http\Controllers\Admin\EventController as AdminEventController;
use App\Http\Controllers\Admin\EventCtaDesignController as AdminEventCtaDesignController;
use App\Http\Controllers\Admin\EventImageController as AdminEventImageController;
use App\Http\Controllers\Admin\MediaFileController as AdminMediaFileController;
use App\Http\Controllers\Admin\MediaTagController as AdminMediaTagController;
use App\Http\Controllers\Admin\EventLpSettingsController as AdminEventLpSettingsController;
use App\Http\Controllers\Admin\EventReservationExportController;
use App\Http\Controllers\Admin\EventReservationListController;
use App\Http\Controllers\Admin\EventUtmAnalyticsOrderController;
use App\Http\Controllers\Admin\LineUnknownInboxController;
use App\Http\Controllers\Admin\PhotoSlotController as AdminPhotoSlotController;
use App\Http\Controllers\Admin\PhotoStudioController as AdminPhotoStudioController;
use App\Http\Controllers\Admin\ReservationConfirmationMailPreviewController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Admin\ReservationLineMessageController;
use App\Http\Controllers\Admin\ScheduleController as AdminScheduleController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\Admin\SlideshowController as AdminSlideshowController;
use App\Http\Controllers\Admin\TimeslotController as AdminTimeslotController;
use App\Http\Controllers\Admin\TimeslotBulkController as AdminTimeslotBulkController;
use App\Http\Controllers\Admin\PhotoSlotBulkController as AdminPhotoSlotBulkController;
use App\Http\Controllers\Admin\PhotoSlotSeatController as AdminPhotoSlotSeatController;
use App\Http\Controllers\Admin\SeijinPrepVenueController as AdminSeijinPrepVenueController;
use App\Http\Controllers\Admin\MeiboController as AdminMeiboController;
use App\Http\Controllers\Admin\SeijinPrepSlotController as AdminSeijinPrepSlotController;
use App\Http\Controllers\Admin\SeijinPrepSeatController as AdminSeijinPrepSeatController;
use App\Http\Controllers\Admin\SeijinPrepCustomerController as AdminSeijinPrepCustomerController;
use App\Http\Controllers\Admin\TimeslotTemplateController as AdminTimeslotTemplateController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\PermissionTemplateController as AdminPermissionTemplateController;
use App\Http\Controllers\Admin\VenueController as AdminVenueController;
use App\Http\Controllers\Admin\WorkAttributeController as AdminWorkAttributeController;
use App\Http\Controllers\Admin\CreditController as AdminCreditController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\BladeLpController;
use App\Http\Controllers\BladeReservationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\EventReservationController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\LineLiffController;
use App\Http\Controllers\LineMessagingWebhookController;
use App\Http\Controllers\LineWebhookController;
use App\Http\Controllers\PostalCodeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SesInboundMailController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
Route::get('/', function () {
    return redirect()->route('login');
});

// 端末登録API（ログイン画面・guest からアクセス。localStorageの端末トークン用）
Route::get('/device/status', [DeviceController::class, 'status'])->middleware('throttle:60,1')->name('device.status');
Route::post('/device/register', [DeviceController::class, 'register'])->middleware('throttle:20,1')->name('device.register');
Route::post('/device/unregister', [DeviceController::class, 'unregister'])->middleware('throttle:20,1')->name('device.unregister');

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/dashboard/recent-reservations', [DashboardController::class, 'recentReservations'])->middleware(['auth', 'verified'])->name('dashboard.recent-reservations');
Route::get('/dashboard/recent-notes', [DashboardController::class, 'recentNotes'])->middleware(['auth', 'verified'])->name('dashboard.recent-notes');
Route::post('/dashboard/bulk-complete-reservations', [DashboardController::class, 'bulkCompleteReservations'])->middleware(['auth', 'verified'])->name('dashboard.bulk-complete-reservations');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    // Google カレンダー OAuth
    Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

    // 勤怠管理
    Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::get('/attendance/manual', [AttendanceController::class, 'manual'])->name('attendance.manual');
    Route::post('/attendance/clock-in', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
    Route::post('/attendance/clock-out', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
    Route::post('/attendance/break-start', [AttendanceController::class, 'breakStart'])->name('attendance.break-start');
    Route::post('/attendance/break-end', [AttendanceController::class, 'breakEnd'])->name('attendance.break-end');
    Route::post('/attendance/break-register', [AttendanceController::class, 'breakRegister'])->name('attendance.break-register');
    Route::post('/attendance/cancel-last', [AttendanceController::class, 'cancelLastAction'])->name('attendance.cancel-last');
    Route::get('/attendance/provisional/create', [AttendanceController::class, 'createProvisional'])->name('attendance.provisional.create');
    Route::post('/attendance/provisional', [AttendanceController::class, 'storeProvisional'])->name('attendance.provisional.store');
    Route::get('/attendance/provisional/{record}/edit', [AttendanceController::class, 'editProvisional'])->name('attendance.provisional.edit');
    Route::put('/attendance/provisional/{record}', [AttendanceController::class, 'updateProvisional'])->name('attendance.provisional.update');
    Route::post('/attendance/provisional/{record}/apply', [AttendanceController::class, 'apply'])->name('attendance.provisional.apply');
    Route::get('/attendance/history', [AttendanceController::class, 'history'])->name('attendance.history');
    Route::get('/api/attendance/status', [AttendanceController::class, 'status'])->name('attendance.status');
    Route::get('/attendance/approvals', [AttendanceController::class, 'approvalIndex'])->name('attendance.approvals');
    Route::post('/attendance/approvals/{record}/approve', [AttendanceController::class, 'approve'])->name('attendance.approvals.approve');
    Route::post('/attendance/approvals/{record}/reject', [AttendanceController::class, 'reject'])->name('attendance.approvals.reject');
    Route::post('/attendance/approvals/batch-approve', [AttendanceController::class, 'batchApprove'])->name('attendance.approvals.batch-approve');
    Route::post('/attendance/approvals/batch-reject', [AttendanceController::class, 'batchReject'])->name('attendance.approvals.batch-reject');
});

// Public Routes
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/event/{slug}', [EventController::class, 'show'])->name('event.show');
Route::get('/event/{slug}/reserve', [EventController::class, 'reserve'])->name('event.reserve.page');
Route::post('/event/{event}/reserve', [EventReservationController::class, 'store'])->name('event.reserve');
Route::get('/event/{event}/reserve/success/{text?}', [EventReservationController::class, 'success'])->name('event.reserve.success');

// Blade テンプレ方式 LP（render_type=blade のイベント用）
// thanks ページは Vue 版と同じ event.reserve.success ルートを共有し、
// EventReservationController::success() 内で Blade 版を判定して分岐する。
Route::post('/event/{event}/blade-reserve', [BladeReservationController::class, 'store'])->name('blade-lp.reserve');
Route::get('/api/postal-code/search', [PostalCodeController::class, 'search'])->name('api.postal-code.search');

// 資料表示
Route::get('/document/{document}', [AdminEventController::class, 'showDocument'])->name('document.show');
Route::get('/api/document/{document}/images', [AdminEventController::class, 'getDocumentImages'])->name('document.images');

// Admin Routes
// shop.group：{customer}・{reservation} を受け取るルートは、見える店舗グループのものだけ開ける（権限機能 段階2）
Route::prefix('admin')->middleware(['auth', 'verified', 'shop.group'])->name('admin.')->group(function () {
    // UIキット ショーケース（開発用・認証済み）
    Route::get('/ui-kit', fn () => inertia('Admin/UiKit'))->name('ui-kit');

    // モダン管理ダッシュボード（オーバービュー）
    Route::get('/', [\App\Http\Controllers\Admin\OverviewController::class, 'index'])->name('overview');

    // オーバービュー系ウィジェット（JSON）：LINE受信は全管理画面に常駐、直近予約は過去へ遡り
    Route::get('/line-inbox', [\App\Http\Controllers\Admin\OverviewWidgetController::class, 'lineInbox'])->name('line-inbox');
    Route::get('/recent-reservations', [\App\Http\Controllers\Admin\OverviewWidgetController::class, 'recentReservations'])->name('recent-reservations');

    // 端末管理（勤怠管理者のみ・コントローラ内で権限チェック）
    Route::get('/device-registrations', [AdminDeviceRegistrationController::class, 'index'])->name('device-registrations.index');
    Route::delete('/device-registrations/{device}', [AdminDeviceRegistrationController::class, 'revoke'])->name('device-registrations.revoke');
    Route::put('/device-registrations/shop-password/{shop}', [AdminDeviceRegistrationController::class, 'updateShopPassword'])->name('device-registrations.shop-password');

    // グローバル検索（コマンドパレット等）
    Route::get('/search', \App\Http\Controllers\Admin\AdminSearchController::class)->name('search');

    // ヘルプ
    Route::get('/help', fn () => inertia('Admin/Help'))->name('help');

    // 業務マニュアル
    Route::prefix('manuals')->name('manuals.')->controller(\App\Http\Controllers\Admin\AdminManualController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/customer', 'customer')->name('customer');
        Route::get('/photo-slot', 'photoSlot')->name('photo-slot');
        Route::get('/event', 'event')->name('event');
        Route::get('/peripheral', 'peripheral')->name('peripheral');
        // 2026-05-29 版 簡易マニュアル
        Route::get('/simple-20260529', 'simple20260529')->name('simple-20260529');
    });

    // 共有ノート（旧称 事案記録。全スタッフ。権限・グループはコントローラ内で判定）
    Route::prefix('incidents')->name('incidents.')->controller(\App\Http\Controllers\Admin\IncidentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{incident}', 'show')->name('show')->whereNumber('incident');
        Route::get('/{incident}/edit', 'edit')->name('edit')->whereNumber('incident');
        Route::put('/{incident}', 'update')->name('update')->whereNumber('incident');
        Route::post('/{incident}/comments', 'storeComment')->name('comments.store')->whereNumber('incident');
        Route::put('/{incident}/comments/{comment}', 'updateComment')->name('comments.update')->whereNumber(['incident', 'comment']);
        Route::post('/{incident}/decisions', 'storeDecision')->name('decisions.store')->whereNumber('incident');
        Route::put('/{incident}/status', 'updateStatus')->name('status.update')->whereNumber('incident');
    });

    // イベント一覧
    Route::get('/events', [AdminEventController::class, 'index'])->name('events.index');
    // イベント予約者一覧（専用ページ＋データ取得用 JSON）
    Route::get('/event-reservations', [EventReservationListController::class, 'index'])->name('event-reservations.index');
    Route::get('/event-reservations/search', [EventReservationListController::class, 'search'])->name('event-reservations.search');
    Route::get('/events/create', [AdminEventController::class, 'create'])->name('events.create');
    Route::get('/events/utm-analytics-order', [EventUtmAnalyticsOrderController::class, 'index'])->name('events.utm-analytics-order');
    Route::post('/events/utm-analytics-order', [EventUtmAnalyticsOrderController::class, 'updateOrder'])->name('events.utm-analytics-order.update');
    // 予約者 CSV：「顧客・予約の出力」の権限（権限機能 段階2）
    Route::middleware('can:customer.export')->group(function () {
        Route::get('/events/reservations-export', [EventReservationExportController::class, 'index'])->name('events.reservations-export.index');
        Route::post('/events/reservations-export/csv', [EventReservationExportController::class, 'csv'])->name('events.reservations-export.csv');
    });
    Route::post('/events', [AdminEventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [AdminEventController::class, 'show'])->name('events.show');
    Route::put('/events/{event}', [AdminEventController::class, 'update'])->name('events.update');
    Route::post('/events/{event}/generate-url', [AdminEventController::class, 'generateUrl'])->name('events.generate-url');

    // 前撮り管理
    Route::get('/photo-slots', [AdminPhotoSlotController::class, 'index'])->name('photo-slots.index');
    Route::get('/photo-slots/create', [AdminPhotoSlotBulkController::class, 'create'])->name('photo-slots.create');
    Route::post('/photo-slots/bulk/preview', [AdminPhotoSlotBulkController::class, 'preview'])->name('photo-slots.bulk.preview');
    Route::post('/photo-slots/bulk', [AdminPhotoSlotBulkController::class, 'store'])->name('photo-slots.bulk.store');
    Route::get('/photo-slots/availability', [AdminPhotoSlotController::class, 'availability'])->name('photo-slots.availability');
    Route::get('/photo-slots/grid', [AdminPhotoSlotController::class, 'grid'])->name('photo-slots.grid');
    Route::get('/photo-slots/print', [AdminPhotoSlotController::class, 'print'])->name('photo-slots.print');
    Route::post('/photo-slots/book', [AdminPhotoSlotController::class, 'book'])->name('photo-slots.book');
    // 枠の管理（1枠足す・定員を変える・空き枠を消す）。権限機能で「前撮りの管理」にする予定
    Route::post('/photo-slots/seats', [AdminPhotoSlotSeatController::class, 'store'])->name('photo-slots.seats.store');
    Route::put('/photo-slots/capacity', [AdminPhotoSlotSeatController::class, 'capacity'])->name('photo-slots.capacity');
    Route::delete('/photo-slots/time-slot', [AdminPhotoSlotSeatController::class, 'destroyTime'])->name('photo-slots.time-slot.destroy');
    Route::put('/photo-slots/bulk-update', [AdminPhotoSlotController::class, 'bulkUpdate'])->name('photo-slots.bulk-update');
    Route::put('/photo-slots/{photoSlot}', [AdminPhotoSlotController::class, 'update'])->name('photo-slots.update');
    Route::patch('/photo-slots/{photoSlot}/release-customer', [AdminPhotoSlotController::class, 'releaseCustomer'])->name('photo-slots.release-customer');
    Route::delete('/photo-slots/{photoSlot}', [AdminPhotoSlotSeatController::class, 'destroy'])->name('photo-slots.destroy');

    // スタジオ管理
    Route::get('/photo-studios', [AdminPhotoStudioController::class, 'index'])->name('photo-studios.index');
    Route::get('/photo-studios/create', [AdminPhotoStudioController::class, 'create'])->name('photo-studios.create');
    Route::post('/photo-studios', [AdminPhotoStudioController::class, 'store'])->name('photo-studios.store');
    Route::get('/photo-studios/{photoStudio}/edit', [AdminPhotoStudioController::class, 'edit'])->name('photo-studios.edit');
    Route::put('/photo-studios/{photoStudio}', [AdminPhotoStudioController::class, 'update'])->name('photo-studios.update');
    Route::delete('/photo-studios/{photoStudio}', [AdminPhotoStudioController::class, 'destroy'])->name('photo-studios.destroy');

    // 成人式お支度（枠・お支度場所）。権限は今回設けない（docs/20261119_権限機能の整備_権限を設ける場所.md）
    Route::get('/seijin-prep-slots', [AdminSeijinPrepSlotController::class, 'index'])->name('seijin-prep-slots.index');
    Route::get('/seijin-prep-slots/grid', [AdminSeijinPrepSlotController::class, 'grid'])->name('seijin-prep-slots.grid');
    Route::get('/seijin-prep-slots/csv', [AdminSeijinPrepSlotController::class, 'csv'])->name('seijin-prep-slots.csv');
    Route::post('/seijin-prep-slots/book', [AdminSeijinPrepSlotController::class, 'book'])->name('seijin-prep-slots.book');
    Route::post('/seijin-prep-slots/seats', [AdminSeijinPrepSeatController::class, 'store'])->name('seijin-prep-slots.seats.store');
    Route::put('/seijin-prep-slots/capacity', [AdminSeijinPrepSeatController::class, 'capacity'])->name('seijin-prep-slots.capacity');
    Route::post('/seijin-prep-slots/bulk', [AdminSeijinPrepSeatController::class, 'bulk'])->name('seijin-prep-slots.bulk');
    Route::delete('/seijin-prep-slots/{seijinPrepSlot}', [AdminSeijinPrepSeatController::class, 'destroy'])->name('seijin-prep-slots.destroy');
    Route::get('/seijin-prep-venues', [AdminSeijinPrepVenueController::class, 'index'])->name('seijin-prep-venues.index');
    Route::get('/seijin-prep-venues/create', [AdminSeijinPrepVenueController::class, 'create'])->name('seijin-prep-venues.create');
    Route::post('/seijin-prep-venues', [AdminSeijinPrepVenueController::class, 'store'])->name('seijin-prep-venues.store');
    Route::get('/seijin-prep-venues/{seijinPrepVenue}/edit', [AdminSeijinPrepVenueController::class, 'edit'])->name('seijin-prep-venues.edit');
    Route::put('/seijin-prep-venues/{seijinPrepVenue}', [AdminSeijinPrepVenueController::class, 'update'])->name('seijin-prep-venues.update');
    Route::delete('/seijin-prep-venues/{seijinPrepVenue}', [AdminSeijinPrepVenueController::class, 'destroy'])->name('seijin-prep-venues.destroy');
    Route::get('/customers/{customer}/seijin-prep', [AdminSeijinPrepCustomerController::class, 'show'])->name('customers.seijin-prep.show');
    Route::get('/customers/{customer}/seijin-prep/dates', [AdminSeijinPrepCustomerController::class, 'dates'])->name('customers.seijin-prep.dates');
    Route::get('/customers/{customer}/seijin-prep/times', [AdminSeijinPrepCustomerController::class, 'times'])->name('customers.seijin-prep.times');
    Route::put('/customers/{customer}/seijin-prep', [AdminSeijinPrepCustomerController::class, 'save'])->name('customers.seijin-prep.save');
    Route::delete('/customers/{customer}/seijin-prep', [AdminSeijinPrepCustomerController::class, 'destroy'])->name('customers.seijin-prep.destroy');

    // 名簿（成人式 DM 名簿）。店舗管理者以上（コントローラで確認）。操作ログ（LogActivity）からは外している
    Route::get('/meibo', [AdminMeiboController::class, 'index'])->name('meibo.index');
    Route::get('/meibo/labels', [AdminMeiboController::class, 'labels'])->name('meibo.labels');
    Route::get('/meibo/dashboard', [AdminMeiboController::class, 'dashboard'])->name('meibo.dashboard');
    // 画面が読む・書くデータ（MEIBO_DATA_SOURCE=db のときだけ開く。別の API サーバーではなくこのアプリのルート）
    Route::prefix('meibo/data')->name('meibo.data.')->group(function () {
        Route::get('/options', [AdminMeiboController::class, 'options'])->name('options');
        Route::get('/persons', [AdminMeiboController::class, 'persons'])->name('persons.index');
        Route::get('/persons/ids', [AdminMeiboController::class, 'personIds'])->name('persons.ids');
        Route::get('/persons/by-ids', [AdminMeiboController::class, 'personsByIds'])->name('persons.by-ids');
        Route::post('/persons/summary', [AdminMeiboController::class, 'personsSummary'])->name('persons.summary');
        // 統合ID（宛名ラベルの QR・手入力）で 1 人を探す。番号を URL・アクセスの記録に残さないよう POST。読むだけで名簿は変えない
        Route::post('/persons/lookup', [AdminMeiboController::class, 'lookup'])->middleware('throttle:60,1')->name('persons.lookup');
        Route::get('/persons/{person}', [AdminMeiboController::class, 'person'])->whereNumber('person')->name('persons.show');
        Route::patch('/persons/{person}', [AdminMeiboController::class, 'updateDm'])->whereNumber('person')->name('persons.update');
        Route::get('/templates', [AdminMeiboController::class, 'templates'])->name('templates.index');
        Route::post('/templates', [AdminMeiboController::class, 'storeTemplate'])->name('templates.store');
        Route::put('/templates/{template}', [AdminMeiboController::class, 'updateTemplate'])->whereNumber('template')->name('templates.update');
        Route::delete('/templates/{template}', [AdminMeiboController::class, 'destroyTemplate'])->whereNumber('template')->name('templates.destroy');
        // 名簿の人に付けるラベル（浴衣きっかけ・R11成人顧客妹など）。宛名ラベルの PDF（/labels）とは別
        Route::get('/person-labels', [AdminMeiboController::class, 'personLabels'])->name('person-labels.index');
        Route::post('/person-labels', [AdminMeiboController::class, 'storePersonLabel'])->name('person-labels.store');
        Route::put('/person-labels/{label}', [AdminMeiboController::class, 'updatePersonLabel'])->whereNumber('label')->name('person-labels.update');
        Route::delete('/person-labels/{label}', [AdminMeiboController::class, 'destroyPersonLabel'])->whereNumber('label')->name('person-labels.destroy');
        // いまの絞り込みに合う人全員に付ける・外す（preview は人数だけ）
        Route::get('/person-labels/{label}/bulk-preview', [AdminMeiboController::class, 'bulkPreviewPersonLabel'])->whereNumber('label')->name('person-labels.bulk-preview');
        Route::post('/person-labels/{label}/bulk', [AdminMeiboController::class, 'bulkPersonLabel'])->whereNumber('label')->name('person-labels.bulk');
        Route::post('/persons/{person}/labels/{label}', [AdminMeiboController::class, 'attachPersonLabel'])->whereNumber('person')->whereNumber('label')->name('persons.labels.attach');
        Route::delete('/persons/{person}/labels/{label}', [AdminMeiboController::class, 'detachPersonLabel'])->whereNumber('person')->whereNumber('label')->name('persons.labels.detach');
        // ラベル PDF（選んだ人の id を POST。応答は PDF、件数は X-Label-Count）
        Route::post('/labels', [AdminMeiboController::class, 'labelsPdf'])->name('labels');
        // CSV（選んだ人の id と列・宛名・文字コードを POST。応答は CSV、件数は X-Export-Count）。preview は出力前の件数と CP932 に無い字の件数
        Route::post('/export/preview', [AdminMeiboController::class, 'exportPreview'])->name('export.preview');
        Route::post('/export', [AdminMeiboController::class, 'exportCsv'])->name('export');
        Route::get('/stats', [AdminMeiboController::class, 'stats'])->name('stats');
        Route::get('/map', [AdminMeiboController::class, 'map'])->name('map');
    });

    // メディアライブラリ
    Route::get('/media', [AdminMediaFileController::class, 'index'])->name('media.index');
    Route::post('/media', [AdminMediaFileController::class, 'store'])->name('media.store');
    Route::post('/media/upload-json', [AdminMediaFileController::class, 'storeJson'])->name('media.store-json');
    Route::get('/media/list-json', [AdminMediaFileController::class, 'listJson'])->name('media.list-json');
    // メディアタグ（階層）— {mediaFile} より前に定義
    Route::get('/media/tags', [AdminMediaTagController::class, 'index'])->name('media.tags.index');
    Route::post('/media/tags', [AdminMediaTagController::class, 'store'])->name('media.tags.store');
    Route::patch('/media/tags/{mediaTag}', [AdminMediaTagController::class, 'update'])->name('media.tags.update');
    Route::delete('/media/tags/{mediaTag}', [AdminMediaTagController::class, 'destroy'])->name('media.tags.destroy');
    Route::patch('/media/{mediaFile}', [AdminMediaFileController::class, 'update'])->name('media.update');
    Route::delete('/media/{mediaFile}', [AdminMediaFileController::class, 'destroy'])->name('media.destroy');
    Route::post('/media/import-existing', [AdminMediaFileController::class, 'importExisting'])->name('media.import-existing');
    Route::post('/media/bulk-delete', [AdminMediaFileController::class, 'bulkDestroy'])->name('media.bulk-delete');
    Route::post('/media/bulk-tag', [AdminMediaFileController::class, 'bulkTag'])->name('media.bulk-tag');

    // イベント画像管理
    Route::get('/events/{event}/images', [AdminEventImageController::class, 'index'])->name('events.images.index');
    Route::get('/events/{event}/images/create', [AdminEventImageController::class, 'create'])->name('events.images.create');
    Route::post('/events/{event}/images', [AdminEventImageController::class, 'store'])->name('events.images.store');
    Route::post('/events/{event}/images/from-library', [AdminEventImageController::class, 'storeFromLibrary'])->name('events.images.store-from-library');
    Route::delete('/images/{image}', [AdminEventImageController::class, 'destroy'])->name('images.destroy');
    Route::post('/events/{event}/images/bulk-destroy', [AdminEventImageController::class, 'destroyBulk'])->name('events.images.bulk-destroy');
    Route::post('/events/{event}/images/{image}/convert-webp', [AdminEventImageController::class, 'convertToWebp'])->name('events.images.convert-webp');
    Route::patch('/events/{event}/images/{image}/margin', [AdminEventImageController::class, 'updateMargin'])->name('events.images.margin');
    Route::post('/events/{event}/images/sort', [AdminEventImageController::class, 'updateSortOrder'])->name('events.images.sort');
    Route::post('/events/{event}/slideshow-positions', [AdminEventImageController::class, 'updateSlideshowPositions'])->name('events.slideshow-positions.update');
    Route::post('/events/{event}/cta-button-positions', [AdminEventImageController::class, 'updateCtaButtonPositions'])->name('events.cta-button-positions.update');

    // CTAデザイン設定
    Route::get('/events/{event}/cta-design', [AdminEventCtaDesignController::class, 'edit'])->name('events.cta-design.edit');
    Route::post('/events/{event}/cta-design', [AdminEventCtaDesignController::class, 'update'])->name('events.cta-design.update');

    // LP設定
    Route::get('/events/{event}/lp-settings', [AdminEventLpSettingsController::class, 'edit'])->name('events.lp-settings.edit');
    Route::post('/events/{event}/lp-settings', [AdminEventLpSettingsController::class, 'update'])->name('events.lp-settings.update');

    // スライドショー管理
    Route::get('/slideshows', [AdminSlideshowController::class, 'index'])->name('slideshows.index');
    Route::get('/slideshows/create', [AdminSlideshowController::class, 'create'])->name('slideshows.create');
    Route::post('/slideshows', [AdminSlideshowController::class, 'store'])->name('slideshows.store');
    Route::get('/slideshows/{slideshow}', [AdminSlideshowController::class, 'show'])->name('slideshows.show');
    Route::put('/slideshows/{slideshow}', [AdminSlideshowController::class, 'update'])->name('slideshows.update');
    Route::delete('/slideshows/{slideshow}', [AdminSlideshowController::class, 'destroy'])->name('slideshows.destroy');
    Route::post('/slideshows/{slideshow}/images', [AdminSlideshowController::class, 'storeImage'])->name('slideshows.images.store');
    Route::post('/slideshows/{slideshow}/images/from-library', [AdminSlideshowController::class, 'storeImageFromLibrary'])->name('slideshows.images.store-from-library');
    Route::post('/slideshows/{slideshow}/images/{image}/migrate-to-s3', [AdminSlideshowController::class, 'migrateSlideshowImageToS3'])->name('slideshows.images.migrate-to-s3');
    Route::post('/slideshows/{slideshow}/images/bulk-destroy', [AdminSlideshowController::class, 'destroyBulk'])->name('slideshows.images.bulk-destroy');
    Route::delete('/slideshow-images/{image}', [AdminSlideshowController::class, 'destroyImage'])->name('slideshow-images.destroy');
    Route::post('/slideshows/{slideshow}/images/sort', [AdminSlideshowController::class, 'updateImageSortOrder'])->name('slideshows.images.sort');

    // 予約管理
    Route::get('/events/{event}/reservations', [AdminReservationController::class, 'index'])->name('events.reservations.index');
    Route::post('/events/{event}/reservations/store-from-customer', [AdminReservationController::class, 'storeFromCustomer'])->name('events.reservations.store-from-customer');
    Route::get('/reservations/{reservation}', [AdminReservationController::class, 'show'])->name('reservations.show');
    Route::post('/reservations/{reservation}/line/link-token', [ReservationLineMessageController::class, 'issueLinkToken'])->name('reservations.line.link-token');
    Route::get('/reservations/{reservation}/line/contacts/{contact}/messages', [ReservationLineMessageController::class, 'contactMessages'])->name('reservations.line.contact-messages');
    Route::post('/reservations/{reservation}/line/contacts/{contact}/mark-read', [ReservationLineMessageController::class, 'markRead'])->name('reservations.line.mark-read');
    Route::post('/reservations/{reservation}/line/contacts/{contact}/send', [ReservationLineMessageController::class, 'send'])->name('reservations.line.send');
    Route::patch('/reservations/{reservation}/line/contacts/{contact}/label', [ReservationLineMessageController::class, 'updateContactLabel'])->name('reservations.line.contact-label');
    Route::delete('/reservations/{reservation}/line/contacts/{contact}', [ReservationLineMessageController::class, 'destroyContact'])->name('reservations.line.contact-destroy');
    Route::patch('/reservations/{reservation}/line/responsible-shop', [ReservationLineMessageController::class, 'updateResponsibleShop'])->name('reservations.line.responsible-shop');

    // 予約詳細「写真・アンケート」タブ（紐付け済み予約は顧客データを直接操作する）
    Route::post('/reservations/{reservation}/photos', [\App\Http\Controllers\Admin\ReservationPhotoController::class, 'store'])->name('reservations.photos.store');
    Route::post('/reservations/{reservation}/photos/from-media', [\App\Http\Controllers\Admin\ReservationPhotoController::class, 'storeFromMedia'])->name('reservations.photos.from-media');
    Route::delete('/reservations/{reservation}/photos/{photo}', [\App\Http\Controllers\Admin\ReservationPhotoController::class, 'destroy'])->name('reservations.photos.destroy');
    Route::get('/reservations/{reservation}/questionnaire/print', [\App\Http\Controllers\Admin\ReservationQuestionnaireController::class, 'print'])->name('reservations.questionnaire.print');
    Route::post('/reservations/{reservation}/questionnaire/scans', [\App\Http\Controllers\Admin\ReservationQuestionnaireController::class, 'storeScan'])->name('reservations.questionnaire.scans.store');
    Route::put('/reservations/{reservation}/questionnaire/placements', [\App\Http\Controllers\Admin\ReservationQuestionnaireController::class, 'updatePlacements'])->name('reservations.questionnaire.placements.update');
    Route::delete('/reservations/{reservation}/questionnaire/scans/{page}', [\App\Http\Controllers\Admin\ReservationQuestionnaireController::class, 'destroyScan'])->name('reservations.questionnaire.scans.destroy');
    Route::get('/reservations/{reservation}/edit', [AdminReservationController::class, 'edit'])->name('reservations.edit');
    Route::put('/reservations/{reservation}', [AdminReservationController::class, 'update'])->name('reservations.update');
    Route::delete('/reservations/{reservation}', [AdminReservationController::class, 'destroy'])->name('reservations.destroy');
    Route::delete('/reservations/{reservation}/force', [AdminReservationController::class, 'forceDestroy'])->name('reservations.force-destroy');
    Route::patch('/reservations/{reservation}/restore', [AdminReservationController::class, 'restore'])->name('reservations.restore');

    // 予約メモ管理
    Route::post('/reservations/{reservation}/notes', [AdminReservationController::class, 'storeNote'])->name('reservations.notes.store');
    Route::delete('/reservations/notes/{note}', [AdminReservationController::class, 'destroyNote'])->name('reservations.notes.destroy');

    // 予約ステータス管理
    Route::patch('/reservations/{reservation}/status', [AdminReservationController::class, 'updateStatus'])->name('reservations.status.update');
    Route::patch('/reservations/{reservation}/assignee', [AdminReservationController::class, 'updateAssignee'])->name('reservations.assignee.update');
    Route::patch('/reservations/{reservation}/entrance-ticket-send-status', [AdminReservationController::class, 'updateEntranceTicketSendStatus'])->name('reservations.entrance-ticket-send-status.update');

    // 予約スケジュール管理
    Route::post('/reservations/{reservation}/schedule', [AdminReservationController::class, 'addToSchedule'])->name('reservations.schedule.add');
    Route::delete('/reservations/{reservation}/schedule', [AdminReservationController::class, 'removeFromSchedule'])->name('reservations.schedule.remove');
    Route::post('/reservations/{reservation}/google-calendar/sync', [AdminReservationController::class, 'syncGoogleCalendar'])->name('reservations.google-calendar.sync');
    Route::patch('/reservations/{reservation}/customer', [AdminReservationController::class, 'linkCustomer'])->name('reservations.customer.link');
    Route::delete('/reservations/{reservation}/customer', [AdminReservationController::class, 'unlinkCustomer'])->name('reservations.customer.unlink');

    // 予約メール返信
    Route::post('/reservations/{reservation}/reply-email', [AdminReservationController::class, 'sendReplyEmail'])->name('reservations.reply-email');
    Route::get('/emails/attachments/{attachment}/download', [AdminReservationController::class, 'downloadEmailAttachment'])->name('emails.attachments.download');

    // 予約枠管理
    Route::get('/events/{event}/timeslots', [AdminTimeslotController::class, 'index'])->name('events.timeslots.index');
    Route::get('/events/{event}/timeslots/create', [AdminTimeslotController::class, 'create'])->name('events.timeslots.create');
    Route::post('/events/{event}/timeslots/bulk-update', [AdminTimeslotController::class, 'bulkUpdate'])->name('events.timeslots.bulk-update');
    Route::post('/events/{event}/timeslots', [AdminTimeslotController::class, 'store'])->name('events.timeslots.store');
    Route::get('/events/{event}/timeslots/bulk', [AdminTimeslotBulkController::class, 'create'])->name('events.timeslots.bulk');
    Route::post('/events/{event}/timeslots/bulk/preview', [AdminTimeslotBulkController::class, 'preview'])->name('events.timeslots.bulk.preview');
    Route::get('/events/{event}/timeslots/bulk/overlaps', [AdminTimeslotBulkController::class, 'overlaps'])->name('events.timeslots.bulk.overlaps');
    Route::post('/events/{event}/timeslots/bulk', [AdminTimeslotBulkController::class, 'store'])->name('events.timeslots.bulk.store');
    Route::get('/timeslots/{timeslot}/edit', [AdminTimeslotController::class, 'edit'])->name('timeslots.edit');
    Route::put('/timeslots/{timeslot}', [AdminTimeslotController::class, 'update'])->name('timeslots.update');
    Route::post('/timeslots/{timeslot}/adjust-capacity', [AdminTimeslotController::class, 'adjustCapacity'])->name('timeslots.adjust-capacity');
    Route::delete('/timeslots/{timeslot}', [AdminTimeslotController::class, 'destroy'])->name('timeslots.destroy');

    // 予約枠テンプレート管理
    Route::get('/timeslot-templates', [AdminTimeslotTemplateController::class, 'index'])->name('timeslot-templates.index');
    Route::get('/timeslot-templates/create', [AdminTimeslotTemplateController::class, 'create'])->name('timeslot-templates.create');
    Route::post('/timeslot-templates', [AdminTimeslotTemplateController::class, 'store'])->name('timeslot-templates.store');
    Route::get('/timeslot-templates/{timeslotTemplate}/edit', [AdminTimeslotTemplateController::class, 'edit'])->name('timeslot-templates.edit');
    Route::put('/timeslot-templates/{timeslotTemplate}', [AdminTimeslotTemplateController::class, 'update'])->name('timeslot-templates.update');
    Route::delete('/timeslot-templates/{timeslotTemplate}', [AdminTimeslotTemplateController::class, 'destroy'])->name('timeslot-templates.destroy');

    // 店舗管理（グループ・LINE・カレンダーの設定をふくむ）：「店舗の管理」の権限（権限機能 段階2）
    Route::middleware('can:shop.manage')->group(function () {
        Route::get('/shops', [AdminShopController::class, 'index'])->name('shops.index');
        Route::get('/shops/create', [AdminShopController::class, 'create'])->name('shops.create');
        Route::post('/shops', [AdminShopController::class, 'store'])->name('shops.store');
        Route::get('/shops/{shop}/edit', [AdminShopController::class, 'edit'])->name('shops.edit');
        Route::put('/shops/{shop}', [AdminShopController::class, 'update'])->name('shops.update');
        Route::delete('/shops/{shop}', [AdminShopController::class, 'destroy'])->name('shops.destroy');
    });

    // クレジット支払管理（閲覧は全スタッフ。登録・修正は can_edit_credit のみ）
    Route::get('/credits', [AdminCreditController::class, 'index'])->name('credits.index');
    Route::get('/credits/monthly', [AdminCreditController::class, 'monthly'])->name('credits.monthly');
    Route::get('/credits/monthly/csv', [AdminCreditController::class, 'monthlyCsv'])->name('credits.monthly.csv');
    Route::post('/credits/payments/receive', [AdminCreditController::class, 'receiveBulk'])->name('credits.payments.receive');
    Route::post('/credits/payments/paid', [AdminCreditController::class, 'markPaid'])->name('credits.payments.paid');
    // 入金の記録（一部入金・入金日・振込／窓口）と繰越メモ（支払予定日・メモ）
    Route::get('/credits/payments/{creditPayment}', [AdminCreditController::class, 'paymentDetail'])->name('credits.payments.show');
    Route::post('/credits/payments/{creditPayment}/receipts', [AdminCreditController::class, 'storeReceipt'])->name('credits.payments.receipts.store');
    Route::delete('/credits/receipts/{creditPaymentReceipt}', [AdminCreditController::class, 'destroyReceipt'])->name('credits.receipts.destroy');
    Route::put('/credits/payments/{creditPayment}/promise', [AdminCreditController::class, 'savePromise'])->name('credits.payments.promise');
    Route::get('/credits/create', [AdminCreditController::class, 'create'])->name('credits.create');
    Route::post('/credits', [AdminCreditController::class, 'store'])->name('credits.store');
    Route::get('/credits/{creditContract}/edit', [AdminCreditController::class, 'edit'])->name('credits.edit');
    Route::put('/credits/{creditContract}', [AdminCreditController::class, 'update'])->name('credits.update');
    Route::post('/credits/{creditContract}/regenerate', [AdminCreditController::class, 'regenerate'])->name('credits.regenerate');
    Route::get('/customers/{customer}/credits', [AdminCreditController::class, 'forCustomer'])->name('customers.credits');
    Route::get('/customers/{customer}/credits/simulate', [AdminCreditController::class, 'simulate'])->name('customers.credits.simulate');

    // 顧客管理
    Route::get('/customers', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('/customers/search', [AdminCustomerController::class, 'search'])->name('customers.search');
    // 顧客 CSV：「顧客・予約の出力」の権限（権限機能 段階2）
    Route::get('/customers/export', [CustomerExportController::class, 'csv'])->middleware('can:customer.export')->name('customers.export');
    Route::get('/customers/filters/seijin-options', [AdminCustomerController::class, 'seijinFilterOptions'])->name('customers.filters.seijin-options');
    Route::post('/customers', [AdminCustomerController::class, 'store'])->name('customers.store');
    Route::post('/customers/{customer}/notes', [AdminCustomerController::class, 'storeNote'])->name('customers.notes.store');
    Route::delete('/customers/notes/{note}', [AdminCustomerController::class, 'destroyNote'])->name('customers.notes.destroy');
    Route::get('/customers/{customer}', [AdminCustomerController::class, 'show'])->name('customers.show');
    Route::get('/customers/{customer}/additional-info', [AdminCustomerController::class, 'additionalInfoForm'])->name('customers.additional-info');
    Route::put('/customers/{customer}/additional-info', [AdminCustomerController::class, 'storeAdditionalInfo'])->name('customers.additional-info.store');
    Route::get('/customers/{customer}/additional-info/thanks', [AdminCustomerController::class, 'additionalInfoThanks'])->name('customers.additional-info.thanks');
    Route::put('/customers/{customer}', [AdminCustomerController::class, 'update'])->name('customers.update');
    Route::patch('/customers/{customer}/responsible-shop', [AdminCustomerController::class, 'updateResponsibleShop'])->name('customers.update-responsible-shop');
    Route::post('/customers/{customer}/contracts', [AdminCustomerController::class, 'storeContract'])->name('customers.contracts.store');
    Route::patch('/customers/{customer}/referred-by', [AdminCustomerController::class, 'updateReferredBy'])->name('customers.referred-by.update');
    Route::put('/customers/{customer}/contracts/{contract}', [AdminCustomerController::class, 'updateContract'])->name('customers.contracts.update');
    Route::delete('/customers/{customer}/contracts/{contract}', [AdminCustomerController::class, 'destroyContract'])->name('customers.contracts.destroy');
    Route::post('/customers/{customer}/photo-slots', [AdminCustomerController::class, 'storePhotoSlot'])->name('customers.photo-slots.store');
    Route::put('/customers/{customer}/photo-slots/{photoSlot}', [AdminCustomerController::class, 'updatePhotoSlot'])->name('customers.photo-slots.update');
    Route::delete('/customers/{customer}/photo-slots/{photoSlot}', [AdminCustomerController::class, 'releasePhotoSlot'])->name('customers.photo-slots.release');
    Route::post('/customers/{customer}/photos', [AdminCustomerController::class, 'storeCustomerPhoto'])->name('customers.photos.store');
    Route::get('/customers-media-library', [AdminCustomerController::class, 'mediaLibraryImages'])->name('customers.media-library');
    Route::post('/customers/{customer}/photos/from-media', [AdminCustomerController::class, 'storeCustomerPhotoFromMedia'])->name('customers.photos.from-media');
    Route::post('/customers/{customer}/photos/{photo}/migrate-to-s3', [AdminCustomerController::class, 'migrateCustomerPhotoToS3'])->name('customers.photos.migrate-to-s3');
    Route::delete('/customers/{customer}/photos/{photo}', [AdminCustomerController::class, 'destroyCustomerPhoto'])->name('customers.photos.destroy');
    Route::get('/customers/{customer}/questionnaire/print', [AdminCustomerQuestionnaireController::class, 'print'])->name('customers.questionnaire.print');
    Route::post('/customers/{customer}/questionnaire/scans', [AdminCustomerQuestionnaireController::class, 'storeScan'])->name('customers.questionnaire.scans.store');
    Route::put('/customers/{customer}/questionnaire/placements', [AdminCustomerQuestionnaireController::class, 'updatePlacements'])->name('customers.questionnaire.placements.update');
    Route::delete('/customers/{customer}/questionnaire/scans/{page}', [AdminCustomerQuestionnaireController::class, 'destroyScan'])->name('customers.questionnaire.scans.destroy');
    Route::post('/customers/{customer}/tags', [AdminCustomerController::class, 'attachTag'])->name('customers.attach-tag');
    Route::delete('/customers/{customer}/tags/{customerTag}', [AdminCustomerController::class, 'detachTag'])->name('customers.detach-tag');
    Route::get('/customers/{customer}/constraints/sign', [AdminCustomerController::class, 'constraintSignForm'])->name('customers.constraints.sign');
    Route::post('/customers/{customer}/constraints', [AdminCustomerController::class, 'storeCustomerConstraint'])->name('customers.constraints.store');
    Route::put('/customers/{customer}/constraints/{customerConstraint}', [AdminCustomerController::class, 'updateCustomerConstraint'])->name('customers.constraints.update');
    Route::delete('/customers/{customer}/constraints/{customerConstraint}', [AdminCustomerController::class, 'destroyCustomerConstraint'])->name('customers.constraints.destroy');
    Route::delete('/customers/{customer}', [AdminCustomerController::class, 'destroy'])->name('customers.destroy');

    Route::post('/customers/{customer}/line/link-token', [CustomerLineMessageController::class, 'issueLinkToken'])->name('customers.line.link-token');
    Route::get('/customers/{customer}/line/contacts/{contact}/messages', [CustomerLineMessageController::class, 'contactMessages'])->name('customers.line.contact-messages');
    Route::post('/customers/{customer}/line/contacts/{contact}/mark-read', [CustomerLineMessageController::class, 'markRead'])->name('customers.line.mark-read');
    Route::post('/customers/{customer}/line/contacts/{contact}/send', [CustomerLineMessageController::class, 'send'])->name('customers.line.send');
    Route::patch('/customers/{customer}/line/contacts/{contact}/label', [CustomerLineMessageController::class, 'updateContactLabel'])->name('customers.line.contact-label');
    Route::delete('/customers/{customer}/line/contacts/{contact}', [CustomerLineMessageController::class, 'destroyContact'])->name('customers.line.contact-destroy');

    Route::get('/mail-previews/reservation-confirmation', ReservationConfirmationMailPreviewController::class)
        ->name('mail-previews.reservation-confirmation');

    Route::get('/line-unknown-inbox', [LineUnknownInboxController::class, 'index'])->name('line-unknown-inbox.index');
    Route::get('/line-unknown-inbox/show', [LineUnknownInboxController::class, 'showGroup'])->name('line-unknown-inbox.show');
    Route::post('/line-unknown-inbox/link', [LineUnknownInboxController::class, 'linkToCustomer'])->name('line-unknown-inbox.link');

    // LINE 連携一覧（顧客紐付け / 予約紐付けを横断的に表示・解除）
    Route::get('/line-contacts', [\App\Http\Controllers\Admin\LineContactListController::class, 'index'])->name('line-contacts.index');
    Route::delete('/line-contacts/{contact}', [\App\Http\Controllers\Admin\LineContactListController::class, 'destroy'])->name('line-contacts.destroy');

    // LINE広告（キャンペーン一斉配信）：「LINE 一斉配信」の権限（権限機能 段階2。宛先検索などの Ajax もふくむ）
    Route::prefix('line-broadcasts')->name('line-broadcasts.')->middleware('can:line.broadcast')->group(function () {
        $controller = \App\Http\Controllers\Admin\LineBroadcastController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/create', [$controller, 'create'])->name('create');
        Route::post('/', [$controller, 'store'])->name('store');
        Route::get('/contact-search', [$controller, 'contactSearch'])->name('contact-search');
        Route::get('/{broadcast}', [$controller, 'show'])->name('show');
        Route::get('/{broadcast}/edit', [$controller, 'edit'])->name('edit');
        Route::put('/{broadcast}', [$controller, 'update'])->name('update');
        Route::delete('/{broadcast}', [$controller, 'destroy'])->name('destroy');
        Route::post('/{broadcast}/duplicate', [$controller, 'duplicate'])->name('duplicate');
        Route::post('/{broadcast}/test-send', [$controller, 'testSend'])->name('test-send');
        Route::get('/{broadcast}/recipients', [$controller, 'selectRecipients'])->name('recipients');
        Route::get('/{broadcast}/search/customers', [$controller, 'searchCustomers'])->name('search.customers');
        Route::get('/{broadcast}/search/reservations', [$controller, 'searchReservations'])->name('search.reservations');
        Route::get('/{broadcast}/select-all/customers', [$controller, 'selectAllCustomers'])->name('select-all.customers');
        Route::get('/{broadcast}/select-all/reservations', [$controller, 'selectAllReservations'])->name('select-all.reservations');
        Route::post('/{broadcast}/send', [$controller, 'send'])->name('send');
    });

    // 制約テンプレート管理
    Route::get('/constraint-templates', [AdminConstraintTemplateController::class, 'index'])->name('constraint-templates.index');
    Route::get('/constraint-templates/create', [AdminConstraintTemplateController::class, 'create'])->name('constraint-templates.create');
    Route::post('/constraint-templates', [AdminConstraintTemplateController::class, 'store'])->name('constraint-templates.store');
    Route::match(['get', 'post'], '/constraint-templates/preview', [AdminConstraintTemplateController::class, 'preview'])->name('constraint-templates.preview');
    Route::get('/constraint-templates/{constraintTemplate}/edit', [AdminConstraintTemplateController::class, 'edit'])->name('constraint-templates.edit');
    Route::put('/constraint-templates/{constraintTemplate}', [AdminConstraintTemplateController::class, 'update'])->name('constraint-templates.update');
    Route::delete('/constraint-templates/{constraintTemplate}', [AdminConstraintTemplateController::class, 'destroy'])->name('constraint-templates.destroy');

    // 顧客タグ管理
    Route::get('/customer-tags', [AdminCustomerTagController::class, 'index'])->name('customer-tags.index');
    Route::get('/customer-tags/create', [AdminCustomerTagController::class, 'create'])->name('customer-tags.create');
    Route::post('/customer-tags', [AdminCustomerTagController::class, 'store'])->name('customer-tags.store');
    Route::get('/customer-tags/{customerTag}', [AdminCustomerTagController::class, 'show'])->name('customer-tags.show');
    Route::get('/customer-tags/{customerTag}/edit', [AdminCustomerTagController::class, 'edit'])->name('customer-tags.edit');
    Route::put('/customer-tags/{customerTag}', [AdminCustomerTagController::class, 'update'])->name('customer-tags.update');
    Route::delete('/customer-tags/{customerTag}', [AdminCustomerTagController::class, 'destroy'])->name('customer-tags.destroy');

    // スタッフ管理
    Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::get('/users/permissions', [AdminUserController::class, 'permissions'])->name('users.permissions');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [AdminUserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    // 権限のテンプレート（システム管理者だけ。コントローラで確認）
    Route::get('/permission-templates', [AdminPermissionTemplateController::class, 'index'])->name('permission-templates.index');
    Route::get('/permission-templates/create', [AdminPermissionTemplateController::class, 'create'])->name('permission-templates.create');
    Route::post('/permission-templates', [AdminPermissionTemplateController::class, 'store'])->name('permission-templates.store');
    Route::get('/permission-templates/{permissionTemplate}/edit', [AdminPermissionTemplateController::class, 'edit'])->name('permission-templates.edit');
    Route::put('/permission-templates/{permissionTemplate}', [AdminPermissionTemplateController::class, 'update'])->name('permission-templates.update');
    Route::delete('/permission-templates/{permissionTemplate}', [AdminPermissionTemplateController::class, 'destroy'])->name('permission-templates.destroy');
    Route::post('/permission-templates/{permissionTemplate}/reapply', [AdminPermissionTemplateController::class, 'reapply'])->name('permission-templates.reapply');

    // ログ管理（閲覧・IP ブロック解除）：「操作ログ」の権限（権限機能 段階2）
    Route::middleware('can:log.view')->group(function () {
        Route::get('/activity-logs', [AdminActivityLogController::class, 'index'])->name('activity-logs.index');
        Route::get('/activity-logs/{activityLog}', [AdminActivityLogController::class, 'show'])->name('activity-logs.show');
        Route::delete('/activity-logs/unblock/{ipAddress}', [AdminActivityLogController::class, 'unblockIp'])
            ->where('ipAddress', '.*')
            ->name('activity-logs.unblock');
    });

    // 会場管理
    Route::get('/venues', [AdminVenueController::class, 'index'])->name('venues.index');
    Route::get('/venues/create', [AdminVenueController::class, 'create'])->name('venues.create');
    Route::post('/venues', [AdminVenueController::class, 'store'])->name('venues.store');
    Route::get('/venues/{venue}', [AdminVenueController::class, 'show'])->name('venues.show');
    Route::get('/venues/{venue}/edit', [AdminVenueController::class, 'edit'])->name('venues.edit');
    Route::put('/venues/{venue}', [AdminVenueController::class, 'update'])->name('venues.update');
    Route::post('/venues/{venue}/migrate-image-to-s3', [AdminVenueController::class, 'migrateVenueImageToS3'])->name('venues.migrate-image-to-s3');
    Route::delete('/venues/{venue}', [AdminVenueController::class, 'destroy'])->name('venues.destroy');

    // GTMタグ管理（マスタ）
    Route::get('/gtm-tags', [AdminGtmTagController::class, 'index'])->name('gtm-tags.index');
    Route::post('/gtm-tags', [AdminGtmTagController::class, 'store'])->name('gtm-tags.store');
    Route::put('/gtm-tags/{gtmTag}', [AdminGtmTagController::class, 'update'])->name('gtm-tags.update');
    Route::delete('/gtm-tags/{gtmTag}', [AdminGtmTagController::class, 'destroy'])->name('gtm-tags.destroy');

    // 会場管理（イベント単位）
    Route::post('/events/{event}/venues', [AdminVenueController::class, 'storeForEvent'])->name('events.venues.store');
    Route::delete('/events/{event}/venues/{venue}', [AdminVenueController::class, 'destroyFromEvent'])->name('events.venues.destroy');

    // スケジュール管理
    Route::get('/schedules', [AdminScheduleController::class, 'show'])->name('schedules.show');
    Route::get('/api/schedules', [AdminScheduleController::class, 'index'])->name('schedules.index');
    Route::get('/api/schedules/shop-users', [AdminScheduleController::class, 'getShopUsers'])->name('schedules.shop-users');
    Route::post('/api/schedules', [AdminScheduleController::class, 'store'])->name('schedules.store');
    Route::put('/api/schedules/{schedule}', [AdminScheduleController::class, 'update'])->name('schedules.update');
    Route::patch('/api/schedules/{schedule}/expense-category', [AdminScheduleController::class, 'updateExpenseCategory'])->name('schedules.update-expense-category');
    Route::post('/api/schedules/predict-expense-category', [AdminScheduleController::class, 'predictExpenseCategory'])->name('schedules.predict-expense-category');
    Route::delete('/api/schedules/{schedule}', [AdminScheduleController::class, 'destroy'])->name('schedules.destroy');

    // 勤怠管理（管理者・勤怠管理者）
    Route::get('/attendance', [AdminAttendanceController::class, 'index'])->name('attendance.index');
    Route::get('/attendance/export-csv', [AdminAttendanceController::class, 'exportCsv'])->name('attendance.export-csv');
    // 月次集計CSV（1スタッフ=1行の集計）
    Route::get('/attendance/export-summary-csv', [AdminAttendanceController::class, 'exportSummaryCsv'])->name('attendance.export-summary-csv');

    // 休暇登録（有給/特別休暇/欠勤）— {record} ワイルドカードより前に定義
    Route::post('/attendance/leaves', [AdminAttendanceLeaveController::class, 'store'])->name('attendance.leaves.store');
    Route::delete('/attendance/leaves/{leave}', [AdminAttendanceLeaveController::class, 'destroy'])->name('attendance.leaves.destroy');

    // 勤怠管理者のみ（{record} より前に定義 — さもないと company-calendar が attendance/{record} に吸われ POST が 405 になる）
    Route::get('/attendance/company-calendar', [AdminCompanyCalendarController::class, 'index'])->name('attendance.company-calendar.index');
    Route::post('/attendance/company-calendar', [AdminCompanyCalendarController::class, 'update'])->name('attendance.company-calendar.update');
    Route::get('/attendance/payroll-settings', [AdminAttendancePayrollSettingController::class, 'edit'])->name('attendance.payroll-settings.edit');
    Route::put('/attendance/payroll-settings', [AdminAttendancePayrollSettingController::class, 'update'])->name('attendance.payroll-settings.update');
    Route::get('/attendance/payroll-simulator', [AdminAttendancePayrollSimulatorController::class, 'index'])->name('attendance.payroll-simulator.index');
    Route::post('/attendance/payroll-simulator', [AdminAttendancePayrollSimulatorController::class, 'simulate'])->name('attendance.payroll-simulator.simulate');

    Route::put('/attendance/{record}', [AdminAttendanceController::class, 'update'])->name('attendance.update');
    Route::post('/attendance/{record}/approve', [AdminAttendanceController::class, 'approve'])->name('attendance.approve');

    Route::get('/work-attributes', [AdminWorkAttributeController::class, 'index'])->name('work-attributes.index');
    Route::get('/work-attributes/create', [AdminWorkAttributeController::class, 'create'])->name('work-attributes.create');
    Route::post('/work-attributes', [AdminWorkAttributeController::class, 'store'])->name('work-attributes.store');
    Route::get('/work-attributes/{workAttribute}/edit', [AdminWorkAttributeController::class, 'edit'])->name('work-attributes.edit');
    Route::put('/work-attributes/{workAttribute}', [AdminWorkAttributeController::class, 'update'])->name('work-attributes.update');
    Route::delete('/work-attributes/{workAttribute}', [AdminWorkAttributeController::class, 'destroy'])->name('work-attributes.destroy');

    // LINE友達紹介機能（管理）
    Route::prefix('referral')->name('referral.')->group(function () {
        Route::get('/stage-settings', [AdminStageSettingController::class, 'index'])->name('stage-settings.index');
        Route::put('/stage-settings', [AdminStageSettingController::class, 'update'])->name('stage-settings.update');
        Route::get('/list', [AdminReferralController::class, 'index'])->name('list');
        Route::post('/{referral}/mature', [AdminReferralController::class, 'mature'])->name('mature');
    });
    Route::post('/customers/{customer}/gift-cards', [AdminGiftCardController::class, 'issue'])->name('customers.gift-cards.issue');
    Route::post('/gift-cards/{giftCard}/cancel', [AdminGiftCardController::class, 'cancel'])->name('gift-cards.cancel');
    Route::post('/customers/{customer}/point-purchase', [AdminPointOperationController::class, 'purchase'])->name('customers.point-purchase');
    Route::post('/customers/{customer}/point-transfers', [AdminPointOperationController::class, 'transfer'])->name('customers.point-transfers');

    // 任意配布クーポン
    Route::get('/coupons', [AdminCouponController::class, 'index'])->name('coupons.index');
    Route::post('/coupons', [AdminCouponController::class, 'store'])->name('coupons.store');
    Route::put('/coupons/{coupon}', [AdminCouponController::class, 'update'])->name('coupons.update');
    Route::delete('/coupons/{coupon}', [AdminCouponController::class, 'destroy'])->name('coupons.destroy');
    Route::post('/customers/{customer}/coupons', [AdminCustomerCouponController::class, 'distribute'])->name('customers.coupons.distribute');
    Route::post('/customer-coupons/{customerCoupon}/use', [AdminCustomerCouponController::class, 'markUsed'])->name('customer-coupons.use');

    // 資料管理
    Route::post('/documents', [AdminEventController::class, 'storeDocument'])->name('documents.store');
    Route::put('/documents/{document}', [AdminEventController::class, 'updateDocument'])->name('documents.update');
    Route::delete('/documents/{document}', [AdminEventController::class, 'destroyDocument'])->name('documents.destroy');
    Route::get('/api/documents', [AdminEventController::class, 'getDocuments'])->name('documents.index');
    Route::put('/documents/{document}/image-order', [AdminEventController::class, 'updateDocumentImageOrder'])->name('documents.image-order');
});

Route::post('/webhook/line/messaging', [LineMessagingWebhookController::class, 'handle'])->name('webhook.line.messaging');
Route::post('/webhook/line', [LineWebhookController::class, 'handle']);

// トークンはクエリではなくパスに載せる（liff.line.me 経由だと ?link_token が落ちる環境があるため）
Route::get('/line/liff/link/{token}', [LineLiffController::class, 'showLink'])
    ->where('token', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}')
    ->name('line.liff.link');
Route::get('/line/liff/link', [LineLiffController::class, 'showLink'])->name('line.liff.link.legacy');
Route::post('/line/liff/complete', [LineLiffController::class, 'complete'])->name('line.liff.complete');
Route::get('/line/liff/resume', [LineLiffController::class, 'liffLoginResume'])->name('line.liff.resume');

// あいさつメッセージ経由のセルフ紐付けフロー（link token 不要）
Route::get('/line/liff/welcome', [\App\Http\Controllers\LineWelcomeLinkController::class, 'show'])->name('line.liff.welcome');
Route::post('/line/liff/welcome/match', [\App\Http\Controllers\LineWelcomeLinkController::class, 'match'])->name('line.liff.welcome.match');

// 友達紹介系LIFFの統一エントリ（エンドポイント=/line/liff）。?ref= / ?screen= で画面振り分け。
Route::get('/line/liff', [\App\Http\Controllers\LineLiffEntryController::class, 'entry'])->name('line.liff.entry');

// 友達紹介LIFF（紹介URL紐付け）
Route::get('/line/liff/referral', [\App\Http\Controllers\LineReferralLiffController::class, 'show'])->name('line.liff.referral');
Route::post('/line/liff/referral/me', [\App\Http\Controllers\LineReferralLiffController::class, 'me'])->name('line.liff.referral.me');
Route::post('/line/liff/referral/check', [\App\Http\Controllers\LineReferralLiffController::class, 'check'])->name('line.liff.referral.check');
Route::post('/line/liff/referral/link', [\App\Http\Controllers\LineReferralLiffController::class, 'link'])->name('line.liff.referral.link');

// マイステージ / マイポイント / 顧客詳細 LIFF（表示専用）
Route::get('/line/liff/my-stage', [\App\Http\Controllers\LineMyPageLiffController::class, 'showMyStage'])->name('line.liff.my-stage');
Route::get('/line/liff/my-points', [\App\Http\Controllers\LineMyPageLiffController::class, 'showMyPoints'])->name('line.liff.my-points');
Route::get('/line/liff/mypage', [\App\Http\Controllers\LineMyPageLiffController::class, 'showMyPage'])->name('line.liff.mypage');
Route::post('/line/liff/my-points/data', [\App\Http\Controllers\LineMyPageLiffController::class, 'points'])->name('line.liff.my-points.data');
Route::post('/line/liff/mypage/data', [\App\Http\Controllers\LineMyPageLiffController::class, 'mypage'])->name('line.liff.mypage.data');
Route::post('/line/liff/unlink', [\App\Http\Controllers\LineMyPageLiffController::class, 'unlink'])->name('line.liff.unlink');

// SES受信メール　API
Route::post('/inbound-mail', [SesInboundMailController::class, 'handle']);

require __DIR__.'/auth.php';
