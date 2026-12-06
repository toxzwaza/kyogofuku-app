<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Permissions\LegacyRolePermissions;
use App\Support\Permissions\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', // password
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * 作ったあと、attendance_role・can_edit_credit を指定していれば、移し替えと同じ表で権限を付ける。
     * （段階1より前のテストの書き方 create(['attendance_role' => 'system_admin']) をそのまま使えるようにするため）
     */
    public function configure()
    {
        return $this->afterCreating(function (User $user) {
            $keys = LegacyRolePermissions::for($user->attendance_role, (bool) $user->can_edit_credit);
            if ($keys) {
                $user->grantPermissions($keys);
            }
        });
    }

    /**
     * 権限を付けて作る。例：User::factory()->withPermissions(['photo.manage'])->create()
     *
     * @param  array<Permission|string>  $permissions
     */
    public function withPermissions(array $permissions)
    {
        return $this->afterCreating(fn (User $user) => $user->grantPermissions($permissions));
    }

    /** システム管理者（スタッフ・権限の管理＝全部）として作る */
    public function systemAdmin()
    {
        return $this->state(fn () => ['attendance_role' => LegacyRolePermissions::SYSTEM_ADMIN]);
    }

    /** 今の役割（shop_manager など）と同じ権限で作る */
    public function legacyRole(?string $role, bool $canEditCredit = false)
    {
        return $this->state(fn () => ['attendance_role' => $role, 'can_edit_credit' => $canEditCredit]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     *
     * @return static
     */
    public function unverified()
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
