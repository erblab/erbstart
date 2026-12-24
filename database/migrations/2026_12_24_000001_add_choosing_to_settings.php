<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            // What there is already goes on as before: visitors of an unknown network choose, every page opens from anywhere.
            $table->boolean('chooser_enabled')->default(true);
            // Empty: the words of the program, in the language of the page.
            $table->string('chooser_title')->nullable();
            $table->text('chooser_text')->nullable();
            $table->string('no_unit_title')->nullable();
            $table->text('no_unit_text')->nullable();
            $table->boolean('own_network_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn(['chooser_enabled', 'chooser_title', 'chooser_text', 'no_unit_title', 'no_unit_text', 'own_network_only']));
    }
};
