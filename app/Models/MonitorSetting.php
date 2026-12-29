<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MonitorSetting extends Model {
    protected $fillable = ['id','values'];
    protected $casts = ['values'=>'array'];
    public static function preferences(): array {
        return array_replace(config('netpulse.defaults'), static::find(1)?->values ?? []);
    }
}
