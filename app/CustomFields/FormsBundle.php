<?php

// OpenRiC Workspace - an institution's own fields and form templates as one JSON bundle, to move them to another
// installation (openric/workspace#19).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After Heratio's ahg:forms-export and ahg:forms-import (FormService exportTemplate, importTemplate). Changed: the bundle
// carries the custom field definitions a template shows, not only the templates; a field's kind and vocabulary travel by
// IRI, not by a database id; an import is planned first, so a dry run says what would be created and what clashes, and
// nothing that clashes is overwritten. A template's assignments (repositories, levels, a collection) name this
// installation's own records, so they stay behind: assign the template again after importing it. An imported template
// is never made the default.

namespace App\CustomFields;

use App\Audit\AuditLog;
use App\Models\CustomFieldDefinition;
use App\Models\FormTemplate;
use App\Models\User;
use App\Models\Vocabulary;
use Illuminate\Support\Facades\DB;

class FormsBundle
{
    public const FORMAT = 'openric-workspace-forms';

    private const FLAGS = ['is_required', 'is_searchable', 'is_visible_public', 'is_visible_edit', 'is_repeatable', 'include_in_export', 'is_active'];

    public function __construct(private CustomFields $customFields, private FormTemplates $templates) {}

    /** @return array<string, mixed> the institution's field definitions and form templates */
    public function export(string $institutionId): array
    {
        $fields = CustomFieldDefinition::where('institution_id', $institutionId)->with('fieldType', 'vocabulary')
            ->orderBy('entity_table')->orderBy('field_group')->orderBy('sort_order')->orderBy('field_key')->get()
            ->map(fn (CustomFieldDefinition $d) => ['entity_table' => $d->entity_table, 'field_key' => $d->field_key, 'label' => $d->label,
                'field_type' => $d->fieldType?->notation, 'vocabulary' => $d->vocabulary?->iri, 'field_group' => $d->field_group,
                'default_value' => $d->default_value, 'help_text' => $d->help_text, 'validation_rule' => $d->validation_rule, 'sort_order' => $d->sort_order]
                + collect(self::FLAGS)->mapWithKeys(fn ($f) => [$f => (bool) $d->$f])->all())->values()->all();
        $templates = FormTemplate::where('institution_id', $institutionId)->with(['fields' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('entity_table')->orderBy('name')->get()
            ->map(fn (FormTemplate $t) => ['name' => $t->name, 'description' => $t->description, 'entity_table' => $t->entity_table,
                'is_default' => (bool) $t->is_default, 'is_active' => (bool) $t->is_active,
                'fields' => $t->fields->map(fn ($f) => ['target' => $f->target, 'label' => $f->label, 'help_text' => $f->help_text,
                    'default_value' => $f->default_value, 'is_required' => (bool) $f->is_required, 'section_name' => $f->section_name])->values()->all()])
            ->values()->all();

        return ['format' => self::FORMAT, 'version' => 1, 'exported_at' => now()->toIso8601String(), 'fields' => $fields, 'templates' => $templates];
    }

    /**
     * What an import would do, without writing anything: each line is [action, what, why]. The action is create, clash
     * (one of that name is there already and is kept) or refuse (it cannot be imported as it is).
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function plan(string $institutionId, array $bundle, bool $rename = false): array
    {
        ($bundle['format'] ?? null) === self::FORMAT || throw new \InvalidArgumentException(__('This is not a bundle of fields and form templates from the Workspace.'));
        $plan = [];
        $keys = [];
        foreach ($bundle['fields'] ?? [] as $f) {
            $what = __('field :key on :table', ['key' => $f['field_key'] ?? '?', 'table' => $f['entity_table'] ?? '?']);
            $keys[$f['entity_table'] ?? ''][] = $f['field_key'] ?? '';
            if (CustomFieldDefinition::where(['institution_id' => $institutionId, 'entity_table' => $f['entity_table'] ?? '', 'field_key' => $f['field_key'] ?? ''])->exists()) {
                $plan[] = ['clash', $what, __('a field with that key is there already; it is kept as it is')];
            } elseif (! empty($f['vocabulary']) && ! $this->vocabulary($institutionId, $f['vocabulary'])) {
                $plan[] = ['refuse', $what, __('its vocabulary :iri is not in this installation', ['iri' => $f['vocabulary']])];
            } else {
                $plan[] = ['create', $what, ''];
            }
        }
        foreach ($bundle['templates'] ?? [] as $t) {
            $name = $this->name($t, $rename);
            $what = __('template :name', ['name' => $name]);
            $missing = collect($t['fields'] ?? [])->pluck('target')->filter(fn ($target) => str_starts_with((string) $target, 'custom:'))
                ->map(fn ($target) => substr($target, 7))
                ->reject(fn ($key) => in_array($key, $keys[$t['entity_table'] ?? ''] ?? [], true)
                    || CustomFieldDefinition::where(['institution_id' => $institutionId, 'entity_table' => $t['entity_table'] ?? '', 'field_key' => $key])->exists());
            if (FormTemplate::where(['institution_id' => $institutionId, 'entity_table' => $t['entity_table'] ?? '', 'name' => $name])->exists()) {
                $plan[] = ['clash', $what, __('a template of that name is there already; it is kept as it is (import with --rename to add this one beside it)')];
            } elseif ($missing->isNotEmpty()) {
                $plan[] = ['refuse', $what, __('it shows fields that are neither here nor in the bundle: :keys', ['keys' => $missing->implode(', ')])];
            } else {
                $plan[] = ['create', $what, ''];
            }
        }

        return $plan;
    }

    /** Import what the plan would create, as the actor, in one transaction; return the plan it followed. */
    public function import(User $actor, array $bundle, bool $rename = false): array
    {
        $plan = $this->plan($actor->institution_id, $bundle, $rename);
        $i = 0;
        DB::transaction(fn () => AuditLog::actingAs($actor, function () use ($actor, $bundle, $rename, $plan, &$i) {
            foreach ($bundle['fields'] ?? [] as $f) {
                if ($plan[$i++][0] === 'create') {
                    $this->customFields->saveDefinition($actor->institution_id, ['vocabulary_id' => empty($f['vocabulary']) ? null : $this->vocabulary($actor->institution_id, $f['vocabulary'])?->id] + $f);
                }
            }
            foreach ($bundle['templates'] ?? [] as $t) {
                if ($plan[$i++][0] === 'create') {
                    // An imported template never displaces this installation's default: make it the default by hand if wanted.
                    $this->templates->save($actor, ['name' => $this->name($t, $rename), 'assignments' => [], 'is_default' => false] + $t);
                }
            }
        }));

        return $plan;
    }

    private function vocabulary(string $institutionId, string $iri): ?Vocabulary
    {
        return Vocabulary::where('iri', $iri)->where(fn ($q) => $q->whereNull('institution_id')->orWhere('institution_id', $institutionId))->first();
    }

    private function name(array $template, bool $rename): string
    {
        $name = trim((string) ($template['name'] ?? '')) ?: __('Imported template');

        return $rename ? __(':name (imported)', ['name' => $name]) : $name;
    }
}
