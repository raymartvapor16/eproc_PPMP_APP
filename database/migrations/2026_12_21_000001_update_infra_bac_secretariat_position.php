<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $position = 'Administrative Officer IV, PMO / Head, BAC Secretariat for Infrastructure Projects';

        foreach (['bac_secretariat_infra', 'app_reviewed_by_infra'] as $type) {
            DB::table('ppmp_signatories')
                ->where('signatory_type', $type)
                ->update([
                    'position' => $position,
                    'updated_at' => $now,
                ]);
        }

        DB::table('ppmp_signatories')
            ->where('signatory_type', 'app_prepared_by_infra')
            ->update([
                'position' => 'Administrative Aide VI',
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Non-destructive
    }
};
