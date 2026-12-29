<?php
namespace App\Http\Controllers;

use App\Jobs\PollDevice;
use App\Models\Device;
use App\Models\Alert;
use App\Models\MonitorSetting;
use App\Support\NetworkScope;
use App\Support\Series;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Cache\LockTimeoutException;

class DeviceController extends Controller {
    public static function statistics($devices): array {
        $counts=['total'=>$devices->count(),'up'=>0,'down'=>0,'degraded'=>0,'unknown'=>0,'stale'=>0];
        foreach ($devices as $d) if (isset($counts[$d->status])) $counts[$d->status]++;
        $counts['virtual']=$devices->where('is_virtual',true)->count();
        $counts['real']=$counts['total']-$counts['virtual'];
        $known=$counts['up']+$counts['degraded']+$counts['down'];
        $counts['health']=$known?round(($counts['up']+$counts['degraded'])/$known*100):null;
        $active=Alert::whereIn('device_id',$devices->pluck('id'))->whereNull('resolved_at')->whereIn('severity',['critical','warning'])
            ->selectRaw('device_id, COUNT(*) as total')->groupBy('device_id')->pluck('total','device_id');
        $counts['active_alerts']=(int)$active->sum();
        foreach (['real'=>false,'virtual'=>true] as $source=>$virtual) {
            $group=$devices->where('is_virtual',$virtual);
            $known=$group->whereIn('status',['up','degraded','down'])->count();
            $counts[$source.'_health']=$known?round($group->whereIn('status',['up','degraded'])->count()/$known*100):null;
            $counts[$source.'_alerts']=$group->sum(fn($d)=>(int)($active[$d->id]??0));
        }
        return $counts;
    }
    public function dashboard(Request $request) {
        $source=Device::sourceValue($request->query('source'));
        $prefs=MonitorSetting::preferences();
        $devices=Device::source($source)->orderBy('name')->get()->each(fn($d)=>$d->maskStale($prefs));
        $stats=self::statistics($devices);
        $days=in_array($request->integer('days'),[1,7,30])?$request->integer('days'):1;
        $start=now()->startOfDay()->subDays($days-1);
        $recent=Alert::whereIn('device_id',$devices->pluck('id'))->whereHas('device',fn($q)=>$q->whereColumn('devices.monitor_generation','alerts.generation'))->where('created_at','>=',$start)->selectRaw('DATE(created_at) AS alert_day, severity, COUNT(*) AS total')->groupBy('alert_day','severity')->get();
        $trend=[];
        for($i=0;$i<$days;$i++){
            $day=$start->copy()->addDays($i);
            $rows=$recent->where('alert_day',$day->toDateString());
            $trend[]=['label'=>$day->format('d/m'),'critical'=>$rows->where('severity','critical')->sum('total'),'warning'=>$rows->where('severity','warning')->sum('total')];
        }
        $sites=$devices->groupBy(fn($d)=>$d->site?:'Non affecté')->map(function($items,$name){
            $known=$items->whereIn('status',['up','degraded','down'])->count();
            return ['name'=>$name,'total'=>$items->count(),'up'=>$items->whereIn('status',['up','degraded'])->count(),'down'=>$items->where('status','down')->count(),'health'=>$known?round($items->whereIn('status',['up','degraded'])->count()/$known*100):null];
        })->values();
        $topCpu=$devices->filter(fn($d)=>$d->cpu_usage!==null)->sortByDesc('cpu_usage')->take(5);
        $alerts=Alert::with('device')->whereIn('device_id',$devices->pluck('id'))->whereHas('device',fn($q)=>$q->whereColumn('devices.monitor_generation','alerts.generation'))->latest()->take(6)->get();
        return view('dashboard',compact('devices','stats','trend','sites','topCpu','alerts','days','source'));
    }
    public function index(Request $request) {
        $request->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:up,down,degraded,unknown,stale','type'=>'nullable|in:router,switch,server,pc,firewall,other']);
        $query=Device::source($request->query('source'));
        if ($request->filled('q')) { $search=mb_substr((string)$request->q,0,100); $query->where(fn($q)=>$q->where('name','like',"%$search%")->orWhere('ip_address','like',"%$search%")->orWhere('site','like',"%$search%")); }
        $prefs=MonitorSetting::preferences();
        if (in_array($request->status,['up','down','degraded','unknown','stale'],true)) {
            // Evaluate freshness consistently with the dashboard before pagination.
            $matching=(clone $query)->get(['id','status','ip_address','is_virtual','last_checked_at','poll_interval'])
                ->filter(fn($d)=>$d->maskStale($prefs)->status===$request->status)->pluck('id');
            $query->whereIn('id',$matching);
        }
        if (in_array($request->type,['router','switch','server','pc','firewall','other'])) $query->where('type',$request->type);
        $devices=$query->orderBy('name')->paginate(25)->withQueryString();
        $devices->getCollection()->each(fn($d)=>$d->maskStale($prefs));
        return view('devices.index',compact('devices'));
    }
    public function status(Request $request) {
        $source=Device::sourceValue($request->query('source'));
        $prefs=MonitorSetting::preferences();
        $query=Device::source($source);
        if ($request->integer('device')>0) $query->whereKey($request->integer('device'));
        $devices=$query->orderBy('name')->get()->each(fn($d)=>$d->maskStale($prefs));
        return response()->json(['stats'=>self::statistics($devices),'devices'=>$devices->map(fn($d)=>[
            'id'=>$d->id,'name'=>$d->name,'ip_address'=>$d->ip_address,'type'=>$d->type,'status'=>$d->status,'is_virtual'=>$d->is_virtual,'simulation_scenario'=>$d->is_virtual?$d->simulation_scenario:null,
            'latency_ms'=>$d->latency_ms,'packet_loss'=>$d->packet_loss,'jitter_ms'=>$d->jitter_ms,'cpu_usage'=>$d->cpu_usage,'ram_usage'=>$d->ram_usage,
            'target_interval_seconds'=>(int)($d->poll_interval??$prefs['poll_interval']),'freshness'=>$d->freshness($prefs),'observed_interval_seconds'=>$d->observed_interval_seconds,'uptime'=>$d->uptime,'last_checked_human'=>$d->last_checked_at?->diffForHumans()??'Jamais','last_checked_at'=>$d->last_checked_at?->toIso8601String(),'last_checked_display'=>$d->last_checked_at?->format('d/m/Y H:i:s'),'snmp_status'=>$d->snmp_status,
        ]),'updated_at'=>now()->toIso8601String(),'scheduler_at'=>\Illuminate\Support\Facades\Cache::get('netpulse.scheduler_at'),'worker_at'=>Cache::get('netpulse.worker_at')])->header('Cache-Control','private, no-store');
    }
    public function show(Request $request, Device $device) {
        $prefs=MonitorSetting::preferences();
        $device->maskStale($prefs);
        [$period,$start,$end]=Series::range($request->query('period'));
        $metrics=Series::chart($device->currentMeasurements(),['cpu_usage','ram_usage','latency_ms','packet_loss','jitter_ms'],$start,$end);
        $known=$device->currentMeasurements()->whereBetween('measured_at',[$start,$end])->whereIn('status',['up','down','degraded'])->count();
        $available=$device->currentMeasurements()->whereBetween('measured_at',[$start,$end])->whereIn('status',['up','degraded'])->count();
        $availability=$known?round($available/$known*100,2):null;
        $summary=$device->currentMeasurements()->whereBetween('measured_at',[$start,$end])
            ->selectRaw('AVG(latency_ms) as avg_latency, MIN(latency_ms) as min_latency, MAX(latency_ms) as max_latency, AVG(cpu_usage) as avg_cpu, MIN(cpu_usage) as min_cpu, MAX(cpu_usage) as max_cpu, AVG(ram_usage) as avg_ram, MIN(ram_usage) as min_ram, MAX(ram_usage) as max_ram')->first();
        $interfaces=$device->currentInterfaces()->orderBy('if_index')->get();
        foreach ($interfaces as $interface) {
            if ($device->status==='stale' || !$interface->sampled_at || $interface->sampled_at->lt(now()->subSeconds(max(15,3*(int)($device->poll_interval??$prefs['poll_interval']))))) {
                $interface->status='unknown'; $interface->in_bps=null; $interface->out_bps=null;
            }
        }
        $selected=$interfaces->firstWhere('id',$request->integer('interface'))??$interfaces->first();
        $traffic=$selected?Series::chart($selected->currentSamples(),['in_bps','out_bps'],$start,$end):[];
        $alerts=$device->currentAlerts()->latest()->take(20)->get();
        $archivedGenerations=DB::table('device_identity_history')->where('device_id',$device->id)->orderByDesc('generation')->get();
        $stateHistory=$device->currentMeasurements()->whereBetween('measured_at',[$start,$end])->latest('measured_at')->limit(200)->get(['status','measured_at','latency_ms','packet_loss'])->values();
        $interval=(int)($device->poll_interval??MonitorSetting::preferences()['poll_interval']);
        return view('devices.show',compact('device','period','metrics','availability','summary','interfaces','selected','traffic','alerts','known','stateHistory','interval','archivedGenerations'));
    }
    public function create(Request $request) {
        return view('devices.form',['device'=>new Device(['ip_address'=>$request->query('ip'),'name'=>$request->query('name'),'type'=>in_array($request->query('type'),['router','switch','server','pc','firewall','other'])?$request->query('type'):'router','snmp_enabled'=>true]),'editing'=>false,'prefs'=>MonitorSetting::preferences()]);
    }
    public function edit(Device $device) {
        if($device->is_virtual) return redirect()->route('simulation.index',['edit'=>$device->id]);
        return view('devices.form',['device'=>$device,'editing'=>true,'prefs'=>MonitorSetting::preferences()]);
    }
    private function validateDevice(Request $request, ?Device $device): array {
        if (is_string($request->input('ip_address')) && ($ip=NetworkScope::normalize($request->input('ip_address')))!==null) $request->merge(['ip_address'=>$ip]);
        $data=$request->validate([
            'name'=>'required|string|max:100','ip_address'=>['required','ip',Rule::unique('devices')->ignore($device?->id)],
            'type'=>'required|in:router,switch,server,pc,firewall,other','site'=>'nullable|string|max:100','notes'=>'nullable|string|max:2000',
            'snmp_enabled'=>'required|boolean','snmp_community'=>'nullable|string|max:100','poll_interval'=>'nullable|in:2,5,10,15,30,60,300',
            'maintenance_until'=>'nullable|date','thresholds'=>'nullable|array:cpu_warning,cpu_critical,ram_warning,ram_critical,latency_warning,latency_critical,loss_warning,loss_critical,jitter_warning,jitter_critical,bandwidth_warning,bandwidth_critical',
        ]+SettingsController::thresholdRules('thresholds.',true));
        if (!NetworkScope::allows($data['ip_address'])) throw ValidationException::withMessages(['ip_address'=>'Adresse hors des réseaux autorisés (NETPULSE_ALLOWED_CIDRS).']);
        $provided=array_filter($data['thresholds']??[],fn($v)=>$v!==null && $v!=='');
        SettingsController::validateThresholdPairs(array_replace(MonitorSetting::preferences(),$provided),'thresholds.');
        $data['thresholds']=$provided;
        if (empty($data['snmp_community'])) {
            unset($data['snmp_community']);
            if (!$device && $data['snmp_enabled']) throw ValidationException::withMessages(['snmp_community'=>'Indiquez la communauté SNMP ou désactivez SNMP.']);
        }
        if (!$data['snmp_enabled']) $data['snmp_community']=null;
        return $data;
    }
    public function store(Request $request) {
        $device=$this->configurationLock(fn()=>Device::create($this->validateDevice($request,null)));
        PollDevice::dispatch($device->id);
        return redirect()->route('devices.show',$device)->with('success','Équipement ajouté. Première mesure en file d’attente.');
    }
    private function configurationLock(callable $callback) {
        try { return Cache::lock('netpulse:configuration', 30)->block(5,$callback); }
        catch (LockTimeoutException $e) { throw ValidationException::withMessages(['name'=>'Configuration en cours, réessayez.']); }
    }

    private function deviceLock(Device $device, callable $callback) {
        try { return Cache::lock('netpulse:device:'.$device->id,180)->block(5,$callback); }
        catch (LockTimeoutException $e) { throw ValidationException::withMessages(['name'=>'Une collecte est en cours. Réessayez dans quelques instants.']); }
    }

    public function update(Request $request,Device $device) {
        $this->deviceLock($device,fn()=>$this->configurationLock(fn()=>DB::transaction(function() use($request,$device) {
            $device->refresh();
            abort_if($device->is_virtual,403);
            $data=$this->validateDevice($request,$device);
            if ($data['snmp_enabled'] && !isset($data['snmp_community']) && !$device->snmp_community) throw ValidationException::withMessages(['snmp_community'=>'Indiquez la communauté SNMP.']);
            $identityChanged=$data['ip_address']!==$device->ip_address;
            if ($identityChanged) {
                DB::table('device_identity_history')->insert([
                    'device_id'=>$device->id,'generation'=>$device->monitor_generation,
                    'ip_address'=>$device->ip_address,'ended_at'=>now(),
                ]);
                $device->currentAlerts()->whereNull('resolved_at')->update(['resolved_at'=>now()]);
                $data+=['monitor_generation'=>$device->monitor_generation+1,'status'=>'unknown','last_checked_at'=>null,
                    'latency_ms'=>null,'packet_loss'=>null,'jitter_ms'=>null,'cpu_usage'=>null,'ram_usage'=>null,
                    'uptime'=>null,'snmp_status'=>'unknown','snmp_uptime_ticks'=>null,'observed_interval_seconds'=>null];
                $device->interfaces()->update(['in_octets'=>null,'out_octets'=>null,'in_bps'=>null,'out_bps'=>null,'sampled_at'=>null,'status'=>'unknown']);
                DB::table('alert_candidates')->where('device_id',$device->id)->delete();
            } elseif (!$data['snmp_enabled'] || isset($data['snmp_community'])) {
                $data+=['cpu_usage'=>null,'ram_usage'=>null,'uptime'=>null,'snmp_status'=>'unknown','snmp_uptime_ticks'=>null];
                $device->interfaces()->update(['in_octets'=>null,'out_octets'=>null,'in_bps'=>null,'out_bps'=>null,'sampled_at'=>null,'status'=>'unknown']);
            }
            if (array_key_exists('maintenance_until',$data) || $device->thresholds!==$data['thresholds']) DB::table('alert_candidates')->where('device_id',$device->id)->delete();
            $device->update($data);
        })));
        PollDevice::dispatch($device->id);
        return redirect()->route('devices.show',$device)->with('success','Équipement modifié.');
    }
    public function destroy(Device $device) {
        $this->deviceLock($device,fn()=>$device->delete());
        return redirect()->route('devices.index')->with('success','Équipement supprimé.');
    }
    public function poll(Request $request,?Device $device=null) {
        if ($device && $device->exists) PollDevice::dispatch($device->id);
        else Device::source($request->input('source'))->chunkById(100,fn($ds)=>$ds->each(fn($d)=>PollDevice::dispatch($d->id)));
        return back()->with('success','Supervision planifiée. Les résultats arrivent via le worker.');
    }
}
