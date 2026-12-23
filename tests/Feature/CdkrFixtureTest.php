<?php

// RelaRiC - the synthetic CDKR corpus S1 (roadmap 28i): it loads once, only where it may, and each case it is made for
// has the answer it was made to have.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Console\Commands\CdkrFixture;
use App\Models\Agent;
use App\Models\Institution;
use App\Models\LensEdition;
use App\Models\RecordResource;
use App\Models\User;
use App\Rights\Clearances;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CdkrFixtureTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct horse battery staple';

    public function test_s1_loads_once_into_a_development_database_with_every_case(): void
    {
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->artisan('relaric:cdkr-fixture')->assertExitCode(2);
        $this->artisan('relaric:cdkr-fixture', ['--password' => self::PASSWORD])->assertSuccessful();
        $this->artisan('relaric:cdkr-fixture', ['--password' => self::PASSWORD])->expectsOutputToContain('loaded already')->assertFailed();

        $first = Institution::where('base_iri', CdkrFixture::FIRST)->firstOrFail();
        $second = Institution::where('base_iri', CdkrFixture::SECOND)->firstOrFail();
        // Two people of one name in the first catalogue, a third of that name in the second.
        $this->assertSame(2, Agent::where('institution_id', $first->id)->whereHas('names', fn ($q) => $q->where('value', 'Smith, John'))->count());
        $this->assertSame(1, Agent::where('institution_id', $second->id)->whereHas('names', fn ($q) => $q->where('value', 'Smith, John'))->count());

        // The frozen public result never reaches the second catalogue, and its run left out what the public may not read.
        $edition = LensEdition::where('institution_id', $first->id)->firstOrFail();
        $selected = $edition->manifest['selected'];
        $this->assertSame([], array_values(array_filter($selected, fn ($iri) => str_starts_with($iri, CdkrFixture::SECOND))));
        $named = fn (string $title) => RecordResource::where('institution_id', $first->id)->whereHas('names', fn ($q) => $q->where('value', $title))->value('iri');
        $this->assertContains($named('Expedition photographs'), $selected);
        foreach (['Staff disciplinary files', 'Recordings of initiation songs', 'Defence research contract', 'Contract recordings under embargo'] as $title) {
            $this->assertNotContains($named($title), $selected, $title);
        }
        // Embargoed after the freeze: the frozen result is no longer shown, nor exported, to the public.
        $this->get(CdkrFixture::FIRST.'/discover/lenses/cited/'.$edition->id.'/export')->assertStatus(409);

        // A classification reaches the cleared and not the staff member who is not cleared.
        $classified = RecordResource::where('iri', $named('Defence research contract'))->firstOrFail();
        $this->assertTrue(app(Clearances::class)->allows(User::where('email', 'cleared@riverside-university.example.org')->firstOrFail(), $classified));
        $this->assertFalse(app(Clearances::class)->allows(User::where('email', 'staff@riverside-university.example.org')->firstOrFail(), $classified));

        // Never on a real installation.
        config(['database.connections.'.config('database.default').'.database' => 'openric_workspace']);
        $this->artisan('relaric:cdkr-fixture', ['--password' => self::PASSWORD])->expectsOutputToContain('Refused')->assertFailed();
    }
}
