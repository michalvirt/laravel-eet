<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SetsEnvironment;
use Tests\TestCase;

/** Both switches off, which is how the application ships. */
class SignInDefaultsTest extends TestCase
{
    use RefreshDatabase, SetsEnvironment;

    protected function setUp(): void
    {
        $this->setEnvironment(['TWO_FACTOR_ENABLED' => 'false', 'REGISTRATION_ENABLED' => 'false']);
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->restoreEnvironment();
    }

    public function test_registration_does_not_exist(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'A', 'email' => 'a@example.test'])->assertNotFound();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('features.registration', false));
    }

    public function test_two_factor_does_not_exist_even_for_an_account_that_had_it(): void
    {
        $user = User::factory()->founder()->create(['email' => 'a@example.test']);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => 'A@Example.test', 'password' => 'password'])->assertRedirect('/documents');

        $this->assertAuthenticatedAs($user);
        $this->get('/two-factor/setup')->assertNotFound();
        $this->post('/user/two-factor-authentication')->assertNotFound();
        $this->get('/two-factor-challenge')->assertNotFound();
        $this->get('/documents')->assertRedirect('/companies/create');
    }

    public function test_wrong_password_is_reported_in_czech(): void
    {
        User::factory()->create(['email' => 'a@example.test']);

        $this->post('/login', ['email' => 'a@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'E-mail nebo heslo nejsou správné.']);
        $this->assertGuest();
    }

    public function test_forgotten_password_can_be_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'a@example.test']);
        $user->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => now()->subDay()])->save();

        $this->post('/forgot-password', ['email' => 'a@example.test'])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);

        $this->post('/reset-password', [
            'token' => Password::createToken($user),
            'email' => 'a@example.test',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertRedirect('/login');

        $this->assertFalse($user->fresh()->must_change_password);
        $this->post('/login', ['email' => 'a@example.test', 'password' => 'brand-new-password'])->assertRedirect('/documents');
    }
}
