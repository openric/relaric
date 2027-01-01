<?php

// RelaRiC - no English left on the screens of a full interface language (the 30 December 2026 plan, after ten releases
// in four days fixed words shown in English). A published catalogue is rendered in each full language - the catalogue
// home and its cards, a unit with its level, dates, fields and relations, an authority record and the explorer's way
// in - and bin/english-on-screens, the same checker the Live check runs on the demonstration, names every interface
// string still in English; so is the staff Languages screen (1.14.0). Korean, Indonesian and Greek are full since 1.12.1 to
// 1.14.0 (machine text, not yet read by a person). Each full language is also shown to fail on one seeded English string.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Relations\RelationService;
use App\Search\SearchIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EnglishOnScreensTest extends TestCase
{
    use RefreshDatabase;

    /** The interface languages translated in full (lang/README.md). */
    private const FULL = ['af', 'de', 'es', 'el', 'fr', 'id', 'ko', 'nl', 'pt', 'pt-BR'];

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private const SITE = 'https://archives.example.org';

    /** Run the checker on pages; [exit code, output]. */
    private function check(string $language, array $pages): array
    {
        $files = [];
        foreach ($pages as $name => $html) {
            $files[] = $file = sys_get_temp_dir().'/eos-'.bin2hex(random_bytes(4))."-$language-$name.html";
            file_put_contents($file, $html);
        }
        $process = new Process(['python3', base_path('bin/english-on-screens'), $language, ...$files]);
        $process->run();
        array_map('unlink', $files);

        return [$process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    public function test_the_checker_names_an_english_string_and_leaves_described_data_alone(): void
    {
        [$code, $out] = $this->check('es', ['seeded' => '<html lang="es"><body><h1>Search the catalogue</h1><p lang="en">Search the catalogue</p>'
            .'<button aria-label="Close">x</button><h2>Archivos</h2></body></html>']);
        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('still in English: Search the catalogue', $out);
        $this->assertStringContainsString('still in English: Close', $out);
        $this->assertSame(1, substr_count($out, 'Search the catalogue'), 'the English-tagged title is data');

        [$code, $out] = $this->check('de', ['own' => '<html lang="de"><body><h2>Archive</h2></body></html>']);
        $this->assertSame(0, $code, 'German "Archive" is its word for Repositories: '.$out);
    }

    public function test_each_full_language_fails_on_a_seeded_english_string(): void
    {
        foreach (self::FULL as $language) {
            $strings = json_decode(file_get_contents(base_path("lang/$language.json")), true);
            $seed = collect(['Search the catalogue', 'Scope and content', 'Dates of existence', 'Conditions governing access'])
                ->first(fn ($s) => isset($strings[$s]) && $strings[$s] !== $s);
            $this->assertNotNull($seed, "$language translates none of the seed strings");
            [$code, $out] = $this->check($language, ['seeded' => "<html lang=\"$language\"><body><h1>$seed</h1></body></html>"]);
            $this->assertSame(1, $code, "$language: $out");
            $this->assertStringContainsString("still in English: $seed", $out);
        }
    }

    public function test_no_english_on_the_catalogue_screens_of_a_full_interface_language(): void
    {
        $this->loadBundledVocabularies();
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => self::SITE]);
        app(RoleService::class)->seedDefaults($institution);
        $editor = app(AccountService::class)->create($institution, 'Thandi Mokoena', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($editor, 'administrator');
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $fonds = app(RecordService::class)->create($institution, self::LEVEL.'fonds', 'Riverside Choral Society records', 'en', null, $holder, 'RCS');
        $letter = app(RecordService::class)->create($institution, self::LEVEL.'item', 'Letter about the concert', 'en', $fonds, null, '1');
        app(RecordService::class)->describe($fonds, ['scope-and-content' => 'Minutes and letters of the society.',
            'conditions-governing-access' => 'Open.'], 'en');
        app(DateService::class)->add($fonds, ['property' => 'associated', 'normalized' => '1902/1950']);
        $society = app(AgentService::class)->create($institution, 'corporate-body', 'Riverside Choral Society', 'en');
        app(RelationService::class)->create($fonds, 'creation', $society, [], $editor);
        foreach ([$holder, $fonds, $letter, $society] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $editor);
        }
        app(SearchIndex::class)->flush();

        $failures = [];
        foreach (self::FULL as $language) {
            $this->flushSession();
            $pages = [];
            foreach (['home' => '/discover', 'search' => '/discover?q=society', 'unit' => '/discover/records/'.$fonds->id, 'item' => '/discover/records/'.$letter->id,
                'agent' => '/discover/agents/'.$society->id, 'explore' => '/discover/explore'] as $name => $path) {
                $response = $this->get(self::SITE.$path.(str_contains($path, '?') ? '&' : '?').'lang='.$language);
                $response->assertOk();
                $pages[$name] = $response->getContent();
            }
            $this->actingAs($editor);
            $response = $this->get(route('settings.languages').'?lang='.$language);
            $response->assertOk();
            $pages['languages'] = $response->getContent();
            auth()->logout();
            [$code, $out] = $this->check($language, $pages);
            if ($code !== 0) {
                $failures[] = trim(preg_replace('#'.preg_quote(sys_get_temp_dir(), '#').'/eos-[0-9a-f]+-#', '', $out));
            }
        }
        $this->assertSame([], $failures, "English on screens of a full interface language:\n".implode("\n", $failures));
    }
}
