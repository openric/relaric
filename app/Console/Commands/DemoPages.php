<?php

// RelaRiC - the static pages and the footer's notice of a demonstration installation: the starter pages of
// App\Site\StaticPages with what only an institution knows filled in for a demonstration, and three written for it
// (about, contact, the team), and their translations into the other interface languages. Only on a demonstration; a
// page that is there already, and a footer text, are left alone.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Audit\AuditLog;
use App\Models\Institution;
use App\Models\User;
use App\Site\StaticPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoPages extends Command
{
    protected $signature = 'relaric:demo:pages';

    protected $description = 'Add the static pages and the footer\'s notice to a demonstration installation';

    private const ASK = '[openric.org/ask](https://openric.org/ask/)';

    private const FILLED = [
        '[Name anyone else who handles it for you, such as a hosting company.]' => 'On this demonstration, everyone who signs in with the public account sees what others have typed, so do not type anything private.',
        '[Say how long you keep accounts, requests and visitors\' details.]' => 'This is a demonstration. Every second Sunday it is put back to its starting state, and what visitors added is removed.',
        '**Information officer or data protection officer:** [name and how to reach them]' => 'This is a demonstration and takes no real records. Send a request about your own information through '.self::ASK.'.',
        '[Say under which licence others may use them.]' => 'Many are invented examples; those that describe real collections name the institution that holds them.',
        '[Say who is responsible, and how often this is reviewed.]' => 'On this demonstration anyone may try these things out, so nothing here is an official record.',
    ];

    private const OWN = [
        'about' => <<<'MD'
            This is the public demonstration of [RelaRiC](https://www.relaric.com/), archival management software built on Records in Contexts (RiC), the International Council on Archives' standard for archival description.

            ## What you find here

            Example collections, some invented and marked "synthetic", to show how records are described together with the people, activities, places and rules that explain them.

            ## Try it

            Read the catalogue without signing in, or use the account on the sign-in page to work as an archivist does. The demonstration is put back to its starting state every second Sunday. Do not keep real records here.

            ## Who makes it

            RelaRiC is made by The Archive and Heritage Digital Commons Group, [theahg.co.za](https://theahg.co.za/). It is open source under the AGPL 3.0 licence, and builds on the OpenRiC specification at [openric.org](https://openric.org/).
            MD,
        'contact' => <<<'MD'
            Ask us anything about RelaRiC at [openric.org/ask](https://openric.org/ask/).

            - **The company:** The Archive and Heritage Digital Commons Group, [theahg.co.za](https://theahg.co.za/)
            - **A fault or an idea:** [the project on GitHub](https://github.com/openric/relaric/issues). Everyone can read what you write there.

            Do not send a security problem to GitHub's public list. Report it as the [security page](https://github.com/openric/relaric/security) of the project says.
            MD,
        'team' => <<<'MD'
            RelaRiC is made by The Archive and Heritage Digital Commons Group.

            - **Dr Johan Pieterse**: director, archivist and IT specialist
            - **Alexio Motsi**: director and preservation specialist
            - **Renaldo Venter**: developer
            - **Stefan du Toit**: developer
            - **Nicolette Janssen**: trainer

            The work is open. You can see [every change and who made it](https://github.com/openric/relaric), and take part.
            MD,
    ];

    private const NOTICE = "Research use only. The records are provided for research, education and reference. Copying or commercial use may need written permission. Some records may hold culturally sensitive or restricted content.\n\nThis is a demonstration, with invented examples.\n\nThe Archive and Heritage Digital Commons Group - theahg.co.za";

    /**
     * The pages and the institution's texts in the other interface languages, translated by machine from the English in
     * resources/demo/translations.json. Only where that language is missing, and only while the English is still the
     * text that was translated, so nothing a person wrote or changed is overwritten.
     */
    private function translate(StaticPages $pages, Institution $institution, User $user): int
    {
        $file = json_decode((string) file_get_contents(resource_path('demo/translations.json')), true);
        $source = $file['en'];
        $done = 0;
        foreach (array_diff_key($file, ['en' => true]) as $language => $text) {
            foreach ($text['pages'] as $slug => $translation) {
                $page = $pages->find($institution, $slug);
                $english = $page?->translations->firstWhere('language', 'en');
                if ($english === null || $page->translations->contains('language', $language)
                    || $english->title !== $source['pages'][$slug]['title'] || ! self::same((string) $english->content, $source['pages'][$slug]['content'])) {
                    continue;
                }
                $pages->save($institution, ['title' => $translation['title'], 'content' => $translation['content']], $language, $user, $page);
                $done++;
            }
            $texts = $institution->text_translations ?? [];
            foreach ($text['institution'] as $field => $translation) {
                if (self::same((string) $institution->{$field}, $source['institution'][$field]) && ! isset($texts[$field][$language])) {
                    $texts[$field][$language] = $translation;
                    $done++;
                }
            }
            if ($texts !== ($institution->text_translations ?? [])) {
                AuditLog::actingAs($user, fn () => $institution->update(['text_translations' => $texts]));
            }
        }

        return $done;
    }

    /** The same text, whatever the line endings: a text saved through a browser's form has CR LF (found on the demonstration, 26 December 2026). */
    private static function same(string $a, string $b): bool
    {
        return trim(str_replace("\r\n", "\n", $a)) === trim(str_replace("\r\n", "\n", $b));
    }

    public function handle(StaticPages $pages): int
    {
        $email = mb_strtolower(trim((string) config('workspace.demo_account.email')));
        $user = $email === '' ? null : User::where('email', $email)->first();
        if ($user === null) {
            $this->error('This is not a demonstration installation (RELARIC_DEMO_EMAIL and its account): nothing was added.');

            return self::FAILURE;
        }
        $institution = Institution::findOrFail($user->institution_id);
        $made = DB::transaction(function () use ($pages, $institution, $user) {
            $made = 0;
            foreach (StaticPages::STARTERS as $slug) {
                if ($pages->find($institution, $slug)) {
                    continue;
                }
                $text = StaticPages::starter($slug, $institution);
                $pages->save($institution, ['slug' => $slug, 'title' => $text['title'], 'content' => self::OWN[$slug] ?? strtr($text['content'], self::FILLED)], 'en', $user);
                $made++;
            }
            $institution->footer_text || AuditLog::actingAs($user, fn () => $institution->update(['footer_text' => self::NOTICE]));

            return $made;
        });
        $translated = DB::transaction(fn () => $this->translate($pages, $institution->fresh(), $user));
        $this->info("Added $made pages and $translated translations. Take a new baseline (bin/demo-snapshot), or the next reset removes them.");

        return self::SUCCESS;
    }
}
