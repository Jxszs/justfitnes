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
        Schema::table('users', function (Blueprint $table) {
            $table->ulid('coaching_code')->nullable()->unique();
        });
        DB::table('users')->whereNull('coaching_code')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['coaching_code' => (string) Str::ulid()]);
            }
        });

        Schema::create('coaching_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coach_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('athlete_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('invite_email')->nullable();
            $table->string('status', 16)->default('pending');
            $table->boolean('view_calendar')->default(false);
            $table->boolean('view_history')->default(false);
            $table->boolean('propose_plans')->default(false);
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['coach_id', 'status', 'invite_email']);
            $table->index(['athlete_id', 'status']);
            $table->index(['invite_email', 'status']);
        });

        Schema::create('coaching_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coaching_link_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('title');
            $table->text('note')->nullable();
            $table->json('payload');
            $table->string('status', 16)->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['coaching_link_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coaching_proposals');
        Schema::dropIfExists('coaching_links');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['coaching_code']);
            $table->dropColumn('coaching_code');
        });
    }
};
