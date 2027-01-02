<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Match invitation_designs.slug so studio design IDs fit.
        Schema::table('events', function (Blueprint $table) {
            $table->string('ticket_design', 140)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('events')->whereRaw('CHAR_LENGTH(ticket_design) > 40')->update(['ticket_design' => null]);

        Schema::table('events', function (Blueprint $table) {
            $table->string('ticket_design', 40)->nullable()->change();
        });
    }
};
