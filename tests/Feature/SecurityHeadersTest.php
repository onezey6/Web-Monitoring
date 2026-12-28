<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_returns_security_headers_anti_indexing_and_sri_assets(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $response->assertHeader('Permissions-Policy', 'geolocation=(self), microphone=(), camera=()');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->assertHeaderMissing('Strict-Transport-Security');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("frame-src 'self' https: http:", $csp);

        $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $response->assertSee('js/tailwindcss-3.4.17.js', false);
        $response->assertSee('fonts/fonts.css', false);
        $response->assertSee('integrity="sha384-', false);
        $response->assertDontSee('https://cdn.tailwindcss.com', false);
        $response->assertDontSee('https://fonts.googleapis.com', false);
    }

    public function test_https_request_includes_hsts_header_and_restricts_frame_src_to_https(): void
    {
        $response = $this->withServerVariables(['HTTPS' => 'on'])
            ->get('https://monitorbos.id/login');

        $response->assertOk();
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-src 'self' https:", $csp);
        $this->assertStringNotContainsString("frame-src 'self' https: http:", $csp);
    }

    public function test_cloudflare_forwarded_https_request_includes_hsts_header(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-Proto' => 'https',
        ])->get('/login');

        $response->assertOk();
        $response->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_authenticated_api_response_includes_security_and_anti_indexing_headers(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/cameras');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    }

    public function test_robots_txt_disallows_all_crawlers(): void
    {
        $content = (string) file_get_contents(public_path('robots.txt'));

        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /', $content);
    }
}
