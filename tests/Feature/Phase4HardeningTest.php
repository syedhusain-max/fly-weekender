<?php

namespace Tests\Feature;

use App\Services\AI\GeminiIntentParser;
use Database\Seeders\TravelReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase4HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TravelReferenceSeeder::class);
    }

    public function test_security_headers_are_present_on_web_responses(): void
    {
        foreach (['/', '/disclosure'] as $uri) {
            $response = $this->get($uri);
            $response->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->assertHeader('Permissions-Policy', 'geolocation=(), microphone=(), camera=()');
        }
    }

    public function test_health_endpoint_reports_seeded_database_status(): void
    {
        $response = $this->getJson('/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure([
                'status',
                'app',
                'airports',
                'visa_rules',
                'daily_gemini_calls',
                'daily_gemini_cap',
                'timestamp',
            ]);
    }

    public function test_telemetry_requires_token_in_production_and_allows_testing(): void
    {
        $this->get('/telemetry')->assertOk();

        app()->detectEnvironment(fn (): string => 'production');
        config()->set('travel.telemetry_token', 'prod-secret-token');

        $this->get('/telemetry')->assertForbidden();
        $this->withHeader('X-Telemetry-Token', 'wrong-token')->get('/telemetry')->assertForbidden();
        $this->withHeader('X-Telemetry-Token', 'prod-secret-token')->get('/telemetry')->assertOk();
    }

    public function test_dual_api_failure_drill_degrades_gracefully_with_error_code(): void
    {
        config()->set('travel.ai_parser', 'gemini');
        config()->set('travel.gemini.api_key', 'test-key');
        config()->set('travel.gemini.cache_parses', false);
        config()->set('travel.flight_provider', 'duffel');
        config()->set('travel.duffel.access_token', 'duffel_test_token');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'down'], 500),
            'api.duffel.com/*' => Http::response(['errors' => [['message' => 'down']]], 503),
        ]);

        $response = $this->get('/?q='.urlencode('Dubai Indian passport 3 days 1500 AED'));

        $response->assertOk();
        $response->assertDontSee('Graceful Fallback');
        $response->assertSee('No live price');

        $this->assertDatabaseHas('search_logs', [
            'parser_used' => 'rule_fallback',
            'provider_used' => 'none',
            'had_fallback' => 1,
            'error_code' => 'gemini_http_error',
        ]);
    }

    public function test_health_reports_why_gemini_failed_without_exposing_the_message(): void
    {
        config()->set('travel.gemini.api_key', 'bad-key');
        config()->set('travel.gemini.cache_parses', false);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => [
                'status' => 'INVALID_ARGUMENT',
                'message' => 'API key not valid for project 12345',
                'details' => [['reason' => 'API_KEY_INVALID']],
            ]], 400),
        ]);

        $intent = app(GeminiIntentParser::class)->parse('somewhere chill next weekend');

        $this->assertTrue($intent->hadFallback);
        Http::assertSentCount(1);
        $this->getJson('/health')
            ->assertJsonPath('gemini_status.status', 'http_400 API_KEY_INVALID')
            ->assertJsonPath('gemini_status.last_http_status', 400)
            ->assertJsonPath('gemini_status.model_used', 'gemini-3.5-flash-lite')
            ->assertDontSee('12345');
    }

    public function test_health_reports_a_gemini_timeout(): void
    {
        config()->set('travel.gemini.api_key', 'test-key');
        config()->set('travel.gemini.cache_parses', false);

        Http::fake(['generativelanguage.googleapis.com/*' => Http::failedConnection()]);

        $intent = app(GeminiIntentParser::class)->parse('somewhere chill next weekend');

        $this->assertTrue($intent->hadFallback);
        $this->getJson('/health')
            ->assertJsonPath('gemini_status.status', 'timeout_or_connection_error')
            ->assertJsonPath('gemini_status.model_used', 'gemini-3.5-flash-lite');
    }

    public function test_database_backup_command_creates_and_prunes_sqlite_backups(): void
    {
        $tmpDir = storage_path('framework/testing/backups_'.uniqid('', true));
        File::ensureDirectoryExists($tmpDir);

        $sourceDb = $tmpDir.DIRECTORY_SEPARATOR.'source.sqlite';
        file_put_contents($sourceDb, 'sqlite-dummy-content');
        config()->set('database.connections.sqlite.database', $sourceDb);

        try {
            // Seed 2 older fake backups so --keep=2 prunes the oldest when creating the 3rd
            file_put_contents($tmpDir.'/fly-weekender-20260101-000001.sqlite', 'old-1');
            file_put_contents($tmpDir.'/fly-weekender-20260102-000001.sqlite', 'old-2');

            $this->artisan('travel:backup-db', [
                '--keep' => 2,
                '--dir' => $tmpDir,
            ])->assertExitCode(0);

            $remaining = glob($tmpDir.'/fly-weekender-*.sqlite') ?: [];
            $this->assertCount(2, $remaining);
            $this->assertFileDoesNotExist($tmpDir.'/fly-weekender-20260101-000001.sqlite');
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_preflight_checklist_command_audits_all_16_items(): void
    {
        $this->artisan('travel:preflight')
            ->expectsOutputToContain('End-to-end live test on mobile & desktop')
            ->expectsOutputToContain('Preflight Summary:')
            ->assertExitCode(0);
    }
}
