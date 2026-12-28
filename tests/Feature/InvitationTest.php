<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\Users\InviteUserAction;
use App\Domain\Identity\CompanyRole;
use App\Mail\CompanyAccessMail;
use App\Mail\UserInvitationMail;
use App\Models\AuditLog;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Support\BuildsCompany;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use BuildsCompany, RefreshDatabase;

    public function test_invited_person_signs_in_with_the_generated_password_and_must_replace_it(): void
    {
        Mail::fake();
        $built = $this->buildCompany(eet: false);
        $this->asAdmin($built)->post('/settings/users', ['name' => 'Petr', 'email' => 'Petr@Example.test', 'role' => 'user'])
            ->assertSessionHasNoErrors();
        $password = $this->sentPassword();
        $invited = User::query()->where('email', 'petr@example.test')->sole();
        $this->assertSame(CompanyRole::User, $built['company']->membershipFor($invited)?->role);
        $this->assertFalse($invited->can_create_companies);
        $this->assertEqualsWithDelta(48, now()->diffInHours($invited->temporary_password_expires_at), 0.1);
        $this->assertStringNotContainsString($password, (string) json_encode(AuditLog::query()->withoutGlobalScope('company')->get()));
        auth()->logout();
        $this->flushSession();

        $this->post('/login', ['email' => 'petr@example.test', 'password' => $password])->assertRedirect('/documents');
        $this->get('/documents')->assertRedirect('/password/change');
        $this->get('/companies')->assertRedirect('/password/change');
        $this->put('/user/profile-information', ['name' => 'X', 'email' => 'x@example.test'])->assertRedirect('/password/change');
        $this->post('/password/change', ['password' => $password, 'password_confirmation' => $password])
            ->assertSessionHasErrors('password');
        $this->post('/password/change', ['password' => 'my-own-password-1', 'password_confirmation' => 'my-own-password-1'])
            ->assertRedirect();

        $this->assertFalse($invited->fresh()->must_change_password);
        $this->get('/documents')->assertRedirect('/companies/select');
    }

    public function test_queued_invitation_keeps_the_password_encrypted(): void
    {
        config(['queue.default' => 'database']);
        $built = $this->buildCompany(eet: false);

        $this->asAdmin($built)->post('/settings/users', ['name' => 'Petr', 'email' => 'petr@example.test', 'role' => 'user']);

        $job = DB::table('jobs')->where('queue', 'mail')->sole();
        $this->assertContains(ShouldBeEncrypted::class, class_implements(UserInvitationMail::class));
        $this->assertStringNotContainsString('petr@example.test', $job->payload);
        $this->assertStringNotContainsString('temporary', $job->payload);
    }

    public function test_expired_invitation_cannot_be_used_until_it_is_sent_again(): void
    {
        Mail::fake();
        $built = $this->buildCompany(eet: false);
        $this->asAdmin($built)->post('/settings/users', ['name' => 'Petr', 'email' => 'petr@example.test', 'role' => 'user']);
        $old = $this->sentPassword();
        $member = $this->member('petr@example.test');
        $this->travel(49)->hours();
        auth()->logout();
        $this->flushSession();

        $this->post('/login', ['email' => 'petr@example.test', 'password' => $old])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->asAdmin($built)->post("/settings/users/{$member->id}/resend")->assertSessionHasNoErrors();
        $new = Mail::queued(UserInvitationMail::class)->last()->password;
        auth()->logout();
        $this->flushSession();

        $this->assertNotSame($old, $new);
        $this->post('/login', ['email' => 'petr@example.test', 'password' => $new])->assertRedirect('/documents');
    }

    public function test_existing_account_is_only_linked_and_keeps_its_password(): void
    {
        Mail::fake();
        $built = $this->buildCompany(eet: false);
        $other = $this->buildCompany(eet: false, ico: '00177041');
        $hash = $other['user']->password;

        $this->asAdmin($built)->post('/settings/users', ['name' => 'Ignorováno', 'email' => $other['user']->email, 'role' => 'admin'])
            ->assertSessionHasNoErrors();

        $this->assertSame($hash, $other['user']->fresh()->password);
        Mail::assertQueued(CompanyAccessMail::class);
        Mail::assertNotQueued(UserInvitationMail::class);
        $this->post('/settings/users', ['name' => 'X', 'email' => $other['user']->email, 'role' => 'user'])
            ->assertSessionHasErrors('email');
        $this->post('/settings/users/'.$this->member($other['user']->email, $built['company']->id)->id.'/resend')->assertSessionHasErrors('member');
    }

    public function test_the_last_administrator_cannot_be_demoted_or_removed(): void
    {
        $built = $this->buildCompany(eet: false);
        $self = $this->member($built['user']->email);

        $this->asAdmin($built)->put("/settings/users/{$self->id}", ['role' => 'user'])->assertSessionHasErrors('member');
        $this->delete("/settings/users/{$self->id}")->assertSessionHasErrors('member');

        $this->assertSame(CompanyRole::Admin, $self->fresh()->role);
    }

    public function test_removed_user_loses_access(): void
    {
        $built = $this->buildCompany(eet: false);
        $seller = User::factory()->create();
        $member = CompanyUser::query()->create(['company_id' => $built['company']->id, 'user_id' => $seller->id, 'role' => 'user']);
        $seller->forceFill(['default_company_id' => $built['company']->id])->save();

        $this->asAdmin($built)->delete("/settings/users/{$member->id}")->assertSessionHasNoErrors();

        $this->assertNull($seller->fresh()->default_company_id);
        $this->actingAs($seller)->get('/documents')->assertRedirect('/no-access');
        $this->get('/no-access')->assertOk();
    }

    public function test_member_of_another_company_cannot_be_managed(): void
    {
        $built = $this->buildCompany(eet: false);
        $other = $this->buildCompany(eet: false, ico: '00177041');
        $foreign = $this->member($other['user']->email);

        $this->asAdmin($built)->delete("/settings/users/{$foreign->id}")->assertNotFound();
        $this->put("/settings/users/{$foreign->id}", ['role' => 'user'])->assertNotFound();
    }

    public function test_production_refuses_to_invite_when_mail_only_goes_to_the_log(): void
    {
        $built = $this->buildCompany(eet: false);
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);

        try {
            app(InviteUserAction::class)->execute($built['company'], $built['user'], 'petr@example.test', 'Petr', CompanyRole::User);
            $this->fail('The invitation should have been refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('email', $exception->errors());
        }

        $this->assertDatabaseMissing('users', ['email' => 'petr@example.test']);
    }

    public function test_invitations_are_rate_limited(): void
    {
        Mail::fake();
        $built = $this->buildCompany(eet: false);
        $this->asAdmin($built);
        foreach (range(1, 10) as $number) {
            $this->post('/settings/users', ['name' => 'P', 'email' => "p{$number}@example.test", 'role' => 'user']);
        }

        $this->post('/settings/users', ['name' => 'P', 'email' => 'p11@example.test', 'role' => 'user'])->assertTooManyRequests();
    }

    public function test_console_creates_the_first_administrator(): void
    {
        $this->artisan('app:create-admin')
            ->expectsQuestion('Jméno', 'Správce')
            ->expectsQuestion('E-mail', 'Admin@Firma.test')
            ->expectsQuestion('Heslo (nejméně 12 znaků)', 'a-long-enough-password')
            ->expectsQuestion('Heslo znovu', 'a-long-enough-password')
            ->assertSuccessful();

        $admin = User::query()->sole();
        $this->assertSame('admin@firma.test', $admin->email);
        $this->assertTrue($admin->can_create_companies);
        $this->assertFalse($admin->must_change_password);
    }

    /**
     * @param  array<string, mixed>  $built
     */
    private function asAdmin(array $built): static
    {
        return $this->actingAs($built['user'])->withSession(['active_company_id' => $built['company']->id]);
    }

    private function sentPassword(): string
    {
        return Mail::queued(UserInvitationMail::class)->sole()->password;
    }

    private function member(string $email, ?string $companyId = null): CompanyUser
    {
        return CompanyUser::query()->withoutGlobalScope('company')
            ->where('user_id', User::query()->where('email', $email)->value('id'))
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->sole();
    }
}
