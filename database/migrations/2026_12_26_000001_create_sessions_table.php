<?php

use Voyager\Database\Migrations\Migration;
use Voyager\Database\Schema\Blueprint;

return new class extends Migration
{
    /**
     * The comparisons the app remembers. 'opened_at' is in seconds. 'place' orders the list: the last
     * used session has the highest, whatever the clock said.
     */
    public function up(): void
    {
        app('db.schema')->create('sessions', function (Blueprint $table) {
            $table->id();
            $table->string('kind');
            $table->text('left_path');
            $table->text('right_path');
            $table->string('name')->nullable();
            $table->json('settings');
            $table->unsignedBigInteger('opened_at')->nullable();
            $table->unsignedBigInteger('place');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        app('db.schema')->dropIfExists('sessions');
    }
};
