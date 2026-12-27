<?php

// RelaRiC - reparative description review (roadmap 2, #72, twin of heratio#1862): scan a unit of description or an
// authority record against the institution's active guideline packs, keep what was found for review, and record each
// decision: revised, kept as is (only with a reason) or put off.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// What RelaRiC had is reused, not rebuilt. A revision is an ordinary edit of the description (DescriptionService), so
// the changed value goes back to draft for review and publication like any edit, and the version history keeps the
// earlier text; the finding records the version numbers before and after, the reviewer, the reason and the rule (pack,
// version and rule id, kept as text so they survive a change to the pack). A content note is added to the unit's
// Note (ISAD(G) 3.6.1), which the public sees once it is published. A model's suggestion is only ever asked for by a
// reviewer, goes through the AI gateway (off unless the institution switches AI on), and is never applied by itself.
// Nothing here deletes text.

namespace App\Reparative;

use App\Ai\Gateway;
use App\Audit\AuditLog;
use App\Description\DescriptionService;
use App\Description\Elements;
use App\Models\Concept;
use App\Models\EntityVersion;
use App\Models\GuidelineRule;
use App\Models\Institution;
use App\Models\LanguageFinding;
use App\Models\RecordResource;
use App\Models\User;
use App\Support\Vocab;
use App\Versions\Versions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Review
{
    public const STATUSES = Vocab::BASE.'language-finding-status/';

    /** The standard whose elements each kind of subject keeps. */
    public const STANDARDS = ['record_resources' => [Elements::ISAD_G, Elements::OTHER_STANDARDS], 'agents' => [Elements::ISAAR_CPF]];

    /** Elements that hold codes or dates, not wording. */
    private const SKIPPED = ['languages-of-material', 'scripts-of-material', 'dates-expressed', 'agent-dates-of-existence', 'agent-description-dates', 'dates-of-descriptions'];

    /** Above this many units, a scan of a record and everything inside it is left to the command. */
    public const TREE_LIMIT = 2000;

    public function __construct(private LanguageScanner $scanner, private DescriptionService $descriptions, private Versions $versions, private Gateway $gateway) {}

    /** The wording of a subject a scan reads: [element notation, language, text]. */
    public function texts(Model $subject): Collection
    {
        $notations = array_merge(...array_map(Elements::notations(...), self::STANDARDS[$subject->getTable()]));
        $byType = [];
        foreach (config('workspace.name_elements') as $element => $type) {
            in_array($element, $notations, true) && ($byType[$type] ??= $element);
        }
        $texts = collect();
        foreach ($subject->names()->with('nameType')->get() as $name) {
            if ($element = $byType[$name->nameType->notation] ?? null) {
                $texts->push([$element, $name->language, (string) $name->value]);
            }
        }
        foreach ($subject->descriptionValues()->with('element')->get() as $value) {
            if (! in_array($value->element->notation, self::SKIPPED, true) && $value->language !== 'zxx') {
                $texts->push([$value->element->notation, $value->language, (string) $value->value]);
            }
        }

        return $texts->filter(fn ($t) => trim($t[2]) !== '')->values();
    }

    /** Scan a subject; returns the number of terms waiting for review. Earlier open findings are replaced; decided ones stay. */
    public function scan(Model $subject, User $actor): int
    {
        $rules = GuidelineRule::whereHas('pack', fn ($q) => $q->where(['institution_id' => $subject->institution_id, 'is_active' => true]))->with('pack')->orderBy('position')->get();
        if ($rules->isEmpty()) {
            throw new InvalidArgumentException(__('The institution has no active guideline pack: add one under Reparative description review.'));
        }
        $where = ['subject_table' => $subject->getTable(), 'subject_id' => $subject->getKey()];
        $open = $this->status('open');
        $kept = LanguageFinding::where($where)->where('status_id', $this->status('kept'))->get()
            ->map(fn ($f) => "$f->field|$f->language|$f->pack_name|$f->rule_key|".mb_strtolower($f->matched_text))->flip();

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($subject, $rules, $where, $open, $kept) {
            LanguageFinding::where($where)->whereIn('status_id', [$open, $this->status('deferred')])->delete();
            $count = 0;
            foreach ($this->texts($subject) as [$field, $language, $text]) {
                foreach ($this->scanner->scan($text, $rules) as $hit) {
                    $rule = $hit['rule'];
                    // Exempt (quoted, cited, [sic], a context the rule names), or kept as is before with a reason.
                    if ($hit['exempt'] || isset($kept["$field|$language|{$rule->pack->name}|$rule->rule_key|".mb_strtolower($hit['matched'])])) {
                        continue;
                    }
                    LanguageFinding::create([...$where, 'institution_id' => $subject->institution_id, 'field' => $field, 'language' => $language,
                        'guideline_rule_id' => $rule->id, 'pack_name' => $rule->pack->name, 'pack_version' => $rule->pack->version, 'rule_key' => $rule->rule_key,
                        'matched_text' => $hit['matched'], 'offset' => $hit['offset'], 'excerpt' => $hit['excerpt'], 'status_id' => $open]);
                    $count++;
                }
            }

            return $count;
        }));
    }

    /** Scan a unit and everything inside it; returns [units scanned, terms waiting]. */
    public function scanTree(RecordResource $unit, User $actor): array
    {
        $ids = [$unit->id, ...$unit->descendantIds()];
        if (count($ids) > self::TREE_LIMIT) {
            throw new InvalidArgumentException(__('More than :n units: scan them with the command relaric:reparative-scan.', ['n' => self::TREE_LIMIT]));
        }
        $found = 0;
        foreach (RecordResource::whereIn('id', $ids)->whereNull('deleted_at')->cursor() as $record) {
            $found += $this->scan($record, $actor);
        }

        return [count($ids), $found];
    }

    /**
     * A reviewer's decision: revise (the field's new wording, and a reason), keep (only with a reason) or defer.
     * A content note, for a unit of description, is added to its Note.
     */
    public function decide(LanguageFinding $finding, string $decision, ?string $text, ?string $reason, ?string $note, User $actor): LanguageFinding
    {
        [$text, $reason, $note] = [trim((string) $text), trim((string) $reason), trim((string) $note)];
        if (! in_array($finding->status->notation, ['open', 'deferred'], true)) {
            throw new InvalidArgumentException(__('This term has already been decided.'));
        }
        $status = match ($decision) {
            'revise' => 'revised', 'keep' => 'kept', 'defer' => 'deferred',
            default => throw new InvalidArgumentException(__('Choose revise, keep as is or put off.')),
        };
        if ($status !== 'deferred' && $reason === '') {
            throw new InvalidArgumentException($status === 'kept' ? __('Say why the wording is kept as is.') : __('Say why the wording is revised.'));
        }
        $subject = $finding->subject() ?? throw new InvalidArgumentException(__('The record this term was found in no longer exists.'));
        if ($status === 'revised' && ($text === '' || $text === $this->current($subject, $finding))) {
            throw new InvalidArgumentException(__('Give the revised wording of the field.'));
        }

        return DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($finding, $status, $text, $reason, $note, $subject, $actor) {
            $before = $after = null;
            if ($status === 'revised' || $note !== '') {
                $this->versions->write($subject, $actor->id);
                $before = $this->latestVersion($subject);
                $values = $status === 'revised' ? [$finding->field => $text] : [];
                $language = $finding->language;
                if ($note !== '' && $subject instanceof RecordResource) {
                    $existing = trim((string) $subject->descriptionValues()->whereHas('element', fn ($q) => $q->where('notation', 'note'))->where('language', $language)->value('value'));
                    $values['note'] = $existing === '' ? $note : "$existing\n\n$note";
                }
                $values === [] || $this->descriptions->describe($subject, self::STANDARDS[$subject->getTable()], $values, $language, null, $actor);
                $this->versions->write($subject->fresh(), $actor->id, __('Reparative revision: :pack :version, rule :rule', ['pack' => $finding->pack_name, 'version' => $finding->pack_version, 'rule' => $finding->rule_key]));
                $after = $this->latestVersion($subject);
            }
            $finding->update(['status_id' => $this->status($status), 'decided_by_id' => $actor->id, 'decided_at' => now(), 'reason' => $reason ?: null,
                'revised_text' => $status === 'revised' ? $text : null, 'content_note' => $note ?: null,
                'version_before' => $after !== $before ? $before : null, 'version_after' => $after !== $before ? $after : null]);
            // Every other open term of the same field and language was read against the old wording: scan it again later.
            if ($status === 'revised') {
                LanguageFinding::where(['subject_table' => $finding->subject_table, 'subject_id' => $finding->subject_id, 'field' => $finding->field, 'language' => $finding->language])
                    ->whereKeyNot($finding->id)->where('status_id', $this->status('open'))->delete();
            }

            return $finding->fresh('status');
        }));
    }

    /** The field's wording now. */
    public function current(Model $subject, LanguageFinding $finding): string
    {
        foreach ($this->texts($subject) as [$field, $language, $text]) {
            if ($field === $finding->field && $language === $finding->language) {
                return $text;
            }
        }

        return '';
    }

    /** Ask a model, through the AI gateway, for a revision of the field; kept on the finding as a suggestion only. */
    public function suggest(LanguageFinding $finding, User $actor): string
    {
        $subject = $finding->subject() ?? throw new InvalidArgumentException(__('The record this term was found in no longer exists.'));
        $rule = $finding->rule;
        $text = $this->current($subject, $finding);
        $model = $this->gateway->settings($subject->institution_id)->chat_model ?: (string) config('workspace.ai.chat_model');
        $prompt = "You help an archivist revise outdated or harmful wording in a catalogue description, written in the language with the BCP 47 tag {$finding->language}. "
            ."The term \"{$finding->matched_text}\" was flagged".($rule ? ": {$rule->explanation} Suggested alternatives: ".implode(', ', $rule->alternatives).'.' : '.')
            .' Rewrite the text so it no longer uses the term in the institution\'s own voice. Keep every fact, name and date, and leave quoted historical titles, '
            .'inscriptions and [sic] passages exactly as they are. Output only the revised text, no preamble.'."\n\nText:\n".mb_substr($text, 0, 6000);
        $call = $this->gateway->call(Institution::findOrFail($subject->institution_id), 'reparative', 'ollama/api/chat',
            ['model' => $model, 'stream' => false, 'think' => false, 'options' => ['temperature' => 0.2], 'messages' => [['role' => 'user', 'content' => $prompt]]],
            ['subject' => $subject, 'field' => $finding->field, 'user' => $actor, 'input' => $prompt, 'input_excerpt' => Str::limit($text, 400)],
            fn (array $answer) => ['output' => trim(preg_replace('/<think>.*?<\/think>/s', '', (string) ($answer['message']['content'] ?? ''))), 'model' => (string) ($answer['model'] ?? $model)]);
        $suggestion = trim($call['read']['output']);
        $suggestion === '' || $finding->update(['suggestion' => $suggestion]);

        return $suggestion;
    }

    public function status(string $notation): string
    {
        return Concept::where('iri', self::STATUSES.$notation)->value('id');
    }

    private function latestVersion(Model $subject): ?int
    {
        return EntityVersion::where(['subject_table' => $subject->getTable(), 'subject_id' => $subject->getKey()])->max('version_number');
    }
}
