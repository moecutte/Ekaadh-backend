<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE events MODIFY status ENUM('draft', 'pending_review', 'invite_only', 'published', 'completed', 'cancelled') NOT NULL DEFAULT 'draft'");
    }

    public function down(): void
    {
        DB::table('events')->where('status', 'invite_only')->update(['status' => 'draft']);
        DB::statement("ALTER TABLE events MODIFY status ENUM('draft', 'pending_review', 'published', 'completed', 'cancelled') NOT NULL DEFAULT 'draft'");
    }
};
