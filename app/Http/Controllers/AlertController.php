<?php
namespace App\Http\Controllers;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Http\Request;
class AlertController extends Controller {
    public function index(Request $request) {
        $source=Device::sourceValue($request->query('source'));
        $q=Alert::with('device')->whereHas('device',fn($q)=>$q->source($source))->latest();
        if (in_array($request->severity,['warning','critical','info'])) $q->where('severity',$request->severity);
        if ($request->state==='active') $q->whereNull('resolved_at')->whereIn('severity',['warning','critical']);
        if ($request->state==='resolved') $q->whereNotNull('resolved_at');
        $alerts=$q->paginate(30)->withQueryString();
        return view('alerts',compact('alerts'));
    }
    public function ack(Alert $alert) {
        $alert->update(['acknowledged_at'=>now()]);
        return back()->with('success','Alerte acquittée (incident toujours suivi).');
    }
    public function clear(Request $request) {
        Alert::whereHas('device',fn($q)=>$q->source($request->input('source')))->whereNotNull('resolved_at')->delete();
        return back()->with('success','Historique résolu effacé. Les incidents actifs restent suivis.');
    }
}
