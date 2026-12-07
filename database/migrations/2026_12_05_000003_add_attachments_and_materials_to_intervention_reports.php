<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Materials used (free text, printed on the report) and attachments (photos, delivery slips: paths of
        // files on the private disk, folder intervention-reports, validated by the model).
        Schema::table('intervention_reports', function (Blueprint $table) {
            $table->text('materials')->nullable()->after('work_done');
            $table->json('attachments')->nullable()->after('recommendations');
        });
    }

    public function down(): void
    {
        Schema::table('intervention_reports', function (Blueprint $table) {
            $table->dropColumn(['materials', 'attachments']);
        });
    }
};
