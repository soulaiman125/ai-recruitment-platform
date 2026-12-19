<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\AI\AiProviderException;
use App\Services\AiChatService;
use App\Services\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AiCoachController extends Controller
{
    public function __construct(
        protected AiChatService $chatService,
        protected ConversationService $conversationService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('candidate/ai-coach/index');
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
            $answer = $this->chatService->ask($message, $history ?? '');
        } catch (AiProviderException) {
            return response()->json(['message' => 'AI coach is temporarily unavailable.'], 503);
        }

        $conversation = DB::transaction(function () use ($chat, $user, $message, $answer): Conversation {
            $conversation = $chat ?? $this->conversationService->getOrCreate($user);
            $this->conversationService->addUserMessage($conversation, $message);
            $this->conversationService->addAssistantMessage($conversation, $answer);
            $conversation->touch();

            return $conversation;
        });

        return response()->json(['conversation_id' => $conversation->id, 'answer' => $answer]);
    }
}
