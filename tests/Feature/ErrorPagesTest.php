<?php

namespace Tests\Feature;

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
        $this->assertStringContainsString('Reload page', $sessionExpiredHtml);
        $this->assertStringContainsString('/images/brand/acms-seal.png', $sessionExpiredHtml);

        $serverErrorHtml = view('errors.500')->render();

        $this->assertStringContainsString('HTTP 500', $serverErrorHtml);
        $this->assertStringContainsString('Something went wrong', $serverErrorHtml);
        $this->assertStringContainsString('Try again', $serverErrorHtml);
        $this->assertStringContainsString('Go to your workspace', $serverErrorHtml);
        $this->assertStringContainsString('/images/brand/acms-seal.png', $serverErrorHtml);
    }
}
