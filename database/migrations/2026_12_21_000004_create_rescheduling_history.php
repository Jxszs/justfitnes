<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function audit(Blueprint $t): void
    {
        $t->id();
        $t->ulid()->unique();
        $t->foreignId('user_id')->constrained()->cascadeOnDelete();
        $t->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
        $t->json('metadata_json')->nullable();
        $t->timestamps();
    }

    public function up(): void
    {
        Schema::create('schedule_exceptions', function (Blueprint $t) {
            $this->audit($t);
            $t->foreignId('scheduled_session_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('weekly_plan_id')->nullable()->constrained()->nullOnDelete();
            $t->string('exception_type');
            $t->string('scope')->default('only_this_day');
            $t->date('effective_from_date');
            $t->date('effective_to_date')->nullable();
            $t->index(['user_id', 'weekly_plan_id']);
        });
        Schema::create('reschedule_events', function (Blueprint $t) {
            $this->audit($t);
            $t->foreignId('source_scheduled_session_id')->nullable()->constrained('scheduled_sessions')->nullOnDelete();
            $t->foreignId('target_scheduled_session_id')->nullable()->constrained('scheduled_sessions')->nullOnDelete();
            $t->string('event_type');
            $t->string('reason_code')->default('user_request');
            $t->date('before_date')->nullable();
            $t->date('after_date');
            $t->timestamp('occurred_at');
            $t->index(['user_id', 'after_date']);
            $t->index(['user_id', 'before_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reschedule_events');
        Schema::dropIfExists('schedule_exceptions');
    }
};
