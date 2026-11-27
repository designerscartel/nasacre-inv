<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add "Vice Chair" as a SACRE contact position. Each contact row in
     * sacre_contacts already carries its own name and email, so a Vice Chair
     * is stored as a contact with this position_id.
     */
    public function up(): void
    {
        $exists = DB::table('contact_positions')
            ->where('title', 'Vice Chair')
            ->whereNull('deleted_at')
            ->exists();

        if (! $exists) {
            DB::table('contact_positions')->insert([
                'title' => 'Vice Chair',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $positionIds = DB::table('contact_positions')
            ->where('title', 'Vice Chair')
            ->pluck('id');

        if (DB::table('sacre_contacts')->whereIn('position_id', $positionIds)->exists()) {
            throw new RuntimeException('Vice Chair contacts exist; reassign or remove them before rolling back.');
        }

        DB::table('contact_positions')->whereIn('id', $positionIds)->delete();
    }
};
