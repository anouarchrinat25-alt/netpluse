<?php
namespace App\Http\Controllers;

use App\Jobs\PollDevice;
use App\Models\Device;
use App\Models\TopologyLink;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SimulationController extends Controller {
    private const MAX_VIRTUAL=30;
    private const TYPES=['pc'=>'Poste','server'=>'Serveur','router'=>'Routeur','switch'=>'Switch','firewall'=>'Pare-feu','other'=>'Autre'];

    public function index(Request $request) {
        $editing=$request->filled('edit')?Device::where('is_virtual',true)->findOrFail($request->integer('edit')):null;
        $prefs=\App\Models\MonitorSetting::preferences();
        $devices=Device::where('is_virtual',true)->orderBy('name')->get()->each(fn($d)=>$d->maskStale($prefs));
        $types=self::TYPES;$scenarios=Device::SIMULATION_SCENARIOS;
        return view('simulation',compact('devices','editing','types','scenarios'));
    }
    private function data(Request $request): array {
        $data=$request->validate([
            'name'=>'required|string|max:100','type'=>['required',Rule::in(array_keys(self::TYPES))],
            'site'=>'nullable|string|max:100','simulation_scenario'=>['required',Rule::in(array_keys(Device::SIMULATION_SCENARIOS))],
            'poll_interval'=>'required|in:2,5,10,15,30,60,300',
        ]);
        $data['site']=($data['site']??null)?:'Laboratoire virtuel';
        return $data;
    }
    private function createVirtual(array $data): Device {
        if(Device::where('is_virtual',true)->count()>=self::MAX_VIRTUAL)throw ValidationException::withMessages(['name'=>'Limite de 30 appareils virtuels atteinte.']);
        // Reserved demonstration IPs are labels only; no packets are sent.
        $used=array_flip(Device::pluck('ip_address')->all());
        $ip=null;for($i=1;$i<=254;$i++){if(!isset($used['192.0.2.'.$i])){$ip='192.0.2.'.$i;break;}}
        if(!$ip)throw ValidationException::withMessages(['name'=>'Aucune adresse de démonstration disponible.']);
        return Device::create($data+['ip_address'=>$ip,'is_virtual'=>true,'snmp_enabled'=>false,'snmp_community'=>null,'snmp_status'=>'simulated','status'=>'unknown']);
    }
    private function locked(callable $callback) {
        try {return Cache::lock('netpulse:simulation:create',20)->block(5,fn()=>DB::transaction($callback));}
        catch(LockTimeoutException $e){throw ValidationException::withMessages(['name'=>'Création simultanée : réessayez.']);}
    }
    public function store(Request $request) {
        $data=$this->data($request);
        $device=$this->locked(fn()=>$this->createVirtual($data));
        PollDevice::dispatch($device->id);
        return redirect()->route('devices.show',$device)->with('success','Appareil virtuel créé. La première mesure simulée est en file d’attente.');
    }
    private function deviceLocked(Device $device, callable $callback) {
        try { return Cache::lock('netpulse:device:'.$device->id,180)->block(5,$callback); }
        catch (LockTimeoutException $e) { throw ValidationException::withMessages(['simulation_scenario'=>'Une collecte est en cours. Réessayez.']); }
    }
    public function update(Request $request,Device $device) {
        abort_unless($device->is_virtual,404);
        $data=$this->data($request);
        $this->deviceLocked($device,fn()=>$device->update($data+['simulation_step'=>0]));
        PollDevice::dispatch($device->id);
        return redirect()->route('devices.show',$device)->with('success','Appareil virtuel modifié.');
    }
    public function scenario(Request $request,Device $device) {
        abort_unless($device->is_virtual,404);
        $data=$request->validate(['simulation_scenario'=>['required',Rule::in(array_keys(Device::SIMULATION_SCENARIOS))]]);
        $this->deviceLocked($device,fn()=>$device->update($data+['simulation_step'=>0]));
        PollDevice::dispatch($device->id);
        return back()->with('success','Scénario simulé appliqué; les nouvelles valeurs arrivent via le worker.');
    }
    public function demo() {
        $created=$this->locked(function(){
            $specs=[
                'router'=>['Routeur démo','router',240,20,0],
                'switch'=>['Switch démo','switch',240,150,5],
                'server'=>['Serveur démo','server',80,280,10],
                'pc'=>['PC démo','pc',400,280,15],
            ];
            $devices=[];
            foreach($specs as $key=>[$name,$type,$x,$y,$step]){
                $demoKey='netpulse.demo.'.$key;
                $device=Device::where('demo_key',$demoKey)->where('is_virtual',true)->first();
                $devices[$key]=$device??$this->createVirtual(['name'=>$name,'type'=>$type,'site'=>'Laboratoire virtuel','poll_interval'=>2,'simulation_scenario'=>'auto','demo_key'=>$demoKey,'position_x'=>$x,'position_y'=>$y,'simulation_step'=>$step]);
            }
            foreach([['router','switch'],['switch','server'],['switch','pc']] as [$a,$b]){
                $ids=[$devices[$a]->id,$devices[$b]->id];sort($ids,SORT_NUMERIC);
                TopologyLink::firstOrCreate(['source_id'=>$ids[0],'target_id'=>$ids[1]],['label'=>'Simulation']);
            }
            return $devices;
        });
        foreach($created as $device) PollDevice::dispatch($device->id);
        return redirect()->route('simulation.index')->with('success','Réseau de démonstration prêt : quatre appareils et leurs liens virtuels.');
    }
    public function clear() {
        // FK cascade removes only the virtual devices' history and links.
        $this->locked(function() {
            $locks=[];
            try {
                foreach (Device::where('is_virtual',true)->orderBy('id')->pluck('id') as $id) {
                    $lock=Cache::lock('netpulse:device:'.$id,180);
                    if (!$lock->get()) throw ValidationException::withMessages(['name'=>'Simulation en cours de collecte. Réessayez.']);
                    $locks[]=$lock;
                }
                Device::where('is_virtual',true)->delete();
            } finally { foreach ($locks as $lock) $lock->release(); }
        });
        return redirect()->route('simulation.index')->with('success','Appareils virtuels supprimés. Les équipements réels sont conservés.');
    }
}
