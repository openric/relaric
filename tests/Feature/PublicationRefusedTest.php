<?php

// RelaRiC - publishing an entity that does not yet meet a publication rule, such as an activity with no date of its
// own, is refused on the page with the rule's own words and kept in the audit log as a refusal; it is not a server
// error (an activity published on the demonstration on 26 December 2026 answered 500).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\ActivityService;
use App\Models\Institution;
use App\Support\Vocab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicationRefusedTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_activity_with_no_date_is_refused_on_the_page_not_with_a_server_error(): void
    {
        $this->loadBundledVocabularies();
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $editor = app(AccountService::class)->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($editor, 'editor');
        $activity = app(ActivityService::class)->create($institution, 'Spring concert, 1958', 'en', null, $editor);

        $this->actingAs($editor)->post("/activities/{$activity->id}/publication", ['action' => 'publish'])
            ->assertRedirect(route('publication.edit', ['activities', $activity->id]))
            ->assertSessionHasErrors(['publication' => __('Before an activity is published it needs :what, so the public can follow its provenance.', ['what' => __('a date')])]);
        $this->assertTrue(DB::table('audit_log')->where('subject_id', $activity->id)->where('action_id', DB::table('concepts')->where('iri', Vocab::action('refuse'))->value('id'))->exists());
    }
}
