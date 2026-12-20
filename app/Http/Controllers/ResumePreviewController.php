<?php

namespace App\Http\Controllers;

use App\Services\LocalResumeReview;
use App\Services\ResumeAnalysisException;
use App\Services\ResumeAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ResumePreviewController extends Controller
{
    public function __invoke(Request $request, ResumeAnalysisService $reader, LocalResumeReview $review): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:2048'],
            'city' => ['required', 'string', 'max:80'],
        ]);

        try {
            $content = $data['file']->get();
            if (! is_string($content)) {
                throw new ResumeAnalysisException('Could not read the document.');
            }
            $text = $reader->extractPdf($content);
        } catch (ResumeAnalysisException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        $analysis = $review->analyze($text);

        return response()->json([
            'analysis' => $analysis,
            'jobs' => $review->openings($data['city'], $analysis['extracted_skills']),
        ])->header('Cache-Control', 'private, no-store');
    }
}
