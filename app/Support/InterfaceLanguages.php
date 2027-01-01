<?php

// RelaRiC - the languages the interface can speak, and those an institution offers (WS-005).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Nothing here lists a language. One can be offered when it has a translation file,
// lang/<BCP 47 tag>.json, and English always (the text the code is written in). An
// institution chooses which of them to offer under Settings, as AtoM's and Heratio's
// i18n languages setting does. A language is named in itself: from lang/languages.json
// where it says so (CLDR names some South African languages only in English), and
// otherwise by PHP's intl. The names in lang/languages.json are Heratio's (its culture switcher).

namespace App\Support;

use App\Models\Institution;
use Illuminate\Http\Request;
use Locale;

final class InterfaceLanguages
{
    /** @var list<string>|null */
    private static ?array $available = null;

    /** @var array<string, string>|null */
    private static ?array $names = null;

    /**
     * The languages the interface can speak: English, and each with a translation file.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        if (self::$available === null) {
            $tags = array_map(fn ($path) => basename($path, '.json'), glob(lang_path('*.json')) ?: []);
            $tags = array_filter($tags, fn ($tag) => $tag !== 'languages');
            sort($tags);
            self::$available = array_values(array_unique(['en', ...$tags]));
        }

        return self::$available;
    }

    /** @return array<string, int> how much of the interface each language has, in percent of the fullest translation; English is whole */
    public static function complete(): array
    {
        $counts = [];
        foreach (array_diff(self::available(), ['en']) as $tag) {
            $counts[$tag] = count(json_decode((string) file_get_contents(lang_path("$tag.json")), true) ?: []);
        }
        $most = max([1, ...$counts]);

        return ['en' => 100] + array_map(fn (int $count) => (int) floor(100 * $count / $most), $counts);
    }

    /**
     * The languages the institution offers, in its own order; English always, and first.
     *
     * @return list<string>
     */
    public static function offered(?Institution $institution): array
    {
        $chosen = $institution?->interface_languages ?? ['en'];

        // In the order the institution set under Settings, Languages (its language menu's order); English first.
        return array_values(array_unique(['en', ...array_filter($chosen, fn ($tag) => in_array($tag, self::available(), true))]));
    }

    /** The institution whose languages a request is answered in: the host's, else the signed-in account's. */
    public static function institutionFor(Request $request): ?Institution
    {
        return HostInstitution::for($request) ?? $request->user()?->institution;
    }

    /** The language's name in itself, such as isiZulu or Sesotho. */
    public static function name(string $tag): string
    {
        self::$names ??= is_file(lang_path('languages.json')) ? (json_decode(file_get_contents(lang_path('languages.json')), true) ?: []) : [];
        if (isset(self::$names[$tag])) {
            return self::$names[$tag]; // as the language writes it: isiZulu, not IsiZulu
        }
        $name = class_exists(Locale::class) ? Locale::getDisplayName($tag, $tag) : $tag;

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    /**
     * The way the language is written, for the page's dir attribute: 'rtl' for Arabic, Hebrew, Persian or Urdu, else
     * 'ltr'. From the CLDR data in PHP's intl (its layout of characters), so no list of languages is kept here (#86).
     */
    public static function direction(?string $tag = null): string
    {
        $tag = str_replace('-', '_', $tag ?? app()->getLocale());
        $layout = class_exists(\ResourceBundle::class) ? \ResourceBundle::create($tag, 'ICUDATA')?->get('layout')?->get('characters') : null;

        return $layout === 'right-to-left' ? 'rtl' : 'ltr';
    }

    /** Languages archives describe that have no two-letter code: San and Khoe languages, historical ones and scripts. */
    private const MORE = ['naq', 'xam', 'ngh', 'grc', 'enm', 'ang', 'frm', 'fro', 'gmh', 'goh', 'non', 'dum', 'syr', 'zh-Hans', 'zh-Hant', 'pt-BR'];

    /** @var array<string, array{0: array<string, string>, 1: array<string, string>}> */
    private static array $choices = [];

    /**
     * Languages to choose the language of a text from, by tag: the named ones of lang/languages.json as they call
     * themselves, then every other language with a two-letter code and MORE, in the reader's language.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    public static function choices(): array
    {
        $locale = app()->getLocale();
        if (! isset(self::$choices[$locale])) {
            self::name('en');
            $others = [];
            if (class_exists(Locale::class)) {
                $codes = array_keys(iterator_to_array(\ResourceBundle::create('en', 'ICUDATA-lang')?->get('Languages') ?? new \ArrayIterator));
                foreach ([...array_filter($codes, fn ($tag) => strlen((string) $tag) === 2), ...self::MORE] as $tag) {
                    $name = Locale::getDisplayName($tag, $locale);
                    if (! isset(self::$names[$tag]) && $name !== $tag) {
                        $others[$tag] = $name;
                    }
                }
                (new \Collator($locale))->asort($others);
            }
            self::$choices[$locale] = [self::$names, $others];
        }

        return self::$choices[$locale];
    }

    /** For tests, after a translation file is added or removed. */
    public static function flush(): void
    {
        self::$available = self::$names = null;
        self::$choices = [];
    }
}
