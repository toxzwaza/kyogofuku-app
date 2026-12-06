<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * 新規登録（/register）は閉じている（2026-12-06 権限整備 段階0）。
 * スタッフの登録は「スタッフ管理」（システム管理者のみ）で行う。
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_route_is_not_defined(): void
    {
        $this->assertFalse(Route::has('register'));
    }

    public function test_registration_screen_is_not_found(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_posting_to_register_does_not_create_user(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertNotFound();
        $this->assertGuest();
        $this->assertFalse(User::where('email', 'test@example.com')->exists());
    }
}
