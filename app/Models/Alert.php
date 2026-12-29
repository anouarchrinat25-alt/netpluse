<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Alert extends Model {
    protected $fillable = ['generation','device_id','severity','message','event_key','resolved_at','acknowledged_at'];
    protected $casts = ['resolved_at'=>'datetime','acknowledged_at'=>'datetime'];
    public function device() { return $this->belongsTo(Device::class); }
}
