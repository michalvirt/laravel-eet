<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Tests\Support\SetsEnvironment;
use Tests\TestCase;

class SignInSwitchedOnTest extends TestCase
{
    use RefreshDatabase, SetsEnvironment;

    protected function setUp(): void
    {
        $this->setEnvironment(['TWO_FACTOR_ENABLED' => 'true', 'REGISTRATION_ENABLED' => 'true']);
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->restoreEnvironment();
    }

    public function test_a_registered_account_may_found_a_company(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('features.registration', true));

        $this->post('/register', [
            'name' => 'Nová Osoba',
            'email' => 'new@example.test',
            'password' => 'long-enough-password',
            'password_confirmation' => 'long-enough-password',
        ])->assertRedirect('/documents');

        $this->assertTrue(User::query()->sole()->can_create_companies);
    }

    public function test_sign_in_asks_for_the_second_factor_and_accepts_a_recovery_code(): void
    {
        $user = User::factory()->create(['email' => 'a@example.test']);
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => 'a@example.test', 'password' => 'password'])
            ->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['recovery_code' => $user->recoveryCodes()[0]])->assertRedirect('/documents');

        $this->assertAuthenticatedAs($user);
    }
}
