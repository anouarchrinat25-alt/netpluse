<?php
namespace App\Services;

use App\Models\Device;
use App\Models\MonitorSetting;
use Illuminate\Support\Facades\DB;

/**
 * Explicit synthetic measurements for demonstrations only.
 * Does not call ping, SNMP, network sockets, or external notifications.
 */
class VirtualDeviceSimulator {
    public function __construct(private AlertService $alerts) {}

    public static function example(string $type,string $scenario,int $step,int $seed=0): array {
        $phase=($step-1)%36;
        $mode=$scenario==='auto'?match(true){
            $phase<14=>'normal',
            $phase<21=>'overload',
            $phase<26=>'degraded',
            $phase<30=>'offline',
            default=>'normal',
        }:$scenario;
        $wave=($step*7+$seed*3)%23;
        $wave2=($step*11+$seed*5)%17;
        $base=match($type){'server'=>34,'pc'=>18,'router'=>12,'switch'=>8,'firewall'=>22,default=>16};
        $ramBase=match($type){'server'=>48,'pc'=>36,'router'=>23,'switch'=>18,'firewall'=>31,default=>28};
        if($mode==='offline')return ['status'=>'down','cpu_usage'=>null,'ram_usage'=>null,'latency_ms'=>null,'packet_loss'=>100.0,'jitter_ms'=>null,'in_bps'=>null,'out_bps'=>null];
        $cpu=$mode==='overload'?90+$wave%10:$base+$wave;
        $ram=$mode==='overload'?88+$wave2%12:$ramBase+$wave2;
        $latency=$mode==='degraded'?110+($wave*4.1):($mode==='overload'?12+$wave*1.5:round(1.2+$wave/10,2));
        $loss=$mode==='degraded'?33.33:0.0;
        $jitter=$mode==='degraded'?32+($wave2*1.2):round(.12+$wave2/10,2);
        $in=$mode==='overload'?(850+$wave%11*10)*1000000:(6+$wave*2.8)*1000000;
        $out=$mode==='overload'?(710+$wave2*8)*1000000:(3+$wave2*1.7)*1000000;
        return [
            'status'=>$mode==='degraded'?'degraded':'up',
            'cpu_usage'=>(int)$cpu,'ram_usage'=>(int)$ram,
            'latency_ms'=>round($latency,2),'packet_loss'=>$loss,'jitter_ms'=>round($jitter,2),
            'in_bps'=>round($in),'out_bps'=>round($out),
        ];
    }

    public function poll(Device $device): Device {
        if(!$device->is_virtual)throw new \LogicException('Le simulateur exige un appareil virtuel.');
        $step=max(1,(int)$device->simulation_step+1);
        $values=self::example($device->type,$device->simulation_scenario,$step,(int)$device->id);
        $prefs=$device->effectivePreferences(MonitorSetting::preferences());
        $now=now();
        DB::transaction(function()use($device,$step,$values,$prefs,$now){
            $metrics=array_intersect_key($values,array_flip(['status','cpu_usage','ram_usage','latency_ms','packet_loss','jitter_ms']));
            $device->update($metrics+[
                'simulation_step'=>$step,'last_checked_at'=>$now,'snmp_status'=>'simulated','observed_interval_seconds'=>$device->last_checked_at?max(0,$now->getTimestamp()-$device->last_checked_at->getTimestamp()):null,
                'uptime'=>$values['status']==='down'?null:'Simulation / '.$step.' mesures',
            ]);
            $device->measurements()->create($metrics+['measured_at'=>$now,'generation'=>$device->monitor_generation??1]);
            $this->alerts->update($device,'availability',$values['status']==='down'?'critical':null,
                $values['status']==='down'?$device->name.' est hors ligne (scénario simulé).':$device->name.' est accessible (scénario simulé).');
            foreach ([['cpu','cpu_usage','CPU','%'],['ram','ram_usage','RAM','%'],['latency','latency_ms','Latence','ms'],['loss','packet_loss','Perte','%'],['jitter','jitter_ms','Jitter','ms']] as [$key,$field,$label,$unit]) {
                $this->alerts->threshold($device,$key,$metrics[$field]===null?null:(float)$metrics[$field],$prefs,$label,$unit);
            }
            $interface=$device->interfaces()->firstOrNew(['if_index'=>1]);
            $speed=1000000000;
            $interface->fill([
                'name'=>in_array($device->type,['router','switch','firewall'],true)?'Gi0/1 (simulation)':'eth0 (simulation)',
                'status'=>$values['status']==='down'?'down':'up','speed_bps'=>$speed,'generation'=>$device->monitor_generation??1,
                'in_octets'=>null,'out_octets'=>null,'counter_bits'=>null,
                'in_bps'=>$values['in_bps'],'out_bps'=>$values['out_bps'],'sampled_at'=>$now,
            ])->save();
            $interface->samples()->create(['generation'=>$device->monitor_generation??1,'in_bps'=>$values['in_bps'],'out_bps'=>$values['out_bps'],'speed_bps'=>$speed,'status'=>$interface->status,'measured_at'=>$now]);
            if($values['in_bps']!==null){
                $util=max($values['in_bps'],$values['out_bps'])/$speed*100;
                $this->alerts->threshold($device,'bandwidth',$util,$prefs,'Utilisation interface','%');
            }
        });
        return $device;
    }
}
