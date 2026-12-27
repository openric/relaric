<?php

// RelaRiC - reparative description guideline packs (roadmap 2, #72): imported and exported in the MicroPasts
// guideline format (JSON, or its CSV table), which Heratio's packs share, so a pack moves between RelaRiC, Heratio and
// the MicroPasts Cultural Sensitivity Auditor unchanged. Validation follows that tool's (src/guidelines/schema.js,
// MIT): a rule needs a term or a pattern, a regular expression must compile, a repeated id is renamed, an unknown
// severity is medium and an unknown category gets a label of its own. The MicroPasts starter pack (MIT, 31 English
// terms) is bundled; packs are meant to be written with source communities, and an institution adds its own.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Reparative;

use App\Audit\AuditLog;
use App\Models\Concept;
use App\Models\GuidelinePack;
use App\Models\User;
use App\Support\Vocab;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GuidelinePacks
{
    public const SEVERITIES = Vocab::BASE.'guideline-severity/';

    public const DEFAULT_CATEGORIES = ['colonial-framing' => 'Colonial framing', 'outdated-ethnonym' => 'Outdated ethnonym', 'ableist-language' => 'Ableist language',
        'missing-agency' => 'Missing agency', 'harmful-stereotype' => 'Harmful stereotype', 'gendered-language' => 'Gendered language', 'custom' => 'Institutional guideline'];

    public const STARTER = 'guidelines/micropasts-starter.json';

    private const CSV_COLUMNS = ['id', 'term', 'pattern', 'isRegex', 'category', 'severity', 'explanation', 'alternatives', 'citation', 'exemptInQuotes'];

    /** Import a pack from a MicroPasts JSON object (or array of rules) or its CSV table. */
    public function import(string $content, string $format, User $actor): GuidelinePack
    {
        $data = $format === 'csv' ? $this->fromCsv($content) : json_decode($content, true);
        if (! is_array($data)) {
            throw new InvalidArgumentException(__('The file is not a guideline pack in the MicroPasts format.'));
        }
        $pack = $this->normalise(array_is_list($data) ? ['name' => 'Custom Guidelines', 'rules' => $data] : $data);
        if (GuidelinePack::where(['institution_id' => $actor->institution_id, 'name' => $pack['name'], 'version' => $pack['version']])->exists()) {
            throw new InvalidArgumentException(__('The institution already has this pack at this version.'));
        }
        $severities = Concept::where('iri', 'like', self::SEVERITIES.'%')->pluck('id', 'notation');

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($pack, $actor, $severities) {
            $model = GuidelinePack::create(['institution_id' => $actor->institution_id, 'name' => $pack['name'], 'version' => $pack['version'],
                'description' => $pack['description'] ?: null, 'licence' => $pack['license'] ?: null, 'categories' => $pack['categories'], 'imported_by_id' => $actor->id]);
            foreach ($pack['rules'] as $i => $rule) {
                $model->rules()->create(['rule_key' => $rule['id'], 'term' => $rule['term'], 'pattern' => $rule['pattern'], 'is_regex' => $rule['isRegex'],
                    'case_sensitive' => $rule['caseSensitive'], 'category' => $rule['category'], 'severity_id' => $severities[$rule['severity']],
                    'explanation' => $rule['explanation'] ?: null, 'alternatives' => $rule['alternatives'], 'citation' => $rule['citation'] ?: null,
                    'exempt_in_quotes' => $rule['exemptInQuotes'], 'exempt_contexts' => $rule['exemptContexts'], 'position' => $i]);
            }

            return $model;
        }));
    }

    public function importStarter(User $actor): GuidelinePack
    {
        return $this->import(file_get_contents(resource_path(self::STARTER)), 'json', $actor);
    }

    /** The pack in the MicroPasts JSON format. */
    public function toArray(GuidelinePack $pack): array
    {
        $pack->loadMissing('rules.severity');

        return ['name' => $pack->name, 'version' => $pack->version, 'description' => (string) $pack->description, 'license' => (string) $pack->licence,
            'categories' => $pack->categories, 'rules' => $pack->rules->map(fn ($r) => ['id' => $r->rule_key, 'term' => $r->term, 'pattern' => $r->pattern,
                'isRegex' => $r->is_regex, 'caseSensitive' => $r->case_sensitive, 'category' => $r->category, 'severity' => $r->severity->notation,
                'explanation' => (string) $r->explanation, 'alternatives' => $r->alternatives, 'citation' => (string) $r->citation,
                'exemptInQuotes' => $r->exempt_in_quotes, 'exemptContexts' => $r->exempt_contexts])->all()];
    }

    /** The pack as the MicroPasts CSV table (the tool's serializeGuidelinesCsv columns). */
    public function toCsv(GuidelinePack $pack): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::CSV_COLUMNS, escape: '');
        foreach ($this->toArray($pack)['rules'] as $r) {
            fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, [$r['id'], $r['term'], $r['pattern'], $r['isRegex'] ? 'true' : 'false',
                $r['category'], $r['severity'], $r['explanation'], implode('; ', $r['alternatives']), $r['citation'], $r['exemptInQuotes'] ? 'true' : 'false']), escape: '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private function fromCsv(string $content): array
    {
        $rows = array_values(array_filter(array_map(fn ($line) => str_getcsv($line, escape: ''), preg_split('/\r\n|\n|\r/', trim($content))), fn ($r) => array_filter($r, fn ($c) => trim((string) $c) !== '')));
        if (count($rows) < 2) {
            throw new InvalidArgumentException(__('A CSV guideline file needs a header row and at least one rule.'));
        }
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $rules = [];
        foreach (array_slice($rows, 1) as $i => $row) {
            $o = array_combine($headers, array_pad(array_map(fn ($c) => trim((string) $c), $row), count($headers), ''));
            $rules[] = ['id' => ($o['id'] ?? '') ?: 'csv-rule-'.($i + 1), 'term' => ($o['term'] ?? '') ?: ($o['pattern'] ?? ''), 'pattern' => ($o['pattern'] ?? '') ?: ($o['term'] ?? ''),
                'isRegex' => in_array('true', [$o['isregex'] ?? '', $o['is_regex'] ?? '', $o['regex'] ?? ''], true),
                'caseSensitive' => in_array('true', [$o['casesensitive'] ?? '', $o['case_sensitive'] ?? ''], true),
                'category' => ($o['category'] ?? '') ?: 'custom', 'severity' => ($o['severity'] ?? '') ?: 'medium', 'explanation' => $o['explanation'] ?? '',
                'alternatives' => ($o['alternatives'] ?? '') === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/[;|]/', $o['alternatives'])))),
                'citation' => $o['citation'] ?? '', 'exemptInQuotes' => ($o['exemptinquotes'] ?? '') !== 'false' && ($o['exempt_in_quotes'] ?? '') !== 'false'];
        }

        return ['name' => 'Imported CSV Guidelines', 'version' => '1.0.0', 'rules' => $rules];
    }

    /** As the MicroPasts tool validates a pack; refuses the whole pack on any error, so nothing half-imports. */
    private function normalise(array $raw): array
    {
        if (! is_array($raw['rules'] ?? null) || $raw['rules'] === []) {
            throw new InvalidArgumentException(__('A guideline pack needs a list of rules.'));
        }
        $categories = [...self::DEFAULT_CATEGORIES, ...(is_array($raw['categories'] ?? null) ? array_map('strval', $raw['categories']) : [])];
        $errors = [];
        $seen = [];
        $rules = [];
        foreach ($raw['rules'] as $i => $rule) {
            $label = __('Rule :n', ['n' => $i + 1]);
            $term = is_array($rule) && is_string($rule['term'] ?? null) ? trim($rule['term']) : '';
            $pattern = is_array($rule) && is_string($rule['pattern'] ?? null) ? trim($rule['pattern']) : '';
            if ($term === '' && $pattern === '') {
                $errors[] = $label.': '.__('needs a term or a pattern.');

                continue;
            }
            $r = ['id' => is_string($rule['id'] ?? null) && trim($rule['id']) !== '' ? trim($rule['id']) : 'rule-'.($i + 1), 'term' => $term ?: $pattern, 'pattern' => $pattern ?: $term,
                'isRegex' => (bool) ($rule['isRegex'] ?? false), 'caseSensitive' => (bool) ($rule['caseSensitive'] ?? false),
                'category' => is_string($rule['category'] ?? null) && trim($rule['category']) !== '' ? trim($rule['category']) : 'custom',
                'severity' => in_array(strtolower(trim((string) ($rule['severity'] ?? ''))), ['high', 'medium', 'low'], true) ? strtolower(trim($rule['severity'])) : 'medium',
                'explanation' => is_string($rule['explanation'] ?? null) ? trim($rule['explanation']) : '',
                'alternatives' => is_array($rule['alternatives'] ?? null) ? array_values(array_filter(array_map(fn ($a) => trim((string) $a), $rule['alternatives']), 'strlen'))
                    : (is_string($rule['alternatives'] ?? null) ? array_values(array_filter(array_map('trim', preg_split('/[;|]/', $rule['alternatives'])), 'strlen')) : []),
                'citation' => is_string($rule['citation'] ?? null) ? trim($rule['citation']) : '', 'exemptInQuotes' => ($rule['exemptInQuotes'] ?? true) !== false,
                'exemptContexts' => array_values(array_filter((array) ($rule['exemptContexts'] ?? []), fn ($c) => is_string($c) && trim($c) !== ''))];
            if ($r['isRegex'] && LanguageScanner::compile((object) ['pattern' => $r['pattern'], 'term' => $r['term'], 'is_regex' => true, 'case_sensitive' => $r['caseSensitive']]) === null) {
                $errors[] = $label.' ('.$r['id'].'): '.__('the regular expression is not valid.');

                continue;
            }
            foreach ($r['exemptContexts'] as $context) {
                if (@preg_match('~'.str_replace('~', '\~', $context).'~iu', '') === false) {
                    $errors[] = $label.' ('.$r['id'].'): '.__('an exempt context is not a valid regular expression.');

                    continue 2;
                }
            }
            if (isset($seen[$r['id']])) {
                $r['id'] .= '-'.($i + 1);
            }
            $seen[$r['id']] = true;
            $categories[$r['category']] ??= ucwords(str_replace(['-', '_'], ' ', $r['category']));
            $rules[] = $r;
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        return ['name' => trim((string) ($raw['name'] ?? '')) ?: 'Custom Guidelines', 'version' => trim((string) ($raw['version'] ?? '')) ?: '1.0.0',
            'description' => trim((string) ($raw['description'] ?? '')), 'license' => trim((string) ($raw['license'] ?? '')), 'categories' => $categories, 'rules' => $rules];
    }
}
