<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The RE Hubs import created "Yorkshire & Humber" next to the original
     * "Yorkshire and Humber" region the SACREs use. Move the RE Hub links onto
     * the original and retire the duplicate, then retire the unused "Test"
     * region. SACRE records are not changed.
     */
    public function up(): void
    {
        $keep = $this->region('Yorkshire and Humber');
        $duplicate = $this->region('Yorkshire & Humber');

        if ($keep && $duplicate) {
            DB::transaction(function () use ($keep, $duplicate) {
                $placeIds = DB::table('place_of_interest_region')
                    ->where('region_id', $duplicate)
                    ->pluck('place_of_interest_id');

                foreach ($placeIds as $placeId) {
                    $alreadyLinked = DB::table('place_of_interest_region')
                        ->where('region_id', $keep)
                        ->where('place_of_interest_id', $placeId)
                        ->exists();

                    if (! $alreadyLinked) {
                        DB::table('place_of_interest_region')->insert([
                            'region_id' => $keep,
                            'place_of_interest_id' => $placeId,
                        ]);
                    }
                }

                DB::table('place_of_interest_region')->where('region_id', $duplicate)->delete();
                DB::table('sacres')->where('region_id', $duplicate)->update(['region_id' => $keep]);
                DB::table('regions')->where('id', $duplicate)->update(['deleted_at' => now()]);
            });
        }

        $test = $this->region('Test');
        if ($test
            && ! DB::table('sacres')->where('region_id', $test)->exists()
            && ! DB::table('place_of_interest_region')->where('region_id', $test)->exists()) {
            DB::table('regions')->where('id', $test)->update(['deleted_at' => now()]);
        }
    }

    public function down(): void
    {
        // Merged links cannot be told apart afterwards, so this is not reversed.
    }

    private function region(string $title): ?int
    {
        return DB::table('regions')->where('title', $title)->whereNull('deleted_at')->value('id');
    }
};
