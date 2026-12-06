<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PermissionTemplate;
use App\Models\User;
use App\Support\Permissions\Permission;
use App\Support\Permissions\PermissionCatalog;
use App\Support\Permissions\StaffPermissionWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * 権限のテンプレート（権限機能の整備 段階1.5）。システム管理者（スタッフ・権限の管理）だけ。
 *
 * 作成・編集・削除の操作ログは、ほかの画面と同じく LogActivity（ミドルウェア）が残す。
 * 「このテンプレートの人に付け直す」だけは、人数などの要約をここで残す。
 */
class PermissionTemplateController extends Controller
{
    private function ensureCanManageUsers(): void
    {
        abort_unless(auth()->user()?->canManageUsers(), 403, '権限のテンプレートはシステム管理者のみ扱えます。');
    }

    public function index()
    {
        $this->ensureCanManageUsers();

        $templates = PermissionTemplate::query()
            ->with('permissions:id,key')
            ->withCount('users')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (PermissionTemplate $t) {
                $keys = $t->permissionKeys();

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'description' => $t->description,
                    'sort_order' => $t->sort_order,
                    'users_count' => $t->users_count,
                    'is_system_admin' => in_array(Permission::StaffManage->value, $keys, true),
                    'permission_names' => array_map(fn ($k) => Permission::from($k)->label(), $keys),
                ];
            });

        return Inertia::render('Admin/PermissionTemplate/Index', [
            'templates' => $templates,
        ]);
    }

    public function create()
    {
        $this->ensureCanManageUsers();

        return Inertia::render('Admin/PermissionTemplate/Form', [
            'template' => null,
            'permissionGroups' => PermissionCatalog::groupsForScreen(),
            'nextSortOrder' => ((int) PermissionTemplate::max('sort_order')) + 10,
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureCanManageUsers();

        $validated = $this->validateTemplate($request);

        $template = DB::transaction(function () use ($validated) {
            $template = PermissionTemplate::create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);
            $template->syncPermissionKeys($validated['permissions'] ?? []);

            return $template;
        });

        return redirect()->route('admin.permission-templates.edit', $template)
            ->with('success', 'テンプレートを作成しました。');
    }

    public function edit(Request $request, PermissionTemplate $permissionTemplate)
    {
        $this->ensureCanManageUsers();

        $keys = $permissionTemplate->permissionKeys();
        $users = $permissionTemplate->users()->orderBy('name')->get(['id', 'name']);
        $actor = $request->user();

        $adjustedCount = $users->filter(fn (User $u) => ! $permissionTemplate->matches($u->grantedPermissionKeys()))->count();
        $selfSkipped = $users->contains('id', $actor->id)
            && $actor->isSystemAdmin()
            && ! in_array(Permission::StaffManage->value, $keys, true);

        return Inertia::render('Admin/PermissionTemplate/Form', [
            'template' => [
                'id' => $permissionTemplate->id,
                'name' => $permissionTemplate->name,
                'description' => $permissionTemplate->description,
                'sort_order' => $permissionTemplate->sort_order,
                'permissions' => $keys,
            ],
            'permissionGroups' => PermissionCatalog::groupsForScreen(),
            'users' => $users->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'adjustedCount' => $adjustedCount,
            'selfSkipped' => $selfSkipped,
        ]);
    }

    public function update(Request $request, PermissionTemplate $permissionTemplate)
    {
        $this->ensureCanManageUsers();

        $validated = $this->validateTemplate($request, $permissionTemplate);

        DB::transaction(function () use ($permissionTemplate, $validated) {
            $permissionTemplate->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);
            $permissionTemplate->syncPermissionKeys($validated['permissions'] ?? []);
        });

        // 付けた人の権限は変えない（変えるときは「このテンプレートの人に付け直す」）
        return redirect()->route('admin.permission-templates.edit', $permissionTemplate)
            ->with('success', 'テンプレートを保存しました。このテンプレートの人の権限は変わっていません。');
    }

    public function destroy(PermissionTemplate $permissionTemplate)
    {
        $this->ensureCanManageUsers();

        DB::transaction(function () use ($permissionTemplate) {
            // 付けた人の権限はそのまま。控え（どのテンプレートか）だけ外す
            User::where('permission_template_id', $permissionTemplate->id)->update(['permission_template_id' => null]);
            $permissionTemplate->delete();
        });

        return redirect()->route('admin.permission-templates.index')
            ->with('success', 'テンプレートを削除しました。このテンプレートを使っていた人の権限は変わっていません。');
    }

    /**
     * このテンプレートの人（permission_template_id がこのテンプレートの人）に、今の中身を付け直す。
     * 操作している本人が自分の「スタッフ・権限の管理」を失う形になるときは、その人だけ飛ばす。
     */
    public function reapply(Request $request, PermissionTemplate $permissionTemplate)
    {
        $this->ensureCanManageUsers();

        $keys = $permissionTemplate->permissionKeys();
        $actor = $request->user();
        $updated = [];
        $skipped = [];

        DB::transaction(function () use ($permissionTemplate, $keys, $actor, &$updated, &$skipped) {
            $users = $permissionTemplate->users()->orderBy('id')->lockForUpdate()->get();
            foreach ($users as $user) {
                if ((int) $user->id === (int) $actor->id
                    && $user->isSystemAdmin()
                    && ! in_array(Permission::StaffManage->value, $keys, true)) {
                    $skipped[] = $user->id;
                    continue;
                }
                StaffPermissionWriter::save($user, $keys);
                $updated[] = $user->id;
            }
        });
        $actor->forgetPermissionCache();

        $this->logReapply($request, $permissionTemplate, $keys, $updated, $skipped);

        $message = count($updated).'人の権限を、テンプレート「'.$permissionTemplate->name.'」の中身に付け直しました。';
        if ($skipped) {
            $message .= '自分の「スタッフ・権限の管理」は外せないため、自分は飛ばしました。';
        }

        return redirect()->route('admin.permission-templates.edit', $permissionTemplate)
            ->with('success', $message);
    }

    private function validateTemplate(Request $request, ?PermissionTemplate $template = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('permission_templates', 'name')->ignore($template?->id),
            ],
            'description' => 'nullable|string|max:1000',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in(Permission::keys())],
        ], [], [
            'name' => '名前',
            'description' => '説明',
            'sort_order' => '並び順',
            'permissions' => '権限',
        ]);
    }

    /**
     * 付け直しの操作ログ（LogActivity からは外して、人数などの要約をここで残す）
     *
     * @param  string[]  $keys
     * @param  int[]  $updated
     * @param  int[]  $skipped
     */
    private function logReapply(Request $request, PermissionTemplate $template, array $keys, array $updated, array $skipped): void
    {
        $user = $request->user();
        $description = "権限テンプレート「{$template->name}」の人に権限を付け直し：".count($updated).'人';
        if ($skipped) {
            $description .= '（自分の「スタッフ・権限の管理」を外さないため '.count($skipped).'人を飛ばした）';
        }

        try {
            ActivityLog::create([
                'user_id' => $user->id,
                'shop_id' => $user->shops()->first()?->id,
                'action_type' => 'update',
                'resource_type' => 'PermissionTemplate',
                'resource_id' => $template->id,
                'route_name' => 'admin.permission-templates.reapply',
                'url' => $request->fullUrl(),
                'method' => $request->method(),
                'description' => $description,
                'old_values' => null,
                'new_values' => [
                    'permissions' => $keys,
                    'updated_user_ids' => $updated,
                    'skipped_user_ids' => $skipped,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Activity log creation failed', ['error' => $e->getMessage(), 'route' => 'admin.permission-templates.reapply']);
        }
    }
}
