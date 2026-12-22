<?php

namespace Tests\Feature;

use App\Models\CoachRecording;
use App\Models\User;
use App\Services\AI\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function candidate(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('candidate'));

        return $user;
    }

    public function test_vendor_transports_support_chat_analysis_and_matching(): void
    {
        Http::preventStrayRequests();
        $sequence = Http::fakeSequence();
        foreach (['gemini', 'openai', 'openrouter'] as $vendor) {
            config(['services.ai_provider' => $vendor, "services.$vendor.key" => 'fixture']);
            $this->app->forgetInstance(AiProvider::class);
            $provider = app(AiProvider::class);
            $this->assertSame($vendor, $provider->name());
            foreach (['Advice', '{"overall_score":84,"extracted_skills":["PHP"]}', '{"match_score":72}'] as $text) {
                $sequence->push($vendor === 'gemini'
                    ? ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]]
                    : ['choices' => [['message' => ['content' => $text]]]]);
            }
            $this->assertSame('Advice', $provider->chat('Prepare me'));
            $result = $provider->analyzeResume('PHP developer');
            $this->assertSame(84, $result['overall_score']);
            $this->assertSame(['PHP'], $result['extracted_skills']);
            $this->assertSame(72, $provider->matchResumeToJob('PHP', 'Web developer'));
            $requests = Http::recorded()->take(-3)->values();
            foreach ($requests as $i => [$request]) {
                $body = $request->data();
                $this->assertSame($i !== 0, isset($body['response_format']) || isset($body['generationConfig']['responseMimeType']));
            }
        }
    }

    public function test_coach_keeps_history_private_and_recovers_after_provider_failure(): void
    {
        config(['services.ai_provider' => 'openai', 'services.openai.key' => 'fixture']);
        Http::preventStrayRequests();
        $reply = ['choices' => [['message' => ['content' => 'Learn SQL']]]];
        Http::fakeSequence()->push($reply)->push($reply)->push(['error' => 'internal detail'], 401);
        $owner = $this->candidate();
        $this->actingAs($owner);
        $url = route('candidate.ai-coach.ask');
        $id = $this->postJson($url, ['message' => 'Database skills?'])
            ->assertOk()->assertJsonPath('answer', 'Learn SQL')->json('conversation_id');
        $followUp = ['message' => 'Why?', 'conversation_id' => $id];
        $this->postJson($url, $followUp)->assertOk();
        $this->assertStringContainsString('Learn SQL', Http::recorded()[1][0]->data()['messages'][1]['content']);
        $show = route('candidate.ai-coach.conversations.show', $id);
        $this->getJson($show)->assertOk()->assertJsonCount(4, 'messages.data');
        $this->actingAs($this->candidate());
        $this->getJson($show)->assertNotFound();
        $this->postJson($url, $followUp)->assertNotFound();
        $this->getJson(route('candidate.ai-coach.conversations'))->assertJsonCount(0, 'data');
        $this->postJson($url, ['message' => 'Help'])->assertStatus(503)->assertDontSee('internal detail');
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_messages', 4);
        $this->postJson(route('candidate.ai-coach.conversations.create'))->assertCreated();
        Http::assertSentCount(3);
    }

    public function test_recordings_are_private_encrypted_seekable_and_limited(): void
    {
        config(['services.ai_provider' => 'gemini', 'services.gemini.key' => null]);
        $owner = $this->candidate();
        $other = $this->candidate();
        $this->actingAs($owner);
        $url = route('candidate.ai-coach.ask');
        $bytes = "\x1a\x45\xdf\xa3".str_repeat('private', 30);
        $clip = fn () => UploadedFile::fake()->createWithContent('note.webm', $bytes)->mimeType('video/webm');
        $this->postJson($url, ['kind' => 'video', 'recording' => UploadedFile::fake()->create('bad.txt', 1, 'text/plain')])->assertUnprocessable();
        $response = $this->postJson($url, ['kind' => 'audio', 'recording' => $clip()])->assertOk()->assertJsonPath('recording.kind', 'audio');
        $id = $response->json('recording.id');
        $path = route('candidate.ai-coach.recordings.show', $id);
        $this->assertStringNotContainsString('private', CoachRecording::findOrFail($id)->payload);
        $this->getJson(route('candidate.ai-coach.conversations.show', $response->json('conversation_id')))->assertOk()->assertJsonFragment(['kind' => 'audio'])->assertDontSee('payload');
        $this->get($path)->assertOk()->assertContent($bytes);
        $this->get($path, ['Range' => 'bytes=4-10'])->assertStatus(206)->assertContent('private');
        $this->actingAs($other)->get($path)->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $this->actingAs($owner);
        for ($i = 0; $i < 4; $i++) {
            $this->postJson($url, ['kind' => 'video', 'recording' => $clip(), 'message' => 'CV advice'])->assertOk();
        }
        $this->postJson($url, ['kind' => 'video', 'recording' => $clip()])->assertUnprocessable();
        $this->deleteJson($path)->assertNoContent();
        $this->get($path)->assertNotFound();
        $this->postJson($url, ['kind' => 'audio', 'recording' => $clip()])->assertOk();
    }

    public function test_chat_management_is_private_and_deleting_cascades(): void
    {
        $owner = $this->candidate();
        $other = $this->candidate();
        $list = route('candidate.ai-coach.conversations');
        $this->actingAs($owner);
        $id = $this->postJson(route('candidate.ai-coach.ask'), ['kind' => 'audio', 'recording' => UploadedFile::fake()->createWithContent('note.webm', 'fixture')->mimeType('audio/webm')])->assertOk()->json('conversation_id');
        $path = $list.'/'.$id;
        $owner->conversations()->create(['title' => 'Other']);
        $this->actingAs($other)->patchJson($path, ['is_pinned' => true])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $this->actingAs($owner)->patchJson($path, ['title' => ' '])->assertUnprocessable();
        $this->patchJson($path, ['title' => 'Interview', 'is_pinned' => true])->assertOk();
        $this->getJson($list)->assertJsonPath('data.0.title', 'Interview');
        $this->patchJson($path, ['is_archived' => true])->assertOk();
        $this->getJson($list)->assertJsonCount(1, 'data');
        $this->getJson($list.'?archived=1')->assertJsonPath('data.0.id', $id);
        $this->patchJson($path, ['is_archived' => false, 'is_pinned' => false])->assertOk();
        $this->getJson($list)->assertJsonCount(2, 'data');
        $this->deleteJson($path)->assertNoContent();
        $this->assertDatabaseMissing('conversation_messages', ['conversation_id' => $id]);
        $this->assertDatabaseCount('coach_recordings', 0);
        $this->getJson($path)->assertNotFound();
    }
}
