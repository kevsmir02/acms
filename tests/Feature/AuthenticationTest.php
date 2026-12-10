<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        RateLimiter::clear('test@example.com|127.0.0.1');
    }

    public function test_guest_can_view_login_page(): void
    {
        $response = $this->get('/login');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('auth/login')
                ->where('auth.account', null)
            );
    }

    public function test_activated_member_can_sign_in_and_session_id_is_regenerated(): void
    {
        $member = Member::factory()->create();
        $user = User::factory()->forMember($member)->create([
            'email' => 'active.member@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);

        $this->assertTrue(Hash::isHashed($user->getRawOriginal('password')));
        $this->assertNotSame('FreshSecret!2026', $user->getRawOriginal('password'));

        $this->get('/login')->assertOk();
        $sessionIdBeforeLogin = session()->getId();

        $response = $this->post('/login', [
            'email' => 'ACTIVE.MEMBER@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);

        $response->assertRedirect('/profile');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($sessionIdBeforeLogin, session()->getId());
    }

    public function test_invalid_credentials_and_unactivated_accounts_produce_identical_generic_error(): void
    {
        $member = Member::factory()->create();
        User::factory()->forMember($member)->create([
            'email' => 'activated@synthetic.acms.test',
            'password' => 'ValidPass!2026',
        ]);

        User::factory()->unactivated()->create([
            'email' => 'pending@synthetic.acms.test',
            'password' => 'ValidPass!2026',
        ]);

        $wrongPasswordResponse = $this->from('/login')->post('/login', [
            'email' => 'activated@synthetic.acms.test',
            'password' => 'WrongPass!2026',
        ]);
        $wrongPasswordResponse->assertRedirect('/login')->assertSessionHasErrors('email');
        $wrongPasswordError = session('errors')->first('email');
        $this->assertGuest();

        $unknownEmailResponse = $this->from('/login')->post('/login', [
            'email' => 'nobody@synthetic.acms.test',
            'password' => 'WrongPass!2026',
        ]);
        $unknownEmailResponse->assertRedirect('/login')->assertSessionHasErrors('email');
        $unknownEmailError = session('errors')->first('email');
        $this->assertGuest();

        $unactivatedResponse = $this->from('/login')->post('/login', [
            'email' => 'pending@synthetic.acms.test',
            'password' => 'ValidPass!2026',
        ]);
        $unactivatedResponse->assertRedirect('/login')->assertSessionHasErrors('email');
        $unactivatedError = session('errors')->first('email');
        $this->assertGuest();

        $this->assertSame($wrongPasswordError, $unknownEmailError);
        $this->assertSame($wrongPasswordError, $unactivatedError);
    }

    public function test_login_attempts_are_bounded_by_rate_limiter(): void
    {
        User::factory()->create([
            'email' => 'throttled@synthetic.acms.test',
            'password' => 'ValidPass!2026',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/login', [
                'email' => 'throttled@synthetic.acms.test',
                'password' => 'InvalidPass!'.$attempt,
            ])->assertRedirect();
        }

        $this->post('/login', [
            'email' => 'throttled@synthetic.acms.test',
            'password' => 'InvalidPass!6',
        ])->assertStatus(429);

        $this->assertGuest();
    }

    public function test_sign_out_invalidates_session_and_revokes_access(): void
    {
        $member = Member::factory()->create();
        User::factory()->forMember($member)->create([
            'email' => 'signout@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);

        $loginResponse = $this->post('/login', [
            'email' => 'signout@synthetic.acms.test',
            'password' => 'FreshSecret!2026',
        ]);
        $loginResponse->assertRedirect('/profile');

        $sessionCookieName = (string) config('session.cookie');
        $sessionIdBeforeLogout = session()->getId();
        $csrfTokenBeforeLogout = session()->token();

        $this->assertDatabaseHas('sessions', [
            'id' => $sessionIdBeforeLogout,
        ]);

        $logoutResponse = $this
            ->withCookie($sessionCookieName, $sessionIdBeforeLogout)
            ->post('/logout');

        $logoutResponse->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame($sessionIdBeforeLogout, session()->getId());
        $this->assertNotSame($csrfTokenBeforeLogout, session()->token());

        $this->assertDatabaseMissing('sessions', [
            'id' => $sessionIdBeforeLogout,
        ]);

        $this
            ->withCookie($sessionCookieName, $sessionIdBeforeLogout)
            ->get('/profile')
            ->assertRedirect('/login');
    }

    public function test_disabled_fortify_routes_are_not_exposed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password', [])->assertNotFound();
        $this->get('/reset-password/fake-token')->assertNotFound();
    }

    public function test_csrf_protection_middleware_is_enforced_on_login_and_logout_routes(): void
    {
        $routes = app('router')->getRoutes();
        $loginRoute = $routes->getByName('login.store');
        $logoutRoute = $routes->getByName('logout');

        $this->assertNotNull($loginRoute);
        $this->assertNotNull($logoutRoute);

        $this->assertContains('web', $loginRoute->gatherMiddleware());
        $this->assertContains('web', $logoutRoute->gatherMiddleware());

        $kernel = app(Kernel::class);
        $webGroup = $kernel->getMiddlewareGroups()['web'] ?? [];

        $this->assertContains(
            PreventRequestForgery::class,
            $webGroup,
        );
    }

    public function test_session_cookie_security_defaults_are_hardened_for_deployed_environments(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));

        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$config = require 'config/session.php';
echo json_encode([
    'secure' => $config['secure'],
    'http_only' => $config['http_only'],
    'same_site' => $config['same_site'],
]);
PHP;

        $process = new Process(
            ['php', '-r', $script],
            base_path(),
            [
                'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
                'APP_ENV' => 'production',
                'SESSION_SECURE_COOKIE' => false,
            ],
        );
        $process->run();

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());

        /** @var array{secure: bool, http_only: bool, same_site: string} $productionSessionConfig */
        $productionSessionConfig = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertTrue($productionSessionConfig['secure']);
        $this->assertTrue($productionSessionConfig['http_only']);
        $this->assertSame('lax', $productionSessionConfig['same_site']);
    }
}
