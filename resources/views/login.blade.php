<!doctype html><html lang="fr" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Connexion · NetPulse</title><link rel="stylesheet" href="{{ asset('assets/netpulse.css').'?v=2.4.0' }}"><link rel="icon" href="{{ asset('assets/logo.svg') }}"></head><body class="login-body">
<div class="login-card glass"><div class="login-brand"><img src="{{ asset('assets/logo.svg') }}" alt=""><div><h2>NetPulse <span class="brand-accent">V{{ config('netpulse.version') }}</span></h2><small>NETWORK OPERATIONS</small></div></div>
<h1>Connexion</h1><p class="muted">Accédez à votre espace de supervision réseau.</p>
@if($errors->any())<div class="flash error" style="margin-top:18px">{{ $errors->first() }}@if(session('no_account')) <a href="{{ route('register', ['email' => old('email')]) }}"><strong>Créer un compte</strong></a>@endif</div>@endif
<form method="post" action="{{ route('login.submit') }}" class="login-form">@csrf
<div class="field"><label for="email">Adresse e-mail</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus></div>
<div class="field"><label for="password">Mot de passe</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
<label class="check"><input type="checkbox" name="remember" value="1"> Rester connecté</label>
<button class="btn btn-primary full" type="submit">Se connecter @include('partials.icon',['name'=>'chevron'])</button></form>
<div class="rule"></div><small>Pas encore de compte ? <a href="{{ route('register') }}">Créer un compte</a> · NetPulse</small></div></body></html>
