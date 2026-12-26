<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · MadHive</title>
    @include('partials.pwa-head')
    @vite('resources/css/login.css')
</head>
<body>
    <main>
        <div class="brand" role="img" aria-label="MadHive"></div>
        <form id="login-form" name="login" method="post" action="{{ route('login') }}"
              autocomplete="on" aria-labelledby="login-title" @class(['login-failed' => $errors->any()])>
            @csrf
            <h1 id="login-title">Acesse sua conta</h1>
            <div class="field">
                <label for="email">E-mail</label>
                <input id="email" type="email" name="email" value="{{ is_string(old('email')) ? old('email') : '' }}"
                       autocomplete="username" autocapitalize="none" spellcheck="false" required
                       @error('email') aria-invalid="true" aria-describedby="login-errors" @enderror>
            </div>
            <div class="field">
                <label for="password">Senha</label>
                <div class="password">
                    <input id="password" type="password" name="password" autocomplete="current-password" required
                           @if ($errors->any()) autofocus aria-invalid="true" aria-describedby="login-errors" @endif>
                    <button id="toggle-password" type="button" aria-controls="password" aria-label="Mostrar senha" hidden>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M2 12c2.4-4.5 5.8-7 10-7s7.6 2.5 10 7c-2.4 4.5-5.8 7-10 7s-7.6-2.5-10-7Z"/>
                            <circle cx="12" cy="12" r="3"/>
                            <path class="slash" d="M3 3l18 18"/>
                        </svg>
                    </button>
                </div>
            </div>
            <label class="remember" for="remember">
                <input id="remember" type="checkbox" name="remember" value="1"
                       @checked(in_array(old('remember'), ['1', 1, true], true))>
                Manter-me conectado
            </label>
            @if ($errors->any())
                <div id="login-errors" role="alert">
                    @foreach ($errors->all() as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @endif
            <button type="submit">Entrar</button>
        </form>
    </main>
    <script>
        const password = document.getElementById('password')
        const toggle = document.getElementById('toggle-password')
        toggle.hidden = false
        function showPassword(show) {
            password.type = show ? 'text' : 'password'
            toggle.setAttribute('aria-label', show ? 'Ocultar senha' : 'Mostrar senha')
        }
        toggle.addEventListener('click', () => showPassword(password.type === 'password'))
        password.form.addEventListener('submit', () => showPassword(false))
        @if ($errors->any())
        window.addEventListener('pageshow', () => {
            showPassword(false)
            password.value = ''
            password.focus()
        }, { once: true })
        @endif
    </script>
</body>
</html>
