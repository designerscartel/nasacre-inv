<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep the RE Hubs spreadsheet's "DO NOT LIST" value (add, PAUSE, DNL)
     * so admins can see why an imported entry is still a draft.
     */
    public function up(): void
    {
        Schema::table('places_of_interest', function (Blueprint $table) {
            $table->string('spreadsheet_status')->nullable()->after('do_not_list');
        });
    }

    public function down(): void
    {
        Schema::table('places_of_interest', function (Blueprint $table) {
            $table->dropColumn('spreadsheet_status');
        });
    }
};
