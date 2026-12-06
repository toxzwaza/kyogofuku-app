<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Permissions\Permission;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        // 権限機能（段階1）：システム管理者（スタッフ・権限の管理を持つ人）は全部通す
        Gate::before(function ($user) {
            return $user instanceof User && $user->isSystemAdmin() ? true : null;
        });

        // 全権限を Gate に登録（@can('staff.manage')・$user->can('credit.edit')・ミドルウェア can:… で使える）
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn ($user) => $user instanceof User && $user->hasPermission($permission));
        }
    }
}
