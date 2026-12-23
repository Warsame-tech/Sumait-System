<?php

use App\Models\{DiagnosticGroup, DiagnosticTemplate, DiagnosticTest, Group, Menu, Permission, Submenu, User};
use Database\Seeders\DiagnosticMenuSeeder;
use Illuminate\Support\Facades\{DB, Schema};

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) (require $path)->up();
    $before = Schema::getTableListing();
    (require database_path('migrations/2026_10_24_080000_create_diagnostic_masters.php'))->up();
    expect(array_values(array_diff(Schema::getTableListing(), $before)))->toEqualCanonicalizing(['main.diagnostic_groups', 'main.diagnostic_templates', 'main.diagnostic_tests']);
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    Menu::create(['name' => 'Clinical', 'is_active' => true]);
    $this->seed(DiagnosticMenuSeeder::class);
    $this->user = User::create(['username' => 'diagnostic-test', 'password' => 'password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    $this->imagingGroup = DiagnosticGroup::create(['group_code' => 'CT', 'group_name' => 'CT Imaging', 'is_active' => true]);
    $this->template = DiagnosticTemplate::create(['template_code' => 'CT-BRAIN', 'template_name' => 'CT Brain', 'modality' => 'CT', 'template_content' => "Examination:\n\nFindings:\n\nImpression:", 'is_active' => true]);
    $this->testData = ['diagnostic_group_id' => $this->imagingGroup->id, 'test_name' => 'CT Brain Without Contrast', 'service_code' => 'CT001',
        'diagnostic_template_id' => $this->template->id, 'sort_order' => 0, 'standard_price' => '20.25', 'is_supplementary' => false,
        'doctor_required' => true, 'doctor_amount' => '0.00', 'doctor_amount_percent' => '0.00', 'gender' => 'all',
        'is_confidential' => false, 'sac_code' => null, 'third_party_code' => null, 'is_active' => true];
});

test('all three imaging directories render their CRUD interfaces and Clinical sidebar links', function () {
    foreach (['diagnostic-groups' => 'Diagnostic Groups', 'diagnostic-templates' => 'Diagnostic Templates', 'diagnostic-tests' => 'Diagnostic Tests'] as $route => $title) {
        $this->get(route($route.'.index'))->assertOk()->assertSee($title)->assertSee('diagnosticModal')->assertSee('diagnosticForm')->assertSee('Clinical');
        $this->getJson(route($route.'.index'))->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }
});

test('diagnostic groups support trimmed creation unique codes editing and status without deletion', function () {
    $response = $this->postJson(route('diagnostic-groups.store'), ['group_code' => ' us ', 'group_name' => ' Ultrasound ', 'is_active' => true])->assertCreated();
    $record = DiagnosticGroup::findOrFail($response->json('id'));
    expect($record->group_code)->toBe('US')->and($record->group_name)->toBe('Ultrasound');
    $this->postJson(route('diagnostic-groups.store'), ['group_code' => 'US', 'group_name' => 'Duplicate', 'is_active' => true])->assertUnprocessable()->assertJsonValidationErrors('group_code');
    $this->putJson(route('diagnostic-groups.update', $record), ['group_code' => 'US', 'group_name' => 'Ultrasound Imaging', 'is_active' => true])->assertOk();
    $this->patchJson(route('diagnostic-groups.status', $record))->assertOk();
    expect($record->fresh()->is_active)->toBeFalse();
    $this->patchJson(route('diagnostic-groups.status', $record))->assertOk();
    expect($record->fresh()->is_active)->toBeTrue();
    $this->getJson(route('diagnostic-groups.index', ['search' => ['value' => 'Ultrasound']]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.tests_count', 0);
    $this->deleteJson('/diagnostic-groups/'.$record->id)->assertMethodNotAllowed();
});

test('templates preserve plain text content and cannot execute injected HTML', function () {
    $content = "Examination:\n<script>alert('xss')</script>\nFindings:\nImpression:";
    $response = $this->postJson(route('diagnostic-templates.store'), ['template_code' => ' us-template ', 'template_name' => '<img src=x onerror=alert(1)>', 'modality' => 'US', 'template_content' => $content, 'is_active' => true])->assertCreated();
    $template = DiagnosticTemplate::findOrFail($response->json('id'));
    expect($template->template_code)->toBe('US-TEMPLATE')->and($template->template_content)->not->toContain('<script', "alert('xss')");
    $this->get(route('diagnostic-templates.index'))->assertOk()->assertDontSee('<script>alert', false)->assertSee('Formatted master template only.');
    $this->getJson(route('diagnostic-templates.index', ['modality' => 'US']))->assertOk()->assertJsonCount(1, 'data')->assertDontSee("alert('xss')");
    $this->postJson(route('diagnostic-templates.store'), $template->only(['template_code','template_name','template_content','modality','is_active']))->assertUnprocessable()->assertJsonValidationErrors('template_code');
    $this->putJson(route('diagnostic-templates.update', $template), [...$template->only(['template_code','template_name','modality','is_active']), 'template_content' => 'Updated structure'])->assertOk();
    $this->patchJson(route('diagnostic-templates.status', $template))->assertOk();
    expect($template->fresh()->is_active)->toBeFalse();
});

test('formatted radiology HTML survives save edit preview and assigned-test reading safely', function () {
    $html = '<h1 style="color:#163c54">EXAMINATION</h1><p><strong>Bold</strong> <em>Italic</em> <u>Underline</u><span style="font-size:18pt;background-color:#ffff00">Highlight</span></p><ul><li>Placeholder</li></ul><table><tbody><tr><td>Technique</td><td>Enter technique</td></tr></tbody></table><hr>';
    $payload = ['template_code'=>'RICH','template_name'=>'Formatted report','modality'=>'CT','template_content'=>$html,'is_active'=>true];
    $id = $this->postJson(route('diagnostic-templates.store'), $payload)->assertCreated()->json('id');
    $stored = DiagnosticTemplate::findOrFail($id)->template_content;
    expect($stored)->toContain('<h1', '<strong>Bold</strong>', '<em>Italic</em>', '<u>Underline</u>', 'font-size:18pt', 'background-color:#ffff00', '<table', '<li>Placeholder</li>');
    $this->putJson(route('diagnostic-templates.update',$id), [...$payload,'template_content'=>$stored.'<p>Updated</p>'])->assertOk();
    $count = DiagnosticTemplate::count();
    $this->postJson(route('diagnostic-templates.preview'), ['template_content'=>'<h2>Unsaved</h2><script>alert(1)</script><p onclick="alert(2)">Safe</p>'])->assertOk()->assertJsonPath('html','<h2>Unsaved</h2><p>Safe</p>');
    expect(DiagnosticTemplate::count())->toBe($count);
    DiagnosticTest::create([...$this->testData,'diagnostic_template_id'=>$id]);
    $this->getJson(route('diagnostic-templates.assigned-tests',$id))->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.service_code','CT001');
});

test('sanitizer removes executable HTML resources and dangerous CSS and rejects empty formatting', function () {
    $html = '<p onclick="x()" style="color:red;background-image:url(https://evil.test/a);position:fixed">Safe text</p><img src="https://evil.test/a" onerror="x()"><a href="javascript:x()">Link text</a><iframe src="https://evil.test"></iframe><svg onload="x()"></svg><form><input name="password"></form>';
    $response = $this->postJson(route('diagnostic-templates.preview'), ['template_content'=>$html])->assertOk();
    expect($response->json('html'))->toContain('Safe text','color:')->not->toContain('onclick','onerror','javascript:','evil.test','<img','<iframe','<svg','<form','position:','background-image');
    foreach (['<p><br></p>','<p>&nbsp;</p>','<script>alert(1)</script>','<table><tr><td></td></tr></table>'] as $empty) {
        $this->postJson(route('diagnostic-templates.store'), ['template_code'=>'EMPTY','template_name'=>'Empty','template_content'=>$empty,'is_active'=>true])->assertUnprocessable()->assertJsonValidationErrors('template_content');
    }
});

test('legacy plain text is converted on read without rewriting stored records and preview respects view permission', function () {
    $original = "EXAMINATION\n\nEnter technique & comparison < 5";
    $this->template->update(['template_content'=>$original]);
    $row = collect($this->getJson(route('diagnostic-templates.index'))->assertOk()->json('data'))->firstWhere('id',$this->template->id);
    expect($row['template_content'])->toContain('<br', '&amp;', '&lt; 5')->and($this->template->fresh()->template_content)->toBe($original);
    Permission::whereHas('submenu',fn($q)=>$q->where('route_name','diagnostic-templates.index'))->update(['can_view'=>false]);
    $this->postJson(route('diagnostic-templates.preview'),['template_content'=>'<p>Draft</p>'])->assertForbidden();
    $this->getJson(route('diagnostic-templates.assigned-tests',$this->template))->assertForbidden();
});

test('tests support complete configuration read update status and accurate relationship counts', function () {
    $response = $this->postJson(route('diagnostic-tests.store'), $this->testData)->assertCreated();
    $test = DiagnosticTest::findOrFail($response->json('id'));
    expect($test->standard_price)->toBe('20.25')->and($test->group->id)->toBe($this->imagingGroup->id)->and($test->template->id)->toBe($this->template->id);
    $this->getJson(route('diagnostic-tests.index'))->assertOk()->assertJsonPath('data.0.group.group_name', 'CT Imaging')->assertJsonPath('data.0.template.template_name', 'CT Brain');
    $this->getJson(route('diagnostic-groups.index'))->assertJsonPath('data.0.tests_count', 1);
    $this->getJson(route('diagnostic-templates.index'))->assertJsonPath('data.0.tests_count', 1);
    $this->putJson(route('diagnostic-tests.update', $test), [...$this->testData, 'standard_price' => '30.10', 'doctor_amount_percent' => '10.25', 'gender' => 'female', 'is_confidential' => true])->assertOk();
    expect($test->fresh()->standard_price)->toBe('30.10')->and($test->fresh()->is_confidential)->toBeTrue();
    $this->patchJson(route('diagnostic-tests.status', $test))->assertOk();
    expect(DiagnosticTest::active()->count())->toBe(0)->and(DiagnosticTest::count())->toBe(1);
    $this->patchJson(route('diagnostic-tests.status', $test))->assertOk();
    expect(DiagnosticTest::selectable()->count())->toBe(1);
    $this->postJson(route('diagnostic-tests.store'), $this->testData)->assertUnprocessable()->assertJsonValidationErrors('service_code');
});

test('inactive parents block new assignments but preserve existing references and changes', function () {
    $id = $this->postJson(route('diagnostic-tests.store'), $this->testData)->assertCreated()->json('id');
    $this->imagingGroup->update(['is_active' => false]);
    $this->template->update(['is_active' => false]);
    expect(DiagnosticTest::selectable()->count())->toBe(0);
    $this->postJson(route('diagnostic-tests.store'), [...$this->testData, 'service_code' => 'NEW'])->assertUnprocessable()->assertJsonValidationErrors('diagnostic_group_id');
    $this->getJson(route('diagnostic-tests.lookups', ['type' => 'groups']))->assertOk()->assertJsonCount(0, 'results');
    $this->getJson(route('diagnostic-tests.lookups', ['type' => 'templates']))->assertOk()->assertJsonCount(0, 'results');
    $this->getJson(route('diagnostic-tests.lookups', ['type' => 'groups', 'test_id' => $id]))->assertOk()->assertJsonCount(1, 'results');
    $this->putJson(route('diagnostic-tests.update', $id), [...$this->testData, 'test_name' => 'Revised label'])->assertOk();
    $this->imagingGroup->update(['is_active' => true]);
    $this->postJson(route('diagnostic-tests.store'), [...$this->testData, 'service_code' => 'NEW'])->assertUnprocessable()->assertJsonValidationErrors('diagnostic_template_id');
    expect(DiagnosticTest::findOrFail($id)->diagnostic_template_id)->toBe($this->template->id);
});

test('invalid prices percentages duplicate configuration and foreign keys are rejected', function () {
    foreach ([['standard_price' => '-0.01'], ['standard_price' => '20.001'], ['standard_price' => '10000000000.00'],
        ['doctor_amount' => '-1'], ['doctor_amount_percent' => '100.01'], ['doctor_amount_percent' => '-1'],
        ['doctor_amount' => '1.00', 'doctor_amount_percent' => '1.00'], ['sort_order' => -1], ['gender' => 'invalid'],
        ['diagnostic_group_id' => 99999], ['diagnostic_template_id' => 99999], ['is_confidential' => 'invalid'], ['test_name' => '   ']] as $invalid) {
        $this->postJson(route('diagnostic-tests.store'), [...$this->testData, ...$invalid])->assertUnprocessable();
    }
    expect(DiagnosticTest::count())->toBe(0);
    $this->postJson(route('diagnostic-tests.store'), [...$this->testData, 'doctor_amount_percent' => '100.00', 'standard_price' => '9999999999.99'])->assertCreated();
});

test('diagnostic directories support search filters stable sorting and server pagination', function () {
    for ($i = 0; $i < 30; $i++) DiagnosticTest::create([...$this->testData, 'service_code' => sprintf('CT%03d', $i), 'test_name' => sprintf('Brain %03d', $i), 'is_active' => $i % 2 === 0]);
    $this->getJson(route('diagnostic-tests.index', ['test_name' => 'Brain 001']))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(route('diagnostic-tests.index', ['is_active' => 0]))->assertJsonPath('recordsFiltered', 15);
    $this->getJson(route('diagnostic-tests.index', ['modality' => 'CT', 'diagnostic_group_id' => $this->imagingGroup->id, 'length' => 25]))->assertJsonCount(25, 'data');
    $first = $this->getJson(route('diagnostic-tests.index', ['order' => [['column' => 2, 'dir' => 'asc']], 'length' => 10]))->assertOk()->json('data');
    $next = $this->getJson(route('diagnostic-tests.index', ['order' => [['column' => 2, 'dir' => 'asc']], 'start' => 10, 'length' => 10]))->assertOk()->json('data');
    expect($first[0]['test_name'])->toBe('Brain 000')->and($next[0]['test_name'])->toBe('Brain 010');
    $this->getJson(route('diagnostic-tests.index', ['order' => [['column' => 3, 'dir' => 'asc']]]))->assertOk();
    $this->getJson(route('diagnostic-tests.index', ['length' => -1]))->assertUnprocessable();
    $this->getJson(route('diagnostic-tests.index', ['search' => ['value' => ['bad']]]))->assertUnprocessable();
});

test('groups templates and lookup lists paginate without loading the entire master catalogue', function () {
    for ($i = 0; $i < 30; $i++) {
        DiagnosticGroup::create(['group_code' => sprintf('G%03d', $i), 'group_name' => 'Imaging Group '.$i, 'is_active' => true]);
        DiagnosticTemplate::create(['template_code' => sprintf('T%03d', $i), 'template_name' => 'Imaging Template '.$i, 'template_content' => 'Examination:', 'is_active' => true]);
    }
    foreach (['diagnostic-groups', 'diagnostic-templates'] as $module) {
        $first = $this->getJson(route($module.'.index', ['length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']]]))->assertOk()->assertJsonCount(10, 'data')->json('data');
        $next = $this->getJson(route($module.'.index', ['start' => 10, 'length' => 10, 'order' => [['column' => 1, 'dir' => 'asc']]]))->assertOk()->assertJsonCount(10, 'data')->json('data');
        expect(array_intersect(array_column($first, 'id'), array_column($next, 'id')))->toBe([]);
    }
    foreach (['groups', 'templates'] as $type) {
        $this->getJson(route('diagnostic-tests.lookups', ['type' => $type]))->assertOk()->assertJsonCount(25, 'results')->assertJsonPath('pagination.more', true);
        $this->getJson(route('diagnostic-tests.lookups', ['type' => $type, 'page' => 2]))->assertOk()->assertJsonCount(6, 'results')->assertJsonPath('pagination.more', false);
    }
});

test('view create edit and status permissions are enforced without implicit grants', function () {
    $record = DiagnosticTest::create($this->testData);
    foreach (['diagnostic-groups' => $this->imagingGroup, 'diagnostic-templates' => $this->template, 'diagnostic-tests' => $record] as $route => $model) {
        $permission = Permission::whereHas('submenu', fn ($query) => $query->where('route_name', $route.'.index'))->firstOrFail();
        $permission->update(['can_create' => false, 'can_edit' => false]);
        $this->get(route($route.'.index'))->assertOk();
        $this->postJson(route($route.'.store'), [])->assertForbidden();
        $this->putJson(route($route.'.update', $model), [])->assertForbidden();
        $this->patchJson(route($route.'.status', $model))->assertForbidden();
        $permission->update(['can_view' => false, 'can_create' => true, 'can_edit' => true]);
        $this->getJson(route($route.'.index'))->assertForbidden();
        $this->postJson(route($route.'.store'), [])->assertForbidden();
    }
    $this->getJson(route('diagnostic-tests.lookups', ['type' => 'groups']))->assertForbidden();
    auth()->logout();
    $this->get(route('diagnostic-tests.index'))->assertRedirect(route('login'));
});

test('menu registration and migrations are repeatable and do not overwrite restrictions or financial data', function () {
    $permission = Permission::whereHas('submenu', fn ($query) => $query->where('route_name', 'diagnostic-groups.index'))->firstOrFail();
    $permission->update(['can_edit' => false]);
    $before = ['journals' => DB::table('journal_entries')->count(), 'consultations' => DB::table('consultations')->count()];
    $this->seed(DiagnosticMenuSeeder::class);
    (require database_path('migrations/2026_10_24_080000_create_diagnostic_masters.php'))->up();
    expect(Menu::where('name', 'Clinical')->count())->toBe(1)->and(Submenu::where('route_name', 'like', 'diagnostic-%.index')->count())->toBe(3)
        ->and($permission->fresh()->can_edit)->toBeFalse()->and(DB::table('journal_entries')->count())->toBe($before['journals'])
        ->and(DB::table('consultations')->count())->toBe($before['consultations']);
    $this->postJson(route('diagnostic-tests.store'), $this->testData)->assertCreated();
    expect(DB::table('journal_entries')->count())->toBe($before['journals']);
});

test('rendered diagnostic JavaScript parses successfully for all three interfaces', function () {
    $node = (new \Symfony\Component\Process\ExecutableFinder)->find('node');
    if (!$node) $this->markTestSkipped('Node.js is needed only for this JavaScript syntax check.');
    foreach (['diagnostic-groups', 'diagnostic-templates', 'diagnostic-tests'] as $module) {
        $html = $this->get(route($module.'.index'))->assertOk()->getContent();
        preg_match_all('/<script\b[^>]*>(.*?)<\/script>/s', $html, $scripts);
        foreach ($scripts[1] as $script) {
            if (trim($script) === '') continue;
            $process = new \Symfony\Component\Process\Process([$node, '--check']);
            $process->setInput($script)->setTimeout(10)->run();
            expect($process->isSuccessful())->toBeTrue($module.': '.$process->getErrorOutput());
        }
    }
});

test('template assignments create edit detach omit and synchronize both diagnostic directories', function () {
    $first=DiagnosticTest::create([...$this->testData,'diagnostic_template_id'=>null]);
    $second=DiagnosticTest::create([...$this->testData,'service_code'=>'CT002','diagnostic_template_id'=>null]);
    $payload=['template_code'=>'ASSIGNED','template_name'=>'Assigned report','template_content'=>'<p>Structure</p>','is_active'=>true,'assigned_test_ids'=>[$first->id,$second->id]];
    $id=$this->postJson(route('diagnostic-templates.store'),$payload)->assertCreated()->json('id');
    expect($first->fresh()->diagnostic_template_id)->toBe($id)->and($second->fresh()->diagnostic_template_id)->toBe($id);
    $this->getJson(route('diagnostic-templates.assigned-tests',$id))->assertOk()->assertJsonPath('total',2)->assertJsonPath('data.0.group.group_name','CT Imaging');
    $this->putJson(route('diagnostic-templates.update',$id),[...$payload,'assigned_test_ids'=>[$second->id]])->assertOk();
    expect($first->fresh()->diagnostic_template_id)->toBeNull()->and($second->fresh()->diagnostic_template_id)->toBe($id);
    $without=$payload;unset($without['assigned_test_ids']);
    $this->putJson(route('diagnostic-templates.update',$id),$without)->assertOk();
    expect($second->fresh()->diagnostic_template_id)->toBe($id);
    $this->getJson(route('diagnostic-tests.index'))->assertOk()->assertJsonFragment(['diagnostic_template_id'=>$id]);
    $this->putJson(route('diagnostic-tests.update',$first),[...$this->testData,'diagnostic_template_id'=>$id])->assertOk();
    $row=collect($this->getJson(route('diagnostic-templates.index'))->json('data'))->firstWhere('id',$id);
    expect($row['tests_count'])->toBe(2);
    $this->putJson(route('diagnostic-templates.update',$id),[...$without,'assignments_present'=>true])->assertOk();
    expect($first->fresh()->diagnostic_template_id)->toBeNull()->and($second->fresh()->diagnostic_template_id)->toBeNull();
});

test('assignment conflicts require explicit confirmation and assignment edit permission', function () {
    $test=DiagnosticTest::create($this->testData);
    $payload=['template_code'=>'REPLACEMENT','template_name'=>'Replacement','template_content'=>'<p>Report</p>','is_active'=>true,'assigned_test_ids'=>[$test->id]];
    $count=DiagnosticTemplate::count();
    $this->postJson(route('diagnostic-templates.store'),$payload)->assertStatus(409)->assertJsonPath('assignment_conflicts.0.id',$test->id);
    expect(DiagnosticTemplate::count())->toBe($count)->and($test->fresh()->diagnostic_template_id)->toBe($this->template->id);
    $id=$this->postJson(route('diagnostic-templates.store'),[...$payload,'confirmed_reassign_ids'=>[$test->id]])->assertCreated()->json('id');
    expect($test->fresh()->diagnostic_template_id)->toBe($id);
    $this->getJson(route('diagnostic-templates.assignment-options',['q'=>'CT001']))->assertOk()->assertJsonPath('results.0.text','CT001 — CT Brain Without Contrast (CT Imaging)');
    Permission::whereHas('submenu',fn($q)=>$q->where('route_name','diagnostic-tests.index'))->update(['can_edit'=>false]);
    $this->putJson(route('diagnostic-templates.update',$id),$payload)->assertForbidden();
    $this->getJson(route('diagnostic-templates.assignment-options'))->assertForbidden();
    expect($test->fresh()->diagnostic_template_id)->toBe($id);
});
