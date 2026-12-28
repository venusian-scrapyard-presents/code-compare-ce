<?php

use Voyager\Database\Migrations\Migration;
use Voyager\Database\Schema\Blueprint;

return new class extends Migration
{
    /**
     * What the app remembers outside its sessions, by key, as JSON.
     */
    public function up(): void
    {
        app('db.schema')->create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        app('db.schema')->dropIfExists('app_settings');
    }
};
