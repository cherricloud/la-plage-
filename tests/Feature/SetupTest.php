<?php

namespace Tests\Feature;

use App\Models\User;

class SetupTest extends PmsTestCase
{
    public function test_setup_creates_one_owner_then_disappears(): void
    {
        $this->get('/setup')->assertOk();
        $this->post('/setup', ['name' => 'Alfred', 'email' => 'Owner@Example.test', 'password' => 'long-enough-pass', 'password_confirmation' => 'long-enough-pass'])->assertOk();
        $this->assertTrue(User::sole()->is_owner);
        $this->get('/setup')->assertNotFound();
        $this->post('/setup', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'long-enough-pass', 'password_confirmation' => 'long-enough-pass'])->assertNotFound();
        $this->assertSame(1, User::count());
    }
}
