<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    public function test_login_attempts_are_limited_per_account_not_per_network(): void
    {
        $login = fn (string $email) => $this->post(route('login'), ['email' => $email, 'password' => 'salah']);
        foreach (range(1, 5) as $attempt) {
            $login('guru@example.test')->assertRedirect();
        }
        $login('GURU@example.test')->assertTooManyRequests();
        $login('lain@example.test')->assertRedirect();
    }

    public function test_one_network_cannot_try_endless_accounts(): void
    {
        foreach (range(1, 60) as $number) {
            $this->post(route('login'), ['email' => "akun{$number}@example.test", 'password' => 'salah'])->assertRedirect();
        }
        $this->post(route('login'), ['email' => 'akun61@example.test', 'password' => 'salah'])->assertTooManyRequests();
    }
}
