<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained()->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            $table->string('floor');
            $table->string('unit')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('rent');
            $table->unsignedTinyInteger('due_day');
            $table->timestamps();
        });

        Schema::create('billing_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained()->restrictOnDelete();
            $table->string('month', 7);
            $table->unsignedInteger('lift_total')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['building_id', 'month']);
        });

        Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('lease_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('billing_cycle_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('lift_electricity')->default(0);
            $table->timestamp('overdue_notified_at')->nullable();
            $table->unique(['billing_cycle_id', 'lease_id']);
        });

        Schema::create('bill_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount');
            $table->string('reference');
            $table->string('proof_path')->nullable();
            $table->timestamps();
            $table->unique(['bill_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_payments');
        Schema::table('bills', function (Blueprint $table) {
            $table->dropUnique(['billing_cycle_id', 'lease_id']);
            $table->dropConstrainedForeignId('lease_id');
            $table->dropConstrainedForeignId('billing_cycle_id');
            $table->dropColumn(['lift_electricity', 'overdue_notified_at']);
        });
        Schema::dropIfExists('billing_cycles');
        Schema::dropIfExists('leases');
    }
};
