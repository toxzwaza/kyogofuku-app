<?php

namespace App\Support\Permissions;

/**
 * 権限の一覧（正本）。
 *
 * 権限そのものは画面から足し引きしない。足すときはここに1行足し、
 * マイグレーションで PermissionCatalog::sync() を呼んで permissions 表に登録する。
 * key は英小文字とドットだけ（例 staff.manage）。
 */
enum Permission: string
{
    // 管理
    case StaffManage = 'staff.manage';
    case GroupViewAll = 'group.viewall';
    case LogView = 'log.view';
    case ShopManage = 'shop.manage';
    case MasterManage = 'master.manage';

    // 勤怠
    case AttendanceApprove = 'attendance.approve';
    case AttendanceManage = 'attendance.manage';
    case AttendanceSettings = 'attendance.settings';
    case DeviceManage = 'device.manage';

    // お金
    case CreditEdit = 'credit.edit';
    case CreditExport = 'credit.export';
    case PointManage = 'point.manage';

    // 顧客
    case Meibo = 'meibo.use';
    case CustomerDelete = 'customer.delete';
    case CustomerExport = 'customer.export';
    case LineBroadcast = 'line.broadcast';

    // 前撮り
    case PhotoManage = 'photo.manage';
    case SeijinManage = 'seijin.manage';

    // イベント
    case EventManage = 'event.manage';

    // 教育
    case TrainingEdit = 'training.edit';
    case TrainingProgress = 'training.progress';
    case ManualAdmin = 'manual.admin';

    /** まとまり（画面の見出し）の並び */
    public const GROUPS = ['管理', '勤怠', 'お金', '顧客', '前撮り', 'イベント', '教育'];

    /** 画面に出す名前 */
    public function label(): string
    {
        return match ($this) {
            self::StaffManage => 'スタッフ・権限の管理',
            self::GroupViewAll => '全店舗グループを見る',
            self::LogView => '操作ログ',
            self::ShopManage => '店舗の管理',
            self::MasterManage => 'マスタの管理',
            self::AttendanceApprove => '勤怠の承認（自店）',
            self::AttendanceManage => '勤怠の管理（全店）',
            self::AttendanceSettings => '勤怠の設定',
            self::DeviceManage => '端末の管理',
            self::CreditEdit => 'クレジットの入力',
            self::CreditExport => 'クレジットの出力',
            self::PointManage => 'ポイント・クーポンの管理',
            self::Meibo => '名簿',
            self::CustomerDelete => '顧客の削除',
            self::CustomerExport => '顧客・予約の出力',
            self::LineBroadcast => 'LINE 一斉配信',
            self::PhotoManage => '前撮りの管理',
            self::SeijinManage => '成人式お支度の管理',
            self::EventManage => 'イベント・LP の管理',
            self::TrainingEdit => '研修の編集',
            self::TrainingProgress => '受講状況の閲覧',
            self::ManualAdmin => '管理者向けマニュアル',
        };
    }

    /** 画面に出す説明（何ができるか） */
    public function description(): string
    {
        return match ($this) {
            self::StaffManage => 'スタッフの登録・変更・削除と、権限のひも付け。この権限を持つ人（システム管理者）は、ほかの権限もすべて持つ扱いになります。',
            self::GroupViewAll => '岡山・福井など、店舗グループをまたいで店舗・顧客を見られます。',
            self::LogView => '操作ログの閲覧。',
            self::ShopManage => '店舗の登録・変更・削除。',
            self::MasterManage => '開催会場・顧客タグ・制約テンプレート・GTMタグなどのマスタ。',
            self::AttendanceApprove => '自分の所属店舗の勤怠の確認・承認・休暇の登録。',
            self::AttendanceManage => '全店舗の勤怠の確認・承認・CSV 出力。',
            self::AttendanceSettings => '勤務属性・会社カレンダー・給与の設定・給与シミュレーター。',
            self::DeviceManage => '登録端末の解除・店舗の端末パスワード。',
            self::CreditEdit => 'クレジットの登録・修正・入金・支払済チェック（閲覧は全員できます）。',
            self::CreditExport => 'クレジットの支払 CSV の出力。（段階2以降で使います）',
            self::PointManage => 'ポイント設定・クーポン・商品券など。',
            self::Meibo => '成人式 DM 名簿の閲覧・CSV・ラベル印刷。',
            self::CustomerDelete => '顧客・予約の削除。（段階2以降で使います）',
            self::CustomerExport => '顧客 CSV・予約者 CSV の出力。',
            self::LineBroadcast => 'お客さまへの LINE 一斉配信。',
            self::PhotoManage => 'スタジオのマスタ、前撮り枠のまとめ作成・追加・定員・削除。（段階2以降で使います）',
            self::SeijinManage => 'お支度場所のマスタ、お支度枠の作成・追加・定員・削除。（段階2以降で使います）',
            self::EventManage => 'イベントの作成・公開・LP の設定。（段階2以降で使います）',
            self::TrainingEdit => '研修の内容の編集。（段階2以降で使います）',
            self::TrainingProgress => 'スタッフの受講状況の閲覧。（段階2以降で使います）',
            self::ManualAdmin => '管理者向けのマニュアル。',
        };
    }

    /** まとまり */
    public function group(): string
    {
        return match ($this) {
            self::StaffManage, self::GroupViewAll, self::LogView, self::ShopManage, self::MasterManage => '管理',
            self::AttendanceApprove, self::AttendanceManage, self::AttendanceSettings, self::DeviceManage => '勤怠',
            self::CreditEdit, self::CreditExport, self::PointManage => 'お金',
            self::Meibo, self::CustomerDelete, self::CustomerExport, self::LineBroadcast => '顧客',
            self::PhotoManage, self::SeijinManage => '前撮り',
            self::EventManage => 'イベント',
            self::TrainingEdit, self::TrainingProgress, self::ManualAdmin => '教育',
        };
    }

    /** 並び順（この enum に書いた順） */
    public function sortOrder(): int
    {
        return (array_search($this, self::cases(), true) + 1) * 10;
    }

    /** @return string[] 全権限の key */
    public static function keys(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
