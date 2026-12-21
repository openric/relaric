<?php

// RelaRiC - example accessions, donor agreements, vendors and workflow tasks for a demonstration installation, so those pages open with
// something on them. Every person, firm, number and amount is invented and every name marked synthetic; everything goes
// through the services the forms use, so it is numbered, checked and audited as staff work is. Only on a demonstration
// (RELARIC_DEMO_EMAIL set), and once: all of it or none.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Description\AccessionAppraisalService;
use App\Description\AccessionService;
use App\Description\AgentService;
use App\Description\AgreementService;
use App\Description\ContactPointService;
use App\Description\WorkflowService;
use App\Models\Accession;
use App\Models\ContactPoint;
use App\Models\Identifier;
use App\Models\Institution;
use App\Models\RecordResource;
use App\Models\User;
use App\Models\Vendor;
use App\Relations\RelationService;
use App\Vendors\Vendors;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoCollections extends Command
{
    protected $signature = 'relaric:demo:collections';

    protected $description = 'Add synthetic accessions, donor agreements, vendors and workflow tasks to a demonstration installation';

    /** The first number seeded: when it is there, all of it is. */
    private const FIRST = 'DEMO-2026-001';

    public function handle(AccessionService $accessions, AccessionAppraisalService $appraisals, AgreementService $agreements, AgentService $agents, ContactPointService $contacts,
        RelationService $relations, Vendors $vendors, WorkflowService $workflows): int
    {
        $email = mb_strtolower(trim((string) config('workspace.demo_account.email')));
        $actor = $email === '' ? null : User::where('email', $email)->first();
        if ($actor === null) {
            $this->error('This is not a demonstration installation (RELARIC_DEMO_EMAIL and its account): nothing was added.');

            return self::FAILURE;
        }
        $institution = Institution::findOrFail($actor->institution_id);
        if (Identifier::where(['subject_table' => 'accessions', 'value' => self::FIRST, 'institution_id' => $institution->id])->exists()) {
            $this->info('The example accessions, agreements and vendors are there already.');

            return self::SUCCESS;
        }
        auth()->login($actor);
        $type = fn (string $notation) => ContactPoint::types()->firstWhere('notation', $notation)?->id;
        $day = fn (int $days) => now()->addDays($days)->toDateString();

        DB::transaction(function () use ($institution, $actor, $accessions, $appraisals, $agreements, $agents, $contacts, $relations, $vendors, $workflows, $type, $day) {
            $made = [];
            // number, title, donor and its kind, contact person, acquisition, priority, status, received, material from and to, scope, value
            foreach ([
                [self::FIRST, 'Marais family letters and photographs', 'Marais, Elsabe', 'person', ['Ms', 'Elsabe Marais', 'home'], 'gift', 'high', 'in-progress', -40, '1931', '1978', 'Letters between two sisters, with 120 photographs of the family farm.', '18500', 'deed-of-gift', 'active'],
                ['DEMO-2026-002', 'Minute books of the Hillcrest Reading Circle', 'Hillcrest Reading Circle', 'corporate-body', ['Mr', 'Thabo Mokoena', 'main-office'], 'deposit', 'medium', 'incomplete', -21, '1954', '1999', 'Six minute books and a register of members.', '9000', 'deed-of-deposit', 'active'],
                ['DEMO-2026-003', 'Architectural drawings of the Riverside town hall', 'Nel and Dlamini Architects', 'corporate-body', ['Dr', 'Nomsa Dlamini', 'work'], 'purchase', 'high', 'complete', -160, '1938', '1941', 'Forty-two drawings in ink on linen, with a specification.', '64000', 'purchase-agreement', 'active'],
                ['DEMO-2026-004', 'Glass negatives of the Riverside river crossing', 'Van Wyk, Hendrik', 'person', ['Prof', 'Hendrik van Wyk', 'work'], 'gift', 'low', 'incomplete', -6, '1908', '1915', 'Sixty glass plate negatives, some cracked, in their original boxes.', null, 'deed-of-gift', 'pending-signature'],
                ['DEMO-2026-005', 'Closed school registers, transferred', 'Riverside Primary School', 'corporate-body', ['Mrs', 'Fatima Adams', 'main-office'], 'transfer', 'medium', 'in-progress', -75, '1920', '1985', 'Admission registers that name children; closed in part.', null, 'transfer-agreement', 'draft'],
            ] as $i => [$number, $title, $donor, $kind, [$honorific, $person, $contact], $acquisition, $priority, $status, $received, $from, $to, $scope, $value, $agreementType, $agreementStatus]) {
                $accession = $accessions->register($institution, ['number' => $number, 'language' => 'en', 'acquisition_type' => $acquisition,
                    'resource_type' => $acquisition === 'transfer' ? 'public-transfer' : 'private-transfer', 'processing_status' => $status, 'processing_priority' => $priority,
                    'acquisition_date' => $day($received), 'material_start' => $from, 'material_end' => $to,
                    'values' => ['accession-title' => $title.' (synthetic)', 'accession-scope-and-content' => $scope, 'accession-archival-history' => 'Invented for the demonstration.'],
                    'event' => ['event_type' => 'physical-transfer', 'date' => $day($received), 'agent' => $person],
                    'donor_name' => $donor.' (synthetic)', 'donor_type' => $kind,
                    'donor_contact' => ['contact_type_id' => $type($contact), 'title' => $honorific, 'contact_person' => $person, 'telephone' => '021 555 01'.(10 + $i),
                        'cellphone' => '082 555 01'.(10 + $i), 'email' => 'donor'.($i + 1).'@demo.invalid', 'city' => 'Riverside']], $actor);
                if ($value !== null) {
                    $appraisals->value($accession, ['type' => 'initial', 'method' => 'market', 'monetary_value' => $value, 'currency' => 'ZAR', 'valued_on' => $day($received + 5), 'valuer' => 'R. Isaacs (synthetic)'], $actor);
                    $appraisals->save($accession, null, ['type' => 'archival', 'significance' => $priority, 'recommendation' => 'accept', 'appraised_on' => $day($received + 4),
                        'summary' => 'Fits the collecting policy, and nothing like it is held.'], $actor);
                }
                $signed = $agreementStatus === 'active';
                $agreement = $agreements->create($institution, 'DEMO-AGR-00'.($i + 1), $agreementType, $title.' (synthetic)', 'en', $actor);
                $agreements->update($agreement, ['number' => 'DEMO-AGR-00'.($i + 1), 'type' => $agreementType, 'status' => $agreementStatus, 'has_financial_terms' => $agreementType === 'purchase-agreement',
                    'purchase_amount' => $agreementType === 'purchase-agreement' ? $value : null, 'currency' => $agreementType === 'purchase-agreement' ? 'ZAR' : null,
                    'agreed_on' => $signed ? $day($received) : null, 'effective_on' => $signed ? $day($received) : null, 'expires_on' => $agreementType === 'deed-of-deposit' ? $day(25) : null,
                    'review_on' => $signed ? $day(200) : null, 'donor_signed_on' => $signed ? $day($received) : null, 'repository_signed_on' => $signed ? $day($received + 1) : null,
                    'donor_signature_name' => $signed ? $person : null, 'repository_representative' => 'Pieter Naudé (synthetic)', 'transfer_method' => 'By hand'], $actor);
                $agreements->describe($agreement, ['agreement-scope' => $scope, 'agreement-attribution' => 'Name the donor with every copy.'], 'en', $actor);
                $agreements->addRow($agreement, 'rights', ['right' => 'digitise', 'permission' => 'granted', 'applies_to_physical' => 1, 'applies_to_digital' => 1], $actor);
                $agreements->addRow($agreement, 'rights', ['right' => 'publish', 'permission' => 'conditional', 'conditions' => 'Ask the donor first.', 'requires_donor_approval' => 1], $actor);
                if ($acquisition === 'transfer') {
                    $agreements->addRow($agreement, 'restrictions', ['restriction_type' => 'closure', 'reason' => 'The registers name children who may still be alive.', 'starts_on' => $day($received), 'ends_on' => $day(3650), 'applies_to_all' => 1, 'is_active' => 1], $actor);
                }
                if ($agreementType === 'deed-of-deposit') {
                    $agreements->addReminder($agreement, ['type' => 'expiry-warning', 'subject' => 'The deposit ends soon: ask the donor to renew it', 'remind_on' => $day(20), 'advance_days' => '14'], $actor);
                }
                $relations->create($agreement, 'creation', $accessions->donors($accession)->first(), ['role' => 'donor'], $actor);
                $relations->create($agreement, 'documentation', $accession, [], $actor);
                $made[] = $accession;
            }

            // Tasks for the demonstration account, on the accessions just made; one waits in the pool.
            $workflow = $workflows->saveWorkflow($institution, null, ['name' => 'Accession processing (synthetic)', 'description' => 'Invented for the demonstration.', 'applies_to' => 'accession', 'notification_enabled' => false], $actor);
            foreach ([['Check the accession', 'review', "Number and donor correct\nExtent counted"], ['Approve the accession', 'approve', '']] as [$step, $stepType, $checklist]) {
                $workflows->saveStep($workflow, null, ['name' => $step, 'step_type' => $stepType, 'checklist' => $checklist, 'escalation_days' => '14'], $actor);
            }
            foreach ([['high', 2, 'The donor asks for the receipt this week.'], ['normal', 9, 'Count the minute books against the list.'], ['low', -3, 'The purchase is paid; check the drawings are all there.'], ['urgent', 1, null]] as $i => [$priority, $due, $note]) {
                $task = $workflows->start($made[$i], $actor, $workflow, $priority, $day($due));
                $note === null || $workflows->assign($task, $actor, $actor, $note);
                $i === 0 && $workflows->begin($task->refresh(), $actor);
            }

            // Records to send out: descriptions the demonstration holds already, none of them with a vendor.
            $records = RecordResource::where('institution_id', $institution->id)->whereNull('deleted_at')->whereNotNull('parent_id')->orderBy('created_at')->limit(4)->get();
            foreach ([
                ['Riverside Paper Conservation', 'company', 'active', ['Ms', 'Lindiwe Khumalo'], ['conservation' => '650', 'deacidification' => '400'], true, 'conservation', 'in-progress'],
                ['Hillcrest Bindery', 'company', 'active', ['Mr', 'Johannes Fourie'], ['binding' => '320', 'storage-materials' => null], false, 'binding', 'returned'],
                ['Clearview Digitisation Bureau', 'company', 'active', ['Mrs', 'Ayesha Patel'], ['digitisation' => '280', 'photography' => '450'], true, 'digitisation', 'pending-approval'],
                ['Botha, Willem, valuer', 'individual', 'pending-approval', ['Dr', 'Willem Botha'], ['valuation' => '900'], false, null, null],
            ] as $i => [$name, $kind, $status, [$honorific, $person], $services, $insured, $service, $reach]) {
                $agent = $agents->create($institution, $kind === 'individual' ? 'person' : 'corporate-body', $name.' (synthetic)', 'en', null, $actor);
                $contacts->save($agent, ['contact_type_id' => $type('work'), 'title' => $honorific, 'contact_person' => $person, 'telephone' => '021 555 02'.(10 + $i), 'cellphone' => '082 555 02'.(10 + $i),
                    'email' => 'vendor'.($i + 1).'@demo.invalid', 'city' => 'Riverside', 'is_primary' => true], null, $actor);
                $vendor = $vendors->create($agent, ['vendor_type' => $kind, 'status' => $status, 'is_preferred' => $i === 0, 'quality_rating' => $status === 'active' ? (string) (5 - $i) : '',
                    'has_insurance' => $insured, 'insurance_provider' => $insured ? 'Riverside Mutual (synthetic)' : '', 'insurance_expiry_date' => $insured ? $day(240) : '', 'insurance_coverage_amount' => $insured ? '500000' : '',
                    'services' => array_map(fn ($rate) => ['offered' => 1, 'hourly_rate' => $rate, 'currency' => $rate === null ? null : 'ZAR'], $services)], $actor);
                if ($service === null || ! ($record = $records->get($i))) {
                    continue;
                }
                $work = $vendors->request($vendor, ['service_type' => $service, 'request_date' => $day(-30 + 10 * $i), 'estimated_cost' => (string) (4200 + 900 * $i), 'actual_cost' => $reach === 'returned' ? '4950' : null,
                    'currency' => 'ZAR', 'internal_notes' => 'Invented for the demonstration.'], $actor);
                $vendors->addItem($work, $record, ['condition_before_grade' => 'fair', 'condition_before' => 'Edges torn, spine loose.', 'declared_value' => '5000', 'service_description' => 'As quoted.'], $actor);
                foreach (['approved', 'dispatched', 'in-progress', 'completed', 'returned'] as $step) {
                    if ($reach === 'pending-approval') {
                        break;
                    }
                    $vendors->setStatus($work->refresh(), $step, null, $actor);
                    if ($step === $reach) {
                        break;
                    }
                }
            }
        });
        $this->info('Added '.Accession::whereNull('deleted_at')->where('institution_id', $institution->id)->count().' accessions in all, with their donors and agreements, '
            .Vendor::where('institution_id', $institution->id)->count().' vendors and four workflow tasks. Take a new baseline (bin/demo-snapshot), or the next reset removes them.');

        return self::SUCCESS;
    }
}
