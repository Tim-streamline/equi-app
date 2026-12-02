<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The single row of health evaluation settings, managed in the admin. */
class HealthEvaluationSettings
{
    public function get(bool $lock = false): object
    {
        $settings = DB::table('protocol_evaluation_settings')->where('id', 1);
        return ($lock ? $settings->lockForUpdate() : $settings)->first()
            ?? (object) ['auto_advice' => true, 'severity_threshold' => 4, 'discount_mails' => false];
    }

    public function update(array $data): void
    {
        DB::transaction(function () use ($data) {
            DB::table('protocol_evaluation_settings')->updateOrInsert(['id' => 1], $data + ['updated_at' => now()]);
            // Share the settings row lock with submissions so a waiting advice can't miss this release.
            if ($data['auto_advice'] ?? false) {
                DB::table('protocol_evaluations')->whereNotNull('submitted_at')->whereNotNull('advice_computed')
                    ->whereNull('advice_published_at')->update(['advice_published_at' => now()]);
            }
        });
    }
}
