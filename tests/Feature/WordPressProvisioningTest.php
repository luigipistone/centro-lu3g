<?php

namespace Tests\Feature;

use App\Jobs\ProvisionWordPress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WordPressProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_queue_wordpress_provisioning_for_a_project_client(): void
    {
        Queue::fake();

        $admin = $this->userWithRole('admin');
        [$clientId, $projectId] = $this->projectWithClient($admin);

        $this->actingAs($admin)
            ->post(route('projects.wordpress-provisioning.store', $projectId))
            ->assertRedirect();

        $this->assertDatabaseHas('wordpress_provisionings', [
            'project_id' => $projectId,
            'client_id' => $clientId,
            'folder_slug' => 'cliente-provisioning',
            'status' => 'queued',
        ]);

        Queue::assertPushed(ProvisionWordPress::class, fn (ProvisionWordPress $job) => filled($job->provisioningId));
    }

    public function test_non_admin_cannot_queue_wordpress_provisioning(): void
    {
        Queue::fake();

        $editor = $this->userWithRole('editor');
        [, $projectId] = $this->projectWithClient($editor);

        $this->actingAs($editor)
            ->post(route('projects.wordpress-provisioning.store', $projectId))
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_editor_only_receives_completed_site_without_provisioning_details(): void
    {
        $editor = $this->userWithRole('editor');
        [$client, $project] = $this->projectWithClient($editor);
        $this->actingAs($editor);
        $url = '/projects/'.$project;
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('related.wordpressProvisioning', null));
        DB::table('wordpress_provisionings')->insert([
            'id' => Str::uuid(), 'client_id' => $client, 'project_id' => $project,
            'folder_slug' => 'example', 'site_url' => 'https://example.test', 'status' => 'queued',
            'log' => 'private', 'database_name' => 'private',
        ]);
        foreach (['queued', 'running', 'failed'] as $status) {
            DB::table('wordpress_provisionings')->where('project_id', $project)->update(['status' => $status]);
            $this->get($url)->assertInertia(fn ($page) => $page
                ->where('related.wordpressProvisioning', null)->where('related.sitePrompt', null));
        }
        DB::table('wordpress_provisionings')->where('project_id', $project)->update(['status' => 'completed']);
        $this->get($url)->assertInertia(fn ($page) => $page
            ->where('related.wordpressProvisioning.site_url', 'https://example.test')
            ->where('related.wordpressProvisioning.status', 'completed')
            ->missing('related.wordpressProvisioning.credential_item_id')
            ->missing('related.wordpressProvisioning.log')
            ->missing('related.wordpressProvisioning.database_name')
            ->where('related.sitePrompt', fn ($value) => filled($value)));
        $this->get(route('projects.wordpress-provisioning.status', $project))->assertForbidden();

        $credential = (string) Str::uuid();
        DB::table('password_items')->insert(['id' => $credential, 'title' => 'example WordPress']);
        DB::table('wordpress_provisionings')->where('project_id', $project)->update(['credential_item_id' => $credential]);
        $this->get($url)->assertInertia(fn ($page) => $page->missing('related.wordpressProvisioning.credential_item_id'));
        DB::table('password_items')->where('id', $credential)->update(['created_by' => $editor->id]);
        $this->get($url)->assertInertia(fn ($page) => $page->where('related.wordpressProvisioning.credential_item_id', $credential));
    }

    public function test_prompt_files_are_limited_to_the_visible_completed_project_folder(): void
    {
        $editor = $this->userWithRole('editor');
        $guest = $this->userWithRole('guest');
        [$client, $project] = $this->projectWithClient($editor);
        $url = route('projects.prompt-figma-files', $project).'?folder=other';
        $this->mock(\App\Services\FigmaService::class)
            ->shouldReceive('files')->twice()->with('123')
            ->andReturn([['key' => 'abc', 'name' => 'Demo', 'thumbnail_url' => 'private']]);

        $this->actingAs($editor)->getJson($url)->assertNotFound();
        DB::table('wordpress_provisionings')->insert([
            'id' => Str::uuid(), 'client_id' => $client, 'project_id' => $project,
            'folder_slug' => 'example', 'site_url' => 'https://example.test', 'status' => 'completed',
        ]);
        $this->getJson($url)->assertNotFound();
        DB::table('projects')->where('id', $project)->update(['figma_project_id' => '123']);
        $expected = ['files' => [['key' => 'abc', 'name' => 'Demo']]];
        $this->getJson($url)->assertExactJson($expected);
        $this->actingAs($guest)->getJson($url)->assertForbidden();
        DB::table('project_followers')->insert(['id' => Str::uuid(), 'project_id' => $project, 'user_id' => $guest->id]);
        $this->getJson($url)->assertExactJson($expected);
        $this->getJson(route('figma.projects'))->assertForbidden();
        $this->getJson(route('figma.project-files', 'other'))->assertForbidden();
    }

    public function test_project_without_client_cannot_be_provisioned(): void
    {
        Queue::fake();

        $admin = $this->userWithRole('admin');
        $projectId = (string) Str::uuid();

        DB::table('projects')->insert([
            'id' => $projectId,
            'name' => 'Progetto senza cliente',
            'status' => 'active',
            'color' => '#2563eb',
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->from(route('projects.show', $projectId))
            ->post(route('projects.wordpress-provisioning.store', $projectId))
            ->assertRedirect(route('projects.show', $projectId))
            ->assertSessionHasErrors('project');

        Queue::assertNothingPushed();
    }

    public function test_project_without_web_service_cannot_be_provisioned(): void
    {
        Queue::fake();

        $admin = $this->userWithRole('admin');
        [, $projectId] = $this->projectWithClient($admin);
        DB::table('projects')->where('id', $projectId)->update(['service_id' => null]);

        $this->actingAs($admin)
            ->from(route('projects.show', $projectId))
            ->post(route('projects.wordpress-provisioning.store', $projectId))
            ->assertRedirect(route('projects.show', $projectId))
            ->assertSessionHasErrors('project');

        Queue::assertNothingPushed();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();

        DB::table('user_roles')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'role' => $role,
        ]);

        return $user;
    }

    private function projectWithClient(User $creator): array
    {
        $clientId = (string) Str::uuid();
        $projectId = (string) Str::uuid();
        $serviceId = (string) Str::uuid();

        DB::table('services')->insert([
            'id' => $serviceId,
            'name' => 'Web',
            'color' => '#2563eb',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('clients')->insert([
            'id' => $clientId,
            'name' => 'Cliente Provisioning',
            'created_by' => $creator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('projects')->insert([
            'id' => $projectId,
            'name' => 'Nuovo sito cliente',
            'client_id' => $clientId,
            'service_id' => $serviceId,
            'status' => 'active',
            'color' => '#2563eb',
            'created_by' => $creator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$clientId, $projectId];
    }
}
