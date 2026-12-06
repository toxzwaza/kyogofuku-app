<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Permissions\LegacyRolePermissions;
use App\Support\Permissions\Permission as PermissionKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /** 休憩の取り方：所定固定休憩を控除（休憩打刻不要） */
    public const BREAK_MODE_FIXED = 'fixed';

    /** 休憩の取り方：打刻時にモーダルで都度入力 */
    public const BREAK_MODE_MANUAL = 'manual';

    public const BREAK_MODES = [
        self::BREAK_MODE_FIXED,
        self::BREAK_MODE_MANUAL,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'furigana',
        'email',
        'login_id',
        'password',
        'theme_color',
        'attendance_role',
        'can_edit_credit',
        'work_attribute_id',
        'break_mode',
        'scheduled_break_minutes',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'scheduled_break_minutes' => 'integer',
        'can_edit_credit' => 'boolean',
    ];

    /** 休憩が所定固定方式か（休憩打刻を使わず所定分を控除する） */
    public function usesFixedBreak(): bool
    {
        return $this->break_mode === self::BREAK_MODE_FIXED;
    }

    /**
     * 店舗との多対多リレーション
     */
    public function shops()
    {
        return $this->belongsToMany(Shop::class, 'shop_user')->withPivot('main');
    }

    /** visibleShopIds() のリクエスト内メモ（Shopグローバルスコープが多数回呼ぶため） */
    protected $visibleShopIdsCache = null;

    /**
     * このユーザーが閲覧できる店舗ID一覧（店舗グループ分割）。
     *
     *  - 「全店舗グループを見る」権限のある人：全店舗（全グループ横断）
     *  - それ以外：自分の所属店舗と同じグループに属する店舗のみ
     *
     * Shop のグローバルスコープから呼ばれるため、内部の Shop クエリでは
     * withoutGlobalScope して無限再帰を避ける。
     */
    public function visibleShopIds(): array
    {
        if ($this->visibleShopIdsCache !== null) {
            return $this->visibleShopIdsCache;
        }

        // 「全店舗グループを見る」人は全店舗を閲覧可
        if ($this->canViewAllShopGroups()) {
            return $this->visibleShopIdsCache = Shop::withoutGlobalScope('visibleGroup')
                ->pluck('id')->map(fn ($id) => (int) $id)->toArray();
        }

        $myShopIds = $this->shops()->withoutGlobalScope('visibleGroup')->pluck('shops.id');

        $myGroups = Shop::withoutGlobalScope('visibleGroup')
            ->whereIn('id', $myShopIds)
            ->pluck('group_key')
            ->filter()
            ->unique();

        if ($myGroups->isEmpty()) {
            // グループ未設定（テスト店のみ所属等）は自店のみにフォールバック
            return $this->visibleShopIdsCache = $myShopIds->map(fn ($id) => (int) $id)->toArray();
        }

        return $this->visibleShopIdsCache = Shop::withoutGlobalScope('visibleGroup')
            ->whereIn('group_key', $myGroups)
            ->pluck('id')->map(fn ($id) => (int) $id)->toArray();
    }

    /**
     * 予約メモとのリレーション
     */
    public function reservationNotes()
    {
        return $this->hasMany(ReservationNote::class);
    }

    /**
     * 顧客メモとのリレーション
     */
    public function customerNotes()
    {
        return $this->hasMany(CustomerNote::class);
    }

    /**
     * アクティビティログとのリレーション
     */
    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * スケジュールとのリレーション
     */
    public function schedules()
    {
        return $this->hasMany(StaffSchedule::class);
    }

    /**
     * 勤怠レコードとのリレーション
     */
    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * 権限をどのテンプレートから付けたかの控え（段階1.5。判定には使わない）
     */
    public function permissionTemplate()
    {
        return $this->belongsTo(PermissionTemplate::class);
    }

    /**
     * 勤務属性マスタ
     */
    public function workAttribute()
    {
        return $this->belongsTo(WorkAttribute::class);
    }

    /* ================================================================
     * 権限（権限機能の整備 段階1。taskboard page-264）
     *
     * 判定はすべて permission_user の権限で行う。users.attendance_role・users.can_edit_credit は
     * 段階1では読まない（列は戻せるように残してあり、スタッフ編集の保存で書き戻している）。
     * システム管理者＝「スタッフ・権限の管理」を持つ人。システム管理者はすべての権限を持つ扱い。
     * ================================================================ */

    /**
     * 権限マスタとの多対多
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'permission_user')->withTimestamps();
    }

    /** 持っている権限の key（リクエスト内メモ。Shop のグローバルスコープから何度も呼ばれるため） */
    protected $permissionKeysCache = null;

    /**
     * 実際に付いている権限の key（システム管理者の「全部」はふくめない）。
     * Shop を引かない（permissions・permission_user だけを読む）ので、Shop のスコープから呼ばれても回り込まない。
     *
     * @return string[]
     */
    public function grantedPermissionKeys(): array
    {
        if ($this->permissionKeysCache !== null) {
            return $this->permissionKeysCache;
        }
        if (! $this->exists) {
            return $this->permissionKeysCache = [];
        }

        return $this->permissionKeysCache = DB::table('permission_user')
            ->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $this->getKey())
            ->pluck('permissions.key')
            ->all();
    }

    /**
     * 使える権限の key（システム管理者は全部）。画面への受け渡しに使う。
     *
     * @return string[]
     */
    public function permissionKeys(): array
    {
        if ($this->isSystemAdmin()) {
            return PermissionKey::keys();
        }

        return array_values(array_intersect(PermissionKey::keys(), $this->grantedPermissionKeys()));
    }

    /**
     * 権限を持っているか。システム管理者は全部持っている扱い。
     */
    public function hasPermission(PermissionKey|string $permission): bool
    {
        $key = $permission instanceof PermissionKey ? $permission->value : $permission;
        $granted = $this->grantedPermissionKeys();

        return in_array(PermissionKey::StaffManage->value, $granted, true)
            || in_array($key, $granted, true);
    }

    /**
     * どれか1つでも持っているか
     *
     * @param  array<PermissionKey|string>  $permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 権限を付け直す（渡した分だけにする）。「スタッフ・権限の管理」があれば全部付ける。
     *
     * @param  array<PermissionKey|string>  $permissions
     */
    public function syncPermissions(array $permissions): void
    {
        $keys = array_map(fn ($p) => $p instanceof PermissionKey ? $p->value : (string) $p, $permissions);
        if (in_array(PermissionKey::StaffManage->value, $keys, true)) {
            $keys = PermissionKey::keys();
        }
        $ids = Permission::whereIn('key', $keys)->pluck('id')->all();
        $this->permissions()->sync($ids);
        $this->forgetPermissionCache();
    }

    /**
     * 権限を足す（付いている分はそのまま）
     *
     * @param  array<PermissionKey|string>  $permissions
     */
    public function grantPermissions(array $permissions): void
    {
        $keys = array_map(fn ($p) => $p instanceof PermissionKey ? $p->value : (string) $p, $permissions);
        $ids = Permission::whereIn('key', $keys)->pluck('id')->all();
        $this->permissions()->syncWithoutDetaching($ids);
        $this->forgetPermissionCache();
    }

    /** 権限のメモを捨てる（付け外しのあと） */
    public function forgetPermissionCache(): void
    {
        $this->permissionKeysCache = null;
        $this->visibleShopIdsCache = null;
    }

    /**
     * 全店舗グループ（岡山・福井など）をまたいで見られるか。
     * 段階1までは isAttendanceManager() が兼ねていた意味を、別の権限に分けたもの。
     */
    public function canViewAllShopGroups(): bool
    {
        return $this->hasPermission(PermissionKey::GroupViewAll);
    }

    /**
     * この顧客を見られるか（店舗グループの確認。権限機能 段階2）。
     *  - 「全店舗グループを見る」人は全部
     *  - 担当店舗なし（本システム導入前の登録）は、顧客一覧と同じく全スタッフに見せる
     *  - それ以外は、担当店舗が自分の見える店舗（visibleShopIds）に入っていれば見られる
     */
    public function canSeeCustomer(Customer $customer): bool
    {
        if ($this->canViewAllShopGroups() || $customer->shop_id === null) {
            return true;
        }

        return in_array((int) $customer->shop_id, $this->visibleShopIds(), true);
    }

    /**
     * この予約を見られるか（店舗グループの確認。権限機能 段階2）。
     * 予約はイベントの店舗で決める。イベントの店舗のどれか1つが見える店舗なら見られる。
     * 店舗の付いていないイベントの予約は、顧客の「担当店舗なし」と同じく全スタッフに見せる。
     */
    public function canSeeReservation(EventReservation $reservation): bool
    {
        if ($this->canViewAllShopGroups()) {
            return true;
        }

        $event = $reservation->event;
        if (! $event) {
            return true;
        }

        $shopIds = $event->shops()->withoutGlobalScope('visibleGroup')->pluck('shops.id')
            ->map(fn ($id) => (int) $id)->all();
        if ($shopIds === []) {
            return true;
        }

        return array_intersect($shopIds, $this->visibleShopIds()) !== [];
    }

    /**
     * 管理者（一般より上位）かどうか。
     * 今の isManager() で見えている管理画面に当たる権限（名簿・勤怠の承認・操作ログ・店舗・マスタなど）を1つでも持っていれば真。
     * クレジットの入力だけ、前撮りの管理だけ、などの人は管理者に入れない。
     * 段階2以降で、使っている所を個別の権限に置き換えていく。
     */
    public function isManager(): bool
    {
        return $this->hasAnyPermission(array_merge(
            [PermissionKey::AttendanceApprove, PermissionKey::AttendanceManage, PermissionKey::Meibo],
            LegacyRolePermissions::managerScreens()
        ));
    }

    /**
     * システム管理者（全機能の最上位権限）かどうか＝「スタッフ・権限の管理」を持っているか。
     */
    public function isSystemAdmin(): bool
    {
        return in_array(PermissionKey::StaffManage->value, $this->grantedPermissionKeys(), true);
    }

    /**
     * 店舗管理者（所属店舗の勤怠確認・承認だけ）かどうか。
     * ＝「勤怠の承認（自店）」を持ち、「勤怠の管理（全店）」を持たない人。
     */
    public function isShopManager(): bool
    {
        return $this->hasPermission(PermissionKey::AttendanceApprove)
            && ! $this->hasPermission(PermissionKey::AttendanceManage);
    }

    /**
     * 勤怠管理者（全店舗の勤怠確認・承認）かどうか＝「勤怠の管理（全店）」。
     * 勤務属性・会社カレンダー・給与設定は「勤怠の設定」、端末管理は「端末の管理」で別に判定する
     * （移し替えで、勤怠管理者にはどちらも同時に付けている）。
     * 店舗グループをまたいで見るかどうかは canViewAllShopGroups() を使う。
     */
    public function isAttendanceManager(): bool
    {
        return $this->hasPermission(PermissionKey::AttendanceManage);
    }

    /**
     * 勤怠の閲覧・承認権限があるか
     */
    public function canManageAttendance(): bool
    {
        return $this->hasAnyPermission([PermissionKey::AttendanceApprove, PermissionKey::AttendanceManage]);
    }

    /**
     * スタッフ・権限の管理権限があるか
     */
    public function canManageUsers(): bool
    {
        return $this->hasPermission(PermissionKey::StaffManage);
    }

    /**
     * クレジット（支払一覧）の登録・修正・支払済チェックができるか（閲覧は全スタッフ）。
     */
    public function canEditCredit(): bool
    {
        return $this->hasPermission(PermissionKey::CreditEdit);
    }
}
