<?php

namespace Tests\Feature;

use Tests\TestCase;

class RegisterTest extends TestCase
{
    public function test_endpoint_register_tersedia(): void
    {
        $response = $this->postJson('/api/mitra/register', []);

        $response->assertStatus(422);
    }
}