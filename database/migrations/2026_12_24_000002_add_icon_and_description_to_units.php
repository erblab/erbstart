<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table) {
            // Both only for the page for choosing a unit. Empty: the button has just the name, as before.
            $table->string('icon', 64)->nullable();
            $table->string('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('units', fn (Blueprint $table) => $table->dropColumn(['icon', 'description']));
    }
};
