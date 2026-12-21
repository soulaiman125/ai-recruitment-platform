<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\AccountMailBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_mail_can_be_retried_without_creating_a_second_account(): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'fixture']);
        Http::fake(['api.brevo.com/*' => Http::sequence()->pushStatus(401)->pushStatus(201)->pushStatus(403)->pushStatus(201)]);
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHasErrors('email');
        $this->post(route('verification.send'))->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->postJson(route('password.email'), ['email' => $user->email])->assertOk();
        $this->postJson(route('password.email'), ['email' => $user->email])->assertOk();
        Http::assertSentCount(4);
    }

    public function test_daily_budget_reserves_reset_capacity_and_expires(): void
    {
        foreach (range(1, 230) as $i) {
            $this->assertTrue(AccountMailBudget::reserve("user$i@example.test", true));
        }
        $this->assertFalse(AccountMailBudget::reserve('extra@example.test', true));
        $this->assertTrue(AccountMailBudget::reserve('user1@example.test', false));
        $this->travel(25)->hours();
        $this->assertTrue(AccountMailBudget::reserve('user1@example.test', true));
    }

    public function test_candidate_can_follow_brevo_links_and_recover_access_once(): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'fixture']);
        Http::preventStrayRequests();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => 'accepted'], 201)]);
        $email = 'candidate@example.test';
        $this->post(route('register.store'), [
            'name' => 'Candidate', 'email' => $email, 'role' => 'admin',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();
        $user = User::whereEmail($email)->firstOrFail();
        $this->assertSame(['candidate'], $user->getRoleNames()->all());
        $this->assertNotNull($user->candidateProfile);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->post(route('verification.send'));
        $this->post(route('verification.send'));
        Http::assertSentCount(1);
        $this->travel(2)->hours();
        $this->get($this->mailLink(0, $email, 'email/verify'))->assertRedirect();
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->get(route('candidate.dashboard'))->assertOk();
        $this->post(route('logout'));
        $this->post(route('password.email'), ['email' => $email])->assertSessionHasNoErrors();
        $this->post(route('password.email'), ['email' => $email]);
        Http::assertSentCount(2);
        $link = $this->mailLink(1, $email, 'reset-password');
        $this->get($link)->assertOk();
        $data = [
            'email' => $email, 'token' => basename(parse_url($link, PHP_URL_PATH)),
            'password' => 'newpassword123', 'password_confirmation' => 'newpassword123',
        ];
        $this->post(route('password.update'), $data)->assertRedirect(route('login'));
        $this->post(route('password.update'), $data)->assertSessionHasErrors('email');
        $this->post(route('login.store'), ['email' => $email, 'password' => 'password']);
        $this->assertGuest();
        $this->post(route('login.store'), ['email' => $email, 'password' => $data['password']]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_is_rate_limited_and_does_not_disclose_membership(): void
    {
        $user = User::factory()->create();
        $url = route('password.email');
        $known = $this->postJson($url, ['email' => $user->email])->assertOk()->json();
        foreach (range(1, 4) as $n) {
            $this->postJson($url, ['email' => "unknown$n@example.test"])->assertOk()->assertExactJson($known);
        }
        $this->postJson($url, ['email' => $user->email])->assertTooManyRequests();
    }

    public function test_preview_does_not_create_an_unrecoverable_account_without_mail(): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => null]);
        $this->post(route('register.store'), [
            'name' => 'Candidate', 'email' => 'candidate@example.test',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
    }

    private function mailLink(int $index, string $email, string $path): string
    {
        $payload = Http::recorded()[$index][0]->data();
        $this->assertSame($email, $payload['to'][0]['email']);
        $this->assertSame(1, preg_match('~href="([^"]*/'.$path.'/[^"]+)"~', $payload['htmlContent'], $matches));

        return html_entity_decode($matches[1]);
    }
}
