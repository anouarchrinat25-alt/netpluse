<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
class CreateAdmin extends Command {
    protected $signature = 'netpulse:admin {email?}';
    protected $description = 'Créer ou promouvoir un administrateur NetPulse';
    public function handle(): int {
        $email = $this->argument('email') ?: $this->ask('Adresse e-mail');
        $name = $this->ask('Nom', 'Administrateur');
        $password = $this->secret('Mot de passe (12 caractères minimum)');
        $confirmation = $this->secret('Confirmer le mot de passe');
        $validator = Validator::make(compact('email','name','password') + ['password_confirmation'=>$confirmation], [
            'email'=>'required|email|max:255','name'=>'required|string|max:100','password'=>'required|string|min:12|confirmed',
        ]);
        if ($validator->fails()) { foreach ($validator->errors()->all() as $error) $this->error($error); return self::FAILURE; }
        $user = User::where('email',$email)->first();
        if ($user && !$this->confirm('Ce compte existe. Le promouvoir et changer son mot de passe ?')) return self::FAILURE;
        User::updateOrCreate(['email'=>$email],['name'=>$name,'password'=>Hash::make($password),'role'=>'admin']);
        $this->info('Administrateur prêt.'); return self::SUCCESS;
    }
}
