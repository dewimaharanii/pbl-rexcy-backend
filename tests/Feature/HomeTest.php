<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_aplikasi_dapat_diakses(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}