<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    protected $fillable = ['name','ip_address','type','snmp_community','snmp_enabled','snmp_status','site','notes','status','latency_ms','cpu_usage','ram_usage','uptime','last_checked_at','packet_loss','jitter_ms','poll_interval','thresholds','maintenance_until','position_x','position_y','is_virtual','simulation_scenario','simulation_step','demo_key','monitor_generation','observed_interval_seconds','snmp_uptime_ticks'];
    protected $hidden = ['snmp_community'];
    protected $casts = [
        'monitor_generation'=>'integer','observed_interval_seconds'=>'integer','snmp_uptime_ticks'=>'integer','last_checked_at'=>'datetime','maintenance_until'=>'datetime','thresholds'=>'array','snmp_enabled'=>'boolean',
        'snmp_community'=>'encrypted','latency_ms'=>'float','packet_loss'=>'float','jitter_ms'=>'float',
        'is_virtual'=>'boolean','simulation_step'=>'integer','cpu_usage'=>'integer','ram_usage'=>'integer','position_x'=>'float','position_y'=>'float',
    ];
    public const SIMULATION_SCENARIOS = ['auto'=>'Automatique (cycle démo)','normal'=>'Normal','overload'=>'Saturation','degraded'=>'Réseau dégradé','offline'=>'Hors ligne'];
    public static function sourceValue($value): string { return in_array($value,['real','virtual','all'],true)?$value:'real'; }
    public function scopeSource($query,$source) {
        return match(self::sourceValue($source)) {
            'real'=>$query->where('is_virtual',false),
            'virtual'=>$query->where('is_virtual',true),
            default=>$query,
        };
    }
    /** Projection for read-only screens: never save a masked instance. */
    public function freshness(array $prefs): string
    {
        if (!$this->is_virtual && !\App\Support\NetworkScope::allows($this->ip_address)) return 'denied';
        if (!$this->last_checked_at) return 'pending';
        $target = (int) ($this->poll_interval ?? $prefs['poll_interval']);
        return $this->last_checked_at->lt(now()->subSeconds(max(15, 3 * $target))) ? 'stale' : 'fresh';
    }

    public function maskStale(array $prefs): self
    {
        $freshness=$this->freshness($prefs);
        if ($freshness !== 'fresh') {
            $this->status = $freshness==='pending'?'unknown':'stale';
            foreach (['cpu_usage','ram_usage','latency_ms','packet_loss','jitter_ms','uptime'] as $field) {
                $this->{$field} = null;
            }
            $this->snmp_status = $freshness;
        }
        return $this;
    }

    public function currentMeasurements() { return $this->measurements()->where('generation', $this->monitor_generation ?? 1); }
    public function currentInterfaces() { return $this->interfaces()->where('generation', $this->monitor_generation ?? 1); }
    public function currentAlerts() { return $this->alerts()->where('generation', $this->monitor_generation ?? 1); }

    public function alerts() { return $this->hasMany(Alert::class); }
    public function measurements() { return $this->hasMany(Measurement::class); }
    public function interfaces() { return $this->hasMany(NetworkInterface::class); }
    public function inMaintenance(): bool { return $this->maintenance_until?->isFuture() ?? false; }
    /** Read-time fallback for legacy inconsistent overrides; editing still validates the raw pair. */
    public function effectivePreferences(array $global): array {
        $prefs=$this->preferences($global);
        foreach (['cpu','ram','latency','loss','jitter','bandwidth'] as $key) {
            if ($prefs[$key.'_warning'] >= $prefs[$key.'_critical']) {
                $prefs[$key.'_warning']=$global[$key.'_warning'];
                $prefs[$key.'_critical']=$global[$key.'_critical'];
            }
        }
        return $prefs;
    }
    public function preferences(array $global): array {
        return array_replace($global, array_filter($this->thresholds ?? [], fn($v)=>$v !== null && $v !== ''));
    }
}
