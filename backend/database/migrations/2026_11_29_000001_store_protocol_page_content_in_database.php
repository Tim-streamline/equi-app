<?php

use App\Models\PlusPage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The protocol page ("protocol kopen", the EquiBoost FAQ) lives only in the database from here on.
 *
 * Before this, the app filled every key the saved page lacked from resources/plus/content.json on each request,
 * so a text could come from either place. This writes the page once in full: an existing page keeps every text
 * it has and gets the ones it lacked (keys no field uses any more are dropped), a new database gets the starting texts. The admin is then the only place
 * to change them. The JSON file is this migration's snapshot; changing it later changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $initial = json_decode(file_get_contents(__DIR__.'/support/protocol-page-content-2026-11-29.json'), true, flags: JSON_THROW_ON_ERROR);
        $page = DB::table('plus_pages')->where('id', PlusPage::PAGE_ID)->first();
        if ($page) {
            // Keys the code no longer knows are dropped: the admin form refuses them when it saves the page back.
            $saved = json_decode($page->content, true, flags: JSON_THROW_ON_ERROR) ?? [];
            $content = array_replace($initial, array_intersect_key($saved, $initial));
            DB::table('plus_pages')->where('id', PlusPage::PAGE_ID)->update(['content' => json_encode($content, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        } else {
            DB::table('plus_pages')->insert(['id' => PlusPage::PAGE_ID, 'content' => json_encode($initial, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** The texts stay: they are the editor's, and the old code reads a full page just as well. */
    public function down(): void {}
};
