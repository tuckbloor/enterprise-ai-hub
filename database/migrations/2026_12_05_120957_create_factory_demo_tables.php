<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('factory_role')->default('operator');
        });

        Schema::create('factories', function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('name');
            $table->date('history_starts_on');
            $table->date('history_ends_on');
        });

        Schema::create('factory_agents', function (Blueprint $table): void {
            $table->string('slug')->primary();
            $table->string('factory_code');
            $table->foreign('factory_code')->references('code')->on('factories');
            $table->string('name');
            $table->string('record_type');
            $table->string('description');
            $table->string('starter_question');
            $table->boolean('manager_only')->default(false);
        });

        Schema::create('factory_records', function (Blueprint $table): void {
            $table->string('code')->primary();
            $table->string('agent_slug');
            $table->foreign('agent_slug')->references('slug')->on('factory_agents');
            $table->string('job_code')->nullable();
            $table->date('recorded_on');
            $table->string('title');
            $table->string('status');
            $table->json('details');
            $table->index(['agent_slug', 'recorded_on', 'code']);
            $table->index('job_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factory_records');
        Schema::dropIfExists('factory_agents');
        Schema::dropIfExists('factories');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('factory_role');
        });
    }
};
