<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Dom\HTMLDocument;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class SessionTest extends PilotTestCase
{
    private User $user;

    private array $credentials;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->credentials = ['email' => 'dono@example.test', 'password' => '&'.Str::random().'&'];
        $this->user = User::create(['name' => 'Responsável'] + $this->credentials);
    }

    public function test_conta_tem_senha_protegida_e_email_unico_normalizado(): void
    {
        $stored = $this->user->fresh();
        self::assertTrue(Hash::check($this->credentials['password'], $stored->password));
        self::assertArrayNotHasKey('password', $stored->toArray());
        self::assertStringNotContainsString($stored->password, $stored->toJson());
        $this->expectException(UniqueConstraintViolationException::class);
        User::create(['name' => 'Outro', 'email' => ' DONO@EXAMPLE.TEST '] + $this->credentials);
    }

    public function test_entrada_exige_apenas_email_e_senha_sem_cadastro_ou_administracao(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/discovery')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Acesse sua conta')
            ->assertSee('name="email"', false)->assertSee('name="password"', false)
            ->assertSee('name="_token"', false)->assertDontSee('name="name"', false)
            ->assertDontSee($this->user->email)->assertHeader('X-Frame-Options', 'DENY');
        $this->get('/register')->assertNotFound();
        $this->post('/register', $this->credentials)->assertNotFound();
        $this->get('/users')->assertNotFound();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_restauracao_confere_a_sessao_da_pagina_sem_expor_dados(): void
    {
        $this->getJson('/api/session')->assertUnauthorized();
        $this->actingAs($this->user);
        $this->getJson('/api/session')->assertStatus(419);
        $headers = ['X-CSRF-TOKEN' => session()->token()];
        $this->getJson('/api/session', $headers)->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        session()->regenerateToken();
        $this->getJson('/api/session', $headers)->assertStatus(419);
        $this->post('/logout');
        $this->getJson('/api/session', $headers)->assertUnauthorized();
    }

    public function test_formulario_identifica_credenciais_e_oferece_persistencia_opcional(): void
    {
        $page = $this->get('/login')->assertOk()->assertSee('Manter-me conectado');
        $html = HTMLDocument::createFromString($page->getContent());
        $form = $html->querySelector('form#login-form[autocomplete="on"]');
        self::assertNotNull($form);
        self::assertSame('post', strtolower($form->getAttribute('method')));
        self::assertSame('/login', parse_url($form->getAttribute('action'), PHP_URL_PATH));
        self::assertNotNull($form->querySelector('input#email[name="email"][type="email"][autocomplete="username"]'));
        self::assertNotNull($form->querySelector('input#password[name="password"][type="password"][autocomplete="current-password"]'));
        self::assertNull($form->querySelector('#password[autofocus]'));
        self::assertNotNull($form->querySelector('input#remember[name="remember"][type="checkbox"][value="1"]:not([checked])'));
        self::assertFalse($form->classList->contains('login-failed'));
    }

    public static function sessionOnly(): iterable
    {
        yield 'opção desmarcada' => [[]];
        yield 'opção desativada explicitamente' => [['remember' => '0']];
    }

    #[DataProvider('sessionOnly')]
    public function test_sem_persistencia_o_acesso_termina_com_a_sessao(array $choice): void
    {
        $response = $this->post('/login', $choice + $this->credentials)->assertRedirect('/')
            ->assertCookieMissing(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($this->user);
        self::assertSame(0, $response->getCookie(config('session.cookie'), false)->getExpiresTime());
        self::assertNull($this->user->fresh()->remember_token);

        $this->closeSession();
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_cookie_reabre_a_conta_sem_a_sessao_original_e_sair_revoga_a_persistencia(): void
    {
        $this->freezeTime();
        $name = Auth::guard()->getRecallerName();
        $response = $this->post('/login', ['remember' => '1'] + $this->credentials)
            ->assertRedirect('/')->assertCookieNotExpired($name);
        $cookie = $response->getCookie($name, false);
        self::assertSame(now()->addDays(30)->timestamp, $cookie->getExpiresTime());
        self::assertTrue($cookie->isHttpOnly());
        $stored = $this->user->fresh();
        self::assertNotEmpty($stored->getRememberToken());
        self::assertArrayNotHasKey('remember_token', $stored->toArray());
        self::assertStringNotContainsString($stored->getRememberToken(), $cookie->getValue());

        $this->closeSession();
        $this->withUnencryptedCookie($name, $cookie->getValue())->get('/')
            ->assertOk()->assertDontSee($stored->getRememberToken());
        $this->assertAuthenticatedAs($this->user);
        self::assertTrue(Auth::viaRemember());

        $this->post('/logout')->assertRedirect('/login')->assertCookieExpired($name);
        self::assertNotSame($stored->getRememberToken(), $this->user->fresh()->getRememberToken());
        $this->closeSession();
        $this->withUnencryptedCookie($name, $cookie->getValue())->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    /** Simula o encerramento do navegador sem enviar logout nem reutilizar o usuário em memória. */
    private function closeSession(): void
    {
        session()->invalidate();
        Auth::forgetGuards();
        Cookie::flushQueuedCookies();
    }

    public function test_falha_destaca_o_formulario_e_preserva_a_escolha_sem_reexibir_a_senha(): void
    {
        $credentials = ['remember' => '1', 'password' => 'senha-invalida'] + $this->credentials;
        $response = $this->post('/login', $credentials)->assertRedirect('/login')
            ->assertSessionMissing('_old_input.password')
            ->assertCookieMissing(Auth::guard()->getRecallerName());
        $session = config('session.cookie');
        $this->withUnencryptedCookie($session, $response->getCookie($session, false)->getValue());
        $page = $this->get('/login')->assertOk()->assertSee($this->user->email)
            ->assertDontSee('senha-invalida')->assertSee('E-mail ou senha incorretos.');
        $html = HTMLDocument::createFromString($page->getContent());
        self::assertNotNull($html->querySelector('form.login-failed input#remember[checked]'));
        self::assertNotNull($html->querySelector('#password[autofocus][aria-describedby="login-errors"]:not([value])'));
        self::assertNotNull($html->querySelector('[role="alert"]'));
        $this->get('/login')->assertOk()->assertDontSee('login-failed');
        $this->assertGuest();
    }

    public function test_visitantes_nao_podem_ler_dados_ou_disparar_trabalhos(): void
    {
        foreach (['/api', '/api/discovery'] as $root) {
            $conversation = $root.'/conversations/'.Str::uuid();
            $this->get($root.'/workspace')->assertUnauthorized();
            $this->getJson($conversation)->assertUnauthorized();
            $this->postJson($conversation.'/messages', [])->assertUnauthorized();
        }
        $this->getJson('/api/codex')->assertUnauthorized();
        $this->getJson('/api/codex/release')->assertUnauthorized();
        $this->getJson('/api/codex/installations')->assertUnauthorized();
        foreach (['', '/update', '/install', '/system', '/managed'] as $suffix) {
            $this->postJson('/api/codex'.$suffix)->assertUnauthorized();
        }
        $this->assertDatabaseCount('codex_preferences', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_login_retorna_ao_destino_e_logout_invalida_a_sessao(): void
    {
        $this->get('/discovery')->assertRedirect('/login');
        $id = session()->getId();
        $this->post('/login', ['email' => ' DONO@example.test '] + $this->credentials)
            ->assertRedirect('/discovery')->assertSessionMissing('password');
        $this->assertAuthenticatedAs($this->user);
        self::assertNotSame($id, session()->getId());
        $this->get('/discovery')->assertOk()->assertDontSee('data-user-name=', false)
            ->assertDontSee($this->user->name)
            ->assertDontSee($this->user->password);
        $this->get('/login')->assertRedirect('/');
        $this->getJson('/api/workspace')->assertOk();
        $this->get('/logout')->assertMethodNotAllowed();
        $token = session()->token();
        $this->withSession(['sample' => true])->post('/logout')->assertRedirect('/login')->assertSessionMissing('sample');
        self::assertNotSame($token, session()->token());
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');
        $this->getJson('/api/discovery/workspace')->assertUnauthorized();
    }

    public static function invalid(): iterable
    {
        yield 'email ausente' => ['email', null];
        yield 'email malformado' => ['email', 'email'];
        yield 'email extenso' => ['email', str_repeat('a', 255).'@example.test'];
        yield 'email não textual' => ['email', []];
        yield 'senha ausente' => ['password', null];
        yield 'senha vazia' => ['password', ''];
        yield 'senha não textual' => ['password', ['x']];
        yield 'senha extensa' => ['password', str_repeat('z', 1025)];
        yield 'persistência malformada' => ['remember', 'opção inválida'];
        yield 'persistência como lista' => ['remember', ['1']];
    }

    #[DataProvider('invalid')]
    public function test_dados_invalidos_preservam_apenas_email_no_formulario(string $field, mixed $value): void
    {
        $this->from('/login')->post('/login', [$field => $value] + $this->credentials)
            ->assertRedirect('/login')->assertSessionHasErrors($field)->assertSessionMissing('_old_input.password');
        $this->get('/login')->assertOk()->assertDontSee($this->credentials['password']);
        $this->assertGuest();
    }

    public function test_erro_generico_independe_da_existencia_do_email(): void
    {
        foreach ([['email' => 'ausente@example.test'], ['password' => 'senha-invalida']] as $fields) {
            $this->post('/login', $fields + $this->credentials)
                ->assertRedirect('/login')->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.'])
                ->assertSessionMissing('_old_input.password');
            $this->get('/login')->assertOk()->assertSee($fields['email'] ?? $this->user->email)
                ->assertDontSee($this->credentials['password'])->assertDontSee('senha-invalida');
            $this->assertGuest();
        }
    }

    public function test_limite_temporario_por_ip_e_reinicio_apos_sucesso(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['password' => 'incorreta'] + $this->credentials)
                ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
        }
        $this->post('/login', $this->credentials)
            ->assertSessionHasErrors(['email' => 'Muitas tentativas. Tente novamente em um minuto.']);
        $this->assertGuest();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.45'])->post('/login', $this->credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user);
        $this->post('/logout');
        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post('/login', $this->credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user);
    }
}
