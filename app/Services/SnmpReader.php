<?php
namespace App\Services;
use App\Models\Device;
use App\Support\NetworkScope;

class SnmpReader {
    private string $host;
    private string $community;
    private function get(string $oid): string|false {
        return @snmp2_get($this->host,$this->community,$oid,700000,0);
    }
    private function walk(string $oid): array {
        $values = @snmp2_real_walk($this->host,$this->community,$oid,700000,0);
        if (!is_array($values)) return [];
        $out=[];
        foreach ($values as $key=>$value) {
            if (preg_match('/\.(\d+)$/',(string)$key,$m) && is_string($value) && !str_contains(strtolower($value),'no such')) $out[(int)$m[1]]=$value;
        }
        return $out;
    }
    private function number(string|false|null $value): ?float {
        if ($value===false || $value===null || $value==='' || preg_match('/no such|end of mib/i',$value)) return null;
        if (preg_match('/(?:^|[:\s(])(-?\d+(?:\.\d+)?)\)?\s*$/',trim($value),$m)) return (float)$m[1];
        return null;
    }
    private function numbers(string $oid): array {
        return array_values(array_filter(array_map(fn($v)=>$this->number($v),$this->walk($oid)),fn($v)=>$v!==null));
    }
    private function pct(float $v): int {return (int)round(max(0,min(100,$v)));}
    private function label(string $s): string {return mb_substr(trim(preg_replace('/^[A-Za-z0-9 -]+:\s*/','',$s),' "'),0,250);}
    private function counter(?string $s): ?string {
        return $s!==null && $s!=='' && preg_match('/(\d+)\s*$/',$s,$m) ? $m[1] : null;
    }
    public function collect(Device $device): array {
        $r=['status'=>'disabled','cpu_usage'=>null,'ram_usage'=>null,'uptime'=>null,'interfaces'=>[]];
        if ($device->is_virtual || !$device->snmp_enabled || !$device->snmp_community) return $r;
        if (!function_exists('snmp2_get') || !function_exists('snmp2_real_walk')) { $r['status']='unavailable'; return $r; }
        if (!NetworkScope::allows($device->ip_address)) { $r['status']='denied'; return $r; }
        $this->host=$device->ip_address; $this->community=$device->snmp_community;
        snmp_set_oid_output_format(SNMP_OID_OUTPUT_NUMERIC);
        $raw=$this->get('1.3.6.1.2.1.1.3.0');
        if ($raw===false || preg_match('/no such|end of mib/i',$raw)) { $r['status']='no_response'; return $r; }
        $r['status']='ok';
        $r['uptime']=$this->label($raw);
        $r['uptime_ticks']=preg_match('/(?:Timeticks:\s*\(|^\s*)(\d+)/i',$raw,$ticks)?(int)$ticks[1]:null;
        foreach (['1.3.6.1.2.1.25.3.3.1.2','1.3.6.1.4.1.9.9.109.1.1.1.1.7','1.3.6.1.4.1.9.9.109.1.1.1.1.6','1.3.6.1.4.1.9.9.109.1.1.1.1.4'] as $oid) {
            $v=array_values(array_filter($this->numbers($oid),fn($n)=>$n>=0&&$n<=100));
            if ($v) { $r['cpu_usage']=$this->pct(array_sum($v)/count($v)); break; }
        }
        if ($r['cpu_usage']===null && ($idle=$this->number($this->get('1.3.6.1.4.1.2021.11.11.0')))!==null && $idle>=0 && $idle<=100) $r['cpu_usage']=$this->pct(100-$idle);
        foreach ($this->walk('1.3.6.1.2.1.25.2.3.1.2') as $i=>$type) {
            if (!str_contains($type,'25.2.1.2') && !str_contains($type,'hrStorageRam')) continue;
            $size=$this->number($this->get("1.3.6.1.2.1.25.2.3.1.5.$i"));
            $used=$this->number($this->get("1.3.6.1.2.1.25.2.3.1.6.$i"));
            if ($size>0 && $used!==null && $used>=0 && $used<=$size) { $r['ram_usage']=$this->pct($used/$size*100); break; }
        }
        if ($r['ram_usage']===null) {
            foreach ([['1.3.6.1.4.1.9.9.221.1.1.1.1.7','1.3.6.1.4.1.9.9.221.1.1.1.1.8'],['1.3.6.1.4.1.9.9.48.1.1.1.5','1.3.6.1.4.1.9.9.48.1.1.1.6']] as [$used,$free]) {
                $usedRows=$this->walk($used); $freeRows=$this->walk($free);
                $usedTotal=0; $freeTotal=0;
                foreach ($usedRows as $index=>$rawUsed) {
                    $u=$this->number($rawUsed); $f=$this->number($freeRows[$index]??null);
                    if ($u===null || $f===null || $u<0 || $f<0) continue;
                    $usedTotal+=$u; $freeTotal+=$f;
                }
                if ($usedTotal+$freeTotal>0) { $r['ram_usage']=$this->pct($usedTotal/($usedTotal+$freeTotal)*100);break; }
            }
        }
        $base='1.3.6.1.2.1.2.2.1.'; $ext='1.3.6.1.2.1.31.1.1.1.';
        $names=$this->walk($base.'2'); $states=$this->walk($base.'8');
        $speeds=$this->walk($base.'5'); $highSpeeds=$this->walk($ext.'15');
        $discontinuities=$this->walk($ext.'19');
        $in64=$this->walk($ext.'6'); $out64=$this->walk($ext.'10');
        $in32=$this->walk($base.'10'); $out32=$this->walk($base.'16');
        foreach ($names as $index=>$name) {
            $state=$this->number($states[$index]??null);
            $high=$this->number($highSpeeds[$index]??null);
            $speed=$high>0 ? $high*1000000 : $this->number($speeds[$index]??null);
            if ($speed<=0 || ($high<=0 && $speed>=4294967295)) $speed=null;
            $in=$this->counter($in64[$index]??null);$out=$this->counter($out64[$index]??null);
            $bits=$in!==null&&$out!==null?64:32;
            if ($bits===32) { $in=$this->counter($in32[$index]??null);$out=$this->counter($out32[$index]??null); }
            $r['interfaces'][]=['if_index'=>$index,'name'=>$this->label($name),'status'=>$state==1?'up':($state==2?'down':'unknown'),'speed_bps'=>$speed?:null,'in_octets'=>$in,'out_octets'=>$out,'counter_bits'=>$bits,'discontinuity_ticks'=>isset($discontinuities[$index]) && preg_match('/(?:Timeticks:\s*\(|^\s*)(\d+)/i',$discontinuities[$index],$ticks)?(int)$ticks[1]:null];
        }
        return $r;
    }
}
