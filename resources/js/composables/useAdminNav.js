import {
    LayoutDashboard, Calendar, ListChecks, CalendarCheck,
    Users, UserCog, ShieldCheck, MessageCircle, HelpCircle, Tag, Lock,
    Ticket, MapPin, Images, Film, Download,
    Camera, Building2,
    Store, Settings,
    Clock, History, CheckCircle2, Briefcase, DollarSign, Calculator, AlarmClock,
    FileText, Sparkles, BookOpen, LifeBuoy, MonitorSmartphone, Gift, Megaphone, BarChart3,
    CreditCard, CalendarRange, NotebookPen, PenLine,
    BookUser,
} from 'lucide-vue-next';

/**
 * 管理画面のサイドバーナビ定義。
 *   group : セクション見出し
 *   items : 子リンク（label, route, icon, activePatterns, permission）
 *
 * activePatterns に該当する現在ルートがあるとアクティブ表示になる。
 * permission に文字列を指定すると、その条件を満たすときだけ表示される（判定は canSeeNav）。
 *  - ドットを含む文字（例 'staff.manage'）＝権限の key。page.props.auth.user.permissions に入っていれば表示
 *    （権限の一覧は app/Support/Permissions/Permission.php。システム管理者は全部持っている扱い）
 *  - ドットを含まない文字（例 'isManager'）＝今までどおり page.props.auth.user[permission] が真なら表示
 *
 * 権限ポリシー：
 *  - permission 未指定＝全ユーザー（一般含む）に公開。
 *  - 'isManager'          … 店舗管理者以上（＝一般には非表示）。
 *  - 'canManageAttendance'… 店舗管理者以上（勤怠の承認・管理）。
 *  - 'isAttendanceManager'… 勤怠管理者以上。
 *  - 'isSystemAdmin'      … システム管理者のみ。
 *  - 'meibo.use' など      … その権限を持つ人（段階1で、今の役割から同じ人に付くよう移し替え済み）。
 * グループに permission を付けると、そのグループ全体が条件付きになる（名簿など）。
 * 一般ユーザーに公開するのは permission 未指定の項目のみ。
 */
export function useAdminNav() {
    return [
        {
            group: 'ホーム',
            items: [
                { label: 'オーバービュー', route: 'admin.overview',  icon: LayoutDashboard, activePatterns: ['admin.overview'] },
            ],
        },
        {
            group: '顧客',
            items: [
                { label: '顧客一覧',       route: 'admin.customers.index',           icon: Users,         activePatterns: ['admin.customers.*'] },
                { label: 'LINE連携',       route: 'admin.line-contacts.index',       icon: MessageCircle, activePatterns: ['admin.line-contacts.*'] },
                { label: 'LINE広告',       route: 'admin.line-broadcasts.index',     icon: Megaphone,     activePatterns: ['admin.line-broadcasts.*'], permission: 'line.broadcast' },
                { label: '不明メッセージ', route: 'admin.line-unknown-inbox.index',  icon: HelpCircle,    activePatterns: ['admin.line-unknown-inbox.*'], permission: 'isManager' },
                { label: '顧客タグ',       route: 'admin.customer-tags.index',       icon: Tag,           activePatterns: ['admin.customer-tags.*'], permission: 'master.manage' },
                { label: '制約テンプレート', route: 'admin.constraint-templates.index', icon: Lock,        activePatterns: ['admin.constraint-templates.*'], permission: 'master.manage' },
            ],
        },
        {
            group: 'クレジット',
            items: [
                { label: 'クレジット一覧', route: 'admin.credits.index',   icon: CreditCard,    activePatterns: ['admin.credits.index', 'admin.credits.create', 'admin.credits.edit'] },
                { label: '今月の支払確認', route: 'admin.credits.monthly', icon: CalendarRange, activePatterns: ['admin.credits.monthly'] },
            ],
        },
        {
            group: 'イベント・予約',
            items: [
                { label: 'イベント一覧',       route: 'admin.events.index',                    icon: Ticket,        activePatterns: ['admin.events.*'] },
                { label: 'イベント予約者一覧', route: 'admin.event-reservations.index',         icon: CalendarCheck, activePatterns: ['admin.event-reservations.*'] },
                { label: '予約者出力',         route: 'admin.events.reservations-export.index', icon: Download,      activePatterns: ['admin.events.reservations-export.*'], permission: 'customer.export' },
                { label: '開催会場',           route: 'admin.venues.index',                    icon: MapPin,        activePatterns: ['admin.venues.*'], permission: 'master.manage' },
                { label: 'GTMタグ',            route: 'admin.gtm-tags.index',                  icon: BarChart3,     activePatterns: ['admin.gtm-tags.*'], permission: 'master.manage' },
                { label: 'スライドショー',     route: 'admin.slideshows.index',                icon: Film,          activePatterns: ['admin.slideshows.*'], permission: 'isManager' },
                { label: 'メディアライブラリ', route: 'admin.media.index',                     icon: Images,        activePatterns: ['admin.media.*'], permission: 'isManager' },
            ],
        },
        {
            group: '前撮り',
            items: [
                { label: '前撮り枠',   route: 'admin.photo-slots.index',   icon: Camera,     activePatterns: ['admin.photo-slots.*'] },
                { label: 'スタジオ',   route: 'admin.photo-studios.index', icon: Building2,  activePatterns: ['admin.photo-studios.*'], permission: 'isManager' },
            ],
        },
        {
            group: '成人式',
            items: [
                { label: 'お支度枠',   route: 'admin.seijin-prep-slots.index',  icon: Sparkles, activePatterns: ['admin.seijin-prep-slots.*'] },
                { label: 'お支度場所', route: 'admin.seijin-prep-venues.index', icon: MapPin,   activePatterns: ['admin.seijin-prep-venues.*'], permission: 'isManager' },
            ],
        },
        {
            group: 'ポイント・クーポン',
            items: [
                { label: 'ポイント付与',   route: 'admin.referral.list',                 icon: Gift,      activePatterns: ['admin.referral.list'] },
                { label: 'ポイント設定',   route: 'admin.referral.stage-settings.index', icon: Settings,  activePatterns: ['admin.referral.stage-settings.*'], permission: 'point.manage' },
                { label: 'クーポン',       route: 'admin.coupons.index',                 icon: Ticket,    activePatterns: ['admin.coupons.*'], permission: 'point.manage' },
            ],
        },
        {
            group: 'マスタ',
            items: [
                { label: '店舗',     route: 'admin.shops.index', icon: Store,    activePatterns: ['admin.shops.*'], permission: 'shop.manage' },
                { label: 'スタッフ', route: 'admin.users.index', icon: UserCog,  activePatterns: ['admin.users.*'], permission: 'staff.manage' },
                { label: '権限テンプレート', route: 'admin.permission-templates.index', icon: ShieldCheck, activePatterns: ['admin.permission-templates.*'], permission: 'staff.manage' },
            ],
        },
        {
            group: '勤怠',
            items: [
                { label: '打刻',           route: 'attendance.index',            icon: AlarmClock,   activePatterns: ['attendance.index'] },
                { label: '勤怠履歴',       route: 'attendance.history',          icon: History,      activePatterns: ['attendance.history'] },
                { label: '仮登録',         route: 'attendance.provisional.create', icon: FileText,    activePatterns: ['attendance.provisional.*'] },
                { label: '勤怠マニュアル', route: 'attendance.manual',           icon: LifeBuoy,     activePatterns: ['attendance.manual'] },
                { label: '承認依頼',       route: 'attendance.approvals',        icon: CheckCircle2, activePatterns: ['attendance.approvals*'], permission: 'canManageAttendance' },
                { label: '勤怠管理',       route: 'admin.attendance.index',      icon: Clock,        activePatterns: ['admin.attendance.*'], permission: 'canManageAttendance' },
                { label: '勤務属性',       route: 'admin.work-attributes.index', icon: Briefcase,    activePatterns: ['admin.work-attributes.*'], permission: 'attendance.settings' },
                { label: '会社カレンダー', route: 'admin.attendance.company-calendar.index', icon: Calendar, activePatterns: ['admin.attendance.company-calendar.*'], permission: 'attendance.settings' },
                { label: '給与閾値',       route: 'admin.attendance.payroll-settings.edit',  icon: DollarSign, activePatterns: ['admin.attendance.payroll-settings.*'], permission: 'attendance.settings' },
                { label: '給与シミュレーター', route: 'admin.attendance.payroll-simulator.index', icon: Calculator, activePatterns: ['admin.attendance.payroll-simulator.*'], permission: 'attendance.settings' },
            ],
        },
        {
            // 成人式 DM 名簿（顧客になる前の方の個人情報のため店舗管理者以上）
            group: '名簿',
            permission: 'meibo.use',
            items: [
                // ラベル発行・名簿ダッシュボードは名簿一覧の上のボタンから開く。開いている間も「名簿一覧」を選択中にする
                { label: '名簿一覧',       route: 'admin.meibo.index',     icon: BookUser, activePatterns: ['admin.meibo.*'] },
            ],
        },
        {
            group: '業務マニュアル',
            items: [
                // 旧マニュアル（顧客／前撮り／イベント予約／周辺機能）はメニュー上は非表示。
                // ファイル本体はサーバ側に残しており、URL 直打ち（/admin/manuals/customer 等）でアクセス可能。
                { label: '共有ノート', route: 'admin.incidents.index',  icon: NotebookPen, activePatterns: ['admin.incidents.index', 'admin.incidents.show', 'admin.incidents.edit'] },
                { label: '共有する',   route: 'admin.incidents.create', icon: PenLine,     activePatterns: ['admin.incidents.create'] },
                { label: '簡易マニュアル 2026-05-29', route: 'admin.manuals.simple-20260529', icon: BookOpen, activePatterns: ['admin.manuals.simple-20260529'], permission: 'manual.admin' },
            ],
        },
        {
            group: 'システム',
            items: [
                { label: 'ログ',       route: 'admin.activity-logs.index', icon: FileText, activePatterns: ['admin.activity-logs.*'], permission: 'log.view' },
                { label: '端末管理',   route: 'admin.device-registrations.index', icon: MonitorSmartphone, activePatterns: ['admin.device-registrations.*'], permission: 'device.manage' },
                { label: 'UIキット',   route: 'admin.ui-kit',              icon: Sparkles, activePatterns: ['admin.ui-kit'], permission: 'isManager' },
            ],
        },
    ];
}

/**
 * メニューの permission を満たすか。
 *  - 未指定なら全員に見せる
 *  - ドットを含む文字は権限の key（auth.user.permissions に入っているか）
 *  - それ以外は今までどおり auth.user[permission] の真偽
 */
export function canSeeNav(user, permission) {
    if (!permission) return true;
    if (!user) return false;
    if (permission.includes('.')) {
        return Array.isArray(user.permissions) && user.permissions.includes(permission);
    }
    return !!user[permission];
}

/** ルートパターンのいずれかがアクティブか判定 */
export function isItemActive(item) {
    if (!item.activePatterns || !item.activePatterns.length) return false;
    if (typeof route !== 'function') return false;
    try {
        return item.activePatterns.some((p) => route().current(p));
    } catch {
        return false;
    }
}
