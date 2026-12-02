<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The structured health evaluation (version 2): a form built from the horse's intake, an advice computed from
 * the answers that the therapist can confirm, settings for when the owner sees it, and a log of reminders sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocol_evaluations', function (Blueprint $table) {
            // 1 = the earlier open questions; 2 = the structured health evaluation.
            $table->unsignedSmallInteger('schema_version')->default(1);
            $table->string('advice_computed', 16)->nullable();
            $table->json('advice_reasons')->nullable();
            $table->string('advice_final', 16)->nullable();
            $table->timestamp('advice_confirmed_at')->nullable();
            $table->uuid('advice_confirmed_by')->nullable();
            $table->boolean('acute_signal')->default(false);
        });

        Schema::create('protocol_evaluation_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            // On: the owner sees the advice straight after sending. Off: only after the therapist confirms it.
            $table->boolean('auto_advice')->default(true);
            // A complaint scoring this or higher (0-10) leads to "Vervolgtraject aanbevolen".
            $table->unsignedTinyInteger('severity_threshold')->default(4);
            // Off until renewing and paying works in the app.
            $table->boolean('discount_mails')->default(false);
            // The texts of the follow-up offer page; null keeps the defaults (HealthEvaluationOffer::DEFAULTS).
            $table->json('offer_content')->nullable();
            $table->timestamps();
        });

        Schema::create('protocol_evaluation_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('protocol_id')->constrained('protocols')->cascadeOnDelete();
            // links, rechts, voor, achter (required) or klacht (optional). One photo per slot; a new upload replaces it.
            $table->string('slot', 16);
            $table->string('path');
            $table->string('name');
            $table->string('mime', 100);
            $table->timestamps();
            $table->unique(['protocol_id', 'slot']);
        });
        DB::table('protocol_evaluation_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('protocol_evaluation_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('protocol_id')->constrained('protocols')->cascadeOnDelete();
            // open, reminder_5, reminder_6, reminder_7, discount_5, discount_6, discount_7
            $table->string('kind', 16);
            // "mail" or a hashed push destination.
            $table->string('destination', 80);
            $table->timestamp('sent_at');
            $table->unique(['protocol_id', 'kind', 'destination']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_evaluation_photos');
        Schema::dropIfExists('protocol_evaluation_deliveries');
        Schema::dropIfExists('protocol_evaluation_settings');
        Schema::table('protocol_evaluations', function (Blueprint $table) {
            $table->dropColumn(['schema_version', 'advice_computed', 'advice_reasons', 'advice_final', 'advice_confirmed_at', 'advice_confirmed_by', 'acute_signal']);
        });
    }
};
