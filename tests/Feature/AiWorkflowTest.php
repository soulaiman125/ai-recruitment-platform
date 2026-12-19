<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AI\AiProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
