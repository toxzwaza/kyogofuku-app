<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\PermissionTemplate;
use App\Models\User;
use App\Support\Permissions\DefaultPermissionTemplates;
use App\Support\Permissions\LegacyRolePermissions;
use App\Support\Permissions\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 権限機能の整備 段階1.5：権限のテンプレート
 */
class PermissionTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function template(string $name): PermissionTemplate
    {
        return PermissionTemplate::where('name', $name)->firstOrFail();
    }

    /** 最初のテンプレートを登録するマイグレーションの up をもう一度流す */
    private function runSeedMigration(): void
    {
        $migration = require database_path('migrations/2026_12_07_100100_seed_default_permission_templates.php');
        $migration->up();
    }

    private function sorted(array $keys): array
    {
        sort($keys);

        return $keys;
    }

    private function userPayload(User $user, array $permissions, ?int $templateId): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'break_mode' => 'manual',
            'permissions' => $permissions,
            'permission_template_id' => $templateId,
        ];
    }

    // ---------------------------------------------------------------
    // だれが使えるか
    // ---------------------------------------------------------------

    public function test_only_system_admin_can_use_template_screens(): void
    {
        $template = $this->template('正社員');
        $attendanceManager = User::factory()->legacyRole('attendance_manager', true)->create();
        $plain = User::factory()->create();

        foreach ([$attendanceManager, $plain] as $user) {
            $this->actingAs($user)->get(route('admin.permission-templates.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.permission-templates.create'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.permission-templates.store'), ['name' => '勝手に作る'])->assertForbidden();
            $this->actingAs($user)->get(route('admin.permission-templates.edit', $template))->assertForbidden();
            $this->actingAs($user)->put(route('admin.permission-templates.update', $template), ['name' => '勝手に変える', 'permissions' => ['staff.manage']])->assertForbidden();
            $this->actingAs($user)->delete(route('admin.permission-templates.destroy', $template))->assertForbidden();
            $this->actingAs($user)->post(route('admin.permission-templates.reapply', $template))->assertForbidden();
        }

        $this->assertDatabaseMissing('permission_templates', ['name' => '勝手に作る']);
        $this->assertSame('正社員', $template->fresh()->name);
        $this->assertFalse($template->fresh()->matches(['staff.manage']));

        $admin = User::factory()->systemAdmin()->create();
        $this->actingAs($admin)->get(route('admin.permission-templates.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.permission-templates.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.permission-templates.edit', $template))->assertOk();
    }

    // ---------------------------------------------------------------
    // 最初の5つ
    // ---------------------------------------------------------------

    public function test_default_templates_contents(): void
    {
        $this->assertSame(
            ['システム管理者', '勤怠管理者', '店舗管理者', '正社員', 'パート'],
            PermissionTemplate::orderBy('sort_order')->pluck('name')->all()
        );

        $this->assertSame(Permission::keys(), $this->template('システム管理者')->permissionKeys());
        $this->assertSame(
            $this->sorted(LegacyRolePermissions::for('attendance_manager')),
            $this->sorted($this->template('勤怠管理者')->permissionKeys())
        );
        $this->assertSame(
            $this->sorted(LegacyRolePermissions::for('shop_manager')),
            $this->sorted($this->template('店舗管理者')->permissionKeys())
        );
        $this->assertSame(
            $this->sorted(['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage']),
            $this->sorted($this->template('正社員')->permissionKeys())
        );
        $this->assertSame([], $this->template('パート')->permissionKeys());

        // 定義（1か所）と表の中身が同じ
        foreach (DefaultPermissionTemplates::all() as $def) {
            $this->assertTrue($this->template($def['name'])->matches($def['permissions']), $def['name']);
        }
    }

    public function test_migration_fills_template_id_only_for_exact_matches_and_keeps_permissions(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $attendance = User::factory()->legacyRole('attendance_manager')->create();
        $shop = User::factory()->legacyRole('shop_manager')->create();
        $shopWithCredit = User::factory()->legacyRole('shop_manager', true)->create();
        $staff = User::factory()->withPermissions(['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage'])->create();
        $staffPlus = User::factory()->withPermissions(['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage', 'event.manage'])->create();
        $nothing = User::factory()->create();

        $users = [$admin, $attendance, $shop, $shopWithCredit, $staff, $staffPlus, $nothing];
        $before = [];
        foreach ($users as $u) {
            $before[$u->id] = $this->sorted(User::find($u->id)->grantedPermissionKeys());
        }

        // 2回流しても同じ
        $this->runSeedMigration();
        $this->runSeedMigration();

        $this->assertSame(5, PermissionTemplate::count());
        $this->assertSame($this->template('システム管理者')->id, $admin->fresh()->permission_template_id);
        $this->assertSame($this->template('勤怠管理者')->id, $attendance->fresh()->permission_template_id);
        $this->assertSame($this->template('店舗管理者')->id, $shop->fresh()->permission_template_id);
        $this->assertSame($this->template('正社員')->id, $staff->fresh()->permission_template_id);
        // ちょうど同じでない人は埋めない
        $this->assertNull($shopWithCredit->fresh()->permission_template_id);
        $this->assertNull($staffPlus->fresh()->permission_template_id);
        // 権限が1つもない人は、空のテンプレート（パート）に当てはめない
        $this->assertNull($nothing->fresh()->permission_template_id);

        // 権限そのものは変わらない
        foreach ($users as $u) {
            $this->assertSame($before[$u->id], $this->sorted(User::find($u->id)->grantedPermissionKeys()));
        }
    }

    // ---------------------------------------------------------------
    // 作成・編集・削除
    // ---------------------------------------------------------------

    public function test_create_update_delete_template(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)->post(route('admin.permission-templates.store'), [
            'name' => '受付',
            'description' => '受付の人',
            'sort_order' => 60,
            'permissions' => ['meibo.use', 'customer.export'],
        ])->assertRedirect();

        $template = $this->template('受付');
        $this->assertSame('受付の人', $template->description);
        $this->assertSame(60, $template->sort_order);
        $this->assertSame(['meibo.use', 'customer.export'], $template->permissionKeys());

        // 同じ名前は作れない・知らない権限は入れられない
        $this->actingAs($admin)->post(route('admin.permission-templates.store'), ['name' => '受付'])
            ->assertSessionHasErrors('name');
        $this->actingAs($admin)->post(route('admin.permission-templates.store'), ['name' => '別', 'permissions' => ['no.such']])
            ->assertSessionHasErrors('permissions.0');

        // 編集（テンプレートを使っている人の権限は変えない）
        $member = User::factory()->withPermissions(['meibo.use', 'customer.export'])->create(['permission_template_id' => $template->id]);
        $this->actingAs($admin)->put(route('admin.permission-templates.update', $template), [
            'name' => '受付係',
            'description' => null,
            'sort_order' => 70,
            'permissions' => ['line.broadcast'],
        ])->assertRedirect(route('admin.permission-templates.edit', $template));

        $template->refresh();
        $this->assertSame('受付係', $template->name);
        $this->assertSame(['line.broadcast'], $template->permissionKeys());
        $this->assertSame($this->sorted(['meibo.use', 'customer.export']), $this->sorted(User::find($member->id)->grantedPermissionKeys()));

        // 「スタッフ・権限の管理」を入れると全部入る
        $this->actingAs($admin)->put(route('admin.permission-templates.update', $template), [
            'name' => '受付係',
            'permissions' => ['staff.manage'],
        ]);
        $this->assertSame(Permission::keys(), $template->fresh()->permissionKeys());

        // 一覧に付けた人数が出る
        $this->actingAs($admin)->get(route('admin.permission-templates.index'))
            ->assertOk()
            ->assertInertia(function ($page) use ($template) {
                $row = collect($page->toArray()['props']['templates'])->firstWhere('id', $template->id);
                $this->assertSame(1, $row['users_count']);
                $this->assertTrue($row['is_system_admin']);

                return $page;
            });

        // 削除：使っていた人の権限はそのまま、控えだけ外れる
        $this->actingAs($admin)->delete(route('admin.permission-templates.destroy', $template))
            ->assertRedirect(route('admin.permission-templates.index'));
        $this->assertDatabaseMissing('permission_templates', ['id' => $template->id]);
        $this->assertDatabaseMissing('permission_template_permission', ['permission_template_id' => $template->id]);
        $fresh = User::find($member->id);
        $this->assertNull($fresh->permission_template_id);
        $this->assertSame($this->sorted(['meibo.use', 'customer.export']), $this->sorted($fresh->grantedPermissionKeys()));
    }

    public function test_template_changes_are_logged(): void
    {
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)->post(route('admin.permission-templates.store'), ['name' => '受付', 'permissions' => ['meibo.use']]);
        $template = $this->template('受付');
        $this->actingAs($admin)->put(route('admin.permission-templates.update', $template), ['name' => '受付', 'permissions' => ['line.broadcast']]);
        $this->actingAs($admin)->delete(route('admin.permission-templates.destroy', $template));

        $store = ActivityLog::where('route_name', 'admin.permission-templates.store')->sole();
        $this->assertSame('create', $store->action_type);
        $this->assertSame('権限テンプレートを作成', $store->description);
        $this->assertSame(['meibo.use'], $store->new_values['permissions']);

        $update = ActivityLog::where('route_name', 'admin.permission-templates.update')->sole();
        $this->assertSame('update', $update->action_type);
        $this->assertSame('PermissionTemplate', $update->resource_type);
        $this->assertSame($template->id, (int) $update->resource_id);
        $this->assertStringContainsString('権限テンプレートを更新「受付」', $update->description);
        $this->assertSame(['line.broadcast'], $update->new_values['permissions']);

        $destroy = ActivityLog::where('route_name', 'admin.permission-templates.destroy')->sole();
        $this->assertSame('delete', $destroy->action_type);
        $this->assertSame('PermissionTemplate', $destroy->resource_type);
    }

    // ---------------------------------------------------------------
    // スタッフ編集・追加でテンプレートを使う
    // ---------------------------------------------------------------

    public function test_staff_edit_screen_receives_templates(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->get(route('admin.users.edit', $target))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('permissionTemplates', 5)
                ->where('permissionTemplates.3.name', '正社員')
                ->where('user.permission_template_id', null));

        $this->actingAs($admin)->get(route('admin.users.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('permissionTemplates', 5)
                ->has('permissionGroups', 7));
    }

    public function test_staff_saved_with_template_and_with_adjustment(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();
        $staff = $this->template('正社員');

        // テンプレートのとおりに保存
        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->userPayload($target, $staff->permissionKeys(), $staff->id))
            ->assertRedirect(route('admin.users.index'));
        $fresh = User::find($target->id);
        $this->assertSame($staff->id, $fresh->permission_template_id);
        $this->assertTrue($staff->matches($fresh->grantedPermissionKeys()));

        // 1つ足して保存（調整あり）
        $adjusted = array_merge($staff->permissionKeys(), ['event.manage']);
        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->userPayload($target, $adjusted, $staff->id))
            ->assertRedirect(route('admin.users.index'));
        $fresh = User::find($target->id);
        $this->assertSame($staff->id, $fresh->permission_template_id);
        $this->assertTrue($fresh->hasPermission('event.manage'));
        $this->assertFalse($staff->matches($fresh->grantedPermissionKeys()));

        // 「権限ごとの一覧」にテンプレート名と調整ありが出る
        $this->actingAs($admin)->get(route('admin.users.permissions'))
            ->assertOk()
            ->assertInertia(function ($page) use ($target) {
                $event = collect($page->toArray()['props']['groups'])->firstWhere('group', 'イベント')['permissions'][0];
                $row = collect($event['users'])->firstWhere('id', $target->id);
                $this->assertSame('正社員', $row['template_name']);
                $this->assertTrue($row['template_adjusted']);

                return $page;
            });

        // テンプレートを外す
        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->userPayload($target, $adjusted, null));
        $this->assertNull(User::find($target->id)->permission_template_id);

        // 知らないテンプレートは選べない
        $this->actingAs($admin)->put(route('admin.users.update', $target), $this->userPayload($target, [], 999999))
            ->assertSessionHasErrors('permission_template_id');
    }

    public function test_store_with_template(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $shopManager = $this->template('店舗管理者');

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => '新しい人',
            'email' => 'new-person@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'break_mode' => 'manual',
            'permissions' => $shopManager->permissionKeys(),
            'permission_template_id' => $shopManager->id,
        ])->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'new-person@example.com')->first();
        $this->assertSame($shopManager->id, $user->permission_template_id);
        $this->assertTrue($user->isShopManager());
        // 古い列にも書き戻す
        $this->assertSame('shop_manager', $user->attendance_role);
    }

    // ---------------------------------------------------------------
    // 付け直し
    // ---------------------------------------------------------------

    public function test_reapply_updates_template_users_only(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $staff = $this->template('正社員');
        $a = User::factory()->withPermissions(['meibo.use'])->create(['permission_template_id' => $staff->id]);
        $b = User::factory()->withPermissions(['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage', 'credit.edit'])->create(['permission_template_id' => $staff->id]);
        $other = User::factory()->withPermissions(['meibo.use'])->create();

        // テンプレートを直しただけでは変わらない
        $this->actingAs($admin)->put(route('admin.permission-templates.update', $staff), [
            'name' => '正社員',
            'permissions' => ['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage', 'event.manage'],
        ]);
        $this->assertSame(['meibo.use'], User::find($a->id)->grantedPermissionKeys());

        // 編集画面に対象の人数が出る
        $this->actingAs($admin)->get(route('admin.permission-templates.edit', $staff))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('users', 2)
                ->where('adjustedCount', 2)
                ->where('selfSkipped', false));

        $this->actingAs($admin)->post(route('admin.permission-templates.reapply', $staff))
            ->assertRedirect(route('admin.permission-templates.edit', $staff))
            ->assertSessionHas('success');

        $expected = $this->sorted(['meibo.use', 'photo.manage', 'seijin.manage', 'point.manage', 'event.manage']);
        $this->assertSame($expected, $this->sorted(User::find($a->id)->grantedPermissionKeys()));
        $this->assertSame($expected, $this->sorted(User::find($b->id)->grantedPermissionKeys()));
        // 古い列も合わせる（クレジットの入力が外れた）
        $this->assertFalse((bool) User::find($b->id)->can_edit_credit);
        // テンプレートの人でない人は変えない
        $this->assertSame(['meibo.use'], User::find($other->id)->grantedPermissionKeys());

        // 操作ログ（要約を1件。汎用ログには二重に残さない）
        $log = ActivityLog::where('route_name', 'admin.permission-templates.reapply')->sole();
        $this->assertSame('PermissionTemplate', $log->resource_type);
        $this->assertSame($staff->id, (int) $log->resource_id);
        $this->assertStringContainsString('2人', $log->description);
        $this->assertSame($this->sorted([$a->id, $b->id]), $this->sorted($log->new_values['updated_user_ids']));
        $this->assertSame([], $log->new_values['skipped_user_ids']);
    }

    public function test_reapply_skips_own_staff_manage(): void
    {
        $part = $this->template('パート');
        $admin = User::factory()->systemAdmin()->create(['permission_template_id' => $part->id]);
        $otherAdmin = User::factory()->systemAdmin()->create(['permission_template_id' => $part->id]);
        $member = User::factory()->withPermissions(['meibo.use'])->create(['permission_template_id' => $part->id]);

        $this->actingAs($admin)->get(route('admin.permission-templates.edit', $part))
            ->assertInertia(fn ($page) => $page->has('users', 3)->where('selfSkipped', true));

        $this->actingAs($admin)->post(route('admin.permission-templates.reapply', $part))
            ->assertRedirect(route('admin.permission-templates.edit', $part));

        // 自分は飛ばす（自分の「スタッフ・権限の管理」は外さない）
        $this->assertTrue(User::find($admin->id)->isSystemAdmin());
        // ほかの人は付け直す（ほかのシステム管理者の分は外せる）
        $this->assertSame([], User::find($otherAdmin->id)->grantedPermissionKeys());
        $this->assertNull(User::find($otherAdmin->id)->attendance_role);
        $this->assertSame([], User::find($member->id)->grantedPermissionKeys());

        $log = ActivityLog::where('route_name', 'admin.permission-templates.reapply')->sole();
        $this->assertSame([$admin->id], $log->new_values['skipped_user_ids']);
        $this->assertSame($this->sorted([$otherAdmin->id, $member->id]), $this->sorted($log->new_values['updated_user_ids']));
        $this->assertStringContainsString('2人', $log->description);
    }
}
