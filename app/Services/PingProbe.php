<?php
namespace App\Services;
use Symfony\Component\Process\Process;
use App\Support\NetworkScope;

class PingProbe {
    public function process(string $ip, int $count=3): Process {
        if (!NetworkScope::allows($ip)) throw new \InvalidArgumentException('Adresse non autorisée.');
        $windows = PHP_OS_FAMILY === 'Windows';
        $args = $windows ? ['ping','-n',(string)$count,'-w','1000',$ip] : ['ping','-n','-c',(string)$count,'-W','1',$ip];
        if (!$windows && str_contains($ip,':')) array_splice($args,1,0,['-6']);
        if (PHP_OS_FAMILY === 'Darwin') $args[count($args)-2] = '1000';
        $p = new Process($args, null, $windows ? null : ['LC_ALL'=>'C']);
        $p->setTimeout($count+4);
        return $p;
    }
    public function parse(Process $p, int $count): array {
        $text = $p->getOutput()."\n".$p->getErrorOutput();
        $echoText=preg_replace('/^.*\(DUP!\).*$/mi','',$text)??$text;
        preg_match_all('/(?:time|temps|zeit|tiempo|tempo|latency)\s*([=<])\s*([0-9]+(?:[.,][0-9]+)?)\s*ms/i', $echoText, $matches, PREG_SET_ORDER);
        $times = array_map(fn($m)=>$m[1]==='<' ? 0.5 : (float)str_replace(',','.',$m[2]), $matches);
        $received = count($times);
        if (preg_match('/(\d+)\s+(?:packets? )?received/i',$text,$m)) $received=(int)$m[1];
        elseif (preg_match('/(?:Received|Reçus|Empfangen|Recibidos)\s*=\s*(\d+)/iu',$text,$m)) {
            // Windows can count ICMP unreachable messages as received; require echo evidence.
            $received = count($times) ?: (preg_match('/TTL\s*[=:]/i',$text) ? (int)$m[1] : 0);
        }
        $sent = null;
        if (preg_match('/(\d+)\s+packets? transmitted/i', $text, $m)) $sent=(int)$m[1];
        elseif (preg_match('/(?:Sent|Envoyés|Gesendet|Enviados)\s*=\s*(\d+)/iu',$text,$m)) $sent=(int)$m[1];
        $received = min($count,$received);
        $unknown = $received===0 && ($p->getExitCode()===null || (!in_array($p->getExitCode(),[0,1],true)) || preg_match('/permission denied|not permitted|not recognized|command not found|invalid option|general failure|échec général|operation not permitted/iu',$text));
        if ($p->getExitCode() === 0 && $received===0 && !preg_match('/unreachable|inaccessible|timed out|délai|timeout/i',$text)) $unknown=true;
        if ($sent!==null && $sent!==$count) $unknown=true;
        if ($sent===null && $received<$count && !preg_match('/unreachable|inaccessible|timed out|délai|timeout/i',$text)) $unknown=true;
        $diffs=[];
        for ($i=1;$i<count($times);$i++) $diffs[]=abs($times[$i]-$times[$i-1]);
        return [
            'known'=>!$unknown, 'reachable'=>$received>0,
            'latency_ms'=>count($times) ? round(array_sum($times)/count($times),2) : null,
            'packet_loss'=>$unknown ? null : round(100*($count-$received)/$count,2),
            'jitter_ms'=>count($diffs) ? round(array_sum($diffs)/count($diffs),2) : null,
        ];
    }
    // Live mode sends the same number of genuine echo probes in a short burst
    // (rather than waiting the OS default one second between each probe).
    // Loss is unknown if a command failed; jitter is the mean difference
    // between successive successful RTTs in this burst.
    private function probeBurst(string $ip,int $count): array {
        $processes=[];$times=[];$known=true;$received=0;
        try {
            for($i=0;$i<$count;$i++){
                $p=$this->process($ip,1);$processes[]=$p;$p->start();
            }
            foreach($processes as $p){
                $p->wait();$result=$this->parse($p,1);
                if(!$result['known'])$known=false;
                if($result['reachable'])$received++;
                if($result['reachable'] && $result['latency_ms']!==null)$times[]=$result['latency_ms'];
            }
        } catch (\Throwable $e) {
            $known=false;
        } finally {
            foreach($processes as $p)if($p->isRunning())$p->stop(0);
        }
        $diffs=[];
        for($i=1;$i<count($times);$i++)$diffs[]=abs($times[$i]-$times[$i-1]);
        return [
            'known'=>$known,
            'reachable'=>$received>0,
            'latency_ms'=>$times?round(array_sum($times)/count($times),2):null,
            'packet_loss'=>$known?round(100*($count-$received)/$count,2):null,
            'jitter_ms'=>$diffs?round(array_sum($diffs)/count($diffs),2):null,
        ];
    }
    public function probe(string $ip, int $count=3, bool $fast=false): array {
        if($fast && $count>1)return $this->probeBurst($ip,$count);
        try { $p=$this->process($ip,$count); $p->run(); return $this->parse($p,$count); }
        catch (\Throwable $e) {
            return ['known'=>false,'reachable'=>false,'latency_ms'=>null,'packet_loss'=>null,'jitter_ms'=>null];
        }
    }
}
