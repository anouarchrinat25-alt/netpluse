<!doctype html><html lang="fr" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Inscription · NetPulse</title><link rel="stylesheet" href="{{ asset('assets/netpulse.css').'?v=2.4.0' }}"><link rel="icon" href="{{ asset('assets/logo.svg') }}"></head><body class="login-body">
<div class="login-card glass"><div class="login-brand"><img src="{{ asset('assets/logo.svg') }}" alt=""><div><h2>NetPulse <span class="brand-accent">V{{ config('netpulse.version') }}</span></h2><small>NETWORK OPERATIONS</small></div></div>
<h1>Inscription</h1><p class="muted">Créez votre compte pour accéder à la supervision réseau.</p>
@if($errors->any())<div class="flash error" style="margin-top:18px">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('register.submit') }}" class="login-form">@csrf
<div class="field"><label for="name">Nom complet</label><input id="name" name="name" type="text" value="{{ old('name') }}" maxlength="100" autocomplete="name" required autofocus></div>
<div class="field"><label for="email">Adresse e-mail</label><input id="email" name="email" type="email" value="{{ old('email', request('email')) }}" maxlength="255" autocomplete="email" required></div>
<div class="field"><label for="password">Mot de passe (8 caractères min.)</label><input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
<div class="field"><label for="password_confirmation">Confirmer le mot de passe</label><input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required></div>
<button class="btn btn-primary full" type="submit">Créer mon compte @include('partials.icon',['name'=>'chevron'])</button></form>
<div class="rule"></div><small>Déjà inscrit ? <a href="{{ route('login') }}">Se connecter</a> · NetPulse</small></div></body></html>
