<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('devices', function (Blueprint $t) {
            $t->boolean('is_virtual')->default(false)->index();
            $t->string('simulation_scenario', 20)->default('auto');
            $t->unsignedBigInteger('simulation_step')->default(0);
            $t->string('demo_key', 64)->nullable()->unique();
        });
    }
    public function down(): void {
        // Never remove the safety flag while virtual addresses still exist.
        if (DB::table('devices')->where('is_virtual',true)->exists()) {
            throw new \RuntimeException('Supprimez les équipements virtuels avant de retirer le mode simulation.');
        }
        Schema::table('devices', function (Blueprint $t) {
            $t->dropUnique(['demo_key']);
            $t->dropIndex(['is_virtual']);
            $t->dropColumn(['is_virtual','simulation_scenario','simulation_step','demo_key']);
        });
    }
};
