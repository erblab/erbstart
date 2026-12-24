<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('links', fn (Blueprint $table) => $table->text('help_text')->nullable()->after('help_url'));
    }

    public function down(): void
    {
        Schema::table('links', fn (Blueprint $table) => $table->dropColumn('help_text'));
    }
};
