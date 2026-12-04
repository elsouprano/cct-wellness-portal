<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        URL::forceScheme(null);
        DB::prohibitDestructiveCommands(false);

        parent::tearDown();
    }

    public function test_trusted_proxy_config_defaults_and_parses_variants_for_config_cache(): void
    {
        $this->assertSame(['127.0.0.1', '::1'], config('trustedproxy.proxies'));
        $this->assertStringNotContainsString(
            "env('TRUSTED_PROXIES'",
            file_get_contents(base_path('bootstrap/app.php'))
        );

        $originalEnv = $_ENV['TRUSTED_PROXIES'] ?? null;
        $originalServer = $_SERVER['TRUSTED_PROXIES'] ?? null;
        $originalGetenv = getenv('TRUSTED_PROXIES');

        try {
            putenv('TRUSTED_PROXIES=10.0.0.1, 10.0.0.0/8');
            $_ENV['TRUSTED_PROXIES'] = '10.0.0.1, 10.0.0.0/8';
            $_SERVER['TRUSTED_PROXIES'] = '10.0.0.1, 10.0.0.0/8';

            $cidrConfig = require config_path('trustedproxy.php');
            $this->assertSame(['10.0.0.1', '10.0.0.0/8'], $cidrConfig['proxies']);

            putenv('TRUSTED_PROXIES=*');
            $_ENV['TRUSTED_PROXIES'] = '*';
            $_SERVER['TRUSTED_PROXIES'] = '*';

            $wildcardConfig = require config_path('trustedproxy.php');
            $this->assertSame('*', $wildcardConfig['proxies']);

            $exported = var_export($wildcardConfig, true);
            $this->assertIsString($exported);
            $this->assertStringNotContainsString('Closure', $exported);
        } finally {
            if ($originalGetenv === false) {
                putenv('TRUSTED_PROXIES');
            } else {
                putenv('TRUSTED_PROXIES=' . $originalGetenv);
            }

            if ($originalEnv === null) {
                unset($_ENV['TRUSTED_PROXIES']);
            } else {
                $_ENV['TRUSTED_PROXIES'] = $originalEnv;
            }

            if ($originalServer === null) {
                unset($_SERVER['TRUSTED_PROXIES']);
            } else {
                $_SERVER['TRUSTED_PROXIES'] = $originalServer;
            }
        }
    }

    public function test_local_http_behavior_does_not_force_https_or_emit_hsts(): void
    {
        $originalEnv = $this->app['env'];
        $originalAppUrl = config('app.url');

        try {
            $this->app['env'] = 'local';
            config(['app.url' => 'http://localhost']);
            (new AppServiceProvider($this->app))->boot();

            $this->assertStringStartsWith('http://', route('login'));

            $response = $this->get('/login');
            $response->assertOk();
            $response->assertHeaderMissing('Strict-Transport-Security');
            $response->assertHeaderMissing('X-Robots-Tag');
            $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
            $response->assertHeader('X-Frame-Options', 'DENY');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->assertHeaderMissing('X-Powered-By');

            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertMatchesRegularExpression("/script-src[^;]*'nonce-[A-Za-z0-9]{32}'/", $csp);
            $this->assertStringNotContainsString('upgrade-insecure-requests', $csp);
        } finally {
            $this->app['env'] = $originalEnv;
            config(['app.url' => $originalAppUrl]);
            URL::forceScheme(null);
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_staging_https_forces_https_urls_signed_links_and_noindex_without_hsts(): void
    {
        $originalEnv = $this->app['env'];
        $originalAppUrl = config('app.url');

        try {
            $this->app['env'] = 'staging';
            config(['app.url' => 'https://staging.cct-wellness.example']);
            (new AppServiceProvider($this->app))->boot();

            $resetUrl = route('password.reset', ['token' => 'sample-token', 'email' => 'student@citycollegeoftagaytay.edu.ph']);
            $signedVerifyUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(60),
                ['id' => 1, 'hash' => sha1('student@citycollegeoftagaytay.edu.ph')]
            );

            $this->assertStringStartsWith('https://', $resetUrl);
            $this->assertStringStartsWith('https://', $signedVerifyUrl);

            $response = $this->get('/login');
            $response->assertOk();
            $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $response->assertHeaderMissing('Strict-Transport-Security');
        } finally {
            $this->app['env'] = $originalEnv;
            config(['app.url' => $originalAppUrl]);
            URL::forceScheme(null);
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_production_emits_hsts_only_for_trusted_https_requests_and_blocks_indexing(): void
    {
        $originalEnv = $this->app['env'];
        $originalAppUrl = config('app.url');
        $originalProxies = config('trustedproxy.proxies');

        try {
            $this->app['env'] = 'production';
            config([
                'app.url' => 'https://wellness.citycollegeoftagaytay.edu.ph',
                'trustedproxy.proxies' => '*',
            ]);
            (new AppServiceProvider($this->app))->boot();

            // Plain HTTP request without forwarded HTTPS must NOT receive HSTS
            $httpResponse = $this->get('http://wellness.citycollegeoftagaytay.edu.ph/login');
            $httpResponse->assertOk();
            $httpResponse->assertHeaderMissing('Strict-Transport-Security');

            // Untrusted proxy forwarding X-Forwarded-Proto: https must NOT receive HSTS
            config(['trustedproxy.proxies' => ['10.0.0.1']]);
            $untrustedResponse = $this->withHeaders([
                'X-Forwarded-Proto' => 'https',
            ])->get('http://wellness.citycollegeoftagaytay.edu.ph/login');
            $untrustedResponse->assertOk();
            $untrustedResponse->assertHeaderMissing('Strict-Transport-Security');

            // HTTPS request recognized via trusted proxy receives HSTS without includeSubDomains/preload
            config(['trustedproxy.proxies' => '*']);
            $httpsResponse = $this->withHeaders([
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Port' => '443',
            ])->get('http://wellness.citycollegeoftagaytay.edu.ph/login');

            $httpsResponse->assertOk();
            $httpsResponse->assertHeader('Strict-Transport-Security', 'max-age=31536000');
            $hsts = (string) $httpsResponse->headers->get('Strict-Transport-Security');
            $this->assertStringNotContainsString('includeSubDomains', $hsts);
            $this->assertStringNotContainsString('preload', $hsts);
            $httpsResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

            $csp = (string) $httpsResponse->headers->get('Content-Security-Policy');
            $this->assertStringContainsString('upgrade-insecure-requests', $csp);
        } finally {
            $this->app['env'] = $originalEnv;
            config([
                'app.url' => $originalAppUrl,
                'trustedproxy.proxies' => $originalProxies,
            ]);
            URL::forceScheme(null);
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_robots_txt_discourages_indexing(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('User-agent: *', $robots);
        $this->assertStringContainsString('Disallow: /', $robots);
    }

    public function test_signed_email_verification_url_is_accepted_behind_trusted_https_proxy(): void
    {
        $originalEnv = $this->app['env'];
        $originalAppUrl = config('app.url');
        $originalProxies = config('trustedproxy.proxies');

        try {
            $this->app['env'] = 'staging';
            config([
                'app.url' => 'https://staging.cct-wellness.example',
                'trustedproxy.proxies' => ['127.0.0.1'],
            ]);
            (new AppServiceProvider($this->app))->boot();
            URL::forceRootUrl('https://staging.cct-wellness.example');

            $user = User::factory()->unverified()->create();
            Event::fake([Verified::class]);

            $verificationUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes(60),
                ['id' => $user->id, 'hash' => sha1($user->email)]
            );
            $this->assertStringStartsWith('https://staging.cct-wellness.example/', $verificationUrl);

            // Simulate TLS-terminated proxy forwarding HTTP with X-Forwarded-Proto: https
            $proxiedHttpUrl = preg_replace('/^https:/', 'http:', $verificationUrl);
            $response = $this->actingAs($user)
                ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
                ->withHeaders([
                    'X-Forwarded-Host' => 'staging.cct-wellness.example',
                    'X-Forwarded-Proto' => 'https',
                    'X-Forwarded-Port' => '443',
                ])
                ->get($proxiedHttpUrl);

            Event::assertDispatched(Verified::class);
            $this->assertTrue($user->fresh()->hasVerifiedEmail());
            $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
        } finally {
            $this->app['env'] = $originalEnv;
            config([
                'app.url' => $originalAppUrl,
                'trustedproxy.proxies' => $originalProxies,
            ]);
            URL::forceRootUrl(null);
            URL::forceScheme(null);
            DB::prohibitDestructiveCommands(false);
        }
    }
}
