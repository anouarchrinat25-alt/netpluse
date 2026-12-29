<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InterfaceSample extends Model {
    public $timestamps = false;
    protected $fillable = ['generation','network_interface_id','in_bps','out_bps','speed_bps','status','measured_at'];
    protected $casts = ['measured_at'=>'datetime','in_bps'=>'float','out_bps'=>'float','speed_bps'=>'float'];
}
