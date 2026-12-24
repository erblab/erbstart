<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Contents that are either shared by every unit or belong to certain units. */
    private const UNIT_CONTENT = ['links' => 'link_unit', 'badges' => 'badge_unit', 'quick_links' => 'quick_link_unit', 'footer_links' => 'footer_link_unit', 'messages' => 'message_unit'];

    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name', 32)->nullable();
            $table->string('slug', 32)->unique();
            $table->boolean('download_enabled')->default(true);
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('unit_networks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained();
            $table->string('cidr', 49)->unique();
            $table->timestamps();
        });

        Schema::create('user_unit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->unique(['user_id', 'unit_id']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('icon', 64)->nullable();
            $table->unsignedTinyInteger('column')->default(1);
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('url', 2048)->nullable();
            $table->string('help_url', 2048)->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_highlighted')->default(false);
            $table->boolean('is_shared')->default(false);
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('link_id')->constrained();
            $table->string('label');
            $table->string('url', 2048)->nullable();
            $table->string('hint')->nullable();
            $table->boolean('is_shared')->default(false);
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['quick_links', 'footer_links'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('label');
                $table->string('url', 2048);
                $table->string('icon', 64)->nullable();
                $table->boolean('is_shared')->default(false);
                $table->unsignedInteger('sort_order');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('severity', 16)->default('info');
            // Plain days without a time zone: from the start of the first day to the end of the last one, local time.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_shared')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (self::UNIT_CONTENT as $content => $name) {
            Schema::create($name, function (Blueprint $table) use ($content, $name) {
                $table->id();
                $table->foreignId($owner = str($name)->beforeLast('_unit')->append('_id')->value())->constrained($content);
                $table->foreignId('unit_id')->constrained();

                if ($content === 'links') {
                    $table->string('url', 2048)->nullable();
                    $table->text('note')->nullable();
                }

                $table->unique([$owner, 'unit_id']);
            });
        }

        // Always exactly one row.
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7);
            $table->unsignedTinyInteger('columns');
            $table->string('locale', 16)->nullable();
            $table->string('color_scheme', 16);
            $table->timestamps();
        });

        DB::table('settings')->insert(['title' => 'erbstart', 'primary_color' => '#0e7490', 'columns' => 3, 'color_scheme' => 'system', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        foreach ([...array_values(self::UNIT_CONTENT), 'settings', 'messages', 'footer_links', 'quick_links', 'badges', 'links', 'categories', 'user_unit', 'unit_networks', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
