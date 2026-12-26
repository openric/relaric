<?php

// RelaRiC - the check of an EAD 2002 import file against its DTD, given files that try to bring a document type of their
// own past it: one hidden in a comment or processing instruction before the real one, a second declaration, a document
// type outside the published schemas named by path or by address, and a parameter entity in the internal subset. No file
// outside resources/schemas/eas is read and no address is fetched, and the file's real problems are still reported at
// their own lines (#52).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Exchange\Import\FileCheck;
use Tests\TestCase;

class ImportFileCheckHostileTest extends TestCase
{
    private string $work;

    /** @var resource|null */
    private $listener = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir().'/relaric-filecheck-'.bin2hex(random_bytes(6));
        mkdir($this->work);
        // A document type outside the published schemas: were it read, &leak; would be defined and its text would show.
        file_put_contents($this->work.'/leak.dtd', '<!ENTITY leak "LEAKED-SENTINEL">');
    }

    protected function tearDown(): void
    {
        if ($this->listener) {
            proc_terminate($this->listener);
            proc_close($this->listener);
        }
        array_map('unlink', glob($this->work.'/*'));
        rmdir($this->work);
        parent::tearDown();
    }

    public function test_no_document_type_of_the_files_own_is_read_however_it_is_slipped_in(): void
    {
        $address = $this->listen();
        $body = "<ead>\n<eadheader><eadid>x</eadid><filedesc><titlestmt><titleproper>T</titleproper></titlestmt></filedesc></eadheader>\n"
            .'<archdesc level="fonds"><did><unittitle>Bridge &leak;</unittitle></did></archdesc></ead>';
        foreach ([$this->work.'/leak.dtd', 'file://'.$this->work.'/leak.dtd', $address.'/fetched-by-dtd'] as $dtd) {
            $own = '<!DOCTYPE ead SYSTEM "'.$dtd.'">';
            $files = [
                'its own document type' => "<?xml version=\"1.0\"?>\n$own\n$body",
                'a decoy declaration in a comment' => "<?xml version=\"1.0\"?>\n<!-- <!DOCTYPE ead PUBLIC \"x\" \"y\"> -->\n$own\n$body",
                'a decoy declaration in a processing instruction' => "<?xml version=\"1.0\"?>\n<?note <!DOCTYPE ead SYSTEM \"z\"> ?>\n$own\n$body",
                'the root named in a comment' => "<?xml version=\"1.0\"?>\n$own\n<!-- <ead> -->\n$body",
                'a second declaration' => "<?xml version=\"1.0\"?>\n$own\n$own\n$body",
                'a parameter entity in the internal subset' => "<?xml version=\"1.0\"?>\n<!DOCTYPE ead [<!ENTITY % p SYSTEM \"$dtd\"> %p;]>\n$body",
            ];
            foreach ($files as $case => $xml) {
                $result = (new FileCheck)->check('ead', $xml);
                $this->assertStringNotContainsString('LEAKED-SENTINEL', json_encode($result), "$case, $dtd: the file's own document type was read");
                $this->assertGreaterThan(0, $result['total'], "$case, $dtd: an undefined entity went unreported");
            }
        }
        $this->assertSame('', (string) file_get_contents($this->work.'/hits.log'), 'an address was fetched for a document type');
    }

    public function test_a_comment_or_quoted_text_before_the_root_does_not_hide_the_files_real_problems(): void
    {
        // A file the DTD refuses at line N + 2 (an element it does not declare), behind each kind of prolog.
        $body = "<ead>\n<eadheader><eadid>x</eadid><filedesc><titlestmt><titleproper>T</titleproper></titlestmt></filedesc></eadheader>\n"
            ."<archdesc level=\"fonds\"><did><unittitle>Bridge</unittitle></did>\n<bogus/></archdesc></ead>";
        $prologs = [
            '<!DOCTYPE ead SYSTEM "ead.dtd">',
            "<!-- <!DOCTYPE ead> <ead> -->\n<!DOCTYPE ead SYSTEM \"ead.dtd\">",
            "<?note <ead> ?>\n<!-- <ead> -->",
            "<!DOCTYPE ead [\n<!ENTITY x \"]>\">\n]>",
        ];
        foreach ($prologs as $prolog) {
            $xml = "<?xml version=\"1.0\"?>\n$prolog\n$body";
            $line = 'line '.(substr_count($xml, "\n") + 1);
            $result = (new FileCheck)->check('ead', $xml);
            $this->assertSame(['EAD 2002 (DTD)'], $result['standards'], $prolog);
            $this->assertSame(['No declaration for element bogus'], array_slice(array_column($result['problems'], 'message'), 0, 1), $prolog);
            $this->assertSame([$line], $result['problems'][0]['places'], "$prolog: the problem is not at its own line");
        }

        // An EAC-CPF file without a namespace is checked as if it had one, though its root is named in a comment first.
        $result = (new FileCheck)->check('eac-cpf', "<?xml version=\"1.0\"?>\n<!-- <eac-cpf> -->\n<eac-cpf><control/></eac-cpf>");
        $messages = array_column($result['problems'], 'message');
        $this->assertContains('The file gives no namespace; it should be urn:isbn:1-931666-33-4', $messages);
        $this->assertContains("Element 'control': Missing child element(s). Expected is ( recordId )", $messages);
    }

    /** A local address that records every request made to it. */
    private function listen(): string
    {
        file_put_contents($router = $this->work.'/router.php', '<?php file_put_contents('.var_export($this->work.'/hits.log', true).', $_SERVER["REQUEST_URI"]."\n", FILE_APPEND); http_response_code(404);');
        touch($this->work.'/hits.log');
        for ($try = 0; $try < 5 && $this->listener === null; $try++) {
            $port = random_int(20000, 60000);
            $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $router], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
            for ($wait = 0; $wait < 40; $wait++) {
                if (@fsockopen('127.0.0.1', $port, $no, $why, 0.1)) {
                    [$this->listener, $address] = [$process, "http://127.0.0.1:$port"];

                    return $address;
                }
                usleep(50000);
            }
            proc_terminate($process);
            proc_close($process);
        }
        $this->markTestSkipped('no local listener could be started');
    }
}
