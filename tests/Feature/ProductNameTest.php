<?php

// RelaRiC - the product's name: nothing a person reads or an export says still gives the earlier one (version 1.4.0).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Models\Institution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductNameTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = '/\bRelaric\b|OpenRiC[ -](Workspace|werkruimte)|\b([Tt]he|[Dd]ie|[Ll]e|[Tt]his|[Aa]nother) (Workspace|Werkruimte)\b/';

    public function test_no_page_text_help_translation_or_export_gives_the_earlier_name(): void
    {
        $found = [];
        foreach (['app', 'resources/views', 'resources/help', 'resources/vocabularies', 'resources/offline-catalogue', 'routes', 'docs/help', 'lang'] as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                foreach (explode("\n", $file->getContents()) as $number => $line) {
                    // Comments are for who reads the code; help and translations have none.
                    $comment = ! in_array($file->getExtension(), ['md', 'json'], true) && Str::startsWith(trim($line), ['//', '*', '/*', '{{--', '#', '<!--']);
                    // The one line that reads every name, to tell a file's description from its name.
                    if (! $comment && preg_match(self::OLD, $line) && ! str_contains($line, '(OpenRiC Workspace|Relaric|RelaRiC)')) {
                        $found[] = "$directory/{$file->getRelativePathname()}:".($number + 1);
                    }
                }
            }
        }
        $this->assertSame([], $found);
    }

    public function test_an_installation_takes_the_name_and_keeps_its_own_wording(): void
    {
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org', 'header_title' => 'OpenRiC Workspace',
            'catalogue_introduction' => 'OpenRiC Workspace is an archival management application. This is the public catalogue of the demonstration Workspace.']);
        $other = Institution::create(['name' => 'Town Archives', 'base_iri' => 'https://town.example.org', 'header_title' => 'Town Archives']);
        $row = ['institution_id' => $institution->id, 'locale' => 'af', 'created_at' => now(), 'updated_at' => now()];
        DB::table('interface_strings')->insert([
            $row + ['id' => Str::uuid()->toString(), 'key' => 'The Workspace', 'value' => 'Ons stelsel'],
            $row + ['id' => Str::uuid()->toString(), 'key' => 'Made by the OpenRiC Workspace on :date.', 'value' => 'Ons s\'n, :date.'],
            $row + ['id' => Str::uuid()->toString(), 'key' => 'Title', 'value' => 'Opskrif'],
        ]);
        (require base_path('database/migrations/2026_12_19_000200_rename_the_product_to_relaric.php'))->up();
        (require base_path('database/migrations/2026_12_19_000300_show_the_name_as_relaric_with_ric_in_capitals.php'))->up();
        $this->assertSame('RelaRiC is an archival management application. This is the public catalogue of the RelaRiC demonstration.', $institution->fresh()->catalogue_introduction);
        $this->assertSame(['RelaRiC', 'Town Archives'], [$institution->fresh()->header_title, $other->fresh()->header_title]);
        $this->assertEquals(['Made by RelaRiC on :date.' => 'Ons s\'n, :date.', 'RelaRiC' => 'Ons stelsel', 'Title' => 'Opskrif'],
            DB::table('interface_strings')->orderBy('key')->pluck('value', 'key')->all());
    }

    public function test_staff_see_the_name_beside_their_institution_and_stay_signed_in_across_it(): void
    {
        $this->loadBundledVocabularies();
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $user = app(AccountService::class)->create($institution, 'Editor', 'editor@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($user, 'editor');
        $this->actingAs($user)->get(route('home'))->assertOk()->assertSee('RelaRiC')->assertDontSee('OpenRiC Workspace');
        // The cookie and cache names do not follow the product's: a change of either signs everyone out.
        $this->assertSame(['openric-workspace-session', 'openric-workspace-cache-'], [config('session.cookie'), config('cache.prefix')]);
    }

    /** Until 1.4.5 the guides installed RelaRiC under the earlier name, and an installation made then must go on working. */
    public function test_an_installation_guide_gives_the_name_and_the_earlier_commands_and_settings_still_work(): void
    {
        foreach (['INSTALL.md', 'docker/README.md', 'docs/help/installation-guide.md', 'bin/install', 'docker/docker-compose.yml', 'docker/.env.docker.example'] as $file) {
            // What is said about installations from before 1.4.5, and the application's own configuration file.
            $text = preg_replace(['/## Installed before version 1\.4\.5.*?(?=\n## )/s', '/\*\*From a version before 1\.4\.5\*\*.*?(?=\n## )/s', '/# Their names until version 1\.4\.5.*?\nfi\n/s', '#config/workspace\.php#'], '', (string) file_get_contents(base_path($file)));
            $this->assertDoesNotMatchRegularExpression('/workspace|heratio/i', $text, $file);
        }
        foreach (['relaric:preflight', 'workspace:preflight'] as $command) {
            $run = Process::path(base_path())->run([PHP_BINARY, 'artisan', 'help', $command]);
            $this->assertTrue($run->successful(), $run->errorOutput());
            $this->assertStringContainsString('relaric:preflight', $run->output());
        }
        $kept = $_SERVER;
        $_SERVER['WORKSPACE_OAI_ADMIN_EMAIL'] = 'old@example.org';
        $this->assertSame('old@example.org', (require config_path('workspace.php'))['oai_admin_email']);
        $_SERVER['RELARIC_OAI_ADMIN_EMAIL'] = 'new@example.org';
        $this->assertSame('new@example.org', (require config_path('workspace.php'))['oai_admin_email']);
        $_SERVER = $kept;
    }
}
