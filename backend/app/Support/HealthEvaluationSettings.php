<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The single row of health evaluation settings, managed in the admin. */
class HealthEvaluationSettings
{
    public function get(): object
    {
        return DB::table('protocol_evaluation_settings')->where('id', 1)->first()
            ?? (object) ['auto_advice' => true, 'severity_threshold' => 4, 'discount_mails' => false];
    }

    public function update(array $data): void
    {
        DB::table('protocol_evaluation_settings')->updateOrInsert(['id' => 1], $data + ['updated_at' => now()]);
    }
}
