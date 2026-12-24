<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            // Empty: the colour of the program itself, or one reckoned from the others; see App\StartPage\Theme.
            $table->string('primary_color', 7)->nullable()->change();
            $table->string('header_color', 7)->nullable()->after('primary_color');
            $table->string('accent_color', 7)->nullable()->after('header_color');
            $table->string('page_color', 7)->nullable()->after('accent_color');
            $table->boolean('header_gradient')->default(false)->after('page_color');
            $table->string('font', 16)->default('barlow')->after('header_gradient');
            // The picture itself, as a data address: so the database is the only file that holds anything.
            $table->text('logo')->nullable()->after('title');
            $table->dropColumn('logo_path');
        });
    }

    public function down(): void
    {
        DB::table('settings')->whereNull('primary_color')->update(['primary_color' => '#0e7490']);

        Schema::table('settings', function (Blueprint $table) {
            $table->string('primary_color', 7)->nullable(false)->change();
            $table->string('logo_path')->nullable();
            $table->dropColumn(['header_color', 'accent_color', 'page_color', 'header_gradient', 'font', 'logo']);
        });
    }
};
