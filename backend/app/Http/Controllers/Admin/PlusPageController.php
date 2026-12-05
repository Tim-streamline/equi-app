<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlusPage;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Inertia\Inertia;

class PlusPageController extends Controller
{
    public function index()
    {
        return Inertia::render('PlusPage/Index', PlusPage::current()->payload());
    }

    public function update(Request $request)
    {
        if (is_string($request->input('content'))) {
            $request->merge(['content' => json_decode($request->input('content'), true)]);
        }
        $rules = ['protocol_price_cents' => ['sometimes', 'required', 'integer', 'min:1', 'max:10000000'], 'content' => ['required', 'array:'.implode(',', PlusPage::fields())],
            'hero' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'portrait' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_portrait' => ['boolean']];
        foreach (PlusPage::TEXT_FIELDS as $key) $rules['content.'.$key] = ['required', 'string', 'max:5000'];
        $rules['content.reviewsAreExamples'] = ['required', 'boolean'];
        // Leaving the video title empty hides the video on the EquiBoost FAQ page.
        $rules['content.memberFaqVideoTitle'] = ['present', 'nullable', 'string', 'max:500'];
        foreach (PlusPage::LIST_FIELDS as $key => $fields) {
            $rules['content.'.$key] = ['present', 'array', 'list', 'max:20'];
            $rules['content.'.$key.'.*'] = ['array:'.implode(',', $fields)];
            foreach ($fields as $field) $rules['content.'.$key.'.*.'.$field] = ['required', 'string', 'max:5000'];
        }
        $rules['content.benefits'] = ['present', 'array', 'list', 'max:20'];
        $rules['content.benefits.*'] = ['required', 'string', 'max:500'];
        $data = $request->validate($rules, [
            'hero.max' => 'De hero-foto is te groot. Kies een foto van maximaal 10 MB.',
            'hero.image' => 'Kies een geldige foto voor de hero.',
            'hero.mimes' => 'Kies een JPG-, PNG- of WebP-foto voor de hero.',
        ]);
        $created = []; $removed = [];
        try {
            foreach (['hero', 'portrait'] as $kind) {
                if ($request->hasFile($kind)) $created[$kind.'_path'] = $request->file($kind)->store('plus-page', 'local');
            }
            DB::transaction(function () use ($data, $created, &$removed) {
                // Serialize edits to the singleton row (written by its migration).
                $page = PlusPage::whereKey(PlusPage::PAGE_ID)->lockForUpdate()->firstOrFail();
                $before = $page->only(['content', 'hero_path', 'portrait_path', 'protocol_price_cents']);
                $page->content = $data['content'];
                if (isset($data['protocol_price_cents'])) $page->protocol_price_cents = $data['protocol_price_cents'];
                foreach (['hero_path', 'portrait_path'] as $field) {
                    if (isset($created[$field]) || ($field === 'portrait_path' && ($data['remove_portrait'] ?? false))) {
                        if ($page->$field) $removed[] = $page->$field;
                        $page->$field = $created[$field] ?? null;
                    }
                }
                $page->save();
                AuditLogger::updated($page, $before);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete(array_values($created));
            throw $error;
        }
        Storage::disk('local')->delete($removed);
        return back()->with('success', 'Protocolpagina bijgewerkt.');
    }
}
