<?php
namespace App\Support;

class Series {
    public static function range(?string $period): array {
        $period=in_array($period,['1m','5m','15m','1h','24h','7d','30d'],true)?$period:'5m';
        $end=now();
        $start=match($period){'1m'=>$end->copy()->subMinute(),'15m'=>$end->copy()->subMinutes(15),'5m'=>$end->copy()->subMinutes(5),'1h'=>$end->copy()->subHour(),'7d'=>$end->copy()->subDays(7),'30d'=>$end->copy()->subDays(30),default=>$end->copy()->subDay()};
        return [$period,$start,$end];
    }
    public static function chart($query,array $columns,$start,$end): array {
        $duration=max(1,$end->getTimestamp()-$start->getTimestamp());
        $bucket=$duration<=300?2:max(5,(int)ceil($duration/150));
        $bins=[];
        $model=$query instanceof \Illuminate\Database\Eloquent\Relations\Relation ? $query->getRelated() : $query->getModel();
        $driver=$model->getConnection()->getDriverName();
        $allowed=['cpu_usage','ram_usage','latency_ms','packet_loss','jitter_ms','in_bps','out_bps'];
        foreach ($columns as $column) {
            if (!in_array($column,$allowed,true)) throw new \InvalidArgumentException('Métrique inconnue.');
        }
        if (in_array($driver,['sqlite','mysql','mariadb'],true)) {
            $epoch=$driver==='sqlite'?"CAST(strftime('%s', measured_at) AS INTEGER)":"UNIX_TIMESTAMP(measured_at)";
            $expression=$driver==='sqlite'?"CAST(($epoch - ?) / ? AS INTEGER)":"FLOOR(($epoch - ?) / ?)";
            $query->whereBetween('measured_at',[$start,$end])->selectRaw("$expression AS bucket_id",[$start->getTimestamp(),$bucket]);
            foreach ($columns as $column) $query->selectRaw("AVG($column) AS $column");
            foreach ($query->groupBy('bucket_id')->get() as $row) {
                $i=(int)$row->bucket_id;
                $bins[$i]['_sampled']=true;
                foreach ($columns as $column) if ($row->$column!==null) $bins[$i][$column]=['sum'=>(float)$row->$column,'n'=>1];
            }
        } else {
            // Bounded fallback for other PDO drivers.
            $query->whereBetween('measured_at',[$start,$end])->select(array_merge(['id','measured_at'],$columns))
                ->chunkById(1000,function($rows) use (&$bins,$columns,$start,$bucket) {
                    foreach ($rows as $r) {
                        $i=(int)floor(($r->measured_at->getTimestamp()-$start->getTimestamp())/$bucket);
                        $bins[$i]['_sampled']=true;
                        foreach ($columns as $c) if ($r->$c!==null) {
                            $bins[$i][$c]['sum']=($bins[$i][$c]['sum']??0)+(float)$r->$c;
                            $bins[$i][$c]['n']=($bins[$i][$c]['n']??0)+1;
                        }
                    }
                });
        }
        $data=[];
        for($i=0;$i<=ceil($duration/$bucket);$i++){
            $row=['label'=>date($duration<=900?'H:i:s':($duration>86400?'d/m H:i':'H:i'),$start->getTimestamp()+$i*$bucket),'sampled'=>isset($bins[$i]['_sampled'])];
            foreach($columns as $c) $row[$c]=isset($bins[$i][$c])?round($bins[$i][$c]['sum']/$bins[$i][$c]['n'],2):null;
            $data[]=$row;
        }
        return $data;
    }
}
