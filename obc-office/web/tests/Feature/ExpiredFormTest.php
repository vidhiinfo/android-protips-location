<?php

namespace Tests\Feature;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ExpiredFormTest extends TestCase
{
    public function test_expired_login_form_returns_to_login_with_a_message(): void
    {
        Route::post('/login', fn () => throw new TokenMismatchException('CSRF token mismatch.'))->middleware('web');

        $this->post('/login', ['username' => 'admin', 'password' => 'x'])
            ->assertRedirect(url('/login'))
            ->assertSessionHas('error');
        $this->assertSame('admin', session()->getOldInput('username'));
        $this->assertNull(session()->getOldInput('password'));
    }

    public function test_cookie_is_named_and_scoped_for_this_app(): void
    {
        $this->assertSame('obc_office_session', config('session.cookie'));
    }
}
