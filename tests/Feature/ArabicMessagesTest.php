<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArabicMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_validation_messages_are_arabic(): void
    {
        $this->post('/login', [])->assertSessionHasErrors(['login' => 'أدخل اسم المستخدم أو البريد الإلكتروني.']);
    }

    public function test_password_change_messages_are_arabic(): void
    {
        $u = User::factory()->create(['password' => 'secret-pass-1']);
        $this->actingAs($u)->put('/password/change', ['current_password' => 'wrong', 'password' => 'x', 'password_confirmation' => 'y'])
            ->assertSessionHasErrors(['current_password' => 'كلمة المرور الحالية غير صحيحة.']);
    }
}
