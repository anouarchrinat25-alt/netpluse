<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DiscoveryScan extends Model {
    protected $fillable = ['user_id','cidr','status','results','error'];
    protected $casts = ['results'=>'array'];
}
