<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Permission as PermissionModel;
use App\Models\Shop;
use App\Models\User;
use App\Support\Permissions\LegacyRolePermissions;
use App\Support\Permissions\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * 権限機能の整備 段階1：権限マスタ・付与・判定・Gate・移し替え・ひも付け画面
 */
class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * 段階1より前の判定（attendance_role・can_edit_credit の列から計算していたもの）。
     * 移し替えのあとも同じ結果になることを確かめるための正解表。
     */
    private function legacyJudgement(?string $role, bool $canEditCredit): array
    {
        $isSystemAdmin = $role === 'system_admin';
        $isShopManager = $role === 'shop_manager';
        $isAttendanceManager = in_array($role, ['attendance_manager', 'system_admin'], true);

        return [
            'isManager' => $role !== null && $role !== '',
            'isSystemAdmin' => $isSystemAdmin,
            'isShopManager' => $isShopManager,
            'isAttendanceManager' => $isAttendanceManager,
            'canManageAttendance' => $isShopManager || $isAttendanceManager,
            'canManageUsers' => $isSystemAdmin,
            // 全店舗グループを見る（段階1より前は isAttendanceManager で見ていた）
            'canViewAllShopGroups' => $isAttendanceManager,
            'canEditCredit' => $canEditCredit,
        ];
    }

    private function currentJudgement(User $user): array
    {
        return [
            'isManager' => $user->isManager(),
            'isSystemAdmin' => $user->isSystemAdmin(),
            'isShopManager' => $user->isShopManager(),
            'isAttendanceManager' => $user->isAttendanceManager(),
            'canManageAttendance' => $user->canManageAttendance(),
            'canManageUsers' => $user->canManageUsers(),
            'canViewAllShopGroups' => $user->canViewAllShopGroups(),
            'canEditCredit' => $user->canEditCredit(),
        ];
    }

    /** 移し替えのマイグレーションの up をもう一度流す */
    private function runRoleMigration(): void
    {
        $migration = require database_path('migrations/2026_12_06_100100_seed_permissions_and_migrate_roles.php');
        $migration->up();
    }

    // ---------------------------------------------------------------
    // 権限マスタ
    // ---------------------------------------------------------------

    public function test_permissions_table_matches_code_catalog(): void
    {
        $this->assertCount(22, Permission::cases());
        $this->assertSame(
            collect(Permission::keys())->sort()->values()->all(),
            PermissionModel::orderBy('key')->pluck('key')->all()
        );

        foreach (Permission::cases() as $permission) {
            $row = PermissionModel::where('key', $permission->value)->first();
            $this->assertSame($permission->label(), $row->name);
            $this->assertSame($permission->group(), $row->group);
            $this->assertContains($row->group, Permission::GROUPS);
        }
    }

    public function test_permission_counts_per_group(): void
    {
        $counts = collect(Permission::cases())->countBy(fn ($p) => $p->group())->all();
        $this->assertSame(
            ['管理' => 5, '勤怠' => 4, 'お金' => 3, '顧客' => 4, '前撮り' => 2, 'イベント' => 1, '教育' => 3],
            $counts
        );
    }

    // ---------------------------------------------------------------
    // 付与・判定
    // ---------------------------------------------------------------

    public function test_grant_and_check_permissions(): void
    {
        $user = User::factory()->withPermissions(['photo.manage', Permission::EventManage])->create();

        $this->assertTrue($user->hasPermission('photo.manage'));
        $this->assertTrue($user->hasPermission(Permission::EventManage));
        $this->assertFalse($user->hasPermission('credit.edit'));
        $this->assertTrue($user->hasAnyPermission(['credit.edit', 'photo.manage']));
        $this->assertFalse($user->hasAnyPermission(['credit.edit', 'staff.manage']));
        $this->assertSame(['photo.manage', 'event.manage'], $user->permissionKeys());

        $user->syncPermissions(['credit.edit']);
        $this->assertFalse($user->hasPermission('photo.manage'));
        $this->assertTrue($user->hasPermission('credit.edit'));
    }

    public function test_user_without_permissions_has_nothing(): void
    {
        $user = User::factory()->create();

        $this->assertSame([], $user->permissionKeys());
        $this->assertFalse($user->isManager());
        $this->assertFalse($user->canEditCredit());
        $this->assertFalse($user->hasPermission('meibo.use'));
    }

    public function test_permissions_are_read_once_per_request(): void
    {
        $user = User::factory()->withPermissions(['photo.manage'])->create();
        $user = User::find($user->id);

        DB::enableQueryLog();
        $user->hasPermission('photo.manage');
        $user->hasPermission('event.manage');
        $user->isManager();
        $user->canEditCredit();
        $user->permissionKeys();
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'permission_user'));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
    }

    public function test_system_admin_has_every_permission(): void
    {
        $admin = User::factory()->withPermissions(['staff.manage'])->create();

        $this->assertTrue($admin->isSystemAdmin());
        foreach (Permission::cases() as $permission) {
            $this->assertTrue($admin->hasPermission($permission), $permission->value);
        }
        $this->assertSame(Permission::keys(), $admin->permissionKeys());
    }

    public function test_sync_with_staff_manage_stores_every_permission(): void
    {
        $user = User::factory()->create();
        $user->syncPermissions(['staff.manage']);

        $this->assertCount(22, DB::table('permission_user')->where('user_id', $user->id)->get());
    }

    public function test_shop_scope_does_not_loop_when_checking_permissions(): void
    {
        $user = User::factory()->withPermissions(['meibo.use'])->create();
        $this->actingAs($user);

        // Shop のスコープ（所属グループで絞る）から権限を読んでも、無限ループにならずに返る
        $this->assertIsArray(Shop::query()->pluck('id')->all());
        $this->assertFalse(User::find($user->id)->canViewAllShopGroups());
    }

    // ---------------------------------------------------------------
    // Gate
    // ---------------------------------------------------------------

    public function test_gate_uses_permissions(): void
    {
        $user = User::factory()->withPermissions(['credit.edit'])->create();
        $other = User::factory()->create();

        $this->assertTrue(Gate::forUser($user)->allows('credit.edit'));
        $this->assertFalse(Gate::forUser($user)->allows('staff.manage'));
        $this->assertFalse(Gate::forUser($other)->allows('credit.edit'));
        $this->assertTrue($user->can('credit.edit'));
    }

    public function test_gate_lets_system_admin_through(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        foreach (Permission::cases() as $permission) {
            $this->assertTrue(Gate::forUser($admin)->allows($permission->value), $permission->value);
        }
    }

    // ---------------------------------------------------------------
    // 移し替え（判定の結果が移す前と同じ）
    // ---------------------------------------------------------------

    public static function legacyRoles(): array
    {
        return [
            '一般' => [null, false],
            '一般＋クレジット' => [null, true],
            '店舗管理者' => ['shop_manager', false],
            '店舗管理者＋クレジット' => ['shop_manager', true],
            '勤怠管理者' => ['attendance_manager', false],
            '勤怠管理者＋クレジット' => ['attendance_manager', true],
            'システム管理者＋クレジット' => ['system_admin', true],
        ];
    }

    /**
     * @dataProvider legacyRoles
     */
    public function test_migration_keeps_judgement_same_as_before(?string $role, bool $canEditCredit): void
    {
        $user = User::factory()->create();
        // 段階1より前の状態（列だけあり、権限は無い）にする
        DB::table('users')->where('id', $user->id)->update(['attendance_role' => $role, 'can_edit_credit' => $canEditCredit]);
        DB::table('permission_user')->where('user_id', $user->id)->delete();

        $this->runRoleMigration();

        $this->assertSame($this->legacyJudgement($role, $canEditCredit), $this->currentJudgement(User::find($user->id)));
    }

    public function test_migration_gives_system_admin_credit_edit_even_without_flag(): void
    {
        // 計画どおり system_admin＝全部。段階1より前に can_edit_credit=0 だったシステム管理者も、クレジットの入力ができるようになる（差分として PR に記載）
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['attendance_role' => 'system_admin', 'can_edit_credit' => false]);
        DB::table('permission_user')->where('user_id', $user->id)->delete();

        $this->runRoleMigration();

        $after = $this->currentJudgement(User::find($user->id));
        $expected = $this->legacyJudgement('system_admin', false);
        $expected['canEditCredit'] = true;
        $this->assertSame($expected, $after);
    }

    public function test_migration_role_tables(): void
    {
        $shopManager = LegacyRolePermissions::for('shop_manager');
        $attendanceManager = LegacyRolePermissions::for('attendance_manager');
        $screens = ['log.view', 'shop.manage', 'master.manage', 'point.manage', 'customer.export', 'line.broadcast', 'manual.admin'];

        $this->assertEqualsCanonicalizing(array_merge(['attendance.approve', 'meibo.use'], $screens), $shopManager);
        $this->assertEqualsCanonicalizing(
            array_merge(['group.viewall', 'attendance.manage', 'attendance.settings', 'device.manage', 'attendance.approve', 'meibo.use'], $screens),
            $attendanceManager
        );
        $this->assertSame(Permission::keys(), LegacyRolePermissions::for('system_admin'));
        $this->assertSame([], LegacyRolePermissions::for(null));
        $this->assertSame(['credit.edit'], LegacyRolePermissions::for(null, true));

        // 誰にも自動で付けないもの
        $nobody = ['photo.manage', 'seijin.manage', 'customer.delete', 'credit.export', 'event.manage', 'training.edit', 'training.progress'];
        foreach ([$shopManager, $attendanceManager, LegacyRolePermissions::for(null, true)] as $keys) {
            $this->assertEmpty(array_intersect($nobody, $keys));
        }
    }

    public function test_migration_can_run_twice(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['attendance_role' => 'shop_manager']);
        DB::table('permission_user')->where('user_id', $user->id)->delete();

        $this->runRoleMigration();
        $this->runRoleMigration();

        $this->assertSame(
            count(LegacyRolePermissions::for('shop_manager')),
            DB::table('permission_user')->where('user_id', $user->id)->count()
        );
    }

    // ---------------------------------------------------------------
    // ひも付けの画面
    // ---------------------------------------------------------------

    private function updatePayload(User $target, array $permissions): array
    {
        return [
            'name' => $target->name,
            'email' => $target->email,
            'break_mode' => 'manual',
            'permissions' => $permissions,
        ];
    }

    public function test_only_system_admin_can_open_permission_screens(): void
    {
        $target = User::factory()->create();
        $attendanceManager = User::factory()->legacyRole('attendance_manager', true)->create();
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($attendanceManager)->get(route('admin.users.edit', $target))->assertForbidden();
        $this->actingAs($attendanceManager)->get(route('admin.users.permissions'))->assertForbidden();
        $this->actingAs($attendanceManager)->put(route('admin.users.update', $target), $this->updatePayload($target, ['credit.edit']))->assertForbidden();
        $this->assertFalse(User::find($target->id)->hasPermission('credit.edit'));

        $this->actingAs($admin)->get(route('admin.users.edit', $target))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.permissions'))->assertOk();
    }

    public function test_edit_screen_receives_permission_groups(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->withPermissions(['photo.manage'])->create();

        $this->actingAs($admin)->get(route('admin.users.edit', $target))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('userPermissions', ['photo.manage'])
                ->where('isSelf', false)
                ->has('permissionGroups', 7)
                ->where('permissionGroups.0.group', '管理')
                ->has('permissionGroups.0.permissions', 5));
    }

    public function test_system_admin_saves_permissions_and_legacy_columns(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->updatePayload($target, ['attendance.approve', 'meibo.use', 'credit.edit', 'photo.manage']))
            ->assertRedirect(route('admin.users.index'));

        $fresh = User::find($target->id);
        $this->assertTrue($fresh->hasPermission('photo.manage'));
        $this->assertTrue($fresh->isShopManager());
        $this->assertTrue($fresh->canEditCredit());
        // 古い列にも書き戻す（段階1を戻したときに近い状態になるように）
        $this->assertSame('shop_manager', $fresh->attendance_role);
        $this->assertTrue((bool) $fresh->can_edit_credit);

        // 変更は操作ログに残る
        $log = ActivityLog::where('route_name', 'admin.users.update')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame(['attendance.approve', 'meibo.use', 'credit.edit', 'photo.manage'], $log->new_values['permissions']);

        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->updatePayload($target, []));
        $fresh = User::find($target->id);
        $this->assertSame([], $fresh->permissionKeys());
        $this->assertNull($fresh->attendance_role);
        $this->assertFalse((bool) $fresh->can_edit_credit);
    }

    public function test_unknown_permission_key_is_rejected(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->updatePayload($target, ['no.such']))
            ->assertSessionHasErrors('permissions.0');
    }

    public function test_admin_cannot_remove_own_staff_manage(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $originalName = $admin->name;

        $this->actingAs($admin)->put(route('admin.users.update', $admin), array_merge(
            $this->updatePayload($admin, ['credit.edit']),
            ['name' => '変えた名前']
        ))->assertSessionHasErrors('permissions');

        $fresh = User::find($admin->id);
        $this->assertTrue($fresh->isSystemAdmin());
        // 止めたときは何も保存しない
        $this->assertSame($originalName, $fresh->name);
    }

    public function test_admin_can_remove_other_admins_staff_manage(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $other = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)->put(route('admin.users.update', $other), $this->updatePayload($other, ['attendance.manage']));

        $fresh = User::find($other->id);
        $this->assertFalse($fresh->isSystemAdmin());
        $this->assertTrue($fresh->isAttendanceManager());
        $this->assertSame('attendance_manager', $fresh->attendance_role);
    }

    public function test_store_saves_permissions(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => '新しい人',
            'email' => 'new-person@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'break_mode' => 'manual',
            'permissions' => ['event.manage'],
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'new-person@example.com')->first();
        $this->assertSame(['event.manage'], $user->permissionKeys());
    }

    public function test_permission_list_screen_shows_holders(): void
    {
        $admin = User::factory()->systemAdmin()->create(['name' => 'Aさん']);
        User::factory()->withPermissions(['photo.manage'])->create(['name' => 'Bさん']);

        $this->actingAs($admin)->get(route('admin.users.permissions'))
            ->assertOk()
            ->assertInertia(function ($page) use ($admin) {
                $groups = collect($page->toArray()['props']['groups']);
                $photo = $groups->firstWhere('group', '前撮り')['permissions'][0];
                $this->assertSame('photo.manage', $photo['key']);
                $names = collect($photo['users'])->pluck('name')->all();
                $this->assertContains('Bさん', $names);
                $this->assertContains('Aさん', $names);
                $adminRow = collect($photo['users'])->firstWhere('id', $admin->id);
                $this->assertTrue($adminRow['is_system_admin']);

                return $page;
            });
    }

    public function test_inertia_shares_permission_keys(): void
    {
        $user = User::factory()->legacyRole('shop_manager')->create();
        $shop = Shop::create(['name' => 'テスト店']);
        $user->shops()->attach($shop->id);

        $this->actingAs($user)->get(route('dashboard', ['force_legacy' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.permissions', $user->permissionKeys())
                ->where('auth.user.isManager', true)
                ->where('auth.user.canManageUsers', false));
    }
}
