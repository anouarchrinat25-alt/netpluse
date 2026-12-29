@extends('layouts.app')
@section('title','Mon compte')
@section('content')
<div class="page-head"><div><h1>Mon compte</h1><p>{{ auth()->user()->name }} · {{ auth()->user()->email }}</p></div></div>
<section class="panel" style="max-width:540px"><h2>Modifier le mot de passe</h2><form action="{{ route('account.password') }}" method="post" class="login-form">@csrf<div class="field"><label>Mot de passe actuel</label><input type="password" name="current_password" required autocomplete="current-password"></div><div class="field"><label>Nouveau mot de passe (12 caractères min.)</label><input type="password" name="password" required minlength="12" autocomplete="new-password"></div><div class="field"><label>Confirmer</label><input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password"></div><button class="btn btn-primary">Enregistrer</button></form></section>
@endsection
