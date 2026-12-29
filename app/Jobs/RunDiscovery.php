<?php
namespace App\Jobs;
use App\Models\DiscoveryScan;
use App\Services\PingProbe;
use App\Support\NetworkScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class RunDiscovery implements ShouldQueue {
    use Queueable;
    public int $timeout=150;
    public int $tries=1;
    public function __construct(public int $scanId,public ?string $encryptedCommunity=null) {}
    public function handle(PingProbe $probe): void {
        $scan=DiscoveryScan::find($this->scanId);
        if (!$scan) return;
        $scan->update(['status'=>'running','error'=>null]);
        try {
            $found=[];$known=0;
            $community=$this->encryptedCommunity?\Illuminate\Support\Facades\Crypt::decryptString($this->encryptedCommunity):null;
            $virtual=\App\Models\Device::where('is_virtual',true)->pluck('ip_address')->all();
            foreach (array_chunk(array_diff(NetworkScope::discoveryHosts($scan->cidr),$virtual),12) as $chunk) {
                $processes=[];
                foreach ($chunk as $ip) {
                    try {$p=$probe->process($ip,1);$p->start();$processes[$ip]=$p;} catch (\Throwable $e) {}
                }
                foreach ($processes as $ip=>$p) {
                    try {
                        $p->wait();$r=$probe->parse($p,1);
                        if ($r['known']) $known++;
                        if ($r['reachable']) {
                            $item=['ip'=>$ip,'latency_ms'=>$r['latency_ms'],'name'=>null,'type'=>null];
                            if ($community && function_exists('snmp2_get')) {
                                try {
                                    $name=@snmp2_get($ip,$community,'1.3.6.1.2.1.1.5.0',300000,0);
                                    if (is_string($name) && !preg_match('/no such/i',$name)) {
                                        $item['name']=mb_substr(trim(preg_replace('/^STRING:\s*/i','',$name),' "'),0,100);
                                        $desc=@snmp2_get($ip,$community,'1.3.6.1.2.1.1.1.0',300000,0);
                                        if (is_string($desc)) {
                                            $item['type']=match(true) {
                                                (bool) preg_match('/firewall|fortigate|palo alto/i',$desc)=>'firewall',
                                                (bool) preg_match('/switch|catalyst|procurve/i',$desc)=>'switch',
                                                (bool) preg_match('/router|routeros|isr|asr/i',$desc)=>'router',
                                                default=>null,
                                            };
                                        }
                                    }
                                } catch (\Throwable $e) { /* ICMP result remains available. */ }
                            }
                            $found[]=$item;
                        }
                    } catch (\Throwable $e) {}
                }
                $scan->update(['results'=>$found]);
            }
            if (!$known) throw new \RuntimeException('Aucun résultat ICMP interprétable. Vérifiez la commande ping et ses permissions.');
            $scan->update(['status'=>'complete','results'=>$found]);
        } catch (\Throwable $e) {
            $scan->update(['status'=>'failed','error'=>$e instanceof \InvalidArgumentException || $e instanceof \RuntimeException && str_starts_with($e->getMessage(),'Aucun résultat ICMP') ? $e->getMessage() : 'Échec de la découverte. Vérifiez la configuration et les autorisations.']);
        }
    }
    public function failed(?\Throwable $exception): void {
        DiscoveryScan::whereKey($this->scanId)->update(['status'=>'failed','error'=>'Le traitement a dépassé sa limite ou a échoué.']);
    }
}
