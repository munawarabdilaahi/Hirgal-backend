<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PDOException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_check_returns_successful_standardized_json(): void
    {
        $response = $this->getJson(route('api.v1.health'));

        $response->assertOk()
            ->assertExactJson([
                'success' => true,
                'message' => 'System is healthy',
                'data' => ['status' => 'healthy'],
            ]);
    }

    public function test_database_failure_returns_503_without_exposing_details(): void
    {
        Exceptions::fake();
        DB::shouldReceive('connection->getPdo')->once()->andThrow(new PDOException('Internal database diagnostic'));

        $this->getJson(route('api.v1.health'))
            ->assertServiceUnavailable()
            ->assertExactJson([
                'success' => true,
                'message' => 'System is degraded',
                'data' => ['status' => 'degraded'],
            ]);

        Exceptions::assertReported(PDOException::class);
    }
}
