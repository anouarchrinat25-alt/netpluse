<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Measurement extends Model {
    public $timestamps = false;
    protected $fillable = ['generation','device_id','status','latency_ms','packet_loss','jitter_ms','cpu_usage','ram_usage','measured_at'];
    protected $casts = ['measured_at'=>'datetime','latency_ms'=>'float','packet_loss'=>'float','jitter_ms'=>'float'];
    public function device() { return $this->belongsTo(Device::class); }
}
