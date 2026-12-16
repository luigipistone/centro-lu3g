<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Wrapped2026Test extends TestCase
{
    use RefreshDatabase;

    private function account(string $role): User
    {
        $user = User::factory()->create();
        DB::table('user_roles')->insert(['id' => Str::uuid(), 'user_id' => $user->id, 'role' => $role]);
        return $user;
    }

    public function test_private_first_open_is_per_account_and_replay_stays_available(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14));
        $this->get('/wrapped/2026')->assertRedirect(route('login'));
        $this->post('/wrapped/2026/seen')->assertRedirect(route('login'));
        foreach (['admin', 'superadmin', 'editor', 'guest'] as $role) {
            $this->actingAs($this->account($role))->get('/dashboard')->assertInertia(fn ($p) => $p->where('wrapped2026.auto', true));
            $this->get('/wrapped/2026')->assertOk()->assertViewHas('stats', fn ($s) => $s['personal'] === 0);
            $this->postJson('/wrapped/2026/seen')->assertOk()->assertJson(['first' => true]);
            $this->postJson('/wrapped/2026/seen')->assertOk()->assertJson(['first' => false]);
            $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('wrapped2026.auto', false));
            $this->get('/wrapped/2026')->assertOk();
        }
    }

    public function test_wrapped_disappears_at_italian_midnight(): void
    {
        $this->actingAs($this->account('editor'));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 22:59:59 UTC'));
        $this->get('/dashboard')->assertInertia(fn ($p) => $p
            ->where('wrapped2026.expiresAt', now()->timestamp + 1));
        $this->get('/wrapped/2026')->assertOk();

        $this->travel(1)->second();
        $this->get('/dashboard')->assertInertia(fn ($p) => $p->where('wrapped2026', null));
        $this->get('/wrapped/2026')->assertNotFound();
        $this->postJson('/wrapped/2026/seen')->assertNotFound();
        $this->assertDatabaseMissing('dashboard_widget_settings', ['widget_type' => 'wrapped_2026']);
    }

    public function test_summary_uses_recorded_closures_not_assignment_or_last_edit(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14));
        $a = $this->account('admin');
        $b = $this->account('editor');
        $project = (string) Str::uuid();
        DB::table('projects')->insert(['id'=>$project,'name'=>'Private project']);
        foreach (['mine','other','open','meeting','outside','missing','cancelled','subtask'] as $kind) {
            $id = (string) Str::uuid();
            if ($kind === 'mine') $parent = $id;
            DB::table('tasks')->insert([
                'id'=>$id, 'title'=>'Private title', 'project_id'=>$project,
                'status'=>$kind === 'open' ? 'todo' : 'done',
                'parent_task_id'=>$kind === 'subtask' ? $parent : null,
                'google_cancelled_at'=>$kind === 'cancelled' ? now() : null,
                'task_type'=>$kind === 'meeting' ? 'meeting' : 'task', 'updated_at'=>now(),
            ]);
            if ($kind === 'missing') continue;
            $dates = $kind === 'mine' ? ['2026-01-02','2026-02-02'] : [$kind === 'outside' ? '2025-12-31' : '2026-03-01'];
            foreach ($dates as $date) DB::table('task_activity')->insert([
                'id'=>Str::uuid(), 'task_id'=>$id, 'action'=>'task_updated', 'field'=>'status',
                'new_value'=>'done', 'created_at'=>$date.' 10:00:00',
                'user_id'=>$kind === 'other' ? $b->id : $a->id,
            ]);
        }
        $response = $this->actingAs($a)->get('/wrapped/2026')->assertOk()->assertDontSee('Private project')->assertDontSee('Private title');
        $stats = $response->viewData('stats');
        $this->assertSame([1, 1, 2, 1, 1, 1, 1], [$stats['personal'], $stats['projects'], $stats['team'], $stats['teamProjects'], $stats['shared'], $stats['months'][1], $stats['days'][0]]);
        $other = $this->actingAs($b)->get('/wrapped/2026?user_id='.$a->id)->assertOk()->viewData('stats');
        $this->assertSame([0, 1, 2], [$other['months'][1], $other['months'][2], $other['team']]);
        $empty = $this->actingAs($this->account('guest'))->get('/wrapped/2026')->assertOk()->viewData('stats');
        $this->assertSame([0, 0, 2], [$empty['personal'], $empty['projects'], $empty['team']]);
    }
}
