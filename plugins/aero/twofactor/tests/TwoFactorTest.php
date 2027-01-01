<?php namespace Aero\TwoFactor\Tests;

use Aero\TwoFactor\Classes\TwoFactor;
use Aero\TwoFactor\Models\Secret;
use Backend\Models\User;
use BackendAuth;
use Illuminate\Support\Facades\RateLimiter;
use PluginTestCase;
use PragmaRX\Google2FA\Google2FA;

/** El código se exige tras cualquier ingreso, no se reutiliza y no se adivina. */
class TwoFactorTest extends PluginTestCase
{
    const PASS = 'Clave-de-Prueba-123';

    protected function makeUser(string $login = 'jefe', bool $super = true): User
    {
        $u = new User;
        $u->forceFill([
            'login' => $login, 'email' => $login . '@example.test', 'first_name' => 'A', 'last_name' => 'B',
            'password' => self::PASS, 'password_confirmation' => self::PASS, 'is_superuser' => $super, 'is_activated' => true,
        ]);
        $u->forceSave();

        return $u->reload();
    }

    protected function enroll(User $u): array
    {
        $secret = TwoFactor::newSecret();
        $codes = TwoFactor::enable($u->id, $secret, 1);

        return [Secret::where('backend_user_id', $u->id)->first(), $secret, $codes];
    }

    /** Sesión tal como queda justo después de dar bien la contraseña. */
    protected function sessionFor(User $u): array
    {
        return ['admin_auth' => [$u->id, $u->getPersistCode()]];
    }

    protected function freshAuth(): void
    {
        BackendAuth::forgetInstance();
        $this->app->forgetInstance('backend.auth');
        $this->app->forgetInstance('auth');
        \Illuminate\Support\Facades\Facade::clearResolvedInstances();
    }

    public function testSecretIsEncryptedAndCodesAreHashed(): void
    {
        [$row, $secret, $codes] = $this->enroll($this->makeUser());
        $raw = \Db::table('aero_twofactor_secrets')->where('id', $row->id)->first();

        $this->assertStringNotContainsString($secret, $raw->secret);
        $this->assertSame($secret, $row->secret);
        $this->assertCount(8, $codes);
        $this->assertStringNotContainsString($codes[0], $raw->recovery_codes);
    }

    public function testCodeWorksOnceOnly(): void
    {
        [$row, $secret] = $this->enroll($this->makeUser());
        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->assertTrue(TwoFactor::consume($row, $code));
        $this->assertFalse(TwoFactor::consume($row->fresh(), $code));
        $this->assertFalse(TwoFactor::consume($row, $code), 'Ni con el registro viejo en memoria');
    }

    public function testRecoveryCodeWorksOnceOnly(): void
    {
        [$row, , $codes] = $this->enroll($this->makeUser());

        $this->assertTrue(TwoFactor::consume($row, strtoupper($codes[2])));
        $this->assertFalse(TwoFactor::consume($row->fresh(), $codes[2]));
        $this->assertCount(7, $row->fresh()->recovery_codes);
    }

    public function testGuessingIsBlockedEvenWithTheRightCode(): void
    {
        [$row, $secret] = $this->enroll($this->makeUser());
        RateLimiter::clear('aero_twofactor:' . $row->backend_user_id);
        for ($i = 0; $i < TwoFactor::MAX_TRIES; $i++) {
            $this->assertFalse(TwoFactor::consume($row, 'nunca'));
        }

        $this->expectException(\ApplicationException::class);
        TwoFactor::consume($row, (new Google2FA)->getCurrentOtp($secret));
    }

    public function testPasswordAloneDoesNotOpenTheBackend(): void
    {
        $u = $this->makeUser();
        $this->enroll($u);
        \Session::flush();
        $this->freshAuth();
        $s = $this->sessionFor($u);
        $challenge = \Backend::url('aero/twofactor/challenge');

        $this->withSession($s)->get('/backend/backend/users')->assertRedirect($challenge);
        $this->freshAuth();
        $this->withSession($s)->post('/backend/backend/users')->assertStatus(403);
        $this->freshAuth();
        $this->withSession($s)->get('/backend/aero/twofactor/setup')->assertRedirect($challenge);
        $this->freshAuth();
        $this->withSession($s)->get('/backend/aero/twofactor/challenge')->assertOk()->assertSee('Google Authenticator');
        $this->freshAuth();
        $this->withSession($s)->get('/backend/aero/twofactor/challenge/otra')->assertRedirect($challenge);
    }

    public function testRightCodeOpensAndWrongCodeDoesNot(): void
    {
        $u = $this->makeUser();
        [, $secret] = $this->enroll($u);
        \Session::flush();
        $this->freshAuth();
        $s = $this->sessionFor($u) + ['_token' => 'tok', TwoFactor::SESSION_BACK => '//malo.test/x'];
        $url = '/backend/aero/twofactor/challenge';

        $r = $this->withSession($s)->post($url, ['_token' => 'tok', 'postback' => 1, 'code' => '12345']);
        $r->assertOk()->assertSessionMissing(TwoFactor::SESSION_OK);

        $this->freshAuth();
        $r = $this->withSession($s)->post($url, ['_token' => 'tok', 'postback' => 1, 'code' => (new Google2FA)->getCurrentOtp($secret)]);
        $r->assertRedirect(\Backend::url('backend'));
        $r->assertSessionHas(TwoFactor::SESSION_OK);
    }

    public function testWithoutCsrfTokenTheCodeIsIgnored(): void
    {
        $u = $this->makeUser();
        [, $secret] = $this->enroll($u);
        \Session::flush();
        $this->freshAuth();

        $this->withSession($this->sessionFor($u))->post('/backend/aero/twofactor/challenge', ['postback' => 1, 'code' => (new Google2FA)->getCurrentOtp($secret)])
            ->assertSessionMissing(TwoFactor::SESSION_OK);
    }

    public function testVerifiedSessionAndUsersWithoutItAreNotAffected(): void
    {
        $u = $this->makeUser();
        [$row] = $this->enroll($u);
        \Session::flush();
        $this->freshAuth();
        $this->withSession($this->sessionFor($u) + [TwoFactor::SESSION_OK => [$u->id, $row->id]])
            ->get('/backend/aero/twofactor/setup')->assertOk()->assertSee('activa');

        \Session::flush();
        $this->freshAuth();
        $otro = $this->makeUser('otro');
        $this->withSession($this->sessionFor($otro))->get('/backend/aero/twofactor/setup')->assertOk()->assertSee('Empezar');
    }

    public function testVerificationOfAnotherUserDoesNotCount(): void
    {
        $a = $this->makeUser('a1');
        $b = $this->makeUser('b1');
        [$rowA] = $this->enroll($a);
        $this->enroll($b);
        \Session::flush();
        $this->freshAuth();

        $this->withSession($this->sessionFor($b) + [TwoFactor::SESSION_OK => [$a->id, $rowA->id]])
            ->get('/backend/backend/users')->assertRedirect(\Backend::url('aero/twofactor/challenge'));
    }

    public function testImpersonationUsesTheRealUser(): void
    {
        $jefe = $this->makeUser();
        $cliente = $this->makeUser('cliente', false);
        $this->enroll($jefe);
        \Session::flush();
        $this->freshAuth();

        $this->withSession($this->sessionFor($cliente) + ['admin_auth_impersonate' => $jefe->id])
            ->get('/backend/backend/users/myaccount')->assertRedirect(\Backend::url('aero/twofactor/challenge'));
    }

    public function testEnrollmentFromTheScreen(): void
    {
        $u = $this->makeUser();
        $s = $this->sessionFor($u) + ['_token' => 'tok'];
        $ajax = fn ($h) => ['X-AJAX-HANDLER' => $h, 'X-OCTOBER-REQUEST-HANDLER' => $h, 'X-Requested-With' => 'XMLHttpRequest', 'X-CSRF-TOKEN' => 'tok'];
        $url = '/backend/aero/twofactor/setup';

        $this->withSession($s)->post($url, ['password' => 'mala'], $ajax('onStart'));
        $this->assertFalse(\Session::has('aero_twofactor.nuevo'), 'Con mala contraseña no empieza');

        $this->freshAuth();
        $r = $this->withSession($s)->post($url, ['password' => self::PASS], $ajax('onStart'));
        $this->assertStringContainsString('<svg', $r->getContent() . json_encode('') . stripslashes($r->getContent()));
        $nuevo = \Session::get('aero_twofactor.nuevo');
        $this->assertNotNull($nuevo);

        $this->freshAuth();
        $code = (new Google2FA)->getCurrentOtp(decrypt($nuevo));
        $r = $this->withSession($s + ['aero_twofactor.nuevo' => $nuevo])->post($url, ['code' => $code], $ajax('onConfirm'));
        $this->assertStringContainsString('Guarda estos', $r->getContent());
        $this->assertNotNull(TwoFactor::secretFor($u->id));
    }

    public function testResetCommand(): void
    {
        $u = $this->makeUser();
        $this->enroll($u);
        $this->assertSame(0, \Artisan::call('twofactor:reset', ['login' => 'jefe']));
        $this->assertNull(TwoFactor::secretFor($u->id));
    }

    public function testSuperuserPasswordCannotBeRecoveredByMail(): void
    {
        $jefe = $this->makeUser();
        $code = $jefe->getResetPasswordCode();
        $this->assertNull($jefe->reload()->reset_password_code);
        $this->assertFalse($jefe->checkResetPasswordCode($code));

        $cliente = $this->makeUser('cliente', false);
        $code = $cliente->getResetPasswordCode();
        $this->assertTrue($cliente->reload()->checkResetPasswordCode($code), 'Los clientes sí pueden recuperarla');
    }

    public function testForwardedHostDoesNotChangeLinks(): void
    {
        $r = $this->get('/backend/backend/auth/restore', ['X-Forwarded-Host' => 'malo.test', 'X-Forwarded-Port' => '444']);
        $r->assertOk()->assertDontSee('malo.test')->assertDontSee(':444');
    }
}
