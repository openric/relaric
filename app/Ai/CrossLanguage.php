<?php

// RelaRiC - Africa first: search across languages and read in your own (openric/relaric#61, after Heratio's
// CrossLanguageSearchService and ShieldedTranslator, heratio#1852). A query is translated through the AI gateway into the
// languages the institution's descriptions are mostly written in and searched in every form; a description's main
// fields are machine-translated on request into the reader's language, labelled as such and never stored. Names and
// quoted titles are never sent for translation (NameShield). A pair the gateway does not translate is said plainly:
// nothing falls back to English unasked. Reviewed translations go through the existing review queue (Translate).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Description\IsoCodes;
use App\Exchange\ExportView;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CrossLanguage
{
    /** How many description languages a query is translated into (Heratio's MAX_TARGETS). */
    public const MAX_TARGETS = 3;

    /** The fields Read in your language translates: Translate's own default elements. */
    public const READ_ELEMENTS = Translate::DEFAULT_ELEMENTS;

    public function __construct(private Gateway $gateway, private NameShield $shield) {}

    public static function base(string $language): string
    {
        return strtolower(explode('-', str_replace('_', '-', $language))[0]);
    }

    /** Why the gateway cannot translate from one language to the other, or null. */
    public function pairProblem(string $source, string $target): ?string
    {
        $languages = (array) config('workspace.ai.translation_targets');
        foreach ([$source, $target] as $language) {
            if (! in_array(self::base($language), $languages, true)) {
                return __('Translation from :from to :to is not available: the AI gateway does not translate :language.', ['from' => IsoCodes::name('language', self::base($source)),
                    'to' => IsoCodes::name('language', self::base($target)), 'language' => IsoCodes::name('language', self::base($language))]);
            }
        }

        return null;
    }

    /**
     * Translate text with its names kept as written.
     *
     * @param  list<string>  $names
     * @return array{ok: bool, text: ?string, reason: ?string, protected: int, lost: int}
     */
    public function translate(Institution $institution, ?User $user, string $text, string $source, string $target, array $names, array $trace = []): array
    {
        [$source, $target] = [self::base($source), self::base($target)];
        if ($source === $target || trim($text) === '') {
            return ['ok' => true, 'text' => $text, 'reason' => null, 'protected' => 0, 'lost' => 0];
        }
        if ($problem = $this->pairProblem($source, $target)) {
            return ['ok' => false, 'text' => null, 'reason' => $problem, 'protected' => 0, 'lost' => 0];
        }
        [$masked, $map] = $this->shield->shield($text, $names);
        // Nothing left to translate once the names are set aside: keep it as written.
        if (trim((string) preg_replace('/\[\[\d+\]\]|[\s\p{P}]/u', '', $masked)) === '') {
            return ['ok' => true, 'text' => $text, 'reason' => null, 'protected' => count($map), 'lost' => 0];
        }
        try {
            $call = $this->gateway->call($institution, 'translate', 'translate', ['text' => $masked, 'source' => $source, 'target' => $target],
                $trace + ['user' => $user, 'input' => $masked],
                fn (array $answer) => ['output' => (string) ($answer['translated'] ?? $answer['translatedText'] ?? $answer['translation'] ?? ''), 'model' => (string) ($answer['model'] ?? 'nllb-200')]);
        } catch (AiUnavailable $e) {
            return ['ok' => false, 'text' => null, 'reason' => $e->getMessage(), 'protected' => count($map), 'lost' => 0];
        }
        $out = trim((string) $call['read']['output']);
        if ($out === '') {
            return ['ok' => false, 'text' => null, 'protected' => count($map), 'lost' => 0, 'reason' => __('The translation service returned no text for :from to :to.', [
                'from' => IsoCodes::name('language', $source), 'to' => IsoCodes::name('language', $target)])];
        }
        [$restored, $lost] = $this->shield->restore($out, $map);

        return ['ok' => true, 'text' => $restored, 'reason' => null, 'protected' => count($map), 'lost' => $lost];
    }

    /** @return list<string> the languages the institution's descriptions are most written in, most first */
    public function descriptionLanguages(string $institutionId): array
    {
        return collect(self::unitsByLanguage($institutionId))->keys()
            ->map(fn ($l) => self::base((string) $l))->reject(fn ($l) => $l === 'und' || $l === 'zxx')->unique()->values()->all();
    }

    /** @return array<string, int> how many units of description (not deleted) have text in each language, a title or a value, most first */
    public static function unitsByLanguage(string $institutionId): array
    {
        $records = (new RecordResource)->getTable();
        $texts = DB::table('description_values')->where(['institution_id' => $institutionId, 'subject_table' => $records])->select('language', 'subject_id')
            ->union(DB::table('names')->where(['institution_id' => $institutionId, 'subject_table' => $records])->select('language', 'subject_id'));

        return DB::query()->fromSub($texts, 't')->join("$records as r", fn ($j) => $j->on('r.id', '=', 't.subject_id')->whereNull('r.deleted_at'))->whereNotNull('t.language')
            ->select('t.language', DB::raw('count(distinct t.subject_id) AS n'))->groupBy('t.language')->orderByDesc('n')->orderBy('t.language')
            ->pluck('n', 'language')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The query in the institution's description languages other than the query's own, each by the gateway.
     *
     * @return array{language: string, translations: array<string, string>, problems: array<string, string>, names: list<string>}
     */
    public function expandQuery(Institution $institution, ?User $user, string $query, string $queryLanguage): array
    {
        $language = self::base($queryLanguage);
        $names = $this->shield->namesInQuery($institution->id, $query);
        $translations = $problems = [];
        foreach (array_slice(array_values(array_diff($this->descriptionLanguages($institution->id), [$language])), 0, self::MAX_TARGETS) as $target) {
            $r = $this->translate($institution, $user, $query, $language, $target, $names, ['field' => 'search-query@'.$target]);
            if (! $r['ok']) {
                $problems[$target] = (string) $r['reason'];
            } elseif (mb_strtolower(trim((string) $r['text'])) !== mb_strtolower(trim($query))) {
                $translations[$target] = trim((string) $r['text']);
            }
        }

        return ['language' => $language, 'translations' => $translations, 'problems' => $problems, 'names' => $names];
    }

    /**
     * For a search page: the query's translations where the reader asked for other languages, the module is on and the
     * gateway answers; what could not be done is in problems, so the page says so. Kept a day, so paging costs no calls.
     *
     * @return array{language: string, translations: array<string, string>, problems: array<string, string>, names: list<string>}|null
     */
    public function forSearch(Request $request, Institution $institution, ?User $user, string $query): ?array
    {
        if ($query === '' || ! $request->boolean('other_languages') || ! Modules::on('cross-language')) {
            return null;
        }
        $language = self::base((string) ($request->query('query_language') ?: app()->getLocale()));
        if (! preg_match('/^[a-z]{2,3}$/', $language)) {
            $language = self::base(app()->getLocale());
        }
        if ($reason = $this->gateway->refusal($institution->id, 'translate')) {
            return ['language' => $language, 'translations' => [], 'problems' => ['*' => $reason], 'names' => []];
        }

        return Cache::remember('cross-language:'.$institution->id.':'.$language.':'.hash('sha256', mb_strtolower($query)), now()->addDay(),
            fn () => $this->expandQuery($institution, $user, $query, $language));
    }

    /**
     * Read in your language: the record's main fields, as the view may read them (what is withheld or redacted from the
     * reader is never sent), machine-translated into the language and not stored.
     *
     * @return array{source: ?string, target: string, fields: list<array{element: string, text: ?string, reason: ?string, lost: int}>, problem: ?string}
     */
    public function readIn(RecordResource $record, ExportView $view, string $target): array
    {
        $target = self::base($target);
        $texts = [];
        $source = null;
        foreach (self::READ_ELEMENTS as $element) {
            $values = $view->values($record, $element);
            $source ??= $values->first()?->language;
            if ($source !== null && ($value = $values->firstWhere('language', $source)) && trim((string) $value->value) !== '') {
                $texts[$element] = $view->said($record, $element, (string) $value->value);
            }
        }
        if ($source === null || $texts === []) {
            return ['source' => $source, 'target' => $target, 'fields' => [], 'problem' => __('This description has no text to translate.')];
        }
        if (self::base($source) === $target) {
            return ['source' => $source, 'target' => $target, 'fields' => [], 'problem' => __('This description is already written in :language.', ['language' => IsoCodes::name('language', $target)])];
        }
        if ($problem = $this->pairProblem($source, $target)) {
            return ['source' => $source, 'target' => $target, 'fields' => [], 'problem' => $problem];
        }
        $institution = Institution::findOrFail($record->institution_id);
        $names = $this->shield->namesForRecord($record);
        $fields = [];
        foreach ($texts as $element => $text) {
            $r = $this->translate($institution, $view->user, $text, $source, $target, $names, ['subject' => $record, 'field' => $element.'@'.$target.' (read in)']);
            $fields[] = ['element' => $element, 'text' => $r['text'], 'reason' => $r['reason'], 'lost' => $r['lost']];
        }

        return ['source' => $source, 'target' => $target, 'fields' => $fields, 'problem' => null];
    }
}
