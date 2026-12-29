<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->unsignedInteger('monitor_generation')->default(1);
            $table->unsignedInteger('observed_interval_seconds')->nullable();
            $table->unsignedBigInteger('snmp_uptime_ticks')->nullable();
        });
        foreach (['measurements', 'network_interfaces', 'interface_samples', 'alerts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedInteger('generation')->default(1));
        }
        Schema::table('network_interfaces', fn (Blueprint $table) => $table->unsignedBigInteger('discontinuity_ticks')->nullable());
        Schema::table('measurements', function (Blueprint $table) {
            $table->index(['device_id', 'generation', 'measured_at'], 'measurements_generation_time');
            $table->index('measured_at');
        });
        Schema::table('interface_samples', function (Blueprint $table) {
            $table->index(['network_interface_id', 'generation', 'measured_at'], 'samples_generation_time');
            $table->index('measured_at');
        });
        Schema::create('device_identity_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('generation');
            $table->string('ip_address', 45);
            $table->timestamp('ended_at');
            $table->unique(['device_id', 'generation']);
        });
        Schema::create('alert_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 100);
            $table->string('candidate', 16);
            $table->unsignedTinyInteger('observations');
            $table->timestamp('observed_at');
            $table->unique(['device_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_candidates');
        Schema::dropIfExists('device_identity_history');
        Schema::table('measurements', function (Blueprint $table) {
            $table->dropIndex('measurements_generation_time');
            $table->dropIndex(['measured_at']);
        });
        Schema::table('interface_samples', function (Blueprint $table) {
            $table->dropIndex('samples_generation_time');
            $table->dropIndex(['measured_at']);
        });
        Schema::table('network_interfaces', fn (Blueprint $table) => $table->dropColumn('discontinuity_ticks'));
        foreach (['measurements', 'network_interfaces', 'interface_samples', 'alerts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('generation'));
        }
        Schema::table('devices', fn (Blueprint $table) => $table->dropColumn(['monitor_generation', 'observed_interval_seconds', 'snmp_uptime_ticks']));
    }
};
