<?php

// RelaRiC - one piece of research from end to end for a demonstration's public account: the reading rooms with their
// seats, equipment and retrieval runs; the kinds of researcher; the account registered, verified and approved; a visit
// that is over, one confirmed and one asked for, with records brought; walk-ins; then the project, from its question
// through sources, notes, claims and plans to a report and the copies ordered. Invented, on the records the
// demonstration holds, through the services the forms use. No mail is sent. Once: all of it or none.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Mail\Outbox;
use App\Mail\WorkspaceMail;
use App\Models\Concept;
use App\Models\ReadingRoom;
use App\Models\ReadingRoomEquipment;
use App\Models\ReadingRoomSeat;
use App\Models\RecordResource;
use App\Models\Researcher;
use App\Models\ResearcherType;
use App\Models\ResearchProject;
use App\Models\RetrievalSchedule;
use App\Models\User;
use App\Relations\EntityKinds;
use App\Research\Annotations;
use App\Research\Bibliographies;
use App\Research\Bookings;
use App\Research\Claims;
use App\Research\Collections;
use App\Research\DataPlans;
use App\Research\Diary;
use App\Research\Funding;
use App\Research\Notebooks;
use App\Research\ProjectAnalysis;
use App\Research\ProjectReasoning;
use App\Research\Projects;
use App\Research\Reports;
use App\Research\Reproductions;
use App\Research\Researchers;
use App\Research\Retrieval;
use App\Research\SavedSearches;
use App\Research\Sources;
use App\Research\Studios;
use App\Support\Vocab;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoResearch extends Command
{
    protected $signature = 'relaric:demo:research';

    protected $description = 'Add reading rooms and one synthetic research project, end to end, for a demonstration\'s public account';

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) config('workspace.demo_account.email')));
        $user = $email === '' ? null : User::where('email', $email)->first();
        if ($user === null) {
            $this->error('This is not a demonstration installation (RELARIC_DEMO_EMAIL and its account): nothing was added.');

            return self::FAILURE;
        }
        if (Researcher::where('user_id', $user->id)->exists()) {
            $this->info('The account is a researcher already: nothing was added.');

            return self::SUCCESS;
        }
        $records = $this->records($user);
        if ($records->count() < 4) {
            $this->error('The demonstration holds fewer than four descriptions inside another: nothing was added.');

            return self::FAILURE;
        }
        // The notices are kept in the account; no mail leaves for an example.
        app()->instance(Outbox::class, new class extends Outbox
        {
            public function mail(User $to, WorkspaceMail $mail): bool
            {
                return false;
            }
        });
        auth()->login($user);
        DB::transaction(function () use ($user, $records) {
            [$room, $equipment] = $this->rooms($user);
            $this->register($user);
            $project = $this->project($user, $records);
            $this->visits($user, $project, $records, $room, $equipment);
        });
        $this->info('Added two reading rooms with their seats and equipment, the account as an approved researcher, its visits, and one research project from end to end. Take a new baseline (bin/demo-snapshot), or the next reset removes them.');

        return self::SUCCESS;
    }

    /** What the research reads: the choral society's records where the demonstration has them, else the first there are. */
    private function records(User $user): Collection
    {
        $current = fn () => RecordResource::where('institution_id', $user->institution_id)->whereNull('deleted_at');
        $society = $current()->whereNull('parent_id')->get()->first(fn ($r) => str_starts_with(EntityKinds::label($r), 'Riverside Choral Society'));
        $inside = $society ? $current()->whereIn('id', $society->descendantIds())->orderBy('id')->get()->filter(fn ($r) => str_starts_with(EntityKinds::label($r), 'Programme for'))->values() : collect();

        return ($inside->count() >= 4 ? $inside : $current()->whereNotNull('parent_id')->orderBy('id')->limit(8)->get())->filter(fn ($r) => EntityKinds::readable($user, $r))->take(8)->values();
    }

    /** @return array{0: ReadingRoom, 1: Collection<string, ReadingRoomEquipment>} */
    private function rooms(User $user): array
    {
        $term = fn (string $vocabulary, string $notation) => (Concept::notated(Vocab::BASE.$vocabulary.'/', $notation) ?? throw new RuntimeException("no term $vocabulary/$notation"))->id;
        $common = ['institution_id' => $user->institution_id, 'advance_booking_days' => 60, 'cancellation_hours' => 24, 'days_open' => [1, 2, 3, 4, 5], 'is_active' => true];
        $main = ReadingRoom::create($common + ['name' => 'Main reading room', 'code' => 'RR1', 'description' => 'For papers, volumes and photographs.', 'amenities' => 'Lockers, wireless internet, power at every seat',
            'capacity' => 12, 'has_seat_management' => true, 'walk_ins_allowed' => true, 'walk_in_capacity' => 4, 'location' => 'Ground floor', 'operating_hours' => 'Monday to Friday, 08:30 to 16:30',
            'rules' => "Pencils only.\nBags and coats go in a locker.\nOne folder open at a time.\nAsk before you photograph.", 'max_booking_hours' => 8, 'opening_time' => '08:30', 'closing_time' => '16:30']);
        $maps = ReadingRoom::create($common + ['name' => 'Maps and film room', 'code' => 'RR2', 'description' => 'Large tables for maps and plans, and the film readers.', 'amenities' => 'Large tables, dimmed light',
            'capacity' => 4, 'has_seat_management' => true, 'walk_ins_allowed' => false, 'walk_in_capacity' => 0, 'location' => 'First floor', 'operating_hours' => 'Monday to Friday, 09:00 to 15:00',
            'rules' => 'Staff unroll and put away the maps.', 'max_booking_hours' => 4, 'opening_time' => '09:00', 'closing_time' => '15:00']);
        foreach ([[$main, 'A', 8, 'standard', 'Window side'], [$main, 'Q', 2, 'quiet', 'Quiet corner'], [$main, 'W', 1, 'accessible', 'By the door'], [$main, 'C', 1, 'computer', 'By the desk'], [$maps, 'M', 2, 'oversize', 'Map tables'], [$maps, 'F', 2, 'microfilm', 'Film readers']] as [$room, $prefix, $count, $type, $zone]) {
            for ($i = 1; $i <= $count; $i++) {
                ReadingRoomSeat::create(['reading_room_id' => $room->id, 'seat_number' => $prefix.$i, 'seat_label' => "$zone $prefix$i", 'seat_type_id' => $term(vocabulary: 'seat-type', notation: $type), 'zone' => $zone,
                    'has_power' => true, 'has_lamp' => $room->is($main), 'has_computer' => $type === 'computer', 'has_magnifier' => $type === 'oversize', 'is_active' => true, 'position' => ReadingRoomSeat::where('reading_room_id', $room->id)->count() + 1]);
            }
        }
        foreach ([[$main, 'Morning run', '09:00'], [$main, 'Afternoon run', '13:30'], [$maps, 'Map run', '09:30']] as [$room, $name, $time]) {
            RetrievalSchedule::create(['reading_room_id' => $room->id, 'name' => $name, 'retrieval_time' => $time, 'cutoff_minutes_before' => 30, 'max_items_per_run' => 20, 'storage_location' => 'Strongroom 1', 'is_active' => true]);
        }
        $equipment = collect();
        foreach ([['film', $maps, 'Microfilm reader 1', 'MF-1', 'microfilm-reader', 'good', 2, true], ['fiche', $maps, 'Microfiche reader', 'MF-2', 'microfiche-reader', 'needs-repair', 2, true], ['light', $maps, 'Light box for negatives', 'LB-1', 'light-box', 'excellent', 2, false],
            ['scanner', $main, 'Overhead book scanner', 'SC-1', 'scanner', 'good', 2, true], ['camera', $main, 'Copy stand for a camera', 'CS-1', 'camera-stand', 'good', 4, false], ['cradle', $main, 'Book cradle, large', 'BC-1', 'book-cradle', 'fair', 8, false], ['magnifier', $main, 'Magnifier with lamp', 'MG-1', 'magnifier', 'good', 8, false]] as [$key, $room, $name, $code, $type, $condition, $hours, $training]) {
            $equipment[$key] = ReadingRoomEquipment::create(['reading_room_id' => $room->id, 'name' => $name, 'code' => $code, 'equipment_type_id' => $term(vocabulary: 'equipment-type', notation: $type), 'condition_id' => $term('equipment-condition', $condition),
                'location' => $room->name, 'requires_training' => $training, 'max_booking_hours' => $hours, 'booking_increment_minutes' => 30, 'next_maintenance_on' => now()->addMonths(6)->toDateString(), 'is_available' => $condition !== 'needs-repair']);
        }
        app(Bookings::class)->maintain($user, $equipment['scanner'], ['description' => 'Glass cleaned and colours set again.', 'condition' => 'good', 'next_maintenance_on' => now()->addMonths(6)->toDateString()]);
        foreach ([['General reader', 'GEN', 30, 8, 6, false, 12, 'For anyone with a question.'], ['Academic researcher', 'ACA', 60, 8, 12, true, 24, 'Staff and postgraduates of a university.'], ['Family historian', 'FAM', 30, 4, 6, false, 12, 'For work on a family.']] as $i => [$name, $code, $ahead, $hours, $materials, $verify, $months, $text]) {
            ResearcherType::create(['institution_id' => $user->institution_id, 'name' => $name, 'code' => $code, 'description' => $text, 'max_booking_days_advance' => $ahead, 'max_booking_hours_per_day' => $hours, 'max_materials_per_booking' => $materials,
                'can_remote_access' => $verify, 'can_request_reproductions' => true, 'can_export_data' => true, 'requires_id_verification' => $verify, 'auto_approve' => false, 'expiry_months' => $months, 'priority_level' => 0, 'is_active' => true, 'position' => $i + 1]);
        }

        return [$main, $equipment];
    }

    private function register(User $user): void
    {
        $researchers = app(Researchers::class);
        $researcher = $researchers->register($user, ['title' => 'Ms', 'first_name' => 'Louise', 'last_name' => 'Demonstration', 'phone' => '021 555 0300', 'cellphone' => '082 555 0300', 'affiliation' => 'academic',
            'institution' => 'University of Riverside (synthetic)', 'department' => 'History', 'position' => 'Doctoral candidate', 'research_interests' => 'Amateur music, town life, associations',
            'current_project' => 'Singing in Riverside', 'id_type' => 'student-card', 'id_number' => 'DEMO-0001', 'researcher_type_id' => ResearcherType::where(['institution_id' => $user->institution_id, 'code' => 'ACA'])->value('id')]);
        $researchers->verify($researcher, $user, ['type' => 'id-document', 'status' => 'verified', 'document_type' => 'Student card', 'document_reference' => 'DEMO-0001', 'notes' => 'Invented for the demonstration.']);
        $researchers->verify($researcher, $user, ['type' => 'institutional-letter', 'status' => 'verified', 'document_type' => 'Letter from the supervisor']);
        $researchers->approve($researcher->refresh(), $user);
    }

    private function project(User $user, Collection $records): ResearchProject
    {
        $projects = app(Projects::class);
        $day = fn (int $days) => now()->addDays($days)->toDateString();
        $title = fn (int $i) => EntityKinds::label($records[$i]);
        $project = $projects->create($user, ['title' => 'Singing in Riverside: a choral society and its town (synthetic)', 'description' => 'Who sang, what they sang and where, read from the society\'s own programmes.',
            'project_type' => 'dissertation', 'affiliation' => 'University of Riverside (synthetic)', 'supervisor' => 'Prof S. Petersen (synthetic)', 'start_date' => $day(-120), 'expected_end_date' => $day(400), 'status' => 'active', 'visibility' => 'collaborators']);

        // The question, sharpened once, with why.
        $studios = app(Studios::class);
        $studios->saveBrief($user, $project, ['broad_topic' => 'Amateur music in small towns', 'primary_question' => 'What did the society sing?', 'research_gap' => 'City choirs are studied; small towns are not.']);
        $studios->saveBrief($user, $project, ['broad_topic' => 'Amateur music in small towns', 'problem_statement' => 'We know little of how a town\'s singing changed as the town did.', 'research_gap' => 'City choirs are studied; small towns are not.',
            'primary_question' => 'How did the society\'s repertoire change, and with whom did it sing?', 'secondary_questions' => "Which churches and schools took part?\nWhy did it end?", 'hypothesis' => 'The society lasted because it kept singing with others.',
            'scope_boundaries' => 'The society\'s own programmes; not the press.', 'key_definitions' => 'Repertoire: the works named in a programme.', 'assumptions' => 'What was printed was sung.', 'bias_risks' => 'A programme shows the plan, not the evening.',
            'change_reason' => 'The programmes name partners as well as works, so the question now asks about both.']);

        // The people, the plan and the money.
        foreach ([['Louise Demonstration', 'researcher', true, 'Reading, analysis and writing'], ['Prof S. Petersen (synthetic)', 'advisor', false, 'Supervision'], ['L. Maseko (synthetic)', 'student', false, 'Copying out the programmes']] as [$name, $role, $lead, $note]) {
            $projects->saveTeamMember($user, $project, ['person_name' => $name, 'role' => $role, 'is_lead' => $lead, 'affiliation' => 'University of Riverside (synthetic)', 'contribution_note' => $note, 'start_date' => $day(-120)]);
        }
        foreach ([['Question agreed with the supervisor', 'decision-point', 'completed', -100, 100], ['Programmes read and noted', 'milestone', 'in-progress', 20, 60], ['Draft chapter', 'deliverable', 'planned', 90, 0], ['Paper at the regional history day', 'dissemination', 'planned', 180, 0]] as $i => [$name, $type, $status, $due, $done]) {
            $projects->saveMilestone($user, $project, ['title' => $name, 'milestone_type' => $type, 'status' => $status, 'due_date' => $day($due), 'progress_pct' => $done, 'sort_order' => $i + 1]);
        }
        $plans = app(DataPlans::class);
        $plan = $plans->createPlan($user, $project, ['title' => 'Data plan: singing in Riverside', 'contact_name' => 'Louise Demonstration']);
        $plans->savePlan($user, $plan, ['sections' => $plan->sections()->pluck('section_key')->mapWithKeys(fn ($key, $i) => [$key => ['Notes and a table of works, partners and places, made from the programmes.', 'Kept with the project here, and exported as open files at the end.', 'No living person is named without their agreement.'][$i % 3]])->all()]);
        $plans->saveApproval($user, $project, ['title' => 'Interviews with former members', 'approval_type' => 'human-subjects', 'reference_number' => 'DEMO-ETH-12', 'committee_name' => 'Research ethics committee (synthetic)', 'status' => 'approved', 'decision_date' => $day(-90), 'expiry_date' => $day(275), 'data_sensitivity' => 'personal', 'dmp_id' => $plan->id]);
        app(Funding::class)->save($user, $project, ['title' => 'Local history bursary', 'funder_name' => 'Riverside Heritage Trust (synthetic)', 'funder_type' => 'foundation', 'award_reference' => 'DEMO-RHT-7', 'amount' => '25000', 'currency' => 'ZAR', 'status' => 'awarded', 'start_date' => $day(-60), 'end_date' => $day(300), 'dmp_id' => $plan->id]);

        // Finding and gathering: a saved search, a collection, sources weighed, a bibliography.
        $search = app(SavedSearches::class)->save($user, ['name' => 'Concerts in the town hall', 'search_query' => 'concert', 'description' => 'Every description that names a concert.', 'alert_enabled' => false]);
        $collections = app(Collections::class);
        $collection = $collections->save($user, ['name' => 'Programmes to read', 'description' => 'In the order I read them.']);
        foreach ($records as $i => $record) {
            $collections->add($user, $collection, $record, $i === 0 ? 'Read twice; the works are listed in full.' : null);
        }
        $bibliographies = app(Bibliographies::class);
        $bibliography = $bibliographies->save($user, ['name' => 'Singing in Riverside', 'description' => 'Sources and reading.', 'citation_style' => 'chicago']);
        foreach ($records->take(4) as $record) {
            $bibliographies->addRecord($user, $bibliography, $record);
        }
        $bibliographies->addEntry($user, $bibliography, ['entry_type' => 'book', 'title' => 'Town choirs and their audiences (an invented title)', 'authors' => 'Example, A.', 'date' => '2011', 'publisher' => 'Synthetic Press']);
        foreach ([$search, $collection, $bibliography] as $thing) {
            $projects->assign($user, $thing, $project);
        }
        foreach ([[0, 'primary', 'original', 'complete', 85, 'Printed for the evening itself.'], [1, 'primary', 'original', 'partial', 60, 'The back page is missing.']] as [$i, $kind, $form, $whole, $trust, $why]) {
            app(Sources::class)->assess($user, $records[$i], ['source_kind' => $kind, 'source_form' => $form, 'completeness' => $whole, 'trust_score' => $trust, 'rationale' => $why, 'bias_context' => 'Written by the society, about the society.']);
        }

        // Reading: annotations, a notebook, the diary.
        $annotations = [];
        foreach ([[0, 'note', 'Two parts', 'The evening had two parts: large works first, songs after.'], [1, 'note', 'Traditional songs', 'Traditional songs stand beside the large works.'], [2, 'tag', 'Church choir', 'Sung together with a church choir.']] as [$i, $type, $head, $text]) {
            $annotations[] = $annotation = app(Annotations::class)->save($user, $records[$i], ['annotation_type' => $type, 'title' => $head, 'content' => $text, 'tags' => 'repertoire, partners', 'visibility' => 'private', 'collection_id' => $collection->id]);
            $projects->assign($user, $annotation, $project);
        }
        $notebooks = app(Notebooks::class);
        $notebook = $notebooks->save($user, ['title' => 'Reading notes', 'summary' => 'What I found, programme by programme.', 'cover_iri' => $records[0]->iri]);
        $notebooks->addItem($user, $notebook, ['item_type' => 'note', 'title' => 'How to read a programme', 'body' => 'Note the works, the partners, the hall and who conducted. What is not named matters too.', 'pinned' => true]);
        $notebooks->addItem($user, $notebook, ['item_type' => 'source-pin', 'title' => $title(0), 'iri' => $records[0]->iri, 'body' => 'Start here.']);
        $notebooks->addItem($user, $notebook, ['item_type' => 'saved-query', 'title' => $search->name, 'saved_search_id' => $search->id]);
        foreach ([[-14, 'manual', 'First day with the programmes', 'Read four. The partners are printed in small type under the works.', 240], [-7, 'reflection', 'The question has moved', 'It is less about what they sang than with whom.', 45], [-2, 'milestone', 'Half the programmes read', 'The table of works has its first forty rows.', 180]] as [$when, $type, $head, $text, $minutes]) {
            app(Diary::class)->save($user, ['entry_date' => $day($when), 'entry_type' => $type, 'title' => $head, 'content' => $text, 'time_spent_minutes' => $minutes, 'tags' => 'riverside']);
        }

        // Arguing: a hypothesis and claims, each with its evidence; one is contested.
        $claims = app(Claims::class);
        $hypothesis = $claims->saveHypothesis($user, $project, ['statement' => 'The society lasted because it kept singing with others.', 'status' => 'testing', 'tags' => 'partners']);
        $claims->attachToHypothesis($user, $hypothesis, ['source_type' => 'record', 'iri' => $records[2]->iri, 'relationship' => 'supports', 'confidence' => '0.7', 'note' => 'A shared evening.']);
        foreach ([['The society shared its concerts with a church choir.', 'supported', 'high', 2, 'supports', 'The programme names the choir.'], ['The large works were left out in the later years.', 'contested', 'low', 1, 'refutes', 'This one still names them.'], ['The town hall was its usual stage.', 'working', 'medium', 0, 'supports', 'The hall is named on the front.']] as [$text, $status, $level, $i, $relationship, $note]) {
            $claim = $claims->save($user, $project, ['text' => $text, 'claim_type' => 'claim', 'status' => $status, 'confidence_level' => $level, 'evidence_type' => 'archival-record', 'researcher_notes' => 'Check against the minutes.']);
            $claims->attach($user, $claim, ['source_type' => 'record', 'iri' => $records[$i]->iri, 'relationship' => $relationship, 'note' => $note]);
        }
        $claims->attach($user, $claim, ['source_type' => 'annotation', 'source_id' => $annotations[0]->id, 'relationship' => 'supports']);
        app(ProjectReasoning::class)->saveDecision($user, $project, ['decision_type' => 'question-reformulation', 'summary' => 'Ask about partners as well as works', 'reason' => 'The programmes name both.', 'decided_at' => $day(-7)]);
        app(ProjectReasoning::class)->saveDecision($user, $project, ['decision_type' => 'exclusion', 'summary' => 'Leave the newspapers for later', 'reason' => 'They need a study of their own.', 'decided_at' => $day(-5)]);

        // Seeing it: the timeline, the map and the project as it stood.
        $analysis = app(ProjectAnalysis::class);
        foreach ([['The society is founded', '1948-01-01', null], ['Spring concert', '1958-09-20', null], ['The last concert', '1994-01-01', null]] as $i => [$label, $from, $to]) {
            $analysis->saveEvent($user, $project, ['label' => $label, 'date_start' => $from, 'date_end' => $to, 'date_type' => 'event', 'position' => $i + 1]);
        }
        foreach ([['Riverside Town Hall (invented place)', -33.93, 18.86], ['Riverside Methodist Church (invented place)', -33.94, 18.87]] as [$label, $latitude, $longitude]) {
            $analysis->savePoint($user, $project, ['label' => $label, 'latitude' => $latitude, 'longitude' => $longitude, 'place_name' => 'Riverside']);
        }
        $analysis->snapshot($user, $project, ['title' => 'After the first reading', 'description' => 'Before the interviews.']);

        // Telling it: a draft, a report, what will come of it, and the copies for the chapter.
        $draft = $studios->saveDoc($user, $project, ['title' => 'Chapter 3: Singing together', 'doc_type' => 'thesis-chapter']);
        $studios->saveSection($user, $draft, ['heading' => 'An evening in the town hall', 'body' => 'The programmes are small, and they are generous: they say who stood beside the society on the stage.']);
        $studios->saveSection($user, $draft, ['heading' => 'Partners', 'body' => 'Churches and schools return through the years.']);
        $report = app(Reports::class)->create($user, ['title' => 'Progress report: singing in Riverside', 'template_type' => 'research-summary', 'project_id' => $project->id, 'description' => 'For the supervisor.']);
        app(Reports::class)->saveSection($user, $report, ['section_type' => 'text', 'title' => 'Where the work stands', 'content' => 'Half the programmes are read. The question now asks about partners as well as works.']);
        $projects->saveOutput($user, $project, ['output_type' => 'thesis', 'title' => 'Singing in Riverside', 'authors' => 'Demonstration, L.', 'status' => 'planned']);
        $projects->saveOutput($user, $project, ['output_type' => 'dataset', 'title' => 'Works, partners and places in the programmes', 'authors' => 'Demonstration, L.', 'status' => 'planned']);
        $copies = app(Reproductions::class);
        $request = $copies->create($user, ['purpose' => 'Two figures for chapter 3', 'intended_use' => 'A thesis', 'delivery_method' => 'download']);
        foreach ([0, 2] as $i) {
            $copies->addItem($user, $request, $records[$i], ['reproduction_type' => 'scan', 'format' => 'TIFF', 'resolution' => '600 dpi', 'quantity' => 1, 'page_range' => 'Front page']);
        }
        $copies->submit($user, $request);

        return $project;
    }

    /** A visit that is over, one confirmed, one still to be confirmed; equipment with them; and people who walked in. */
    private function visits(User $user, ResearchProject $project, Collection $records, ReadingRoom $room, Collection $equipment): void
    {
        $bookings = app(Bookings::class);
        $retrieval = app(Retrieval::class);
        $open = fn (int $days) => $this->weekday(CarbonImmutable::today(config('workspace.timezone'))->addDays($days), $days < 0 ? -1 : 1)->toDateString();
        $book = fn (string $day, string $from, string $to, array $ids, string $why) => $bookings->book($user, ['reading_room_id' => $room->id, 'booking_date' => $day, 'start_time' => $from, 'end_time' => $to, 'purpose' => $why, 'rules_acknowledged' => 1], $ids);
        foreach (['Thandi', 'Marius'] as $i => $name) {
            $visitor = $bookings->walkIn($user, $room, ['first_name' => $name, 'last_name' => 'Visitor (synthetic)', 'purpose' => $i ? 'To see what is here' : 'A family name in the registers', 'rules_acknowledged' => 1]);
            $i === 0 && $bookings->walkOut($user, $visitor);
        }

        // A booking is only for a day to come, so the visit that is over is booked ahead, worked through, then dated back.
        $past = $book($open(3), '09:00', '12:00', $records->take(2)->pluck('id')->all(), 'The first reading');
        $bookings->confirm($user, $past);
        $bookings->checkIn($user, $past->refresh());
        foreach ($past->materials()->get() as $i => $asked) {
            foreach (['retrieved', 'delivered'] as $step) {
                $retrieval->setStatus($user, $asked->refresh(), $step);
            }
            $retrieval->handoff($user, $asked->refresh(), ['handoff_type' => 'checkout', 'condition' => 'good', 'signature_confirmed' => 1, 'from_location' => 'Strongroom 1', 'to_location' => $room->name]);
            if ($i === 0) {
                $retrieval->write($user, $asked, ['body' => 'May I photograph the front page?'], false);
                $retrieval->write($user, $asked, ['body' => 'Yes, without a flash. The copy stand is free.'], true);
            }
        }
        $bookings->checkOut($user, $past->refresh());
        $then = $open(-14);
        $past->refresh()->update(['booking_date' => $then, 'checked_in_at' => "$then 09:05", 'checked_out_at' => "$then 11:50"]);

        $next = $book($open(8), '09:00', '13:00', $records->slice(2, 3)->pluck('id')->all(), 'The programmes sung with others');
        $bookings->confirm($user, $next);
        $bookings->bookEquipment($user, $equipment['camera'], ['booking_date' => $open(8), 'start_time' => '10:00', 'end_time' => '12:00', 'purpose' => 'Photographs of the partners\' names', 'booking_id' => $next->id]);
        $later = $book($open(22), '10:00', '15:00', $records->slice(3, 2)->pluck('id')->all(), 'Checking the later years');
        $bookings->bookEquipment($user, $equipment['scanner'], ['booking_date' => $open(22), 'start_time' => '11:00', 'end_time' => '12:00', 'purpose' => 'Two pages for the chapter', 'booking_id' => $later->id]);
        foreach ([$past, $next, $later] as $booking) {
            app(Projects::class)->assign($user, $booking->refresh(), $project);
        }
    }

    private function weekday(CarbonImmutable $day, int $step): CarbonImmutable
    {
        while ($day->isWeekend()) {
            $day = $day->addDays($step);
        }

        return $day;
    }
}
