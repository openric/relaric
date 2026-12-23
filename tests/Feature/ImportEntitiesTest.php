<?php

// RelaRiC - an imported file never makes the server read a file of its own: a document type or entity that names a
// local file is not opened, and one that names a network address is never connected to, by the check of the file
// against its standard or by the reader that imports it, whatever trick hides the document type (a comment, a
// processing instruction or a second document type before it); and an entity that multiplies itself is stopped.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Exchange\Import\EadReader;
use App\Exchange\Import\FileCheck;
use App\Exchange\Import\Report;
use Tests\TestCase;
use Throwable;

class ImportEntitiesTest extends TestCase
{
    private const SECRET = 'not-to-be-read-4517';

    private const EAD = '<ead><eadheader><eadid>%s</eadid><filedesc><titlestmt><titleproper>t</titleproper></titlestmt></filedesc></eadheader>'
        .'<archdesc level="fonds"><did><unittitle>u</unittitle></did></archdesc></ead>';

    public function test_a_file_that_names_a_local_file_never_has_it_read(): void
    {
        $dir = sys_get_temp_dir().'/relaric-entities-'.getmypid();
        @mkdir($dir);
        // What a file read by mistake would bring in: a rule of the document type, which the check then reports by name.
        file_put_contents("$dir/secret.txt", '<!ELEMENT eadid ('.self::SECRET.')>');
        file_put_contents("$dir/outside.dtd", "<!ENTITY % s SYSTEM \"file://$dir/secret.txt\">\n%s;\n");
        $ead = fn (string $doctype, string $id = 'x') => "<?xml version=\"1.0\"?>\n$doctype\n".sprintf(self::EAD, $id);
        $files = [
            'its own document type' => $ead("<!DOCTYPE ead SYSTEM \"file://$dir/outside.dtd\">", '&t;'),
            'a document type hidden behind a comment' => $ead("<!-- <!DOCTYPE x> <ead> -->\n<!DOCTYPE ead SYSTEM \"file://$dir/outside.dtd\">", '&t;'),
            'a parameter entity in the internal subset' => $ead("<!DOCTYPE ead [\n<!ENTITY % s SYSTEM \"file://$dir/secret.txt\">\n%s;\n]>"),
            'an external entity in the text' => $ead("<!-- <!DOCTYPE x> -->\n<!DOCTYPE ead [<!ENTITY t SYSTEM \"file://$dir/secret.txt\">]>", '&t;'),
            'a processing instruction before the document type' => $ead("<?skip <!DOCTYPE x> <ead> ?>\n<!DOCTYPE ead SYSTEM \"file://$dir/outside.dtd\">", '&t;'),
            'a second document type before the real one' => $ead("<!DOCTYPE x>\n<!DOCTYPE ead SYSTEM \"file://$dir/outside.dtd\">", '&t;'),
            'a document type whose subset hides a closing bracket in a comment' => $ead("<!DOCTYPE ead [\n<!-- ]> -->\n<!ENTITY % s SYSTEM \"file://$dir/secret.txt\">\n%s;\n]>"),
        ];
        try {
            foreach ($files as $what => $content) {
                $this->assertStringNotContainsString(self::SECRET, json_encode(app(FileCheck::class)->check('ead', $content)), "the check, $what");
                $this->assertStringNotContainsString(self::SECRET, json_encode(app(FileCheck::class)->check('eac-cpf', str_replace(['<ead>', '</ead>'], ['<eac-cpf xmlns="urn:isbn:1-931666-33-4">', '</eac-cpf>'], $content))), "the EAC-CPF check, $what");
                $report = new Report;
                try {
                    $read = serialize(app(EadReader::class)->read($content, 'en', $report));
                } catch (Throwable $e) {
                    $read = $e->getMessage();
                }
                $this->assertStringNotContainsString(self::SECRET, $read.serialize($report), "the import, $what");
            }
        } finally {
            array_map('unlink', glob("$dir/*"));
            rmdir($dir);
        }
    }

    public function test_a_file_that_names_a_network_address_never_makes_a_connection(): void
    {
        // A listening socket nobody accepts on: a connection the parser made would still wait in its queue.
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        $this->assertNotFalse($server, $error);
        $url = 'http://'.stream_socket_get_name($server, false).'/x';
        $ead = fn (string $doctype, string $id = 'x') => "<?xml version=\"1.0\"?>\n$doctype\n".sprintf(self::EAD, $id);
        $files = [
            'its own document type' => $ead("<!DOCTYPE ead SYSTEM \"$url\">", '&t;'),
            'a document type hidden behind a processing instruction' => $ead("<?skip <!DOCTYPE x> ?>\n<!DOCTYPE ead SYSTEM \"$url\">", '&t;'),
            'a parameter entity in the internal subset' => $ead("<!DOCTYPE ead [\n<!ENTITY % s SYSTEM \"$url\">\n%s;\n]>"),
            'an external entity in the text' => $ead("<!DOCTYPE ead [<!ENTITY t SYSTEM \"$url\">]>", '&t;'),
        ];
        try {
            foreach ($files as $what => $content) {
                app(FileCheck::class)->check('ead', $content);
                try {
                    app(EadReader::class)->read($content, 'en', new Report);
                } catch (Throwable) {
                }
                $this->assertFalse(@stream_socket_accept($server, 0), "no connection, $what");
            }
        } finally {
            fclose($server);
        }
    }

    public function test_an_entity_that_multiplies_itself_is_stopped(): void
    {
        $entities = '<!ENTITY a "aaaaaaaaaa">';
        foreach (range('b', 'h') as $i => $name) {
            $entities .= "<!ENTITY $name \"".str_repeat('&'.chr(ord('a') + $i).';', 10).'">';
        }
        $content = "<?xml version=\"1.0\"?>\n<!DOCTYPE ead [$entities]>\n".sprintf(self::EAD, '&h;');
        $started = microtime(true);
        $check = app(FileCheck::class)->check('ead', $content);
        $this->assertStringContainsString('amplification', json_encode($check));
        $this->expectExceptionMessage('amplification');
        try {
            app(EadReader::class)->read($content, 'en', new Report);
        } finally {
            $this->assertLessThan(5, microtime(true) - $started, 'stopped at once');
        }
    }
}
