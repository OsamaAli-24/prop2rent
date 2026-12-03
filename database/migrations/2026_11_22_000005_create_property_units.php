<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('floor_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('name_key');
            $table->timestamps();
            $table->unique(['floor_id', 'name_key']);
        });

        Schema::table('leases', function (Blueprint $table) {
            $table->foreignId('floor_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->restrictOnDelete();
        });

        $floors = DB::table('floors')->get()->groupBy(fn ($floor) => $floor->building_id.'|'.Str::lower(trim($floor->floor_number)));
        DB::table('leases')->eachById(function ($lease) use ($floors) {
            $matches = $floors->get($lease->building_id.'|'.Str::lower(trim($lease->floor)));
            if ($matches?->count() !== 1) {
                return;
            }

            $floorId = $matches->first()->id;
            $unitId = null;
            $name = trim($lease->unit ?? '');
            if ($name !== '') {
                $key = Str::lower($name);
                DB::table('units')->insertOrIgnore(['floor_id' => $floorId, 'name' => $name, 'name_key' => $key, 'created_at' => now(), 'updated_at' => now()]);
                $unitId = DB::table('units')->where('floor_id', $floorId)->where('name_key', $key)->value('id');
            }
            DB::table('leases')->where('id', $lease->id)->update(['floor_id' => $floorId, 'unit_id' => $unitId]);
        });
    }

    public function down(): void
    {
        Schema::table('leases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('floor_id');
        });
        Schema::dropIfExists('units');
    }
};
