<?php

// RelaRiC - adversarial tests of crafted files (roadmap R1, after the external audit of 8 November 2026):
// archives with links, climbing names or too many entries; SVG and HTML passed off as images; ImageMagick reading by
// content; malformed PDF; Office documents that name an address; and XML that defines its own entities. Each test is an
// attack that must fail; a pass is the attack refused, or made harmless.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\InstantiationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Exchange\Import\DublinCoreReader;
use App\Exchange\Import\EacCpfReader;
use App\Exchange\Import\EacFReader;
use App\Exchange\Import\EadReader;
use App\Exchange\Import\FileCheck;
use App\Exchange\Import\Report;
use App\Files\FileStore;
use App\Ingest\Intake;
use App\Models\Concept;
use App\Models\Institution;
use App\Models\NormalisationRule;
use App\Models\RecordResource;
use App\Models\User;
use App\Preservation\Archivematica\DipIngest;
use App\Preservation\Archivematica\MetsParser;
use App\Preservation\Conversions;
use App\Retention\FilePlan;
use App\Support\Archives;
use App\Support\LimitedProcess;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;
use Throwable;
use ZipArchive;

class AdversarialFilesTest extends TestCase
{
    use RefreshDatabase;

    private string $store;

    private string $work;

    private Institution $institution;

    private User $admin;

    private RecordResource $letter;

    /** A listener on 127.0.0.1 that writes every path asked of it to a file: any line there is a request that should not have been made. */
    private $listener = null;

    private int $port = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/workspace-adversarial-files-'.bin2hex(random_bytes(6));
        $this->work = $this->store.'-work';
        mkdir($this->work, 0700, true);
        config(['workspace.object_store' => $this->store]);
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $this->letter = app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/item', 'Letter about the parish bridge', 'en', null, $holder, '1');
    }

    protected function tearDown(): void
    {
        if ($this->listener) {
            proc_terminate($this->listener);
            proc_close($this->listener);
        }
        exec('rm -rf '.escapeshellarg($this->store).' '.escapeshellarg($this->work));
        parent::tearDown();
    }

    private function listen(): string
    {
        $router = $this->work.'/router.php';
        file_put_contents($router, '<?php file_put_contents('.var_export($this->work.'/hits.log', true).', $_SERVER["REQUEST_URI"]."\n", FILE_APPEND); http_response_code(404);');
        touch($this->work.'/hits.log');
        for ($try = 0; $try < 5 && $this->listener === null; $try++) {
            $port = random_int(20000, 60000);
            $process = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", $router], [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
            for ($wait = 0; $wait < 40; $wait++) {
                if (@fsockopen('127.0.0.1', $port, $no, $why, 0.1)) {
                    [$this->listener, $this->port] = [$process, $port];
                    break;
                }
                usleep(50000);
            }
            if ($this->listener === null) {
                proc_terminate($process);
            }
        }
        $this->listener !== null || $this->markTestSkipped('no local listener could be started');

        return "http://127.0.0.1:{$this->port}";
    }

    private function hits(): string
    {
        return (string) @file_get_contents($this->work.'/hits.log');
    }

    /** A tar made by Python's tarfile, which writes any name and any link it is told to. */
    private function tar(string $name, string $script): string
    {
        exec('command -v python3', $out, $code);
        $code === 0 || $this->markTestSkipped('python3 is needed to craft the archive');
        $path = $this->work.'/'.$name;
        file_put_contents($this->work.'/make.py', "import io, sys, tarfile\nt = tarfile.open(sys.argv[1], 'w')\n"
            ."def add(name, data=b'x', **kw):\n    i = tarfile.TarInfo(name)\n    for k, v in kw.items(): setattr(i, k, v)\n    i.size = 0 if kw.get('type') in (tarfile.SYMTYPE, tarfile.LNKTYPE) else len(data)\n    t.addfile(i, None if i.size == 0 else io.BytesIO(data))\n"
            .$script."\nt.close()\n");
        exec('python3 -I '.escapeshellarg($this->work.'/make.py').' '.escapeshellarg($path).' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));

        return $path;
    }

    private function unpackRefused(string $archive, string $message): void
    {
        $into = $this->work.'/into-'.bin2hex(random_bytes(4));
        mkdir($into);
        try {
            DipIngest::unpack($archive, $into);
            $this->fail("unpacked: $message");
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertFileDoesNotExist($this->work.'/escaped.txt', 'nothing written outside the folder');
    }

    public function test_a_tar_with_a_symbolic_or_hard_link_or_a_climbing_name_is_refused(): void
    {
        $this->unpackRefused($this->tar('symlink.tar', "add('METS.xml', b'<mets/>')\nadd('passwd', type=tarfile.SYMTYPE, linkname='/etc/passwd')"), 'symbolic link');
        $this->unpackRefused($this->tar('hardlink.tar', "add('METS.xml', b'<mets/>')\nadd('passwd', type=tarfile.LNKTYPE, linkname='/etc/passwd')"), 'hard link');
        // A link to a folder, then a file written through it: the second step must never run.
        $this->unpackRefused($this->tar('through.tar', "add('out', type=tarfile.SYMTYPE, linkname='".$this->work."')\nadd('out/escaped.txt', b'written outside')"), 'write through a link');
        $this->unpackRefused($this->tar('climb.tar', "add('../escaped.txt', b'written outside')"), 'climbing name');
        $this->unpackRefused($this->tar('absolute.tar', "add('".$this->work."/escaped.txt', b'written outside')"), 'absolute name');

        // Read straight from the listing too, as the BagIt and package import do.
        try {
            Archives::file($this->tar('listed.tar', "add('x', type=tarfile.SYMTYPE, linkname='/etc/shadow')"), 'tar');
            $this->fail('a link passed the listing');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('link', $e->getMessage());
        }
        // An ordinary tar still unpacks.
        $into = $this->work.'/ordinary';
        mkdir($into);
        DipIngest::unpack($this->tar('ordinary.tar', "add('objects/letter.txt', b'Dear Sir')"), $into);
        $this->assertStringEqualsFile($into.'/objects/letter.txt', 'Dear Sir');
    }

    public function test_a_zip_with_a_link_a_climbing_name_or_too_many_entries_is_refused(): void
    {
        $make = function (string $name, callable $fill): string {
            $zip = new ZipArchive;
            $zip->open($path = $this->work.'/'.$name, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $fill($zip);
            $zip->close();

            return $path;
        };
        $this->unpackRefused($make('link.zip', function (ZipArchive $zip) {
            $zip->addFromString('passwd', '/etc/passwd');
            $zip->setExternalAttributesName('passwd', ZipArchive::OPSYS_UNIX, (0120777 << 16));
        }), 'symbolic link in a zip');
        $this->unpackRefused($make('climb.zip', fn (ZipArchive $zip) => $zip->addFromString('../escaped.txt', 'written outside')), 'climbing name in a zip');

        config(['workspace.archive_limits.max_entries' => 3]);
        $this->unpackRefused($make('many.zip', function (ZipArchive $zip) {
            foreach (range(1, 5) as $n) {
                $zip->addFromString("page-$n.txt", 'x');
            }
        }), 'too many entries');
        config(['workspace.archive_limits.max_entries' => 200000, 'workspace.archive_limits.max_bytes' => 1024]);
        $this->unpackRefused($make('bomb.zip', fn (ZipArchive $zip) => $zip->addFromString('zeros.bin', str_repeat("\0", 1024 * 1024))), 'unpacks past the limit');
    }

    public function test_a_7z_with_a_link_is_refused_where_7z_is_installed(): void
    {
        exec('command -v 7z', $out, $code);
        $code === 0 || $this->markTestSkipped('7z is not installed here; the 7z listing check is covered where it is');
        mkdir($source = $this->work.'/seven');
        symlink('/etc/passwd', $source.'/passwd');
        exec('cd '.escapeshellarg($source).' && 7z a -snl '.escapeshellarg($this->work.'/link.7z').' passwd 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
        $this->unpackRefused($this->work.'/link.7z', 'symbolic link in a 7z');
    }

    public function test_an_svg_is_never_rasterised_and_is_sent_only_as_a_sandboxed_download(): void
    {
        $address = $this->listen();
        $svg = $this->work.'/drawing.svg';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="40" height="40">'
            ."<image xlink:href=\"$address/fetched-by-svg.png\" width=\"40\" height=\"40\"/><image xlink:href=\"text:/etc/passwd\"/>"
            .'<script>alert(document.domain)</script></svg>');
        $this->assertSame([], app(FileStore::class)->copies($this->institution->id, $svg, 'image/svg+xml'));

        $instantiation = app(InstantiationService::class)->upload($this->letter, $svg, 'drawing.svg', 'en', 'Drawing', null, 'online', $this->admin);
        $this->assertNull($instantiation->file('thumbnail'));
        $this->assertNull($instantiation->file('reference'));
        $response = $this->actingAs($this->admin)->get(route('files.show', $instantiation->file('master')))->assertOk();
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('', $this->hits(), 'nothing fetched the address the SVG names');
    }

    public function test_a_page_passed_off_as_an_image_is_not_shown_as_one(): void
    {
        $page = $this->work.'/scan.png';
        file_put_contents($page, '<!DOCTYPE html><html><body><script>alert(document.cookie)</script></body></html>');
        $instantiation = app(InstantiationService::class)->upload($this->letter, $page, 'scan.png', 'en', 'Scan', null, 'online', $this->admin);
        $master = $instantiation->file('master');
        $this->assertStringStartsNotWith('image/', $master->mime_type, 'the type comes from the content, not the name');
        $this->assertNull($instantiation->file('thumbnail'));
        $response = $this->actingAs($this->admin)->get(route('files.show', $master))->assertOk();
        $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
    }

    public function test_imagemagick_reads_no_address_file_or_script_whatever_it_is_handed(): void
    {
        $this->assertSame(resource_path('imagemagick'), LimitedProcess::make('imagemagick', ['convert', '-version'])->getEnv()['MAGICK_CONFIGURE_PATH'] ?? null);
        $address = $this->listen();
        $out = $this->work.'/out.png';
        $msl = $this->work.'/x.msl';
        file_put_contents($msl, "<?xml version=\"1.0\"?><image><read filename=\"$address/fetched-by-msl.png\"/><write filename=\"{$this->work}/escaped.txt\"/></image>");
        $mvg = $this->work.'/x.mvg';
        file_put_contents($mvg, "push graphic-context\nviewbox 0 0 10 10\nimage over 0,0 10,10 '$address/fetched-by-mvg.png'\npop graphic-context\n");
        $svg = $this->work.'/x.svg';
        file_put_contents($svg, "<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xlink=\"http://www.w3.org/1999/xlink\"><image xlink:href=\"$address/fetched-by-svg.png\"/></svg>");
        // An MVG saved under an image's name: read by its content, unless the format is pinned.
        $disguised = $this->work.'/scan.png';
        copy($mvg, $disguised);
        foreach (['text:/etc/passwd', "$address/fetched-by-url.png", 'msl:'.$msl, 'mvg:'.$mvg, $svg, '@'.$this->work.'/list.txt', 'png:'.$disguised, $disguised] as $input) {
            $process = LimitedProcess::make('imagemagick', ['convert', $input, $out]);
            $process->run();
            $this->assertFalse($process->isSuccessful(), "ImageMagick read $input");
            @unlink($out);
        }
        $this->assertSame('', $this->hits(), 'no address fetched');
        $this->assertFileDoesNotExist($this->work.'/escaped.txt');
        // What the Workspace itself uses still works: a PNG pinned as one, and the watermark's label.
        $png = $this->work.'/real.png';
        $image = new Imagick;
        $image->newImage(20, 20, new ImagickPixel('#d8c9a3'));
        $image->setImageFormat('png');
        $image->writeImage($png);
        // The label names its font as Watermark does: a machine with no default font (CI) cannot draw an unnamed one.
        foreach ([[FileStore::coder('image/png').$png], ['-font', 'DejaVu-Sans-Bold', 'label:Riverside']] as $input) {
            $process = LimitedProcess::make('imagemagick', ['convert', ...$input, $out]);
            $process->run();
            $this->assertTrue($process->isSuccessful(), implode(' ', $input).': '.$process->getErrorOutput());
            @unlink($out);
        }
    }

    public function test_a_malformed_pdf_or_office_file_gets_no_copies_and_is_only_a_download(): void
    {
        foreach (['broken.pdf' => "%PDF-1.7\n1 0 obj << /Type /Catalog /Pages 2 0 R >>\nendobj\nxref\n0 999999999\ntrailer << /Size -1 /Root 1 0 R >>\n%%EOF",
            'broken.docx' => "PK\x03\x04".random_bytes(200)] as $name => $bytes) {
            file_put_contents($path = $this->work.'/'.$name, $bytes);
            $instantiation = app(InstantiationService::class)->upload($this->letter, $path, $name, 'en', $name, null, 'online', $this->admin);
            $this->assertNull($instantiation->file('thumbnail'), $name);
            $response = $this->actingAs($this->admin)->get(route('files.show', $instantiation->file('master')))->assertOk();
            if (! str_ends_with($name, '.pdf')) {
                $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'), $name);
            }
            $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'), $name);
        }
    }

    public function test_libreoffice_fetches_nothing_a_document_links_to_when_it_converts_it(): void
    {
        Conversions::installed('libreoffice') || $this->markTestSkipped('LibreOffice is not installed here');
        $address = $this->listen();
        $odt = $this->work.'/linked.odt';
        $zip = new ZipArchive;
        $zip->open($odt, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');
        $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
        $zip->addFromString('content.xml', '<?xml version="1.0" encoding="UTF-8"?><office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"'
            .' xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0" xmlns:xlink="http://www.w3.org/1999/xlink"'
            .' xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0" office:version="1.2"><office:body><office:text><text:p>Minutes'
            ."<draw:frame svg:width=\"2cm\" svg:height=\"2cm\"><draw:image xlink:href=\"$address/fetched-by-libreoffice.png\" xlink:type=\"simple\" xlink:show=\"embed\" xlink:actuate=\"onLoad\"/></draw:frame>"
            .'</text:p></office:text></office:body></office:document-content>');
        $zip->addFromString('META-INF/manifest.xml', '<?xml version="1.0" encoding="UTF-8"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2">'
            .'<manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.text"/><manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/></manifest:manifest>');
        $zip->close();

        $this->institution->update(['normalise_on_ingest' => false]);
        $instantiation = app(InstantiationService::class)->upload($this->letter, $odt, 'minutes.odt', 'en', 'Minutes', null, 'online', $this->admin);
        $master = $instantiation->file('master');
        NormalisationRule::create(['source_mime' => $master->mime_type, 'purpose_id' => Concept::where('iri', Vocab::BASE.'normalisation-purpose/preservation')->value('id'),
            'target_format' => 'PDF/A-2b', 'target_ext' => 'pdf', 'target_mime' => 'application/pdf', 'tool_id' => Concept::where('iri', Vocab::BASE.'conversion-tool/libreoffice')->value('id'), 'priority' => 1]);
        $conversion = app(Conversions::class)->normalise($master, 'preservation', $this->admin);
        $this->assertSame('completed', $conversion?->status->notation, (string) $conversion?->error_message);
        $this->assertSame('', $this->hits(), 'LibreOffice fetched the address the document named');
    }

    public function test_xml_that_defines_its_own_entities_reads_no_file_fetches_no_address_and_does_not_blow_up(): void
    {
        $address = $this->listen();
        $external = '<!DOCTYPE ead [<!ENTITY secret SYSTEM "file:///etc/passwd"><!ENTITY remote SYSTEM "'.$address.'/fetched-by-xml">'
            .'<!ENTITY % param SYSTEM "'.$address.'/fetched-by-dtd"> %param;]>';
        $laughs = '<!DOCTYPE ead [<!ENTITY a "laughlaughlaughlaughlaughlaughlaughlaughlaughlaugh">'.implode('', array_map(fn ($n) => '<!ENTITY '.chr(98 + $n)
            .' "'.str_repeat('&'.chr(97 + $n).';', 10).'">', range(0, 8))).']>';
        $ead = fn (string $doctype, string $title) => '<?xml version="1.0"?>'.$doctype.'<ead xmlns="urn:isbn:1-931666-22-9"><eadheader><eadid>x</eadid></eadheader>'
            ."<archdesc level=\"fonds\"><did><unittitle>$title</unittitle></did></archdesc></ead>";

        foreach ([[$external, 'Bridge &secret; &remote;'], [$laughs, 'Bridge &j;']] as [$doctype, $title]) {
            $started = microtime(true);
            $memory = memory_get_usage();
            $read = '';
            try {
                $drafts = (new EadReader)->read($ead($doctype, $title), 'en', new Report);
                $read = json_encode($drafts);
            } catch (Throwable $e) {
                $read = $e->getMessage();
            }
            try {
                $mets = json_encode(app(MetsParser::class)->parseString(str_replace(['<ead ', '</ead>', 'DOCTYPE ead'], ['<mets ', '</mets>', 'DOCTYPE mets'], $ead($doctype, $title))));
            } catch (Throwable $e) {
                $mets = $e->getMessage();
            }
            file_put_contents($plan = $this->work.'/plan.xml', '<?xml version="1.0"?>'.str_replace('DOCTYPE ead', 'DOCTYPE plan', $doctype)."<plan><node><code>1</code><title>$title</title></node></plan>");
            try {
                $import = app(FilePlan::class)->importXml($this->admin, new UploadedFile($plan, 'plan.xml', 'text/xml', null, true), []);
                $planned = json_encode($import->toArray());
            } catch (Throwable $e) {
                $planned = $e->getMessage();
            }
            foreach ([$read, $mets, $planned] as $result) {
                $this->assertStringNotContainsString('root:', $result, 'a file was read through an entity');
                $this->assertLessThan(1000000, strlen($result), 'an entity was expanded past reason');
            }
            $this->assertLessThan(10, microtime(true) - $started);
            $this->assertLessThan(64 * 1024 * 1024, memory_get_usage() - $memory);
        }
        $this->assertSame('', $this->hits(), 'an address was fetched through an entity');
    }

    public function test_an_external_dtd_or_a_second_declaration_reads_no_file_and_fetches_no_address_in_any_xml_reader(): void
    {
        // The readers parse without loading a DTD (LIBXML_NONET, no DTDLOAD or NOENT), and the file check swaps the
        // file's own document type for the published DTD before it validates. These variants try to get past both.
        $address = $this->listen();
        $doctypes = [
            'external file' => fn ($root) => '<!DOCTYPE '.$root.' SYSTEM "file:///etc/passwd">',
            'external address' => fn ($root) => '<!DOCTYPE '.$root.' SYSTEM "'.$address.'/dtd-by-system">',
            'public identifier' => fn ($root) => '<!DOCTYPE '.$root.' PUBLIC "+//ISBN 1-931666-00-8//DTD ead.dtd (EAD)//EN" "'.$address.'/dtd-by-public">',
            'after a comment' => fn ($root) => '<!-- a note --><!DOCTYPE '.$root.' SYSTEM "'.$address.'/dtd-after-comment">',
            'after a processing instruction' => fn ($root) => '<?xml-stylesheet href="x.xsl"?><!DOCTYPE '.$root.' SYSTEM "file:///etc/passwd">',
            'a second declaration' => fn ($root) => '<!DOCTYPE '.$root.'><!DOCTYPE '.$root.' SYSTEM "'.$address.'/second-dtd">',
            'entity from an external subset' => fn ($root) => '<!DOCTYPE '.$root.' SYSTEM "'.$address.'/subset" [<!ENTITY % p SYSTEM "file:///etc/passwd"> %p;]>',
        ];
        $documents = [
            'ead' => ['ead', fn ($d) => '<?xml version="1.0"?>'.$d.'<ead xmlns="urn:isbn:1-931666-22-9"><eadheader><eadid>x</eadid></eadheader><archdesc level="fonds"><did><unittitle>Bridge</unittitle></did></archdesc></ead>', fn ($c) => (new EadReader)->read($c, 'en', new Report)],
            'ead 2002 without a namespace' => ['ead', fn ($d) => '<?xml version="1.0"?>'.$d.'<ead><eadheader><eadid>x</eadid></eadheader><archdesc level="fonds"><did><unittitle>Bridge</unittitle></did></archdesc></ead>', fn ($c) => (new EadReader)->read($c, 'en', new Report)],
            'ead3' => ['ead', fn ($d) => '<?xml version="1.0"?>'.$d.'<ead xmlns="http://ead3.archivists.org/schema/"><control><recordid>x</recordid></control><archdesc level="fonds"><did><unittitle>Bridge</unittitle></did></archdesc></ead>', fn ($c) => (new EadReader)->read($c, 'en', new Report)],
            'eac-cpf' => ['eac-cpf', fn ($d) => '<?xml version="1.0"?>'.$d.'<eac-cpf xmlns="urn:isbn:1-931666-33-4"><control><recordId>X1</recordId></control><cpfDescription><identity><entityType>person</entityType><nameEntry><part>Botha, Anna</part></nameEntry></identity></cpfDescription></eac-cpf>', fn ($c) => (new EacCpfReader)->read($c, 'en', new Report)],
            'eac-f' => ['eaf', fn ($d) => '<?xml version="1.0"?>'.$d.'<eaf><control><recordId>F1</recordId></control><functionDescription><identity><nameEntry><part>Presenting concerts</part></nameEntry></identity></functionDescription></eaf>', fn ($c) => (new EacFReader)->read($c, 'en', new Report)],
        ];
        $formats = ['ead' => 'ead', 'ead 2002 without a namespace' => 'ead', 'ead3' => 'ead', 'eac-cpf' => 'eac-cpf', 'eac-f' => 'eac-f'];

        foreach ($documents as $kind => [$root, $make, $read]) {
            foreach ($doctypes as $variant => $doctype) {
                $content = $make($doctype($root));
                $results = [];
                foreach ([fn () => $read($content), fn () => app(FileCheck::class)->check($formats[$kind], $content)] as $step) {
                    try {
                        $results[] = json_encode($step());
                    } catch (Throwable $e) {
                        $results[] = $e->getMessage();
                    }
                }
                foreach ($results as $result) {
                    $this->assertStringNotContainsString('root:', (string) $result, "$kind, $variant: a file was read");
                    $this->assertStringNotContainsString('/bin/', (string) $result, "$kind, $variant: a file was read");
                }
            }
        }
        $this->assertSame('', $this->hits(), 'an address was fetched through a document type');
    }

    public function test_the_other_xml_readers_read_no_file_and_fetch_no_address_through_an_entity_or_a_document_type(): void
    {
        // The two tests above reach EAD, METS and the file plan through entities, and EAD, EAC-CPF and EAC-F through a
        // document type. This one gives both to the readers they left out: Dublin Core (#29) and its file check, the
        // scan sidecar, EAC-CPF and EAC-F (30 December 2026, plan objective 3).
        $address = $this->listen();
        $doctypes = [
            'entities' => fn ($root) => '<!DOCTYPE '.$root.' [<!ENTITY secret SYSTEM "file:///etc/passwd"><!ENTITY remote SYSTEM "'.$address.'/entity">'
                .'<!ENTITY % param SYSTEM "'.$address.'/parameter"> %param;]>',
            'external file' => fn ($root) => '<!DOCTYPE '.$root.' SYSTEM "file:///etc/passwd">',
            'external address' => fn ($root) => '<!DOCTYPE '.$root.' SYSTEM "'.$address.'/dtd">',
            'a second declaration' => fn ($root) => '<!DOCTYPE '.$root.'><!DOCTYPE '.$root.' SYSTEM "'.$address.'/second-dtd">',
        ];
        $title = 'Bridge &secret; &remote;';
        $dc = fn ($d, $t) => '<?xml version="1.0"?>'.$d.'<oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/" xmlns:dc="http://purl.org/dc/elements/1.1/">'
            ."<dc:title>$t</dc:title><dc:identifier>DC1</dc:identifier></oai_dc:dc>";
        $readers = [
            'dublin core' => ['oai_dc:dc', $dc, fn ($c) => (new DublinCoreReader)->read($c, 'en', new Report)],
            'dublin core file check' => ['oai_dc:dc', $dc, fn ($c) => app(FileCheck::class)->check('dublin-core', $c)],
            'scan sidecar' => ['heratioScan', fn ($d, $t) => '<?xml version="1.0"?>'.$d."<heratioScan><title>$t</title><identifier>S1</identifier></heratioScan>",
                fn ($c) => Intake::sidecar($c)],
            'eac-cpf' => ['eac-cpf', fn ($d, $t) => '<?xml version="1.0"?>'.$d.'<eac-cpf xmlns="urn:isbn:1-931666-33-4"><control><recordId>X1</recordId></control><cpfDescription>'
                ."<identity><entityType>person</entityType><nameEntry><part>$t</part></nameEntry></identity></cpfDescription></eac-cpf>", fn ($c) => (new EacCpfReader)->read($c, 'en', new Report)],
            'eac-f' => ['eaf', fn ($d, $t) => '<?xml version="1.0"?>'.$d."<eaf><control><recordId>F1</recordId></control><functionDescription><identity><nameEntry><part>$t</part></nameEntry></identity>"
                .'</functionDescription></eaf>', fn ($c) => (new EacFReader)->read($c, 'en', new Report)],
        ];
        foreach ($readers as $kind => [$root, $make, $read]) {
            foreach ($doctypes as $variant => $doctype) {
                try {
                    $result = (string) json_encode($read($make($doctype($root), $variant === 'entities' ? $title : 'Bridge')));
                } catch (Throwable $e) {
                    $result = $e->getMessage();
                }
                $this->assertStringNotContainsString('root:', $result, "$kind, $variant: a file was read");
                $this->assertStringNotContainsString('/bin/', $result, "$kind, $variant: a file was read");
            }
        }
        $this->assertSame('', $this->hits(), 'an address was fetched through an entity or a document type');
    }

    public function test_own_entities_read_no_file_fetch_no_address_and_do_not_blow_up_in_the_ead3_eac_cpf_and_eac_f_readers(): void
    {
        // The test above holds EAD 2002, METS and the file plan to this; the 1 January 2027 plan asked for every import
        // reader. The same two attacks, an entity that names a file and an address, and the laughs, through EAD3, EAC-CPF
        // and EAC-F, each with the entity in the name or title the reader keeps.
        $address = $this->listen();
        $external = fn ($root) => '<!DOCTYPE '.$root.' [<!ENTITY secret SYSTEM "file:///etc/passwd"><!ENTITY remote SYSTEM "'.$address.'/fetched-by-xml">'
            .'<!ENTITY % param SYSTEM "'.$address.'/fetched-by-dtd"> %param;]>';
        $laughs = fn ($root) => '<!DOCTYPE '.$root.' [<!ENTITY a "laughlaughlaughlaughlaughlaughlaughlaughlaughlaugh">'.implode('', array_map(fn ($n) => '<!ENTITY '.chr(98 + $n)
            .' "'.str_repeat('&'.chr(97 + $n).';', 10).'">', range(0, 8))).']>';
        $readers = [
            'ead3' => ['ead', fn ($d, $t) => '<?xml version="1.0"?>'.$d.'<ead xmlns="http://ead3.archivists.org/schema/"><control><recordid>x</recordid></control>'
                ."<archdesc level=\"fonds\"><did><unittitle>$t</unittitle></did></archdesc></ead>", fn ($c) => (new EadReader)->read($c, 'en', new Report)],
            'eac-cpf' => ['eac-cpf', fn ($d, $t) => '<?xml version="1.0"?>'.$d.'<eac-cpf xmlns="urn:isbn:1-931666-33-4"><control><recordId>X1</recordId></control>'
                ."<cpfDescription><identity><entityType>person</entityType><nameEntry><part>$t</part></nameEntry></identity></cpfDescription></eac-cpf>",
                fn ($c) => (new EacCpfReader)->read($c, 'en', new Report)],
            'eac-f' => ['eaf', fn ($d, $t) => '<?xml version="1.0"?>'.$d.'<eaf><control><recordId>F1</recordId></control><functionsDescription><identity>'
                ."<nameEntry><part>$t</part></nameEntry></identity></functionsDescription></eaf>", fn ($c) => (new EacFReader)->read($c, 'en', new Report)],
        ];

        foreach ($readers as $kind => [$root, $make, $read]) {
            foreach ([[$external($root), 'Bridge &secret; &remote;'], [$laughs($root), 'Bridge &j;']] as [$doctype, $title]) {
                $started = microtime(true);
                $memory = memory_get_usage();
                try {
                    $result = json_encode($read($make($doctype, $title)));
                } catch (Throwable $e) {
                    $result = $e->getMessage();
                }
                // The name read proves the entity was reached; the laughs may instead be refused, which is as good.
                $this->assertMatchesRegularExpression('/Bridge|amplification/', (string) $result, "$kind: the file was neither read nor refused for its entities");
                $this->assertStringNotContainsString('root:', (string) $result, "$kind: a file was read through an entity");
                $this->assertLessThan(1000000, strlen((string) $result), "$kind: an entity was expanded past reason");
                $this->assertLessThan(10, microtime(true) - $started, $kind);
                $this->assertLessThan(64 * 1024 * 1024, memory_get_usage() - $memory, $kind);
            }
        }
        $this->assertSame('', $this->hits(), 'an address was fetched through an entity');
    }
}
