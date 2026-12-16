<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AiTrainingAccess;
use App\Services\GoogleDriveStorage;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AiTrainingTest extends TestCase
{
    use RefreshDatabase;

    private function account(?int $manager = null, string $role = 'editor'): User
    {
        $user = User::factory()->create(['id' => $manager === null ? Str::uuid()->toString() : AiTrainingAccess::MANAGERS[$manager]]);
        DB::table('user_roles')->insert(['id' => Str::uuid(), 'user_id' => $user->id, 'role' => $role]);

        return $user->refresh();
    }

    public function test_private_tool_and_revocation(): void
    {
        $owner = $this->account(0);
        $second = $this->account(1);
        $member = $this->account();
        $other = $this->account(null, 'superadmin');
        $url = '/tools/ai-lu3g';
        $grant = $url.'/access/'.$member->id;
        $drive = $this->mock(GoogleDriveStorage::class);
        $drive->shouldReceive('configured')->andReturn(true);
        $drive->shouldReceive('root')->andReturn('root');
        $drive->shouldReceive('trainingFolder')->once()->andReturn('ai');
        $drive->shouldReceive('upload')->once()->with(\Mockery::type(UploadedFile::class), 'ai')->andReturn(['id' => 'private-key']);
        $drive->shouldReceive('download')->once()->with('private-key', 'ai')->andReturn(Utils::streamFor('test'));
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($other)->get('/tools')->assertInertia(fn ($p) => $p->where('showAiTraining', false));
        $this->get($url)->assertForbidden();
        $this->putJson($grant, ['enabled' => true])->assertForbidden();
        $this->actingAs($owner)->get('/tools')->assertInertia(fn ($p) => $p->where('showAiTraining', true));
        $this->get($url)->assertInertia(fn ($p) => $p->has('people', 2));
        $this->putJson($grant, ['enabled' => true])->assertNoContent();
        $this->actingAs($member)->putJson($url.'/access/'.$other->id, ['enabled' => true])->assertForbidden();
        $this->get($url)->assertInertia(fn ($p) => $p->where('people', null));
        $this->postJson($url.'/files', ['file' => UploadedFile::fake()->createWithContent('demo.txt', 'test'), 'folder' => 'wrong'])->assertNoContent();
        $id = DB::table('ai_training_files')->value('id');
        $this->get($url)->assertDontSee('private-key')->assertSee('demo.txt');
        $this->get($url.'/files/'.$id)->assertStreamedContent('test');
        $this->actingAs($second)->putJson($grant, ['enabled' => false])->assertNoContent();
        $this->actingAs($member)->get($url.'/files/'.$id)->assertForbidden();
        $this->postJson($url.'/files')->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->assertDatabaseCount('ai_training_files', 1);
    }

    public function test_work_root_and_nested_work(): void
    {
        foreach (['Work', 'Company', 'Drive'] as $name) {
            $drive = \Mockery::mock(GoogleDriveStorage::class)->makePartial();
            $drive->shouldReceive('root')->andReturn('root');
            $drive->shouldReceive('folder')->with('root')->andReturn(['id' => 'root', 'name' => $name]);
            if ($name !== 'Work') {
                $drive->shouldAllowMockingProtectedMethods()->shouldReceive('sharedDriveName')->once()->andReturn($name === 'Drive' ? 'WORK' : 'Company');
            }
            if ($name === 'Company') {
                $drive->shouldReceive('folders')->with('root', null)->once()->andReturn(['cursor' => null, 'folders' => [['name' => 'Work', 'id' => 'work']]]);
            }
            $drive->shouldReceive('findOrCreateFolder')->with($name === 'Company' ? 'work' : 'root', 'AI LU3G')->once()->andReturn(['id' => 'ai']);
            $this->assertSame('ai', $drive->trainingFolder());
        }
    }

    public function test_ambiguous_work_fails_closed(): void
    {
        $drive = \Mockery::mock(GoogleDriveStorage::class)->makePartial();
        $drive->shouldReceive('root')->andReturn('root');
        $drive->shouldReceive('folder')->andReturn(['id' => 'root', 'name' => 'Company']);
        $drive->shouldReceive('folders')->andReturn(['cursor' => null, 'folders' => [['name' => 'Work', 'id' => 'a'], ['name' => 'WORK', 'id' => 'b']]]);
        $drive->shouldAllowMockingProtectedMethods()->shouldReceive('sharedDriveName')->andReturn('Company');
        $drive->shouldNotReceive('findOrCreateFolder');
        $this->expectException(ValidationException::class);
        $drive->trainingFolder();
    }
}
