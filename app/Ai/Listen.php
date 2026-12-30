<?php

// RelaRiC - what may be read aloud on a unit of description, and in which voice (openric/relaric#62, copied from
// Heratio's ListenService, heratio#1853).
//
// The spoken text is built here, on the server, through the same ExportView the page reads with: only published values
// for the public, field redaction applied, a transcript only where the reader may have the instantiation's reference copy.
// Text is never taken from the client. Text is read in one language at a time with no fallback, so a Setswana voice
// never reads English; a language with no voice is reported as such, not read in the wrong voice. Each piece is
// synthesised once through the AI gateway (service tts) and kept on disk.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Ai;

use App\Description\InstantiationService;
use App\Description\IsoCodes;
use App\Exchange\ExportView;
use App\Models\Instantiation;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\TtsVoice;
use App\Support\Modules;

class Listen
{
    /** Longest piece sent to the gateway in one call; also the highlight unit. */
    public const SEGMENT_MAX = 300;

    /** The description fields read after the title and dates. */
    public const FIELDS = ['scope-and-content', 'conditions-governing-access'];

    public function __construct(private Gateway $gateway, private InstantiationService $instantiations) {}

    /** Why nothing can be read aloud for the institution now, or null. */
    public function refusal(string $institutionId): ?string
    {
        if (! Modules::on('listen')) {
            return __('Listening is not switched on.');
        }

        return $this->gateway->refusal($institutionId, 'tts');
    }

    /**
     * What the player reads for one part of a unit: the segments, the language they are in, whether a voice exists for
     * it, and the choices (languages for the description, pages for the transcription).
     */
    public function script(RecordResource $record, ExportView $view, string $part, ?string $language, int $page): array
    {
        if ($part === 'transcription') {
            $pages = $this->transcriptionPages($record, $view);
            $page = max(1, min($page, max(1, count($pages))));
            $current = $pages[$page - 1] ?? null;
            $language = $current['language'] ?? $record->originalLanguage('title');
            $blocks = $current ? [['label' => $current['label'], 'text' => $current['text']]] : [];
            $choices = ['pages' => count($pages), 'page' => $page, 'languages' => [$language => IsoCodes::name('language', $language)]];
        } else {
            $languages = [];
            foreach ($view->languages($record) as $code) {
                $languages[$code] = IsoCodes::name('language', $code);
            }
            $language = $this->pick($record, $languages, $language);
            $blocks = $this->descriptionBlocks($record, $view, $language);
            $choices = ['pages' => 0, 'page' => 0, 'languages' => $languages];
        }
        $voice = $this->voiceFor($record->institution_id, $language);

        return $choices + ['part' => $part, 'language' => $language, 'language_name' => IsoCodes::name('language', $language), 'has_voice' => $voice !== null,
            'voice' => $voice, 'segments' => $this->segments($blocks)];
    }

    /** The requested language if the unit has text in it, else the interface language, else the original. */
    private function pick(RecordResource $record, array $languages, ?string $requested): string
    {
        foreach ([$requested, app()->getLocale(), $record->originalLanguage('title')] as $code) {
            if ($code && isset($languages[$code])) {
                return $code;
            }
        }

        return (string) (array_key_first($languages) ?? $record->originalLanguage('title'));
    }

    /** The voice for the language (exact, then its base language), or null. */
    public function voiceFor(string $institutionId, string $language): ?string
    {
        $base = strtolower(preg_split('/[_-]/', $language)[0]);
        $voice = TtsVoice::where(['institution_id' => $institutionId, 'active' => true])->whereIn('language', array_unique([$language, $base]))->get()
            ->sortBy(fn ($v) => $v->language !== $language)->first()?->voice;

        return $voice !== null && trim($voice) !== '' ? trim($voice) : null;
    }

    /** The title, the dates and each field of the description, in this language only. */
    public function descriptionBlocks(RecordResource $record, ExportView $view, string $language): array
    {
        $fields = [];
        // Each label in a given language; literal, so the interface strings stay translatable.
        $labels = ['scope-and-content' => fn (?string $in = null) => __('Scope and content', [], $in),
            'conditions-governing-access' => fn (?string $in = null) => __('Conditions governing access', [], $in)];
        foreach (self::FIELDS as $element) {
            $text = $this->plain((string) $view->valueIn($record, $element, $language));
            if ($text !== '') {
                $fields[] = ['label' => $labels[$element](), 'text' => $this->spokenLabel($labels[$element], $language).$text];
            }
        }
        // A title not translated into the language is left out, not read in another language's words.
        $title = (string) $view->valueIn($record, 'title', $language);
        if ($title === '' && $fields === []) {
            return [];
        }
        $blocks = $title !== '' ? [['label' => __('Title'), 'text' => $title]] : [];
        // An expressed date is in the describer's words (English here); other voices read the normalised date, numbers.
        $dates = $record->dates->map(fn ($d) => str_starts_with($language, 'en') ? $d->display() : (string) $d->normalized_value)->filter()->implode('. ');
        if ($dates !== '') {
            $label = fn (?string $in = null) => __('Dates', [], $in);
            $blocks[] = ['label' => $label(), 'text' => $this->spokenLabel($label, $language).$dates];
        }

        return [...$blocks, ...$fields];
    }

    /**
     * Transcript pages of the unit's instantiations the reader may have the reference copy of, in order; each
     * transcript value is a page in its own language.
     */
    public function transcriptionPages(RecordResource $record, ExportView $view): array
    {
        $pages = [];
        foreach ($record->instantiations as $instantiation) {
            if (! $this->transcriptReadable($instantiation, $view)) {
                continue;
            }
            foreach ($view->values($instantiation, 'instantiation-transcript') as $value) {
                foreach (array_filter(array_map('trim', explode("\f", (string) $value->value))) as $text) {
                    $pages[] = ['label' => __('Transcribed page :n', ['n' => count($pages) + 1]), 'text' => $this->plain($text), 'language' => (string) $value->language];
                }
            }
        }

        return $pages;
    }

    private function transcriptReadable(Instantiation $instantiation, ExportView $view): bool
    {
        return $view->readable($instantiation) && $this->instantiations->textDeliverable($view->user, $instantiation);
    }

    /** Numbered segments of at most SEGMENT_MAX characters, cut on sentences where possible; a label rides on the first. */
    public function segments(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            foreach ($this->chunk($block['text']) as $n => $piece) {
                $out[] = ['i' => count($out), 'label' => $n === 0 ? $block['label'] : null, 'text' => $piece];
            }
        }

        return $out;
    }

    /**
     * The audio of one segment, from the disk if it was made before, else through the gateway.
     *
     * @throws AiUnavailable
     */
    public function audio(Institution $institution, string $text, string $voice, array $trace): string
    {
        $file = storage_path('app/tts-cache/'.$institution->id.'/'.hash('sha256', $voice."\n".$text).'.wav');
        if (is_file($file) && filesize($file) > 44) {
            return (string) file_get_contents($file);
        }
        $result = $this->gateway->call($institution, 'tts', 'tts', ['text' => $text, 'voice' => $voice], $trace + ['input' => $text, 'input_excerpt' => mb_substr($text, 0, 200),
            'model' => $voice, 'binary' => true], function (array $answer) use ($voice) {
                if (strlen($answer['bytes']) <= 44) {   // 44: a WAV header with no sound
                    throw new \RuntimeException('no audio');
                }

                return ['output' => 'speech, '.strlen($answer['bytes']).' bytes of '.$answer['content_type'], 'model' => $voice];
            });
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, $result['answer']['bytes']);

        return $result['answer']['bytes'];
    }

    private function chunk(string $text): array
    {
        $pieces = [];
        $buf = '';
        foreach (preg_split('/(?<=[.!?;:])\s+|\n+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $sentence) {
            foreach ($this->hardSplit(trim($sentence)) as $part) {
                if ($buf !== '' && mb_strlen($buf.' '.$part) > self::SEGMENT_MAX) {
                    $pieces[] = $buf;
                    $buf = '';
                }
                $buf = $buf === '' ? $part : $buf.' '.$part;
            }
        }

        return $buf !== '' ? [...$pieces, $buf] : $pieces;
    }

    /** One over-long sentence cut on whitespace, so no piece passes SEGMENT_MAX. */
    private function hardSplit(string $sentence): array
    {
        if (mb_strlen($sentence) <= self::SEGMENT_MAX) {
            return [$sentence];
        }

        return array_map(fn ($p) => mb_substr($p, 0, self::SEGMENT_MAX), explode("\n", wordwrap($sentence, self::SEGMENT_MAX, "\n", true)));
    }

    /** Spoken form of a field, without markup (imported text can carry literal tags). */
    private function plain(string $text): string
    {
        $out = preg_replace('#<(br|/p|/li|/h\d|/div)\b[^>]*>#i', "\n", $text);
        $out = html_entity_decode(strip_tags((string) $out), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[ \t]+/', ' ', $out));
    }

    /** A field label in the text's own language, or nothing: never an English label in another voice. */
    private function spokenLabel(callable $label, string $language): string
    {
        $english = $label('en');
        if (str_starts_with($language, 'en')) {
            return $english.'. ';
        }
        $said = $label($language);

        return $said !== $english ? $said.'. ' : '';
    }
}
