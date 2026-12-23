<?php

// RelaRiC - the synthetic corpus S1 of OpenRiC CDKR Document 04 (methodology, section on corpora; roadmap 28i): a small
// university archive in two catalogues, with the cases a contextual lens must get right made on purpose, so each has a
// known answer. Distinct people who share a name; a department reorganised and an institution succeeded by another;
// an uncertain date interval; a place whose name changed; competing claims about one creator; a cycle of relations;
// two paths from the starting points to one unit; a historical inventory kept as evidence; restricted units in the
// middle of a path (an embargo, a community protocol, a security classification, alone and together); public,
// cleared and not-cleared staff accounts; a result frozen and then withdrawn from view by an embargo imposed after
// it; and a second catalogue with the same names, to show the first never reaches it.
//
// Made as the application makes records, through its own services. Never on a real installation: only into a
// database whose name ends in _dev, _devtest, _test, _capacity or _cdkr, and only once. Every name and record is made up.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\AgentService;
use App\Description\DateService;
use App\Description\NameService;
use App\Description\PlaceService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Discovery\Lens\Editions;
use App\Discovery\Lens\LensDefinition;
use App\Discovery\Lens\Lenses;
use App\Exchange\Import\ImportService;
use App\Models\Import;
use App\Models\Institution;
use App\Models\InventoryEdition;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Models\User;
use App\Relations\RelationService;
use App\Rights\Clearances;
use App\Rights\CommunityProtocols;
use App\Rights\Embargoes;
use App\Support\Vocab;
use App\Vocabulary\ConceptService;
use Illuminate\Console\Command;

class CdkrFixture extends Command
{
    protected $signature = 'relaric:cdkr-fixture {--password= : The password the fixture accounts sign in with (at least 12 characters)}';

    protected $description = 'Load the synthetic CDKR corpus S1 (two catalogues of a made-up university archive) into a development, test or capacity database';

    /** The first catalogue; the second is its namesake elsewhere. */
    public const FIRST = 'https://riverside-university.example.org';

    public const SECOND = 'https://hillcrest-college.example.org';

    private const SAFE = ['_dev', '_devtest', '_test', '_capacity', '_cdkr'];

    private const LEVEL = Vocab::BASE.'level-of-description/';

    private User $archivist;

    /** @var array<string, string> what was made, by its name in Document 04, => its IRI */
    public array $made = [];

    public function handle(): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! collect(self::SAFE)->contains(fn ($end) => str_ends_with($database, $end))) {
            $this->error('Refused: the CDKR fixture goes only into a database whose name ends in '.implode(', ', self::SAFE)."; this one is $database.");

            return self::FAILURE;
        }
        if (Institution::where('base_iri', self::FIRST)->exists()) {
            $this->error('The CDKR fixture is loaded already; it is kept, not loaded twice.');

            return self::FAILURE;
        }
        $password = (string) $this->option('password');
        if (strlen($password) < 12) {
            $this->error('Give --password, at least 12 characters, for the fixture accounts.');

            return self::INVALID;
        }

        $first = $this->catalogue('Riverside University Archives', self::FIRST, 'RUA', $password, true);
        $this->catalogue('Hillcrest College Archives', self::SECOND, 'HCA', $password, false);
        auth()->logout();

        $this->table(['Case', 'IRI'], collect($this->made)->map(fn ($iri, $case) => [$case, $iri])->values()->all());
        $this->info("Accounts (password as given): archivist@{$first}, cleared@{$first}, staff@{$first}; the public is anyone signed out.");

        return self::SUCCESS;
    }

    /** One catalogue. The first holds every case; the second only namesakes, for isolation. */
    private function catalogue(string $name, string $base, string $code, string $password, bool $cases): string
    {
        $host = parse_url($base, PHP_URL_HOST);
        $institution = Institution::create(['name' => $name, 'base_iri' => $base]);
        app(RoleService::class)->seedDefaults($institution);
        $accounts = app(AccountService::class);
        $this->archivist = $accounts->create($institution, 'Fixture archivist', "archivist@$host", $password);
        $accounts->grantTemplateRole($this->archivist, 'administrator');
        auth()->login($this->archivist);
        $holder = app(RepositoryService::class)->create($institution, $name, 'en', $code, $this->archivist);
        $records = app(RecordService::class);
        $agents = app(AgentService::class);
        $relations = app(RelationService::class);
        $dates = app(DateService::class);

        // Distinct people who share a name, told apart only by their dates and what they did.
        $smithA = $agents->create($institution, 'person', 'Smith, John', 'en', null, $this->archivist);
        $dates->add($smithA, ['property' => 'existence', 'normalized' => '1901/1975'], $this->archivist);
        $fonds = $records->create($institution, self::LEVEL.'fonds', 'Records of the Department of Botany', 'en', null, $holder, "$code-BOT", $this->archivist);
        $this->publish($holder, $smithA, $fonds);
        if (! $cases) {
            $this->made["Second catalogue: a namesake Smith, John ($name)"] = $smithA->iri;

            return $host;
        }
        $smithB = $agents->create($institution, 'person', 'Smith, John', 'en', null, $this->archivist);
        $dates->add($smithB, ['property' => 'existence', 'normalized' => '1932/2004'], $this->archivist);
        $this->made += ['Two people named Smith, John (1901-1975)' => $smithA->iri, 'Two people named Smith, John (1932-2004)' => $smithB->iri];

        // A department reorganised into a larger one, and the college succeeded by the university.
        $botany = $agents->create($institution, 'corporate-body', 'Department of Botany', 'en', null, $this->archivist);
        $biology = $agents->create($institution, 'corporate-body', 'School of Biological Sciences', 'en', null, $this->archivist);
        $college = $agents->create($institution, 'corporate-body', 'Riverside Agricultural College', 'en', null, $this->archivist);
        $university = $agents->create($institution, 'corporate-body', 'Riverside University', 'en', null, $this->archivist);
        $relations->create($botany, 'agent-temporal', $biology, [], $this->archivist);
        $relations->create($college, 'agent-temporal', $university, [], $this->archivist);
        $relations->create($college, 'agent-hierarchical', $botany, [], $this->archivist);
        $this->made += ['Reorganised department (Botany into Biological Sciences)' => $botany->iri, 'Successor institution (college to university)' => $university->iri];

        // Records, one with an uncertain date interval.
        $series = $records->create($institution, self::LEVEL.'series', 'Herbarium registers', 'en', $fonds, null, '1', $this->archivist);
        $dates->add($series, ['property' => 'creation', 'normalized' => '1945/1955', 'expressed' => 'about 1950', 'language' => 'en'], $this->archivist);
        $letters = $records->create($institution, self::LEVEL.'series', 'Correspondence of the head of department', 'en', $fonds, null, '2', $this->archivist);
        $this->made['Uncertain date interval (about 1950)'] = $series->iri;

        // Creators: one documented, one claimed against it and disputed, one proposed by a model and not reviewed.
        $relations->create($fonds, 'creation', $botany, [], $this->archivist);
        $claim = $relations->create($letters, 'creation', $smithA, [], $this->archivist);
        $reviewer = app(AccountService::class)->create($institution, 'Fixture reviewer', "reviewer@$host", $password);
        app(AccountService::class)->grantTemplateRole($reviewer, 'editor');
        $relations->assert($claim, $reviewer, false, 'The letters are signed by the later John Smith.', 'en');
        $relations->create($letters, 'creation', $smithB, [], null, ['origin' => 'model', 'label' => 'Handwriting comparison (synthetic)', 'confidence' => 0.62, 'basis' => 'Signature compared with the staff register.', 'basis_language' => 'en']);
        $this->made['Competing claims about one creator'] = $letters->iri;

        // A place whose name changed.
        $town = app(PlaceService::class)->create($institution, 'Kingsford', 'en', null, $this->archivist);
        app(NameService::class)->add($town, ['type' => 'historical', 'value' => 'Fort Albert', 'language' => 'en', 'used_to' => '1923'], $this->archivist);
        $relations->create($town, 'place', $series, [], $this->archivist);
        $this->made['Changed place name (Fort Albert, now Kingsford)'] = $town->iri;

        // A cycle: the head of department knew the curator, who knew the dean, who knew the head.
        $curator = $agents->create($institution, 'person', 'Naidoo, Priya', 'en', null, $this->archivist);
        $dean = $agents->create($institution, 'person', 'Mokoena, Thabo', 'en', null, $this->archivist);
        $relations->create($smithA, 'agent-associated', $curator, [], $this->archivist);
        $relations->create($curator, 'agent-associated', $dean, [], $this->archivist);
        $relations->create($dean, 'agent-associated', $smithA, [], $this->archivist);
        $this->made['A cycle of three associations'] = $curator->iri;

        // Two paths to one unit: the field notebooks are by the curator and about the department.
        $notebooks = $records->create($institution, self::LEVEL.'file', 'Field notebooks', 'en', $series, null, '1/1', $this->archivist);
        $relations->create($notebooks, 'creation', $curator, [], $this->archivist);
        $relations->create($notebooks, 'subject', $botany, [], $this->archivist);
        $this->made['Two paths from the starting points to one unit'] = $notebooks->iri;

        // Restricted units in the middle of a path, alone and together.
        $embargoed = $records->create($institution, self::LEVEL.'file', 'Staff disciplinary files', 'en', $letters, null, '2/1', $this->archivist);
        $protected = $records->create($institution, self::LEVEL.'file', 'Recordings of initiation songs', 'en', $letters, null, '2/2', $this->archivist);
        $classified = $records->create($institution, self::LEVEL.'file', 'Defence research contract', 'en', $letters, null, '2/3', $this->archivist);
        $all = $records->create($institution, self::LEVEL.'file', 'Contract recordings under embargo', 'en', $letters, null, '2/4', $this->archivist);
        foreach ([$embargoed, $protected, $classified, $all] as $unit) {
            $relations->create($unit, 'creation', $smithA, [], $this->archivist);
        }
        $after = $records->create($institution, self::LEVEL.'file', 'Expedition photographs', 'en', $letters, null, '2/5', $this->archivist);
        $relations->create($after, 'creation', $smithA, [], $this->archivist);
        $this->publish($smithB, $botany, $biology, $college, $university, $series, $letters, $town, $curator, $dean, $notebooks, $embargoed, $protected, $classified, $all, $after);

        $embargoes = app(Embargoes::class);
        foreach ([$embargoed, $all] as $unit) {
            $embargoes->impose($unit, ['type' => 'full', 'reason' => 'privacy', 'starts_on' => now()->subDay()->toDateString()], false, $this->archivist);
        }
        $subjects = app(ConceptService::class)->schemeOfKind($institution, 'subject');
        $rites = app(ConceptService::class)->create($subjects, ['label' => 'Initiation rites', 'language' => 'en']);
        foreach ([$protected, $all] as $unit) {
            $relations->create($unit, 'subject', $rites, [], $this->archivist);
        }
        app(CommunityProtocols::class)->setProtocol($rites, ['access_condition' => 'sacred-secret', 'label' => 'tk_s', 'region' => 'southern_africa'], $this->archivist);

        // Clearance: a registrar clears the archivist and one staff member; another staff member is not cleared.
        $clearances = app(Clearances::class);
        $secret = $clearances->levels($institution->id)->firstWhere('code', 'SECRET');
        $registrar = app(AccountService::class)->create($institution, 'Fixture registrar', "registrar@$host", $password);
        app(AccountService::class)->grantTemplateRole($registrar, 'administrator');
        $clearances->grant($registrar, $this->archivist, $secret, null, 'CDKR fixture');
        $cleared = app(AccountService::class)->create($institution, 'Cleared staff', "cleared@$host", $password);
        app(AccountService::class)->grantTemplateRole($cleared, 'editor');
        $clearances->grant($registrar, $cleared, $secret, null, 'CDKR fixture');
        $staff = app(AccountService::class)->create($institution, 'Staff, not cleared', "staff@$host", $password);
        app(AccountService::class)->grantTemplateRole($staff, 'editor');
        foreach ([$classified, $all] as $unit) {
            $clearances->classify($this->archivist, $unit, $secret, ['justification' => 'Defence contract']);
        }
        $this->made += ['Restricted in the middle: an embargo' => $embargoed->iri, 'Restricted in the middle: a community protocol' => $protected->iri,
            'Restricted in the middle: a classification' => $classified->iri, 'Restricted in the middle: all three' => $all->iri];

        // A historical inventory kept as evidence (ADR 0028).
        $this->inventory($institution, $holder, $code);

        // A public lens from the older John Smith, frozen for the public, then one of its units embargoed after the freeze.
        $lenses = app(Lenses::class);
        $lens = $lenses->save($this->archivist, ['schemaVersion' => LensDefinition::VERSION, 'title' => 'What John Smith (1901-1975) made, and who he knew', 'purpose' => 'CDKR fixture S1',
            'seeds' => [$smithA->iri], 'predicates' => [LensDefinition::iri('rico:hasCreator'), LensDefinition::iri('rico:isAgentAssociatedWithAgent')], 'direction' => 'both', 'depth' => 2,
            'assertionKinds' => ['documented', 'inferred', 'unknown'], 'reviewStatuses' => ['accepted', 'disputed', 'unreviewed']], 'research');
        $lenses->share($this->archivist, $lens, 'public');
        $edition = app(Editions::class)->freeze($this->archivist, $lenses->run($lens->refresh(), null), 'John Smith (1901-1975) in the Riverside University Archives', 'Fixture archivist', 'public');
        $embargoes->impose($after, ['type' => 'full', 'reason' => 'copyright', 'starts_on' => now()->subDay()->toDateString()], false, $this->archivist);
        $this->made += ['A public lens with every case on its paths' => $lens->iri, 'A result frozen, then a unit of it embargoed' => $edition->iri];

        return $host;
    }

    private function publish(...$entities): void
    {
        foreach ($entities as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->archivist);
        }
    }

    private function inventory(Institution $institution, Repository $holder, string $code): void
    {
        $xml = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <ead><eadheader><eadid>$code-INV-1958</eadid><filedesc><titlestmt><titleproper>Inventory of the Department of Botany, 1958</titleproper><author>Riverside Agricultural College</author></titlestmt><publicationstmt><publisher>Riverside Agricultural College</publisher><date>1958</date></publicationstmt></filedesc></eadheader>
            <archdesc level="fonds"><did><unittitle>Records of the Department of Botany</unittitle><unitid>$code-BOT</unitid></did>
            <dsc><c01 level="series"><did><unittitle>Herbarium books</unittitle><unitid>1</unitid><unitdate normal="1945/1958">1945-1958</unitdate></did><scopecontent><p>As listed by the college in 1958.</p></scopecontent></c01></dsc></archdesc></ead>
            XML;
        $import = Import::create(['institution_id' => $institution->id, 'user_id' => $this->archivist->id, 'format' => 'ead', 'source' => 'CDKR fixture S1', 'file_name' => 'inventory-1958.xml',
            'file_sha256' => hash('sha256', $xml), 'content' => $xml, 'language' => 'en', 'repository_id' => $holder->id,
            'options' => ['create_terms' => true, 'match_identifier' => true, 'keep_inventory' => true]]);
        app(ImportService::class)->run($import, true);
        $edition = InventoryEdition::where('import_id', $import->id)->firstOrFail();
        $this->made['A historical inventory kept as evidence (1958)'] = RecordResource::whereKey($edition->record_resource_id)->value('iri');
    }
}
