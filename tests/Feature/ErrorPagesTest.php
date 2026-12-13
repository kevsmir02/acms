<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_missing_web_route_renders_branded_404_with_recovery_actions_while_json_stays_json(): void
    {
        $webResponse = $this->get('/nonexistent-acms-route-check');

        $webResponse->assertStatus(404);
        $webResponse->assertSee('HTTP 404', false);
        $webResponse->assertSee('Page not found');
        $webResponse->assertSee('Angeles City Medical Society');
        $webResponse->assertSee('/images/brand/acms-seal.png', false);
        $webResponse->assertSee('Go to your workspace');

        $jsonResponse = $this->getJson('/nonexistent-acms-route-check');

        $jsonResponse->assertStatus(404);
        $jsonResponse->assertHeader('content-type', 'application/json');
    }

    public function test_branded_419_and_500_error_views_render_cleanly_with_recovery_actions(): void
    {
        $sessionExpiredHtml = view('errors.419')->render();

        $this->assertStringContainsString('HTTP 419', $sessionExpiredHtml);
        $this->assertStringContainsString('Session expired', $sessionExpiredHtml);
        $this->assertStringContainsString('Sign in', $sessionExpiredHtml);
        $this->assertStringNotContainsString('Reload page', $sessionExpiredHtml);
        $this->assertStringContainsString('/images/brand/acms-seal.png', $sessionExpiredHtml);

        $serverErrorHtml = view('errors.500')->render();

        $this->assertStringContainsString('HTTP 500', $serverErrorHtml);
        $this->assertStringContainsString('Something went wrong', $serverErrorHtml);
        $this->assertStringContainsString('Try again', $serverErrorHtml);
        $this->assertStringContainsString('Go to your workspace', $serverErrorHtml);
        $this->assertStringContainsString('/images/brand/acms-seal.png', $serverErrorHtml);
    }

    public function test_419_and_500_from_post_only_endpoint_link_only_to_valid_200_pages(): void
    {
        Route::middleware('web')->post('/_test/post-only-419', static function (): never {
            abort(419);
        });
        Route::middleware('web')->post('/_test/post-only-500', static function (): never {
            abort(500);
        });

        $response419 = $this->from('/login')->post('/_test/post-only-419');
        $response419->assertStatus(419);
        $response419->assertSee('Sign in');
        $response419->assertDontSee('Reload page');
        $response419->assertDontSee('/_test/post-only-419', false);

        $content419 = $response419->getContent();
        $this->assertIsString($content419);

        $links419 = $this->extractAnchorHrefs($content419);
        $this->assertSame(['/login'], $links419);

        foreach ($links419 as $href) {
            $this->followingRedirects()->get($href)->assertOk();
        }

        $response500 = $this->from('/login')->post('/_test/post-only-500');
        $response500->assertStatus(500);
        $response500->assertSee('Try again');
        $response500->assertSee('Go to your workspace');
        $response500->assertDontSee('/_test/post-only-500', false);

        $content500 = $response500->getContent();
        $this->assertIsString($content500);

        $links500 = $this->extractAnchorHrefs($content500);
        $this->assertCount(2, $links500);
        $this->assertStringEndsWith('/login', $links500[0]);
        $this->assertSame('/', $links500[1]);

        foreach ($links500 as $href) {
            $this->followingRedirects()->get($href)->assertOk();
        }
    }

    /**
     * @return list<string>
     */
    private function extractAnchorHrefs(string $html): array
    {
        preg_match_all('/<a\s[^>]*href="([^"]+)"/i', $html, $matches);

        return $matches[1];
    }
}
