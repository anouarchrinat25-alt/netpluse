<?php
namespace App\Http\Controllers;
use App\Jobs\RunDiscovery;
use App\Models\DiscoveryScan;
use App\Models\Device;
use App\Support\NetworkScope;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class DiscoveryController extends Controller {
    public function index(Request $r) {
        $scan=$r->filled('scan')?DiscoveryScan::findOrFail($r->integer('scan')):DiscoveryScan::latest()->first();
        $scans=DiscoveryScan::latest()->take(10)->get();
        return view('discovery',['scan'=>$scan,'scans'=>$scans,'existing'=>Device::pluck('ip_address')->all()]);
    }
    public function start(Request $r) {
        $v=$r->validate(['cidr'=>'required|string|max:32','authorized'=>'accepted','snmp_community'=>'nullable|string|max:100']);
        try { NetworkScope::discoveryHosts($v['cidr']); } catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['cidr'=>$e->getMessage()]); }
        try {
            $scan=\Illuminate\Support\Facades\Cache::lock('netpulse:discovery-create',10)->block(3,function() use ($r,$v) {
                if (DiscoveryScan::whereIn('status',['queued','running'])->where('created_at','>',now()->subMinutes(10))->exists()) {
                    throw ValidationException::withMessages(['cidr'=>'Une découverte est déjà en cours.']);
                }
                return DiscoveryScan::create(['user_id'=>$r->user()->id,'cidr'=>$v['cidr'],'status'=>'queued']);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            throw ValidationException::withMessages(['cidr'=>'Une découverte est en préparation. Réessayez.']);
        }
        RunDiscovery::dispatch($scan->id,isset($v['snmp_community'])?\Illuminate\Support\Facades\Crypt::encryptString($v['snmp_community']):null);
        return redirect()->route('discovery.index',['scan'=>$scan->id])->with('success','Découverte mise en file d’attente.');
    }
}
