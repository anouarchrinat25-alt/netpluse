<?php
namespace App\Http\Controllers;
use App\Models\Device;
use App\Models\Measurement;
use App\Models\Alert;
use App\Models\InterfaceSample;
use App\Support\SimplePdf;
use Illuminate\Http\Request;
class ReportController extends Controller {
    private function data(Request $request): array {
        $days=in_array($request->integer('days'),[1,7,30])?$request->integer('days'):1;
        $end=now();$start=$end->copy()->subDays($days);
        $source=Device::sourceValue($request->query('source'));
        $devices=Device::source($source)->orderBy('name')->get();
        $selected=$request->integer('device');
        if($selected&&!$devices->contains('id',$selected))$selected=0;
        $rows=[];
        foreach($devices as $device) {
            if($selected && $device->id!==$selected) continue;
            $m=Measurement::where('device_id',$device->id)->where('generation',$device->monitor_generation)->whereBetween('measured_at',[$start,$end])->selectRaw("COUNT(*) AS samples, SUM(CASE WHEN status IN ('up','degraded','down') THEN 1 ELSE 0 END) AS known, SUM(CASE WHEN status IN ('up','degraded') THEN 1 ELSE 0 END) AS available, AVG(cpu_usage) AS cpu, AVG(ram_usage) AS ram, AVG(latency_ms) AS latency, AVG(packet_loss) AS loss, AVG(jitter_ms) AS jitter")->first();
            $traffic=InterfaceSample::whereIn('network_interface_id',$device->currentInterfaces()->select('id'))->where('generation',$device->monitor_generation)->whereBetween('measured_at',[$start,$end])->selectRaw('AVG(in_bps) AS traffic_in, AVG(out_bps) AS traffic_out')->first();
            $alerts=Alert::where('device_id',$device->id)->where('generation',$device->monitor_generation)->whereBetween('created_at',[$start,$end])->whereIn('severity',['warning','critical'])->count();
            $rows[]=['name'=>$device->name,'ip'=>$device->ip_address,'source'=>$device->is_virtual?'SIMULATION':'Réel','samples'=>$m->samples,'known'=>(int)$m->known,'availability'=>$m->known?round($m->available/$m->known*100,2):null,'cpu'=>$m->cpu,'ram'=>$m->ram,'latency'=>$m->latency,'loss'=>$m->loss,'jitter'=>$m->jitter,'traffic_in'=>$traffic->traffic_in===null?null:round($traffic->traffic_in/1e6,3),'traffic_out'=>$traffic->traffic_out===null?null:round($traffic->traffic_out/1e6,3),'alerts'=>$alerts];
        }
        $incidentQuery=Alert::with('device')->whereIn('device_id',$devices->pluck('id'))->whereHas('device',fn($q)=>$q->whereColumn('devices.monitor_generation','alerts.generation'))->whereBetween('created_at',[$start,$end])->whereIn('severity',['warning','critical'])->latest();
        if($selected) $incidentQuery->where('device_id',$selected);
        $incidents=$incidentQuery->get();
        return compact('days','start','end','devices','selected','rows','incidents','source');
    }
    public function index(Request $request) { return view('reports',$this->data($request)); }
    public function export(Request $request,string $format) {
        $data=$this->data($request);
        $columns=['Équipement','IP','Source','Mesures','États connus','Disponibilité observée (%)','CPU moyen (%)','RAM moyenne (%)','Latence moyenne (ms)','Perte moyenne (%)','Jitter RTT moyen (ms)','Entrant moyen des échantillons interface (Mb/s)','Sortant moyen des échantillons interface (Mb/s)','Alertes'];
        if($format==='csv') return response()->streamDownload(function() use($data,$columns){
            $fp=fopen('php://output','w');fwrite($fp,"\xEF\xBB\xBF");
            fputcsv($fp,['NetPulse V'.config('netpulse.version'),$data['start']->toDateTimeString(),$data['end']->toDateTimeString()],';','"','');
            fputcsv($fp,$columns,';','"','');
            foreach($data['rows'] as $row) {
                $values=array_map(function($v){if(is_string($v)&&preg_match('/^[\s]*[=+\-@]/',$v))return "'".$v;return $v;},array_values($row));
                fputcsv($fp,$values,';','"','');
            }
            fputcsv($fp,[],';','"','');fputcsv($fp,['Date','Equipement','Source','Severite','Incident'],';','"','');
            foreach($data['incidents'] as $a) fputcsv($fp,[$a->created_at->toDateTimeString(),"'".($a->device?->name??'—'),$a->device?->is_virtual?'SIMULATION':'Réel',$a->severity,"'".$a->message],';','"','');
            fclose($fp);
        },'netpulse-rapport.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
        $fmt=fn($v,$unit='')=>$v===null?'N/D':number_format((float)$v,2,',',' ').$unit;
        $lines=['Période : '.$data['start']->format('d/m/Y H:i').' au '.$data['end']->format('d/m/Y H:i'),'Disponibilité basée sur les mesures connues, pas une garantie SLA.','Trafic : moyenne des échantillons d’interface valides.','SIMULATION = données synthétiques, non mesurées sur le réseau.','Identités IP actuelles uniquement (archives conservées en base).',''];
        foreach($data['rows'] as $r) {
            $lines[]=$r['name'].' | '.$r['ip'].' | '.$r['source'].' | '.$r['samples'].' mesures / '.$r['known'].' états connus';
            $lines[]='   Disponibilité '.$fmt($r['availability'],'%').'   CPU '.$fmt($r['cpu'],'%').'   RAM '.$fmt($r['ram'],'%');
            $lines[]='   Latence '.$fmt($r['latency'],' ms').'   Perte '.$fmt($r['loss'],'%').'   Jitter '.$fmt($r['jitter'],' ms').'   Alertes '.$r['alerts'];
            $lines[]='   Débit entrant '.$fmt($r['traffic_in'],' Mb/s').'   sortant '.$fmt($r['traffic_out'],' Mb/s');
            $lines[]='';
        }
        $lines[]='Incidents ('.$data['incidents']->count().')';
        foreach($data['incidents'] as $a) {
            $lines[]=$a->created_at->format('d/m H:i').' | '.strtoupper($a->severity).' | '.($a->device?->name??'—').' | '.($a->device?->is_virtual?'SIMULATION':'Réel');
            foreach(explode("\n",wordwrap(str_replace(["\r","\n"],' ',$a->message),90)) as $line) $lines[]='  '.$line;
        }
        return response(SimplePdf::build('Rapport de supervision NetPulse',$lines),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="netpulse-rapport.pdf"']);
    }
}
