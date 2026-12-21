<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ProjectProvinceRequiredTest extends TestCase
{
    use RefreshDatabase;

    public function test_province_is_shown_and_required_on_create_and_edit(): void
    {
        Gate::before(fn () => true);
        $this->actingAs(User::factory()->create());
        $project = Project::create([
            'code' => 'DA-TEST-1', 'name' => 'Dự án', 'eu_province' => 'Hà Nội',
            'registration_status' => 'submitted', 'status' => 'planning',
        ]);

        $this->get(route('projects.create'))->assertOk()->assertSee('name="eu_province"', false);
        $this->get(route('projects.create', ['duplicate_from' => $project->id]))->assertOk()->assertSee('const oldValue = "H\u00e0 N\u1ed9i"', false);
        $this->get(route('projects.edit', $project))->assertOk()->assertSee('name="eu_province"', false);

        $this->post(route('projects.store'), [])->assertSessionHasErrors('eu_province');
        $this->put(route('projects.update', $project), [])->assertSessionHasErrors('eu_province');
        $this->post(route('projects.store'), ['eu_province' => 'Thành phố Hà Nội'])->assertSessionDoesntHaveErrors('eu_province');
    }
}
