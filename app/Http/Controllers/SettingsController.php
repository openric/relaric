<?php

// RelaRiC - institution settings: its name, the header text, the logo, the public catalogue's introduction and
// credits, and the jurisdiction packs it uses.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Changing them needs manage-institution, and every change is audited through
// the Institution model. A logo may be PNG, JPEG or WebP only: SVG can carry
// script. It is kept on the private disk and served by logo(), never as a
// static file, with its own media type.

namespace App\Http\Controllers;

use App\Audit\AuditLog;
use App\Models\Concept;
use App\Models\Institution;
use App\Support\Currency;
use App\Support\InterfaceLanguages;
use App\Support\Vocab;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.edit', ['institution' => $request->user()->institution]);
    }

    /** The languages the institution offers, in the order of the language menu, and those it could add. */
    public function languages(Request $request): View
    {
        $institution = $request->user()->institution;
        $offered = InterfaceLanguages::offered($institution);

        return view('settings.languages', ['institution' => $institution, 'offered' => $offered,
            'addable' => array_values(array_diff(InterfaceLanguages::available(), $offered)), 'complete' => InterfaceLanguages::complete()]);
    }

    /** Add, remove or move one language; English is always offered and always first. */
    public function updateLanguages(Request $request): RedirectResponse
    {
        $institution = $request->user()->institution;
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'remove', 'up', 'down'])],
            'language' => ['required', 'string', Rule::in(array_diff(InterfaceLanguages::available(), ['en']))],
        ]);
        $list = array_values(array_diff(InterfaceLanguages::offered($institution), ['en']));
        $at = array_search($data['language'], $list, true);
        if ($data['action'] === 'add' && $at === false) {
            $list[] = $data['language'];
        } elseif ($data['action'] === 'remove' && $at !== false) {
            array_splice($list, $at, 1);
        } elseif ($at !== false && ($swap = $data['action'] === 'up' ? $at - 1 : $at + 1) >= 0 && $swap < count($list)) {
            [$list[$at], $list[$swap]] = [$list[$swap], $list[$at]];
        }
        DB::transaction(fn () => AuditLog::actingAs($request->user(), fn () => $institution->update(['interface_languages' => ['en', ...$list]])));

        return redirect()->route('settings.languages')->with('status', __('The languages are saved.'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:500'],
            'header_title' => ['nullable', 'string', 'max:255'],
            'catalogue_heading' => ['nullable', 'string', 'max:255'],
            'catalogue_show_counts' => ['nullable', 'boolean'],
            'catalogue_introduction' => ['nullable', 'string', 'max:5000'],
            'catalogue_credits' => ['nullable', 'string', 'max:5000'],
            'brand_colour' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'footer_text' => ['nullable', 'string', 'max:2000'],
            'registration_open' => ['nullable', 'boolean'],
            'currency' => ['nullable', 'string', Rule::in(Currency::choices()->pluck('notation'))],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'mimetypes:image/png,image/jpeg,image/webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'remove_logo' => ['nullable', 'boolean'],
            'interface_languages' => ['nullable', 'array'],
            'interface_languages.*' => ['string', Rule::in(InterfaceLanguages::available())],
            'jurisdiction_packs' => ['nullable', 'array'],
            'jurisdiction_packs.*' => ['nullable', 'string', 'max:64'],
            'text_translations' => ['nullable', 'array'],
            'text_translations.*' => ['array:'.implode(',', Institution::TRANSLATED)],
            'text_translations.*.catalogue_heading' => ['nullable', 'string', 'max:255'],
            'text_translations.*.catalogue_introduction' => ['nullable', 'string', 'max:5000'],
            'text_translations.*.catalogue_credits' => ['nullable', 'string', 'max:5000'],
            'text_translations.*.footer_text' => ['nullable', 'string', 'max:2000'],
            'lens_limits' => ['nullable', 'array:nodes,edges,seconds'],
            'lens_limits.nodes' => ['nullable', 'integer', 'min:1', 'max:'.config('workspace.lenses.ceiling.nodes')],
            'lens_limits.edges' => ['nullable', 'integer', 'min:1', 'max:'.config('workspace.lenses.ceiling.edges')],
            'lens_limits.seconds' => ['nullable', 'integer', 'min:1', 'max:'.config('workspace.lenses.ceiling.seconds')],
        ]);
        $institution = $request->user()->institution;
        $disk = Storage::disk('local');
        $old = $institution->logo_path;
        $blank = fn (string $key) => trim((string) ($data[$key] ?? '')) === '' ? null : trim((string) $data[$key]);
        $changes = ['name' => $data['name'], 'header_title' => $blank('header_title'),
            'catalogue_heading' => $blank('catalogue_heading'), 'catalogue_introduction' => $blank('catalogue_introduction'), 'catalogue_credits' => $blank('catalogue_credits'),
            'brand_colour' => $blank('brand_colour') ? strtolower($blank('brand_colour')) : null, 'footer_text' => $blank('footer_text'),
            'catalogue_show_counts' => $request->has('catalogue_show_counts') ? $request->boolean('catalogue_show_counts') : $institution->catalogue_show_counts,
            'registration_open' => $request->boolean('registration_open'),
            'currency' => $request->has('currency') ? $blank('currency') : $institution->currency];
        // The languages have their own screen (settings.languages); the main form sends them no longer, so saving it keeps them.
        if ($request->has('interface_languages')) {
            $changes['interface_languages'] = array_values(array_unique(['en', ...($data['interface_languages'] ?? [])]));
        }
        // Field => language => text, for the offered languages only and without the empty ones; only where the form asked.
        if (array_key_exists('text_translations', $data)) {
            $translations = [];
            foreach (array_intersect_key($data['text_translations'] ?? [], array_flip(InterfaceLanguages::offered($institution))) as $tag => $fields) {
                foreach (array_intersect_key((array) $fields, array_flip(Institution::TRANSLATED)) as $field => $text) {
                    if (trim((string) $text) !== '') {
                        $translations[$field][$tag] = trim((string) $text);
                    }
                }
            }
            $changes['text_translations'] = $translations ?: null;
        }
        // Only where the form asked (the lenses module).
        if (array_key_exists('lens_limits', $data)) {
            $changes['lens_limits'] = array_map(intval(...), array_filter($data['lens_limits'] ?? [])) ?: null;
        }
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            // A new name each time, so no cache shows the old logo.
            $changes['logo_path'] = $disk->putFileAs('branding', $file, $institution->id.'-'.Str::random(12).'.'.$file->extension());
            $changes['logo_mime'] = $file->getMimeType();
        } elseif ($request->boolean('remove_logo')) {
            $changes['logo_path'] = null;
            $changes['logo_mime'] = null;
        }
        try {
            DB::transaction(fn () => AuditLog::actingAs($request->user(), function () use ($institution, $changes, $data) {
                $institution->update($changes);
                $this->choosePacks($institution, $data['jurisdiction_packs'] ?? []);
            }));
        } catch (\Throwable $e) {
            if (isset($changes['logo_path'])) {
                $disk->delete($changes['logo_path']);
            }
            throw $e;
        }
        // Remove the replaced file only once the change is stored.
        if ($old && array_key_exists('logo_path', $changes) && $old !== $changes['logo_path']) {
            $disk->delete($old);
        }

        return redirect()->route('settings.edit')->with('status', __('Settings saved.'));
    }

    /** Switch the jurisdiction packs on or off (roadmap phase 18); a pack switched off keeps what it holds. */
    private function choosePacks(Institution $institution, array $notations): void
    {
        $before = $institution->jurisdictionPacks->pluck('notation')->sort()->values()->all();
        $ids = Concept::choices(Vocab::BASE.'jurisdiction-pack/')->get()->whereIn('notation', $notations)->pluck('id')->all();
        $institution->jurisdictionPacks()->sync($ids);
        $after = $institution->load('jurisdictionPacks')->jurisdictionPacks->pluck('notation')->sort()->values()->all();
        if ($before !== $after) {
            AuditLog::record(Vocab::action('update'), $institution, ['jurisdiction_packs' => $before], ['jurisdiction_packs' => $after]);
        }
    }

    /** Public: the sign-in page shows the logo too. */
    public function logo(): Response
    {
        $institution = Institution::current();
        abort_unless($institution?->logo_path && Storage::disk('local')->exists($institution->logo_path), 404);

        return response(Storage::disk('local')->get($institution->logo_path), 200, [
            'Content-Type' => $institution->logo_mime,
            'Cache-Control' => 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
