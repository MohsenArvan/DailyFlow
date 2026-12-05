<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('mizito_project_id', 100)->nullable();
            $table->string('mizito_task_id', 100)->nullable();
            $table->unique(['user_id', 'mizito_project_id', 'mizito_task_id'], 'tasks_mizito_identity_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique('tasks_mizito_identity_unique');
            $table->dropColumn(['mizito_project_id', 'mizito_task_id']);
        });
    }
};
