<?php

use App\Models\{Group, Menu, Permission, Submenu, User, LabParameter, LabReferenceRange, PathologyTestParameter, MicrobiologyAntibioticMapping};
use App\Services\Laboratory\PathologyMasterRegistry;
use Database\Seeders\PathologyMasterMenuSeeder;
use Illuminate\Support\Facades\{DB, Schema};

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.timezone' => 'Africa/Nairobi']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) (require $path)->up();
    (require database_path('migrations/2026_10_24_080000_create_diagnostic_masters.php'))->up();
    $before = Schema::getTableListing();
    (require database_path('migrations/2026_10_24_100000_create_pathology_masters.php'))->up();
    expect(array_diff(Schema::getTableListing(), $before))->toHaveCount(12);
    (require database_path('migrations/2026_10_25_100000_add_lab_reference_range_approval.php'))->up();
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-24 10:00:00', 'Africa/Nairobi'));
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    Menu::create(['name' => 'Clinical', 'is_active' => true]);
    $this->seed(PathologyMasterMenuSeeder::class);
    $this->permission = Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'pathology-master.index'))->firstOrFail();
    $this->user = User::create(['username' => 'lab-config-test', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    $this->records = []; $this->payloads = [];
    foreach (PathologyMasterRegistry::MODULES as $key => $definition) {
        $data = [];
        foreach ($definition['fields'] as $field) {
            $kind = rtrim($field['kind'], '?'); $name = $field['name'];
            if (str_ends_with($field['kind'], '?')) { $data[$name] = null; continue; }
            $data[$name] = match ($kind) {
                'code' => strtoupper(substr(str_replace('-', '', $key), 0, 15)).'001',
                'string' => $name === 'unit' ? 'synthetic-unit' : 'Synthetic '.$field['label'],
                'bool' => $field['options'], 'uint', 'small' => 0, 'biguint' => '1',
                'enum' => $field['options'][0], 'date' => '2026-11-01',
                'fk' => $this->records[$field['options']]->id,
                default => '0.00',
            };
        }
        if ($key === 'parameters') $data['unit'] = 'synthetic-unit';
        if ($key === 'methods') $data['unit'] = 'synthetic-unit';
        if ($key === 'reference-ranges') $data = [...$data, 'lower_limit' => '-1.123456', 'upper_limit' => '1.987654'];
        if ($key === 'antibiotic-mappings') $data = [...$data, 'interpretation_standard' => 'SYNTHETIC-TEST-ONLY', 'standard_version' => 'TEST-1', 'effective_from' => '2026-11-01', 'susceptible_max' => '1.000001'];
        if ($key === 'group-series') $data['is_active'] = false;
        $this->payloads[$key] = $data;
        $this->records[$key] = $definition['model']::create($data);
    }
});

dataset('laboratory components', array_keys(PathologyMasterRegistry::MODULES));

test('each laboratory component supports create read edit activation directory search and sorting', function (string $module) {
    $definition = app(PathologyMasterRegistry::class)->get($module);
    $payload = $this->payloads[$module];
    if ($definition['code']) $payload[$definition['code']] .= 'NEW';
    if ($definition['name']) $payload[$definition['name']] .= ' New';
    if ($module === 'test-parameters') {
        $parameter = LabParameter::create([...$this->payloads['parameters'], 'parameter_code' => 'EXTRA-PARAMETER']);
        $payload['lab_parameter_id'] = $parameter->id;
    }
    $response = $this->postJson(route('pathology-master.'.$module.'.store'), $payload)->assertCreated();
    $id = $response->json('id');
    $this->getJson(route('pathology-master.'.$module.'.show', $id))->assertOk()->assertJsonPath('data.id', $id);
    $this->putJson(route('pathology-master.'.$module.'.update', $id), $payload)->assertOk();
    $this->getJson(route('pathology-master.'.$module.'.index', ['draw' => 2, 'length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']]]))
        ->assertOk()->assertJsonPath('draw', 2)->assertJsonStructure(['recordsTotal', 'recordsFiltered', 'data']);
    if ($definition['code']) $this->getJson(route('pathology-master.'.$module.'.index', ['search' => ['value' => $payload[$definition['code']]]]))->assertOk()->assertJsonCount(1, 'data');
    if ($module === 'reference-ranges') {
        $this->patchJson(route('pathology-master.'.$module.'.status', $id))->assertOk();
    } else {
        $this->patchJson(route('pathology-master.'.$module.'.status', $id))->assertOk();
        $this->patchJson(route('pathology-master.'.$module.'.status', $id))->assertOk();
    }
    $this->getJson(route('pathology-master.'.$module.'.index', ['is_active' => $payload['is_active'] ? 1 : 0]))->assertOk();
    $this->deleteJson('/clinical/pathology-master/'.$module.'/'.$id)->assertMethodNotAllowed();
})->with('laboratory components');

test('single Blade renders all twelve tabs with escaped controls and JavaScript that parses', function () {
    $response = $this->get(route('pathology-master.index'))->assertOk()->assertViewIs('pathology-master.index')->assertSee('Pathology Master Management')->assertSee('labBulkModal')->assertSee('Clinical');
    foreach (PathologyMasterRegistry::MODULES as $definition) $response->assertSee($definition['label']);
    $node = (new \Symfony\Component\Process\ExecutableFinder)->find('node');
    if ($node) {
        preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $response->getContent(), $scripts);
        foreach ($scripts[1] as $script) {
            if (trim($script) === '') continue;
            $process = new \Symfony\Component\Process\Process([$node, '--check']);
            $process->setInput($script)->setTimeout(10)->run();
            expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
        }
    }
});

test('codes mapping uniqueness prices and decimal limits are validated without financial transactions', function () {
    $this->postJson(route('pathology-master.groups.store'), $this->payloads['groups'])->assertUnprocessable()->assertJsonValidationErrors('group_code');
    $this->postJson(route('pathology-master.test-parameters.store'), $this->payloads['test-parameters'])->assertUnprocessable()->assertJsonValidationErrors('lab_parameter_id');
    foreach ([['standard_price' => '-1'], ['standard_price' => '1.001'], ['doctor_amount_percent' => '100.01'], ['pathology_group_id' => 99999]] as $invalid) {
        $this->putJson(route('pathology-master.tests.update', $this->records['tests']), [...$this->payloads['tests'], ...$invalid])->assertUnprocessable();
    }
    $this->putJson(route('pathology-master.tests.update', $this->records['tests']), [...$this->payloads['tests'], 'standard_price' => '9999999999.99'])->assertOk();
    expect($this->records['tests']->fresh()->standard_price)->toBe('9999999999.99');
    expect($this->records['reference-ranges']->fresh()->lower_limit)->toBe('-1.123456')->and(DB::table('journal_entries')->count())->toBe(0)
        ->and(DB::table('diagnostic_tests')->count())->toBe(0)->and(DB::table('consultations')->count())->toBe(0);
});

test('inactive parent masters cannot receive new assignments while old references remain readable', function () {
    $this->records['groups']->update(['is_active' => false]);
    $this->postJson(route('pathology-master.tests.store'), [...$this->payloads['tests'], 'service_code' => 'NEW'])->assertUnprocessable()->assertJsonValidationErrors('pathology_group_id');
    $this->putJson(route('pathology-master.tests.update', $this->records['tests']), $this->payloads['tests'])->assertOk();
    $this->getJson(route('pathology-master.tests.show', $this->records['tests']))->assertOk()->assertJsonPath('data.pathology_group.is_active', false);
    $this->getJson(route('pathology-master.lookups', ['kind' => 'groups']))->assertOk()->assertJsonCount(0, 'results');
    $this->getJson(route('pathology-master.lookups', ['kind' => 'groups', 'component' => 'tests', 'record_id' => $this->records['tests']->id]))->assertOk()->assertJsonCount(1, 'results');
    $this->records['parameters']->update(['is_active' => false]);
    $this->postJson(route('pathology-master.test-parameters.store'), $this->payloads['test-parameters'])->assertUnprocessable();
    $this->records['tests']->update(['is_active' => false]);
    $this->patchJson(route('pathology-master.tests.status', $this->records['tests']))->assertUnprocessable()->assertJsonValidationErrors('pathology_group_id');
});

test('lab foreign keys uniqueness and actual model relationships are enforced', function () {
    expect($this->records['groups']->tests()->count())->toBe(1)
        ->and($this->records['samples']->tests()->count())->toBe(1)
        ->and($this->records['tests']->testParameters()->count())->toBe(1)
        ->and($this->records['parameters']->referenceRanges()->count())->toBe(1)
        ->and($this->records['organisms']->antibioticMappings()->count())->toBe(1);
    expect(fn () => PathologyTestParameter::create($this->payloads['test-parameters']))->toThrow(\Illuminate\Database\QueryException::class);
    expect(fn () => \App\Models\PathologyTest::create([...$this->payloads['tests'], 'service_code' => 'INVALID-FK', 'pathology_group_id' => 99999]))->toThrow(\Illuminate\Database\QueryException::class);
    $this->postJson(route('pathology-master.external-laboratories.store'), $this->payloads['external-laboratories'])->assertUnprocessable()->assertJsonValidationErrors('laboratory_name');
});

test('reference ranges enforce inclusive age sex specimen method and effective applicability', function () {
    $range = [...$this->payloads['reference-ranges'], 'is_active' => true, 'sex' => 'male', 'age_min_days' => 0, 'age_max_days' => 10, 'effective_to' => '2026-11-30', 'method' => 'Synthetic method'];
    LabReferenceRange::create($range); // Pre-existing active fixture; HTTP cannot manufacture clinical approval.
    $this->postJson(route('pathology-master.reference-ranges.store'), $range)->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'sex' => 'all'])->assertUnprocessable();
    $created=$this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'sex' => 'female'])->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'age_min_days' => 10, 'age_max_days' => 20])->assertUnprocessable();
    $created=$this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'age_min_days' => 11, 'age_max_days' => 20])->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    $created=$this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'method' => 'Another synthetic method'])->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'method' => null])->assertUnprocessable();
    $created=$this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'effective_from' => '2026-12-01', 'effective_to' => null])->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'effective_from' => '2026-11-30', 'effective_to' => null])->assertUnprocessable();
});

test('reference ranges validate limits qualitative values units dates and specimen test mappings', function () {
    foreach ([['lower_limit' => '5', 'upper_limit' => '4'], ['age_min_days' => 10, 'age_max_days' => 9], ['effective_to' => '2026-01-01'], ['unit' => 'different-unit'], ['lower_limit' => '0.0000001']] as $invalid) {
        $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], ...$invalid])->assertUnprocessable();
    }
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'upper_limit' => null])->assertCreated();
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'lower_limit' => null])->assertCreated();
    $parameter = LabParameter::create([...$this->payloads['parameters'], 'parameter_code' => 'QUAL', 'result_type' => 'qualitative']);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'lab_parameter_id' => $parameter->id])->assertUnprocessable();
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'lab_parameter_id' => $parameter->id, 'lower_limit' => null, 'upper_limit' => null, 'reference_text' => 'Synthetic qualitative configuration'])->assertCreated();
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'lab_parameter_id' => $parameter->id, 'pathology_test_id' => $this->records['tests']->id, 'lower_limit' => null, 'upper_limit' => null, 'reference_text' => 'Synthetic'])->assertUnprocessable()->assertJsonValidationErrors('pathology_test_id');
});

test('already effective reference definitions cannot be overwritten and remain readable after deactivation', function () {
    $data = [...$this->payloads['reference-ranges'], 'is_active' => true, 'effective_from' => '2026-10-24'];
    $id = LabReferenceRange::create($data)->id;
    $this->putJson(route('pathology-master.reference-ranges.update', $id), [...$data, 'upper_limit' => '9'])->assertUnprocessable();
    $this->patchJson(route('pathology-master.reference-ranges.status', $id))->assertOk();
    $this->getJson(route('pathology-master.reference-ranges.show', $id))->assertOk()->assertJsonPath('data.is_active', false);
    $this->putJson(route('pathology-master.reference-ranges.update', $id), [...$data, 'is_active' => false, 'upper_limit' => '9'])->assertUnprocessable();
    expect(LabReferenceRange::findOrFail($id)->upper_limit)->toBe('1.987654');
});

test('specimen specific and test specific reference scopes remain distinct while generic overlaps are rejected', function () {
    $sample = \App\Models\LabSample::create([...$this->payloads['samples'], 'sample_code' => 'SECOND-SPECIMEN']);
    $range = [...$this->payloads['reference-ranges'], 'is_active' => true, 'lab_sample_id' => $this->records['samples']->id];
    LabReferenceRange::create($range);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'lab_sample_id' => $sample->id])->assertCreated();
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'lab_sample_id' => null])->assertUnprocessable();
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'pathology_test_id' => $this->records['tests']->id, 'lab_sample_id' => $sample->id])->assertUnprocessable()->assertJsonValidationErrors('lab_sample_id');
    // An inactive definition can retain the valid mapping without competing for active interpretation.
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$range, 'is_active' => false, 'pathology_test_id' => $this->records['tests']->id])->assertCreated();
    $this->putJson(route('pathology-master.parameters.update', $this->records['parameters']), [...$this->payloads['parameters'], 'unit' => 'changed-unit'])->assertUnprocessable()->assertJsonValidationErrors('unit');
});

test('susceptibility active settings require approved versioned method applicable values without inferred thresholds', function () {
    $data = [...$this->payloads['antibiotic-mappings'], 'is_active' => true];
    foreach ([['interpretation_standard' => null], ['standard_version' => null], ['effective_from' => null], ['unit' => 'wrong-unit'], ['susceptible_max' => '-1'], ['resistant_min' => '3', 'resistant_max' => '2']] as $invalid) {
        $this->postJson(route('pathology-master.antibiotic-mappings.store'), [...$data, ...$invalid])->assertUnprocessable();
    }
    $this->postJson(route('pathology-master.antibiotic-mappings.store'), $data)->assertCreated();
    $this->postJson(route('pathology-master.antibiotic-mappings.store'), [...$data, 'standard_version' => 'ANOTHER-VERSION'])->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    $this->postJson(route('pathology-master.antibiotic-mappings.store'), [...$data, 'is_active' => false, 'interpretation_standard' => null, 'standard_version' => null, 'susceptible_max' => null])->assertCreated();
});

test('bulk susceptibility saves and updates are atomic and preserve organism method context', function () {
    $antibiotic = \App\Models\MicrobiologyAntibiotic::create([...$this->payloads['antibiotics'], 'antibiotic_code' => 'SECOND']);
    $context = array_intersect_key($this->payloads['antibiotic-mappings'], array_flip(['microbiology_organism_id', 'microbiology_method_id', 'lab_sample_id']));
    $row = $this->payloads['antibiotic-mappings'];
    $invalid = $this->postJson(route('pathology-master.antibiotic-mappings.bulk'), [...$context, 'rows' => [$row, [...$row, 'microbiology_antibiotic_id' => $antibiotic->id, 'susceptible_max' => '-1']]])->assertUnprocessable()->assertJsonValidationErrors('rows.1.susceptible_max');
    expect(MicrobiologyAntibioticMapping::count())->toBe(1);
    $response = $this->postJson(route('pathology-master.antibiotic-mappings.bulk'), [...$context, 'rows' => [$row, [...$row, 'microbiology_antibiotic_id' => $antibiotic->id]]])->assertOk()->assertJsonCount(2, 'ids');
    $id = $response->json('ids.0');
    $this->postJson(route('pathology-master.antibiotic-mappings.bulk'), [...$context, 'rows' => [[...$row, 'id' => $id, 'standard_version' => 'TEST-2']]])->assertOk();
    $other = \App\Models\MicrobiologyOrganism::create([...$this->payloads['organisms'], 'organism_code' => 'SECOND']);
    $this->postJson(route('pathology-master.antibiotic-mappings.bulk'), [...$context, 'microbiology_organism_id' => $other->id, 'rows' => [[...$row, 'id' => $id]]])->assertUnprocessable()->assertJsonValidationErrors('rows.0.id');
});

test('group series is configuration only and has one active definition and exact unsigned integers', function () {
    $data = [...$this->payloads['group-series'], 'initial_number' => '18446744073709551615', 'is_active' => true];
    // SQLite cannot hold unsigned 64-bit values; verify the validator's upper rejection independently.
    $this->postJson(route('pathology-master.group-series.store'), [...$data, 'initial_number' => '18446744073709551616'])->assertUnprocessable();
    $data['initial_number'] = '9007199254740993';
    $id = $this->postJson(route('pathology-master.group-series.store'), $data)->assertCreated()->json('id');
    $this->getJson(route('pathology-master.group-series.show', $id))->assertJsonPath('data.initial_number', '9007199254740993');
    $this->postJson(route('pathology-master.group-series.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('pathology_group_id');
    expect(DB::table('consultations')->count())->toBe(0);
});

test('permission and approval gates protect every component including AJAX show lookups and bulk', function () {
    $this->permission->update(['can_create' => false, 'can_edit' => false, 'can_approve' => false]);
    foreach ($this->records as $module => $record) {
        $this->getJson(route('pathology-master.'.$module.'.index'))->assertOk();
        $this->getJson(route('pathology-master.'.$module.'.show', $record))->assertOk();
        $this->postJson(route('pathology-master.'.$module.'.store'), [])->assertForbidden();
        $this->putJson(route('pathology-master.'.$module.'.update', $record), [])->assertForbidden();
        $this->patchJson(route('pathology-master.'.$module.'.status', $record))->assertForbidden();
    }
    $this->permission->update(['can_create' => true, 'can_edit' => true]);
    $this->postJson(route('pathology-master.reference-ranges.store'), [...$this->payloads['reference-ranges'], 'is_active' => true])->assertCreated();
    $this->postJson(route('pathology-master.reference-ranges.store'), $this->payloads['reference-ranges'])->assertCreated();
    $this->permission->update(['can_view' => false]);
    $this->get(route('pathology-master.index'))->assertForbidden();
    $this->getJson(route('pathology-master.lookups', ['kind' => 'samples']))->assertForbidden();
    $this->postJson(route('pathology-master.antibiotic-mappings.bulk'), [])->assertForbidden();
});

test('server pagination filters ordering lookups and validation are bounded', function () {
    for ($i = 0; $i < 30; $i++) \App\Models\LabSample::create([...$this->payloads['samples'], 'sample_code' => sprintf('S%03d', $i), 'sample_name' => sprintf('Specimen %03d', $i)]);
    $first = $this->getJson(route('pathology-master.samples.index', ['length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']]]))->assertOk()->assertJsonCount(10, 'data')->json('data');
    $next = $this->getJson(route('pathology-master.samples.index', ['start' => 10, 'length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']]]))->assertOk()->assertJsonCount(10, 'data')->json('data');
    expect(array_intersect(array_column($first, 'id'), array_column($next, 'id')))->toBe([]);
    $this->getJson(route('pathology-master.lookups', ['kind' => 'samples']))->assertOk()->assertJsonCount(25, 'results')->assertJsonPath('pagination.more', true);
    foreach ([['length' => -1], ['length' => 1000], ['start' => -1], ['search' => ['value' => ['bad']]], ['order' => [['column' => 0, 'dir' => 'DROP TABLE']]]] as $invalid) $this->getJson(route('pathology-master.samples.index', $invalid))->assertUnprocessable();
    $this->getJson(route('pathology-master.samples.index', ['search' => ['value' => 'Specimen 001']]))->assertJsonCount(1, 'data');
    $this->getJson(route('pathology-master.tests.index', ['pathology_group_id' => $this->records['groups']->id]))->assertJsonCount(1, 'data');
});

test('Clinical menu seeding and approved schema reuse preserve existing permissions and other masters', function () {
    $this->permission->update(['can_edit' => false]);
    $this->seed(PathologyMasterMenuSeeder::class);
    (require database_path('migrations/2026_10_24_100000_create_pathology_masters.php'))->up();
    expect(Menu::where('name', 'Clinical')->count())->toBe(1)->and(Submenu::where('route_name', 'pathology-master.index')->count())->toBe(1)->and($this->permission->fresh()->can_edit)->toBeFalse();
    foreach ($this->records as $record) expect($record->fresh())->not->toBeNull();
    expect(DB::table('diagnostic_tests')->count())->toBe(0)->and(DB::table('journal_entries')->count())->toBe(0);
});

test('incomplete drafts and administrative placeholders cannot be activated even by an administrator', function () {
    foreach ([null, '', 'DRAFT - Reference interval pending laboratory validation', 'Pending laboratory validation', 'REFERENCE EXAMPLE ONLY - NOT APPROVED. Source retained.'] as $text) {
        $data=[...$this->payloads['reference-ranges'],'lower_limit'=>null,'upper_limit'=>null,'reference_text'=>$text,'effective_from'=>'2026-10-24'];
        $id=$this->postJson(route('pathology-master.reference-ranges.store'),$data)->assertCreated()->json('id');
        $this->patchJson(route('pathology-master.reference-ranges.status',$id))->assertUnprocessable()->assertJsonValidationErrors('reference_text');
        expect(LabReferenceRange::findOrFail($id)->is_active)->toBeFalse();
    }
    foreach ([['lower_limit'=>'0','upper_limit'=>null],['lower_limit'=>null,'upper_limit'=>'2'],['lower_limit'=>'0','upper_limit'=>'2'],['lower_limit'=>null,'upper_limit'=>null,'reference_text'=>'Synthetic qualitative criterion']] as $limits) {
        $data=[...$this->payloads['reference-ranges'],...$limits,'method'=>'Synthetic method','effective_from'=>'2026-11-01','is_active'=>true];
        $created=$this->postJson(route('pathology-master.reference-ranges.store'),$data)->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    }
});

test('old incomplete drafts can be completed in place without resetting their dates or relationships', function () {
    $draft=LabReferenceRange::create([...$this->payloads['reference-ranges'],'effective_from'=>'2026-10-01','lower_limit'=>null,'upper_limit'=>null,'reference_text'=>'DRAFT - Reference interval pending laboratory validation']);
    $data=[...$this->payloads['reference-ranges'],'effective_from'=>'2026-10-01','lower_limit'=>'0','upper_limit'=>null,'method'=>'Synthetic documented method','reference_text'=>'DRAFT - Reference interval pending laboratory validation'];
    $this->putJson(route('pathology-master.reference-ranges.update',$draft),$data)->assertOk();
    $this->putJson(route('pathology-master.reference-ranges.update',$draft),[...$data,'method'=>'Corrected synthetic method'])->assertOk();
    expect($draft->fresh()->effective_from->toDateString())->toBe('2026-10-01')->and($draft->fresh()->lower_limit)->toBe('0.000000')->and($draft->fresh()->is_active)->toBeFalse();
});

test('reference audit flags drafts invalid units duplicates active conflicts and examples with accurate filtered counts', function () {
    $active=LabReferenceRange::create([...$this->payloads['reference-ranges'],'is_active'=>true]);
    $duplicate=LabReferenceRange::create([...$this->payloads['reference-ranges'],'is_active'=>true]);
    $draft=LabReferenceRange::create([...$this->payloads['reference-ranges'],'lower_limit'=>null,'upper_limit'=>null,'reference_text'=>'DRAFT - Reference interval pending laboratory validation','unit'=>'wrong-unit']);
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'incomplete']))->assertOk()->assertJsonPath('recordsFiltered',1)->assertJsonPath('data.0.configuration_audit.has_content',false);
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'conflict']))->assertOk()->assertJsonPath('recordsFiltered',2);
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'invalid']))->assertOk()->assertJsonPath('recordsFiltered',1);
    $audit=app(\App\Services\Laboratory\ReferenceRangeAudit::class)->snapshot();
    expect($audit['summary']['reviewed'])->toBe(4)->and($audit['summary']['active_records'])->toBe(2)->and($audit['summary']['conflict'])->toBe(2)->and($audit['records'][$draft->id]['status'])->toBe('Invalid');
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'unknown']))->assertUnprocessable();
});

test('controlled cleanup deactivates only contentless drafts and preserves timestamps source notes and valid active values', function () {
    $valid=LabReferenceRange::create([...$this->payloads['reference-ranges'],'is_active'=>true]);
    $draft=LabReferenceRange::create([...$this->payloads['reference-ranges'],'is_active'=>true,'lower_limit'=>null,'upper_limit'=>null,'reference_text'=>null]);
    $before=$draft->getRawOriginal();
    $result=app(\App\Services\Laboratory\ReferenceRangeAudit::class)->correctIncompleteDrafts();
    $draft->refresh();
    expect($result['changed'])->toBe(1)->and($draft->is_active)->toBeFalse()->and($draft->reference_text)->toBe(\App\Services\Laboratory\ReferenceRangeAudit::DRAFT_TEXT)
        ->and($draft->getRawOriginal('updated_at'))->toBe($before['updated_at'])->and($draft->getRawOriginal('effective_from'))->toBe($before['effective_from'])->and($valid->fresh()->is_active)->toBeTrue();
    expect(app(\App\Services\Laboratory\ReferenceRangeAudit::class)->correctIncompleteDrafts()['changed'])->toBe(0);
});

test('reference drafts are inactive by model and database default without changing existing rows', function () {
    $active = LabReferenceRange::create([...$this->payloads['reference-ranges'], 'is_active'=>true]);
    $active->refresh();
    $before = $active->getRawOriginal();
    (require database_path('migrations/2026_10_25_090000_default_lab_reference_ranges_to_inactive.php'))->up();
    $data = $this->payloads['reference-ranges']; unset($data['is_active']);
    $model = LabReferenceRange::create($data);
    $rawId = DB::table('lab_reference_ranges')->insertGetId($data);
    expect($model->fresh()->is_active)->toBeFalse()->and(LabReferenceRange::findOrFail($rawId)->is_active)->toBeFalse();
    expect($active->fresh()->getRawOriginal())->toBe($before);
});

test('administrative placeholders are not clinical content but legitimate qualitative values and zero are', function () {
    $audit = app(\App\Services\Laboratory\ReferenceRangeAudit::class);
    foreach (['<p>&nbsp;DRAFT - Reference interval pending laboratory validation</p>', 'TBD', 'To be validated by laboratory', 'Reference range not defined', 'Verification required', 'Pending clinical validation'] as $text) {
        expect($audit->hasContent(['lower_limit'=>null,'upper_limit'=>null,'reference_text'=>$text]))->toBeFalse($text);
    }
    foreach (['Negative', 'No growth', 'Not detected', '0'] as $text) expect($audit->meaningfulText($text))->toBeTrue();
    expect($audit->hasContent(['lower_limit'=>'0','upper_limit'=>null]))->toBeTrue();
});

test('audit identifies zero to open ended applicability and does not list examples as pending clinical review', function () {
    $example = LabReferenceRange::create([...$this->payloads['reference-ranges'],'age_min_days'=>0,'age_max_days'=>null,'reference_text'=>'REFERENCE EXAMPLE ONLY - NOT APPROVED. Source preserved.']);
    $audit = app(\App\Services\Laboratory\ReferenceRangeAudit::class)->snapshot();
    expect($audit['records'][$example->id]['warnings'])->toHaveKey('age')->and($audit['records'][$example->id]['example'])->toBeTrue();
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'pending']))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$this->records['reference-ranges']->id);
    $this->getJson(route('pathology-master.reference-ranges.index',['configuration_status'=>'examples']))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$example->id);
});

test('future active reference definitions cannot be rewritten to evade clinical approval', function () {
    $active = LabReferenceRange::create([...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'Synthetic method']);
    foreach ([['lower_limit'=>'0'],['method'=>'Different synthetic method'],['reference_text'=>'Changed definition']] as $change) {
        $this->putJson(route('pathology-master.reference-ranges.update',$active),[...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'Synthetic method',...$change])->assertUnprocessable();
    }
    expect($active->fresh()->lower_limit)->toBe('-1.123456')->and($active->fresh()->method)->toBe('Synthetic method')->and($active->fresh()->is_active)->toBeTrue();
    $this->patchJson(route('pathology-master.reference-ranges.status',$active))->assertOk();
    $this->patchJson(route('pathology-master.reference-ranges.status',$active))->assertOk();
});

test('method is optional while inactive test parameter mappings cannot support activation', function () {
    $created=$this->postJson(route('pathology-master.reference-ranges.store'),[...$this->payloads['reference-ranges'],'is_active'=>true])->assertCreated()->json('id');LabReferenceRange::findOrFail($created)->update(['is_active'=>false]);
    $this->records['test-parameters']->update(['is_active'=>false]);
    $this->postJson(route('pathology-master.reference-ranges.store'),[...$this->payloads['reference-ranges'],'is_active'=>true,'pathology_test_id'=>$this->records['tests']->id,'method'=>'Synthetic method'])->assertUnprocessable()->assertJsonValidationErrors('pathology_test_id');
});

test('overlap detection normalizes blank and spaced method applicability without blocking separate scopes', function () {
    $base = [...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'   '];
    LabReferenceRange::create($base);
    $data = [...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'Synthetic method'];
    $this->postJson(route('pathology-master.reference-ranges.store'),$data)->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    $audit = app(\App\Services\Laboratory\ReferenceRangeAudit::class);
    expect($audit->overlaps([...$base,'method'=>' Method A '],[...$base,'method'=>'method a']))->toBeTrue();
    expect($audit->overlaps([...$base,'method'=>'Method A'],[...$base,'method'=>'Method B']))->toBeFalse();
    expect($audit->overlaps([...$base,'sex'=>'male'],[...$base,'sex'=>'female']))->toBeFalse();
    expect($audit->overlaps([...$base,'age_min_days'=>0,'age_max_days'=>9],[...$base,'age_min_days'=>10,'age_max_days'=>null]))->toBeFalse();
});

test('audit command dry run makes no changes and repair backs up originals and is idempotent', function () {
    $draft = LabReferenceRange::create([...$this->payloads['reference-ranges'],'lower_limit'=>null,'upper_limit'=>null,'reference_text'=>null]);
    $draft->refresh();
    $before = $draft->getRawOriginal();
    $this->artisan('lab:reference-ranges-audit')->assertSuccessful();
    expect($draft->fresh()->getRawOriginal())->toBe($before);
    $this->artisan('lab:reference-ranges-audit',['--repair'=>true,'--json'=>true])->assertSuccessful();
    expect($draft->fresh()->reference_text)->toBe(\App\Services\Laboratory\ReferenceRangeAudit::DRAFT_TEXT);
    expect($draft->fresh()->getRawOriginal('updated_at'))->toBe($before['updated_at']);
    expect(app(\App\Services\Laboratory\ReferenceRangeAudit::class)->correctIncompleteDrafts()['changed'])->toBe(0);
});

test('reference directory sorts derived age interval effective date and quality columns accurately', function () {
    $a=LabReferenceRange::create([...$this->payloads['reference-ranges'],'age_min_days'=>200,'lower_limit'=>'20','upper_limit'=>'30','effective_from'=>'2026-12-01']);
    $b=LabReferenceRange::create([...$this->payloads['reference-ranges'],'age_min_days'=>100,'lower_limit'=>'10','upper_limit'=>'15','effective_from'=>'2026-11-10']);
    $draft=LabReferenceRange::create([...$this->payloads['reference-ranges'],'lower_limit'=>null,'upper_limit'=>null,'reference_text'=>null]);
    foreach ([5,6,9,10] as $column) {
        $rows=$this->getJson(route('pathology-master.reference-ranges.index',['order'=>[['column'=>$column,'dir'=>'asc']]]))->assertOk()->json('data');
        $ids=array_column($rows,'id');
        if($column!==10)expect(array_search($b->id,$ids,true))->toBeLessThan(array_search($a->id,$ids,true));
        else expect($ids[count($ids)-1])->toBe($draft->id);
    }
});

test('reference modal leaves optional age and interval fields empty and defaults to inactive', function () {
    $html=$this->get(route('pathology-master.index'))->assertOk()->getContent();
    preg_match('/function formDefaults\(field\)(\{[^\n]+\})/', $html,$match);
    $node=(new \Symfony\Component\Process\ExecutableFinder)->find('node');
    if(!$node)$this->markTestSkipped('Node is unavailable for the modal default behavior check.');
    $fields=app(PathologyMasterRegistry::class)->get('reference-ranges')['fields'];
    $script='const kind=field=>field.kind.replace(/\\?$/, "");let active="reference-ranges";const formDefaults=function(field)'.$match[1].';console.log(JSON.stringify('.json_encode($fields).'.map(field=>[field.name,formDefaults(field)])));';
    $process=new \Symfony\Component\Process\Process([$node]);$process->setInput($script)->setTimeout(10)->run();
    expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
    $defaults=array_column(json_decode($process->getOutput(),true),1,0);
    foreach(['age_min_days','age_max_days','lower_limit','upper_limit','reference_text','method','effective_to'] as $field)expect($defaults[$field])->toBe('');
    expect($defaults['is_active'])->toBe(0);
});


test('reference range save and activation require no separate approval permission or metadata', function () {
    $this->permission->update(['can_approve'=>false]);
    $data=[...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'Synthetic method'];
    $id=$this->postJson(route('pathology-master.reference-ranges.store'),$data)->assertCreated()->json('id');
    $row=LabReferenceRange::findOrFail($id);
    expect($row->is_active)->toBeTrue()->and($row->approved_by)->toBeNull();
    $this->getJson(route('pathology-master.reference-ranges.show',$id))->assertOk()->assertJsonPath('data.configuration_audit.status','Active');
    $this->patchJson(route('pathology-master.reference-ranges.status',$id))->assertOk();
    $this->patchJson(route('pathology-master.reference-ranges.status',$id))->assertOk();
    expect(\Illuminate\Support\Facades\Route::has('pathology-master.reference-ranges.approve'))->toBeFalse();
    $this->postJson('/clinical/pathology-master/reference-ranges/'.$id.'/approve')->assertNotFound();
    $this->get(route('pathology-master.index'))->assertOk()->assertDontSee('Approve &amp; Activate')->assertDontSee('confirmLabReview')->assertDontSee('approvalSource');
});

test('reference activation still rejects incomplete definitions and preserves edit permission requirements', function () {
    $this->permission->update(['can_approve'=>false]);
    $data=[...$this->payloads['reference-ranges'],'is_active'=>true,'method'=>'Synthetic method','lower_limit'=>null,'upper_limit'=>null,'reference_text'=>null];
    $this->postJson(route('pathology-master.reference-ranges.store'),$data)->assertUnprocessable()->assertJsonValidationErrors('reference_text');
    $this->permission->update(['can_edit'=>false]);
    $this->patchJson(route('pathology-master.reference-ranges.status',$this->records['reference-ranges']))->assertForbidden();
});
