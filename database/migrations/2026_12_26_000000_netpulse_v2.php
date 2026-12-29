<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 20)->default('viewer');
        });
        Schema::table('devices', function (Blueprint $t) {
            $t->text('snmp_community')->nullable()->default(null)->change();
            $t->boolean('snmp_enabled')->default(true);
            $t->string('snmp_status', 24)->default('unknown');
            $t->string('site', 100)->nullable();
            $t->text('notes')->nullable();
            $t->float('packet_loss')->nullable();
            $t->float('jitter_ms')->nullable();
            $t->unsignedInteger('poll_interval')->nullable();
            $t->json('thresholds')->nullable();
            $t->timestamp('maintenance_until')->nullable();
            $t->float('position_x')->nullable();
            $t->float('position_y')->nullable();
        });
        // V1 stored the community in clear text. Preserve values while encrypting at rest.
        DB::table('devices')->select('id','snmp_community')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                if ($row->snmp_community !== null && $row->snmp_community !== '') {
                    DB::table('devices')->where('id', $row->id)->update(['snmp_community' => Crypt::encryptString($row->snmp_community)]);
                }
            }
        });
        Schema::table('alerts', function (Blueprint $t) {
            $t->string('event_key', 100)->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('acknowledged_at')->nullable();
            $t->index(['device_id','event_key','resolved_at']);
        });
        // Legacy alerts are historical; V2 will create fresh tracked incidents.
        DB::table('alerts')->whereNull('event_key')->update(['resolved_at'=>now()]);
        Schema::create('measurements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained()->cascadeOnDelete();
            $t->string('status', 24);
            $t->float('latency_ms')->nullable();
            $t->float('packet_loss')->nullable();
            $t->float('jitter_ms')->nullable();
            $t->unsignedTinyInteger('cpu_usage')->nullable();
            $t->unsignedTinyInteger('ram_usage')->nullable();
            $t->timestamp('measured_at');
            $t->index(['device_id','measured_at']);
        });
        Schema::create('network_interfaces', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('if_index');
            $t->string('name');
            $t->string('status', 24)->default('unknown');
            $t->double('speed_bps')->nullable();
            $t->string('in_octets')->nullable();
            $t->string('out_octets')->nullable();
            $t->unsignedTinyInteger('counter_bits')->nullable();
            $t->double('in_bps')->nullable();
            $t->double('out_bps')->nullable();
            $t->timestamp('sampled_at')->nullable();
            $t->timestamps();
            $t->unique(['device_id','if_index']);
        });
        Schema::create('interface_samples', function (Blueprint $t) {
            $t->id();
            $t->foreignId('network_interface_id')->constrained()->cascadeOnDelete();
            $t->double('in_bps')->nullable();
            $t->double('out_bps')->nullable();
            $t->double('speed_bps')->nullable();
            $t->string('status',24);
            $t->timestamp('measured_at');
            $t->index(['network_interface_id','measured_at']);
        });
        Schema::create('topology_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('source_id')->constrained('devices')->cascadeOnDelete();
            $t->foreignId('target_id')->constrained('devices')->cascadeOnDelete();
            $t->string('label', 80)->nullable();
            $t->timestamps();
            $t->unique(['source_id','target_id']);
        });
        Schema::create('monitor_settings', function (Blueprint $t) {
            $t->id();
            $t->json('values');
            $t->timestamps();
        });
        Schema::create('discovery_scans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('cidr');
            $t->string('status', 24)->default('queued');
            $t->json('results')->nullable();
            $t->text('error')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['discovery_scans','monitor_settings','topology_links','interface_samples','network_interfaces','measurements'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('alerts', function (Blueprint $t) {
            $t->dropIndex(['device_id','event_key','resolved_at']);
            $t->dropColumn(['event_key','resolved_at','acknowledged_at']);
        });
        DB::table('devices')->select('id','snmp_community')->orderBy('id')->chunkById(100, function ($rows) {
            foreach ($rows as $row) {
                if ($row->snmp_community !== null) {
                    DB::table('devices')->where('id',$row->id)->update(['snmp_community'=>Crypt::decryptString($row->snmp_community)]);
                }
            }
        });
        Schema::table('devices', function (Blueprint $t) {
            $t->dropColumn(['snmp_enabled','snmp_status','site','notes','packet_loss','jitter_ms','poll_interval','thresholds','maintenance_until','position_x','position_y']);
            $t->string('snmp_community')->nullable()->default('public')->change();
        });
        Schema::table('users', fn(Blueprint $t) => $t->dropColumn('role'));
    }
};
