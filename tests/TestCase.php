<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function confirmActionToken(\App\Models\User $user, string $actionKey, string $password = 'password'): string
    {
        $response = $this->actingAs($user)->postJson(route('action-password-confirm.store'), [
            'password' => $password,
            'action_key' => $actionKey,
        ]);

        return (string) $response->json('confirm_token');
    }
}
