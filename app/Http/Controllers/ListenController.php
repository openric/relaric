<?php

// RelaRiC - listen to a description or a transcription (openric/relaric#62, copied from Heratio's ListenController,
// heratio#1853). script: the text the reader may hear, as numbered segments (JSON). audio: one segment, synthesised by
// the AI gateway voice for its language. Both rebuild the text on the server from the unit; no text is taken from the
// client. voices: the institution's language-to-voice mapping.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Ai\AiUnavailable;
use App\Ai\Listen;
use App\Audit\AuditLog;
use App\Description\IsoCodes;
use App\Exchange\ExportView;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\TtsVoice;
use App\Relations\EntityKinds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ListenController extends Controller
{
    private const LANGUAGE = 'regex:/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/';

    public function __construct(private Listen $listen) {}

    public function script(Request $request, RecordResource $record): JsonResponse
    {
        return $this->scriptFor($request, $record, $this->staffView($request, $record));
    }

    public function audio(Request $request, RecordResource $record): Response|JsonResponse
    {
        return $this->audioFor($request, $record, $this->staffView($request, $record));
    }

    public function publicScript(Request $request, string $id): JsonResponse
    {
        $catalogue = $request->attributes->get('catalogue');

        return $this->scriptFor($request, $catalogue->find('records', $id) ?? abort(404), $catalogue->view);
    }

    public function publicAudio(Request $request, string $id): Response|JsonResponse
    {
        $catalogue = $request->attributes->get('catalogue');

        return $this->audioFor($request, $catalogue->find('records', $id) ?? abort(404), $catalogue->view);
    }

    public function voices(Request $request): View
    {
        $institution = $request->user()->institution_id;
        $voices = TtsVoice::where('institution_id', $institution)->orderBy('language')->get();
        $languages = DB::table('description_values')->where('institution_id', $institution)->distinct()->pluck('language')->merge($voices->pluck('language'))
            ->unique()->sort()->mapWithKeys(fn ($code) => [$code => IsoCodes::name('language', $code)])->all();

        return view('listen.voices', ['voices' => $voices->keyBy('language'), 'languages' => $languages]);
    }

    public function saveVoices(Request $request): RedirectResponse
    {
        $data = $request->validate(['rows' => ['array', 'max:200'], 'rows.*.language' => ['nullable', 'string', 'max:16', self::LANGUAGE],
            'rows.*.voice' => ['nullable', 'string', 'max:191', 'regex:/^[A-Za-z0-9._:\/-]+$/'], 'rows.*.note' => ['nullable', 'string', 'max:255'], 'rows.*.active' => ['nullable', 'boolean']]);
        $institution = $request->user()->institution_id;
        AuditLog::actingAs($request->user(), function () use ($data, $institution) {
            foreach ($data['rows'] ?? [] as $row) {
                $language = trim((string) ($row['language'] ?? ''));
                if ($language === '') {
                    continue;
                }
                $voice = trim((string) ($row['voice'] ?? ''));
                $existing = TtsVoice::where(['institution_id' => $institution, 'language' => $language])->first();
                if ($voice === '') {
                    $existing?->delete();

                    continue;
                }
                ($existing ?? new TtsVoice(['institution_id' => $institution, 'language' => $language]))
                    ->fill(['voice' => $voice, 'note' => ($row['note'] ?? null) ?: null, 'active' => ! empty($row['active'])])->save();
            }
        });

        return redirect()->route('ai.voices')->with('status', __('Voices saved.'));
    }

    private function staffView(Request $request, RecordResource $record): ExportView
    {
        $user = $request->user();
        abort_unless($record->institution_id === $user->institution_id && $record->deleted_at === null, 404);
        abort_unless($user->may('read', 'description', $record) && EntityKinds::readable($user, $record), 404);

        return new ExportView($user, $user->may('view-draft', 'description', $record), null, $user->institution);
    }

    private function scriptFor(Request $request, RecordResource $record, ExportView $view): JsonResponse
    {
        abort_if($this->listen->refusal($record->institution_id) !== null, 404);
        $script = $this->listen->script($record, $view, ...$this->params($request));
        unset($script['voice']);
        $script['message'] = $this->message($script);

        return response()->json($script)->header('Cache-Control', 'private, no-store');
    }

    private function audioFor(Request $request, RecordResource $record, ExportView $view): Response|JsonResponse
    {
        abort_if($this->listen->refusal($record->institution_id) !== null, 404);
        $seg = (int) $request->validate(['seg' => ['required', 'integer', 'min:0', 'max:2000']])['seg'];
        $script = $this->listen->script($record, $view, ...$this->params($request));
        if (! $script['has_voice']) {
            return response()->json(['message' => $this->message($script)], 409);
        }
        $segment = $script['segments'][$seg] ?? abort(404);
        try {
            $audio = $this->listen->audio(Institution::findOrFail($record->institution_id), $segment['text'], $script['voice'],
                ['subject' => $record, 'field' => $script['part'].'@'.$script['language'].' (listen)', 'user' => $view->user]);
        } catch (AiUnavailable) {
            return response()->json(['message' => __('Speech is not available right now. Please try again later.')], 503);
        }

        return response($audio, 200, ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** [part, language, page] from the query, validated. */
    private function params(Request $request): array
    {
        $v = $request->validate(['part' => ['nullable', 'in:description,transcription'], 'language' => ['nullable', 'string', 'max:16', self::LANGUAGE],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        return [$v['part'] ?? 'description', $v['language'] ?? null, (int) ($v['page'] ?? 1)];
    }

    private function message(array $script): ?string
    {
        if ($script['segments'] === []) {
            return $script['part'] === 'transcription' ? __('This record has no transcription you can listen to.') : __('There is no text you can listen to in this language.');
        }

        return $script['has_voice'] ? null : __('No voice is set up for :language yet, so this text cannot be read aloud.', ['language' => $script['language_name']]);
    }
}
