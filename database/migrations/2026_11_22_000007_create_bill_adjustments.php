<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bill_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('amount');
            $table->string('reference');
            $table->text('reason');
            $table->timestamps();
            $table->unique(['bill_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bill_adjustments');
    }
};
