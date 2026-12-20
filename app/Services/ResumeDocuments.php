<?php

namespace App\Services;

use App\Models\Resume;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResumeDocuments
{
    public static function read(Resume $resume): string
    {
        if ($resume->storageDisk() === 'database') {
            $payload = DB::table('resume_documents')->where('resume_id', $resume->id)->value('payload');
            if (is_string($payload)) {
                return Crypt::decryptString($payload);
            }
        } else {
            $contents = Storage::disk($resume->storageDisk())->get($resume->file_path);
            if (is_string($contents)) {
                return $contents;
            }
        }

        throw new ResumeAnalysisException(__('The file for this resume is missing.'));
    }

    /** Called only after candidate or recruiter authorization. */
    public static function download(Resume $resume): StreamedResponse
    {
        try {
            $contents = self::read($resume);
        } catch (ResumeAnalysisException) {
            abort(404);
        }

        return response()->streamDownload(function () use ($contents): void {
            echo $contents;
        }, $resume->original_name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
