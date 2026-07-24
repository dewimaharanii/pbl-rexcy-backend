<?php

namespace Tests\Feature;

use Tests\TestCase;

class LoginTest extends TestCase
{
    public function test_endpoint_login_tersedia(): void
    {
        $response = $this->postJson('/api/mitra/login', []);

        $response->assertStatus(422);
    }
}