<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_application_returns_a_successful_response(): void
    {
        Http::fake([
            'http://127.0.0.1:8001/*' => Http::response(null, 500),
        ]);

        $response = $this->get('/');

        $response->assertOk();
    }
}
