<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocol_evaluations', function (Blueprint $table) {
            $table->timestamp('advice_published_at')->nullable();
        });

        $evaluations = DB::table('protocol_evaluations')->whereNotNull('submitted_at')->whereNotNull('advice_computed');
        (clone $evaluations)->whereNotNull('advice_confirmed_at')->update(['advice_published_at' => DB::raw('advice_confirmed_at')]);
        if (DB::table('protocol_evaluation_settings')->where('id', 1)->value('auto_advice') ?? true) {
            $evaluations->whereNull('advice_published_at')->update(['advice_published_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('protocol_evaluations', function (Blueprint $table) {
            $table->dropColumn('advice_published_at');
        });
    }
};
