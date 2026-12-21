<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $infraSignatories = [
            [
                'signatory_type' => 'bac_secretariat_infra',
                'name' => 'Engr. Shiela Mae A. Zapanta, MPA',
                'position' => 'Administrative Officer IV, PMO / Head, BAC Secretariat for Infrastructure Projects',
                'is_active' => true,
            ],
            [
                'signatory_type' => 'app_reviewed_by_infra',
                'name' => 'Engr. Shiela Mae A. Zapanta, MPA',
                'position' => 'Administrative Officer IV, PMO / Head, BAC Secretariat for Infrastructure Projects',
                'is_active' => true,
            ],
            [
                'signatory_type' => 'app_prepared_by_infra',
                'name' => 'Katleen Kay C. Manalang',
                'position' => 'Administartive Aide VI',
                'is_active' => true,
            ],
        ];

        foreach ($infraSignatories as $sig) {
            $existing = DB::table('ppmp_signatories')
                ->where('signatory_type', $sig['signatory_type'])
                ->first();

            if ($existing) {
                DB::table('ppmp_signatories')
                    ->where('id', $existing->id)
                    ->update([
                        'name' => $sig['name'],
                        'position' => $sig['position'],
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('ppmp_signatories')->insert([
                    'signatory_type' => $sig['signatory_type'],
                    'name' => $sig['name'],
                    'position' => $sig['position'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('ppmp_signatories')
            ->whereIn('signatory_type', [
                'bac_secretariat_infra',
                'app_reviewed_by_infra',
                'app_prepared_by_infra',
            ])
            ->delete();
    }
};
