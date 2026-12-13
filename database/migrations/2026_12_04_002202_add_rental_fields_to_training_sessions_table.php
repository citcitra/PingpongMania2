<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddRentalFieldsToTrainingSessionsTable extends Migration
{
    public function up()
    {
        Schema::table('training_sessions', function (Blueprint $table) {
            $table->unsignedTinyInteger('rental_duration_minutes')
                ->nullable()
                ->after('interval_seconds');

            $table->timestamp('rental_expires_at')
                ->nullable()
                ->after('started_at');

            $table->string('machine_status', 16)
                ->default('stopped')
                ->after('status');
        });

        // Menyesuaikan sesi aktif yang mungkin sudah ada.
        DB::table('training_sessions')
            ->where('status', 'running')
            ->update(['machine_status' => 'running']);
    }

    public function down()
    {
        Schema::table('training_sessions', function (Blueprint $table) {
            $table->dropColumn([
                'rental_duration_minutes',
                'rental_expires_at',
                'machine_status',
            ]);
        });
    }
}
