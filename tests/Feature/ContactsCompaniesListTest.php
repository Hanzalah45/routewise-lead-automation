<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Contacts and Companies lists in the new style: same data, search and workspace walls as before. */
class ContactsCompaniesListTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace, string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function seedCrm(): void
    {
        $company = Company::create(['name' => 'Northbeam Logistics', 'domain' => 'northbeam.example']);
        Contact::create(['first_name' => 'Elena', 'last_name' => 'Fischer', 'email' => 'elena@northbeam.example', 'company_id' => $company->id]);
    }

    public function test_contacts_list_shows_people_and_searches(): void
    {
        $this->seedCrm();
        $user = $this->member($this->workspace);

        $this->actingAs($user)->get('/contacts')->assertOk()->assertSee('Elena Fischer')->assertSee('Northbeam Logistics')->assertSee('Add contact');
        $this->get('/contacts?q=zzznomatch')->assertOk()->assertSee('No contact matches.');
    }

    public function test_companies_list_shows_counts_and_searches(): void
    {
        $this->seedCrm();
        $user = $this->member($this->workspace);

        $this->actingAs($user)->get('/companies')->assertOk()->assertSee('Northbeam Logistics')->assertSee('1 contact');
        $this->get('/companies?q=zzznomatch')->assertOk()->assertSee('No company matches.');
    }

    public function test_a_viewer_sees_no_add_buttons(): void
    {
        $this->seedCrm();
        $viewer = $this->member($this->workspace, 'viewer');

        $this->actingAs($viewer)->get('/contacts')->assertOk()->assertDontSee('Add contact');
        $this->get('/companies')->assertOk()->assertDontSee('Add company');
    }

    public function test_another_workspace_sees_nothing_of_these_records(): void
    {
        $this->seedCrm();
        $other = $this->makeWorkspace('Customer B');

        $this->actingAs($this->member($other))->get('/contacts')->assertOk()->assertDontSee('Elena Fischer');
        $this->get('/companies')->assertOk()->assertDontSee('Northbeam Logistics');
    }
}
