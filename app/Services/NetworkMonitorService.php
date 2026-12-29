<?php
namespace App\Services;
use App\Models\Device;
use App\Models\MonitorSetting;
use App\Support\NetworkScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class NetworkMonitorService {
    public function __construct(private PingProbe $ping,private SnmpReader $snmp,private AlertService $alerts) {}
    public static function rate(?string $previous,?string $current,float $seconds,?int $bits,?float $speed): ?float {
        if ($previous===null || $current===null || $seconds<=0 || $seconds>3600 || !ctype_digit($previous) || !ctype_digit($current)) return null;
        // A decreasing counter may be a reset; do not invent traffic.
        $previous=ltrim($previous,'0')?:'0'; $current=ltrim($current,'0')?:'0';
        if (strlen($current)<strlen($previous) || (strlen($current)===strlen($previous) && strcmp($current,$previous)<0)) return null;
        $previous=str_pad($previous,strlen($current),'0',STR_PAD_LEFT);
        $borrow=0;$difference='';
        for($i=strlen($current)-1;$i>=0;$i--){
            $digit=(int)$current[$i]-(int)$previous[$i]-$borrow;
            $borrow=$digit<0?1:0;
            $difference=(string)($digit<0?$digit+10:$digit).$difference;
        }
        // 32-bit counters cannot provide an unambiguous rate if a full wrap could happen.
        if (!in_array($bits,[32,64],true)) return null;
        if ($bits===32 && (!$speed || $speed*$seconds/8>=4294967296)) return null;
        $rate=(float)$difference*8/$seconds;
        return ($speed && $rate>$speed*1.05) ? null : max(0,$rate);
    }
    public function pollDevice(Device $device): Device {
        $lock=Cache::lock('netpulse:device:'.$device->id,180);
        if (!$lock->get()) return $device;
        try {
            $fresh=$device->fresh();
            if (!$fresh) return $device;
            $device=$fresh;
            // Virtual equipment never reaches any real ICMP/SNMP probe.
            if ($device->is_virtual) return (new VirtualDeviceSimulator($this->alerts))->poll($device);
            if (!NetworkScope::allows($device->ip_address)) return $device;
            $prefs=$device->effectivePreferences(MonitorSetting::preferences());
            $interval=(int)($device->poll_interval??$prefs['poll_interval']);
            $ping=$this->ping->probe($device->ip_address,3,$interval===2);
            try { $snmp=$this->snmp->collect($device); }
            catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('NetPulse : lecture SNMP échouée pour équipement '.$device->id); $snmp=['status'=>'error','cpu_usage'=>null,'ram_usage'=>null,'uptime'=>null,'interfaces'=>[]]; }
            $quality=($ping['packet_loss']!==null && $ping['packet_loss'] >= $prefs['loss_warning']) ||
                ($ping['latency_ms']!==null && $ping['latency_ms'] >= $prefs['latency_warning']) ||
                ($ping['jitter_ms']!==null && $ping['jitter_ms'] >= $prefs['jitter_warning']);
            $status=$ping['reachable'] ? ($quality?'degraded':'up') : ($snmp['status']==='ok'?'degraded':($ping['known']?'down':'unknown'));
            $now=now();
            DB::transaction(function () use ($device,$prefs,$ping,$snmp,$status,$now) {
                $metrics=['status'=>$status,'latency_ms'=>$ping['latency_ms'],'packet_loss'=>$ping['packet_loss'],'jitter_ms'=>$ping['jitter_ms'],'cpu_usage'=>$snmp['cpu_usage'],'ram_usage'=>$snmp['ram_usage']];
                $ticks=$snmp['uptime_ticks']??null;
                $reset=$ticks!==null && $device->snmp_uptime_ticks!==null && $ticks<$device->snmp_uptime_ticks;
                $observed=$device->last_checked_at ? max(0,$now->getTimestamp()-$device->last_checked_at->getTimestamp()) : null;
                $device->update($metrics+['snmp_status'=>$snmp['status'],'uptime'=>$snmp['uptime'],'last_checked_at'=>$now,'observed_interval_seconds'=>$observed,'snmp_uptime_ticks'=>$ticks]);
                $device->measurements()->create($metrics+['measured_at'=>$now,'generation'=>$device->monitor_generation??1]);
                if ($device->inMaintenance()) DB::table('alert_candidates')->where('device_id',$device->id)->delete();
                if ($status==='down') $this->alerts->update($device,'availability','critical',"{$device->name} ({$device->ip_address}) ne répond pas.");
                elseif (in_array($status,['up','degraded'])) $this->alerts->update($device,'availability',null,"{$device->name} est accessible.");
                else $this->alerts->missing($device,'availability');
                foreach ([['cpu',$metrics['cpu_usage'],'CPU','%'],['ram',$metrics['ram_usage'],'RAM','%'],['latency',$metrics['latency_ms'],'Latence','ms'],['loss',$metrics['packet_loss'],'Perte','%'],['jitter',$metrics['jitter_ms'],'Jitter','ms']] as [$key,$value,$label,$unit]) {
                    $this->alerts->threshold($device,$key,$value===null?null:(float)$value,$prefs,$label,$unit);
                }
                if ($snmp['status']==='ok') $this->saveInterfaces($device,$snmp['interfaces'],$prefs,$now,$reset);
                // Missing interfaces / failed SNMP must not retain a current rate.
                $seen=array_column($snmp['interfaces'],'if_index');
                $missing=$device->currentInterfaces()->whereNotIn('if_index',$seen);
                foreach ($missing->get() as $interface) {
                    $interface->update(['status'=>'unknown','in_octets'=>null,'out_octets'=>null,'in_bps'=>null,'out_bps'=>null,'sampled_at'=>null]);
                    $this->alerts->missing($device,'bandwidth_'.$interface->id);
                }
            });
            return $device;
        } finally { $lock->release(); }
    }
    private function saveInterfaces(Device $device,array $interfaces,array $prefs,$now,bool $reset): void {
        foreach ($interfaces as $data) {
            $interface=$device->interfaces()->firstOrNew(['if_index'=>$data['if_index']]);
            $seconds=$interface->sampled_at ? $now->getTimestamp()-$interface->sampled_at->getTimestamp():0;
            $same=!$reset && $interface->status==='up' && (int)$interface->counter_bits===(int)$data['counter_bits']
                && (int)$interface->generation===($device->monitor_generation??1)
                && $interface->name===$data['name']
                && (float)$interface->speed_bps===(float)$data['speed_bps']
                && (string)$interface->discontinuity_ticks===(string)($data['discontinuity_ticks']??null);
            $speed=$data['speed_bps'];
            $in=$same?self::rate($interface->in_octets,$data['in_octets'],$seconds,$data['counter_bits'],$speed):null;
            $out=$same?self::rate($interface->out_octets,$data['out_octets'],$seconds,$data['counter_bits'],$speed):null;
            if ($data['status']!=='up') { $in=null; $out=null; }
            $interface->fill($data+['generation'=>$device->monitor_generation??1,'in_bps'=>$in,'out_bps'=>$out,'sampled_at'=>$now])->save();
            $interface->samples()->create(['generation'=>$device->monitor_generation??1,'in_bps'=>$in,'out_bps'=>$out,'speed_bps'=>$speed,'status'=>$data['status'],'measured_at'=>$now]);
            $util=$speed>0 && $in!==null && $out!==null ? max($in,$out)/$speed*100 : null;
            $this->alerts->threshold($device,'bandwidth',$util,$prefs,'Utilisation '.$interface->name,'%', 'bandwidth_'.$interface->id);
        }
    }
}
