<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mizito_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('session_token');
            $table->string('source_project_id', 100)->nullable();
            $table->string('source_project_name', 255)->nullable();
            $table->foreignId('local_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mizito_connections');
    }
};
