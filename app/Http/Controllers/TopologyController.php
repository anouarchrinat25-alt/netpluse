<?php
namespace App\Http\Controllers;
use App\Models\Device;
use App\Models\TopologyLink;
use Illuminate\Http\Request;
class TopologyController extends Controller {
    public function index(Request $request) {
        $devices=Device::source($request->query('source'))->orderBy('id')->get(['id','name','ip_address','type','status','position_x','position_y','is_virtual','last_checked_at','poll_interval']);
        $prefs=\App\Models\MonitorSetting::preferences();
        $devices->each(fn($d)=>$d->maskStale($prefs));
        $links=TopologyLink::whereIn('source_id',$devices->pluck('id'))->whereIn('target_id',$devices->pluck('id'))->get();
        return view('topology',compact('devices','links'));
    }
    public function positions(Request $request) {
        $v=$request->validate(['nodes'=>'required|array|max:1000','nodes.*.id'=>'required|integer|exists:devices,id','nodes.*.x'=>'required|numeric|between:-5000,5000','nodes.*.y'=>'required|numeric|between:-5000,5000']);
        foreach($v['nodes'] as $n) Device::whereKey($n['id'])->update(['position_x'=>$n['x'],'position_y'=>$n['y']]);
        return response()->json(['saved'=>true]);
    }
    public function link(Request $request) {
        $v=$request->validate(['source_id'=>'required|integer|exists:devices,id','target_id'=>'required|integer|exists:devices,id|different:source_id','label'=>'nullable|string|max:80']);
        $ids=[$v['source_id'],$v['target_id']];sort($ids,SORT_NUMERIC);
        TopologyLink::firstOrCreate(['source_id'=>$ids[0],'target_id'=>$ids[1]],['label'=>$v['label']??null]);
        return back()->with('success','Lien ajouté.');
    }
    public function delete(TopologyLink $link) { $link->delete();return back()->with('success','Lien supprimé.'); }
}
