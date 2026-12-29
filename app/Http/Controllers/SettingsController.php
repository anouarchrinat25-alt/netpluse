<?php
namespace App\Http\Controllers;
use App\Models\MonitorSetting;
use App\Models\Device;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller {
    public static function thresholdRules(string $prefix='',bool $optional=false): array {
        $rules=[];$limits=['cpu'=>100,'ram'=>100,'latency'=>10000,'loss'=>100,'jitter'=>10000,'bandwidth'=>100];
        foreach($limits as $k=>$max) foreach(['warning','critical'] as $level) $rules[$prefix.$k.'_'.$level]=($optional?'nullable':'required')."|numeric|min:1|max:$max";
        return $rules;
    }
    public static function validateThresholdPairs(array $values,string $prefix=''): void {
        foreach (['cpu','ram','latency','loss','jitter','bandwidth'] as $k) {
            if ($values[$k.'_warning'] >= $values[$k.'_critical']) throw ValidationException::withMessages([$prefix.$k.'_critical'=>'Le seuil critique doit dépasser le seuil d’avertissement.']);
        }
    }
    public function index() { return view('settings',['prefs'=>MonitorSetting::preferences()]); }
    public function update(Request $request) {
        $values=$request->validate(self::thresholdRules()+['poll_interval'=>'required|in:2,5,10,15,30,60,300','retention_days'=>'required|integer|min:7|max:365','email_enabled'=>'required|boolean','telegram_enabled'=>'required|boolean']);
        self::validateThresholdPairs($values);
        try { Cache::lock('netpulse:configuration', 30)->block(5, function () use ($values) {
            DB::transaction(function () use ($values) {
                // A single override must remain compatible with inherited thresholds.
                Device::chunkById(100, function ($devices) use ($values) {
                    foreach ($devices as $device) {
                        try { self::validateThresholdPairs($device->preferences($values)); }
                        catch (ValidationException $e) {
                            throw ValidationException::withMessages(['thresholds' => 'Seuils incompatibles avec « '.$device->name.' ». Corrigez ses seuils personnalisés avant cette modification.']);
                        }
                    }
                });
                MonitorSetting::updateOrCreate(['id'=>1],['values'=>$values]);
                DB::table('alert_candidates')->delete();
            });
        }); } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            throw ValidationException::withMessages(['poll_interval'=>'Une autre configuration est en cours. Réessayez.']);
        }
        return back()->with('success','Paramètres enregistrés.');
    }
    public function users() { return view('users',['users'=>User::orderBy('name')->get()]); }
    public function createUser(Request $request) {
        $data=$request->validate(['name'=>'required|string|max:100','email'=>'required|email|max:255|unique:users','password'=>'required|string|min:12|confirmed','role'=>'required|in:admin,viewer']);
        $data['password']=Hash::make($data['password']);User::create($data);
        return back()->with('success','Compte créé.');
    }
    public function deleteUser(Request $request,User $user) {
        abort_if($request->user()->id===$user->id,422,'Impossible de supprimer son propre compte.');
        $user->delete();return back()->with('success','Compte supprimé.');
    }
    public function password(Request $request) {
        $r=$request->validate(['current_password'=>'required|current_password','password'=>'required|string|min:12|confirmed']);
        $request->user()->update(['password'=>Hash::make($r['password'])]);
        $request->session()->regenerate();
        return back()->with('success','Mot de passe changé.');
    }
}
