<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\User;
use App\Queries\PipelineReport;
use App\Services\Crm\Native\PipelineProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** More than one pipeline: a second sales path with its own stages, board and deals, next to the default one. */
class MultiplePipelinesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;
    private User $member;
    private Pipeline $default;

    protected function setUp(): void
    {
        parent::setUp();
        $this->default = app(PipelineProvisioner::class)->ensureDefault();
        $this->admin = User::factory()->admin()->create();
        $this->member = User::factory()->agent()->create();
    }

    private function second(string $name = 'Renewals'): Pipeline
    {
        return app(PipelineProvisioner::class)->create($name);
    }

    private function deal(Pipeline $p, string $name, string $stageKind = 'open'): Deal
    {
        $stage = $p->stages->firstWhere('kind', $stageKind);

        return Deal::create(['pipeline_id' => $p->id, 'stage_id' => $stage->id, 'name' => $name, 'amount_cents' => 100000, 'currency' => 'USD', 'status' => $stage->kind, 'closed_at' => $stage->isClosed() ? now() : null]);
    }

    public function test_an_admin_adds_renames_and_deletes_an_empty_pipeline(): void
    {
        $this->actingAs($this->admin)->post('/pipelines', ['name' => '  Renewals  '])->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'Renewals'));
        $second = Pipeline::where('is_default', false)->firstOrFail();
        $this->assertSame(['Renewals', false], [$second->name, $second->is_default]);
        $this->assertSame(['New', 'Qualified', 'Proposal', 'Negotiation', 'Won', 'Lost'], $second->stages->pluck('name')->all());
        $this->assertSame(1, AuditLog::where('action', 'crm.pipeline_created')->count());

        $this->actingAs($this->admin)->put("/pipelines/{$second->id}", ['name' => 'Contract renewals'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('Contract renewals', $second->fresh()->name);

        $this->actingAs($this->admin)->delete("/pipelines/{$second->id}")->assertRedirect('/pipeline');
        $this->assertNull(Pipeline::find($second->id));
        $this->assertSame(0, PipelineStage::where('pipeline_id', $second->id)->count(), 'its stages go with it');
        $this->assertNotNull(Pipeline::find($this->default->id));
    }

    public function test_names_are_unique_and_there_is_a_ceiling(): void
    {
        $this->actingAs($this->admin)->post('/pipelines', ['name' => 'sales pipeline'])->assertSessionHas('error', fn ($m) => str_contains($m, 'already have'));
        foreach (['', ' ', 'x', str_repeat('a', 61)] as $bad) {
            $this->actingAs($this->admin)->post('/pipelines', ['name' => $bad])->assertSessionHasErrors('name');
        }
        $this->actingAs($this->admin)->post('/pipelines', ['name' => ['x']])->assertSessionHasErrors('name');
        for ($i = 2; $i <= PipelineProvisioner::MAX_PIPELINES; $i++) {
            $this->actingAs($this->admin)->post('/pipelines', ['name' => "Pipeline {$i}"])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post('/pipelines', ['name' => 'One too many'])->assertSessionHas('error', fn ($m) => str_contains($m, 'at most 5'));
        $this->assertSame(PipelineProvisioner::MAX_PIPELINES, Pipeline::count());
    }

    public function test_the_default_pipeline_and_a_pipeline_with_deals_cannot_be_deleted(): void
    {
        $second = $this->second();
        $this->deal($second, 'Renew Acme');

        $this->actingAs($this->admin)->delete("/pipelines/{$this->default->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'default'));
        $this->actingAs($this->admin)->delete("/pipelines/{$second->id}")->assertSessionHas('error', fn ($m) => str_contains($m, 'still has deals'));
        $this->assertSame(2, Pipeline::count());
        $this->assertSame(1, Deal::count());
    }

    public function test_only_admins_manage_pipelines(): void
    {
        $second = $this->second();
        $this->actingAs($this->member)->post('/pipelines', ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($this->member)->put("/pipelines/{$second->id}", ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($this->member)->delete("/pipelines/{$second->id}")->assertForbidden();
        $this->assertSame('Renewals', $second->fresh()->name);
    }

    public function test_the_stage_editor_works_on_the_pipeline_you_pick_and_names_only_clash_inside_one_pipeline(): void
    {
        $second = $this->second();
        $page = $this->actingAs($this->admin)->get("/pipeline?pipeline={$second->id}")->assertOk();
        $page->assertSee('Renewals')->assertSee('Add another pipeline');
        $this->assertSame($second->id, $page->viewData('pipeline')->id);

        $this->actingAs($this->admin)->post('/pipeline/stages', ['pipeline' => $second->id, 'name' => 'Qualified', 'probability' => 30])->assertSessionHasErrors('name');   // already in Renewals
        $this->actingAs($this->admin)->post('/pipeline/stages', ['pipeline' => $second->id, 'name' => 'Quote sent', 'probability' => 30])->assertSessionHasNoErrors();
        $this->assertTrue($second->stages()->where('name', 'Quote sent')->exists());
        $this->assertFalse($this->default->stages()->where('name', 'Quote sent')->exists(), 'the default pipeline is untouched');

        $this->actingAs($this->admin)->post('/pipeline/stages', ['name' => 'Quote sent', 'probability' => 30])->assertSessionHasNoErrors();   // no pipeline named: the default one
        $this->assertTrue($this->default->stages()->where('name', 'Quote sent')->exists(), 'the same name is fine in another pipeline');

        $stages = $second->stages()->get()->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->name.' x', 'probability' => $s->probability]])->all();
        $this->actingAs($this->admin)->put('/pipeline', ['pipeline' => $second->id, 'stages' => $stages])->assertSessionHasNoErrors();
        $this->assertTrue($second->stages()->where('name', 'New x')->exists());
        $this->assertTrue($this->default->stages()->where('name', 'New')->exists());
    }

    public function test_the_board_shows_one_pipeline_at_a_time_and_unknown_ids_fall_back_to_the_default(): void
    {
        $second = $this->second();
        $this->deal($this->default, 'Sales deal');
        $this->deal($second, 'Renewal deal');

        $this->actingAs($this->member)->get('/deals/board')->assertOk()->assertSee('Sales deal')->assertDontSee('Renewal deal')->assertSee('Pipeline');
        $this->actingAs($this->member)->get("/deals/board?pipeline={$second->id}")->assertOk()->assertSee('Renewal deal')->assertDontSee('Sales deal')->assertSee("pipeline={$second->id}", false);
        $this->actingAs($this->member)->get('/deals/board?pipeline=99999')->assertOk()->assertSee('Sales deal');
        $this->actingAs($this->member)->get('/deals/board?pipeline[]=1')->assertOk();
    }

    public function test_a_single_pipeline_workspace_sees_no_new_controls_on_the_board(): void
    {
        $this->actingAs($this->member)->get('/deals/board')->assertOk()->assertDontSee('aria-label="Pipeline"', false);
    }

    public function test_a_new_deal_can_start_in_another_pipeline_and_cannot_cross_over_later(): void
    {
        $second = $this->second();
        $stage = $second->stages->firstWhere('name', 'Proposal');

        $form = $this->actingAs($this->member)->get("/deals/new?pipeline={$second->id}")->assertOk();
        $form->assertSee('Sales pipeline')->assertSee('Renewals')->assertSee('Choosing a stage also chooses the pipeline');

        $this->actingAs($this->member)->post('/deals', ['name' => 'Renew Acme', 'currency' => 'USD', 'stage_id' => $stage->id])->assertSessionHasNoErrors();
        $deal = Deal::where('name', 'Renew Acme')->firstOrFail();
        $this->assertSame([$second->id, $stage->id], [$deal->pipeline_id, $deal->stage_id]);

        $edit = $this->actingAs($this->member)->get("/deals/{$deal->uuid}/edit")->assertOk();
        $edit->assertDontSee('<optgroup', false);
        $other = $this->default->stages->firstWhere('kind', 'open');
        $this->actingAs($this->member)->post("/deals/{$deal->uuid}/move", ['stage_id' => $other->id])->assertSessionHasErrors('stage_id');
        $this->assertSame($second->id, $deal->fresh()->pipeline_id);
    }

    public function test_reports_add_up_deals_of_every_pipeline(): void
    {
        $second = $this->second();
        $this->deal($this->default, 'Sales deal');
        $this->deal($second, 'Renewal deal');
        $this->deal($second, 'Won renewal', 'won');

        $report = app(PipelineReport::class)->build(30);
        $this->assertSame(2, $report['open']['count']);
    }

    public function test_the_automation_form_lists_every_pipelines_stages_by_name(): void
    {
        $this->second();
        $this->actingAs($this->admin)->get('/automations/new')->assertOk()->assertSee('Renewals: Won')->assertSee('Sales pipeline: Won');
    }
}
