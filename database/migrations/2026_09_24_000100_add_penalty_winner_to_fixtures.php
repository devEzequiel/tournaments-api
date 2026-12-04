<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $table->unsignedBigInteger('penalty_winner_team_id')->nullable()->after('decided_by_penalty');
            $table->foreign('penalty_winner_team_id')->references('id')->on('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $table->dropForeign(['penalty_winner_team_id']);
            $table->dropColumn('penalty_winner_team_id');
        });
    }
};
