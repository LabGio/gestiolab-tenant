<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use App\Notifications\AgentResetPassword;
use App\Notifications\PlatformResetPassword;
use App\Notifications\WorkerResetPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
    }

    public function test_forgot_password_page_is_accessible_for_guests(): void
    {
        $response = $this->get(route('password.request'));

        $response->assertOk();
        $response->assertSee('Reset password');
    }

    public function test_reset_link_is_sent_for_existing_user(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post(route('password.email'), [
            'email' => $user->email,
        ]);

        $response->assertSessionHas('success');
        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $newPassword = 'NuovaPassword!123';

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => $newPassword,
            'password_confirmation' => $newPassword,
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check($newPassword, $user->password));
    }

    #[DataProvider('otherAccountTypes')]
    public function test_forgot_password_finds_the_correct_account_type(string $model, string $notification): void
    {
        Notification::fake();
        $account = $model::create([
            'name' => 'Account test',
            'email' => 'account@example.test',
            'password' => 'VecchiaPassword!123',
        ]);

        $this->post(route('password.email'), ['email' => $account->email])->assertSessionHas('success');

        Notification::assertSentTo($account, $notification);
    }

    public static function otherAccountTypes(): array
    {
        return [
            'operaio' => [Worker::class, WorkerResetPassword::class],
            'agente' => [Agent::class, AgentResetPassword::class],
            'piattaforma' => [PlatformAccount::class, PlatformResetPassword::class],
        ];
    }

    public function test_old_reset_token_cannot_be_used_after_the_email_is_reassigned(): void
    {
        $user = User::factory()->create(['email' => 'account@example.test']);
        $token = Password::broker('users')->createToken($user);
        $user->delete();

        $worker = Worker::create([
            'name' => 'Operaio',
            'email' => 'account@example.test',
            'password' => 'VecchiaPassword!123',
        ]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $worker->email,
            'broker' => 'workers',
            'password' => 'NuovaPassword!123',
            'password_confirmation' => 'NuovaPassword!123',
        ])->assertSessionHas('error');

        $this->assertTrue(Hash::check('VecchiaPassword!123', $worker->fresh()->password));
    }

    public function test_changing_the_account_email_invalidates_its_reset_token(): void
    {
        $user = User::factory()->create(['email' => 'vecchia@example.test']);
        Password::broker('users')->createToken($user);

        $user->update(['email' => 'nuova@example.test']);

        $this->assertDatabaseMissing('account_password_reset_tokens', ['email' => 'vecchia@example.test']);
    }

    public function test_a_reset_token_cannot_be_used_for_another_accounts_broker(): void
    {
        $user = User::factory()->create(['email' => 'reset-user@example.test']);
        $worker = Worker::create([
            'name' => 'Operaio',
            'email' => 'reset-worker@example.test',
            'password' => 'VecchiaPassword!123',
        ]);
        $token = Password::broker('users')->createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $worker->email,
            'broker' => 'workers',
            'password' => 'NuovaPassword!123',
            'password_confirmation' => 'NuovaPassword!123',
        ])->assertSessionHas('error');
        $this->assertTrue(Hash::check('VecchiaPassword!123', $worker->fresh()->password));

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'broker' => 'users',
            'password' => 'NuovaPassword!123',
            'password_confirmation' => 'NuovaPassword!123',
        ])->assertRedirect(route('login'))->assertSessionHas('success');
        $this->assertTrue(Hash::check('NuovaPassword!123', $user->fresh()->password));
    }

    public function test_an_old_token_cannot_reset_a_new_user_with_the_same_email(): void
    {
        $user = User::factory()->create(['email' => 'account@example.test']);
        $token = Password::broker('users')->createToken($user);
        $user->delete();
        $replacement = User::factory()->create([
            'email' => 'account@example.test',
            'password' => 'VecchiaPassword!123',
        ]);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $replacement->email,
            'broker' => 'users',
            'password' => 'NuovaPassword!123',
            'password_confirmation' => 'NuovaPassword!123',
        ])->assertSessionHas('error');

        $this->assertTrue(Hash::check('VecchiaPassword!123', $replacement->fresh()->password));
        $this->assertArrayNotHasKey('password', session()->getOldInput());
        $this->assertArrayNotHasKey('password_confirmation', session()->getOldInput());
    }
}
