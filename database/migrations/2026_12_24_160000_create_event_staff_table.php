<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('managed_by_user_id')
                ->nullable()
                ->after('status')
                ->constrained('users')
                ->nullOnDelete();
        });

        Schema::create('event_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        $staffIds = DB::table('users')->where('role', 'staff')->pluck('id');
        $eventIds = DB::table('events')->where('status', 'published')->pluck('id');
        $now = now();

        foreach ($staffIds as $staffId) {
            foreach ($eventIds as $eventId) {
                DB::table('event_staff')->insert([
                    'event_id' => $eventId,
                    'user_id' => $staffId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_staff');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('managed_by_user_id');
        });
    }
};
