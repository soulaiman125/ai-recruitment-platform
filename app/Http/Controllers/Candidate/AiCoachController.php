<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\User;
use App\Services\AI\AiProviderException;
use App\Services\AiChatService;
use App\Services\ConversationService;
use App\Services\LocalResumeReview;
use App\Services\ResumeAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AiCoachController extends Controller
{
    public function __construct(
        protected AiChatService $chatService,
        protected ConversationService $conversationService,
    ) {}

    private function local(): bool
    {
        $provider = config('services.ai_provider');

        return $provider !== 'ollama' && blank(config('services.'.$provider.'.key'));
    }

    private function guide(User $user, string $message): string
    {
        $profile = $user->candidateProfile;
        $resume = $profile?->resumes()->whereHas('analysis', fn ($q) => $q->where('status', 'completed'))->with('analysis')->orderByDesc('is_default')->latest('id')->first();
        $analysis = $resume?->analysis;
        $skills = array_values(array_unique(array_merge($profile->skills ?? [], $analysis->extracted_skills ?? [])));
        $topic = mb_strtolower($message);
        $target = (new LocalResumeReview)->analyze($message)['extracted_skills'];
        if (Str::contains($topic, ['interview', 'entretien', 'مقابلة'])) {
            $skill = $target[0] ?? $skills[0] ?? 'a skill required for the job';

            return "### Practice question\nDescribe a project where you used **{$skill}** to solve a problem.\n\n1. What was the constraint?\n2. What did you personally change?\n3. What measurable result followed?\n\nKeep your first answer under 90 seconds.";
        }
        if (Str::contains($topic, ['resume', 'résumé', 'cv', 'سيرة']) && ! $target) {
            if (! $analysis) {
                return 'Upload a readable PDF in [My resumes](/candidate/resumes) to get a CV review. Start with your experience, education, skills and a project with a measurable outcome.';
            }

            return "### CV coverage · {$analysis->overall_score}/100\n".Str::limit((string) $analysis->summary, 420)."\n\n- ".implode("\n- ", array_slice($analysis->recommendations ?? [], 0, 4));
        }
        if (! $skills) {
            return 'Add your skills in [My profile](/candidate/profile) or [upload a CV](/candidate/resumes) first. I can then compare your skills with open jobs.'.($target ? "\n\nSkills in your text: ".implode(', ', $target) : '');
        }
        if ($target) {
            $have = array_intersect(array_map('mb_strtolower', $target), array_map('mb_strtolower', $skills));
            $missing = array_diff(array_map('mb_strtolower', $target), $have);

            return "### Skills in your text\n**".count($have).' of '.count($target)."** also appear in your profile or CV.\n\nMatched: ".(implode(', ', $have) ?: 'None')."\n\nTo review: ".(implode(', ', $missing) ?: 'None')."\n\nUse a real project to demonstrate each skill you have used.";
        }
        if (! Str::contains($topic, ['job', 'match', 'skill', 'role', 'work', 'emploi', 'offre', 'خدم', 'وظيف', 'مهار'])) {
            return 'The built-in guide supports CV reviews, job matching and interview practice. Choose one of these topics or paste a job description to compare skills.';
        }
        $jobs = JobPosting::query()->where('status', 'published')->whereHas('company', fn ($q) => $q->where('is_active', true))->where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', today()))->latest('id')->limit(250)->get();
        $matches = app(ResumeAnalysisService::class)->batchMatchDetails($resume, $jobs, $profile->skills ?? []);
        $top = $jobs->filter(fn ($job) => ($matches[$job->id]['score'] ?? 0) > 0)->sortByDesc(fn ($job) => $matches[$job->id]['score'] ?? 0)->take(3);
        if ($top->isEmpty()) {
            return 'No listed skills overlap yet. Check your [profile skills](/candidate/profile) or browse [all jobs](/candidate/jobs).';
        }
        $lines = [];
        foreach ($top as $job) {
            $match = $matches[$job->id];
            if (! $match) {
                continue;
            }
            $lines[] = '**'.$match['score'].'%** · ['.str_replace(['[', ']'], '', $job->title).'](/candidate/jobs/'.rawurlencode($job->slug).') · '.$job->location."  \n".(empty($match['missing_skills']) ? 'All listed skills matched.' : 'To review: '.implode(', ', $match['missing_skills']));
        }

        return "### Best skill matches\n".implode("\n\n", $lines);
    }

    public function index(): Response
    {
        return Inertia::render('candidate/ai-coach/index', ['local' => $this->local()]);
    }

    public function conversations(Request $request): JsonResponse
    {
        return response()->json($request->user()->conversations()
            ->latest('updated_at')->orderByDesc('id')->paginate(25, ['id', 'title', 'updated_at']));
    }

    public function showConversation(Request $request, int $conversation): JsonResponse
    {
        $chat = $this->conversationService->getOrCreate($request->user(), $conversation);

        return response()->json([
            'conversation' => $chat->only('id', 'title'),
            'messages' => $chat->messages()->latest('id')->paginate(50),
        ]);
    }

    public function createConversation(Request $request): JsonResponse
    {
        return response()->json($this->conversationService->getOrCreate($request->user()), 201);
    }

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $message = $validated['message'];
        $chat = isset($validated['conversation_id'])
            ? $this->conversationService->getOrCreate($user, $validated['conversation_id'])
            : null;
        $history = $chat?->messages()->latest('id')->limit(6)->get()->reverse()
            ->map(fn ($row) => $row->role.': '.mb_substr($row->content, 0, 1500))->implode("\n");

        try {
            $answer = $this->local() ? $this->guide($user, $message) : $this->chatService->ask($message, $history ?? '');
        } catch (AiProviderException) {
            return response()->json(['message' => 'AI coach is temporarily unavailable.'], 503);
        }

        $conversation = DB::transaction(function () use ($chat, $user, $message, $answer): Conversation {
            $conversation = $chat ?? $this->conversationService->getOrCreate($user);
            if ($conversation->title === 'New Chat') {
                $conversation->update(['title' => Str::limit(Str::squish($message), 52)]);
            }
            $this->conversationService->addUserMessage($conversation, $message);
            $this->conversationService->addAssistantMessage($conversation, $answer);
            $conversation->touch();

            return $conversation;
        });

        return response()->json(['conversation_id' => $conversation->id, 'answer' => $answer]);
    }
}
