<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->unsignedBigInteger('best_player')->nullable()->change();
            $table->unsignedBigInteger('golden_boot')->nullable()->change();
            $table->unsignedBigInteger('playmaker')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->unsignedBigInteger('best_player')->nullable(false)->change();
            $table->unsignedBigInteger('golden_boot')->nullable(false)->change();
            $table->unsignedBigInteger('playmaker')->nullable(false)->change();
        });
    }
};
