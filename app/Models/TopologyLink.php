<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TopologyLink extends Model {
    protected $fillable = ['source_id','target_id','label'];
}
