<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class NetworkInterface extends Model {
    protected $fillable = ['generation','discontinuity_ticks','device_id','if_index','name','status','speed_bps','in_octets','out_octets','counter_bits','in_bps','out_bps','sampled_at'];
    protected $casts = ['sampled_at'=>'datetime','speed_bps'=>'float','in_bps'=>'float','out_bps'=>'float'];
    public function currentSamples() { return $this->samples()->where('generation', $this->generation ?? 1); }
    public function samples() { return $this->hasMany(InterfaceSample::class); }
    public function device() { return $this->belongsTo(Device::class); }
}
