<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Models\CoachRecording;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

class CoachRecordingController extends Controller
{
    public function show(Request $request, int $recording): Response
    {
        $clip = CoachRecording::where('user_id', $request->user()->id)->findOrFail($recording);
        $bytes = Crypt::decryptString($clip->payload);
        $size = strlen($bytes);
        $headers = ['Content-Type' => $clip->kind.'/'.$clip->format, 'Accept-Ranges' => 'bytes', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Cross-Origin-Resource-Policy' => 'same-origin', 'Content-Security-Policy' => "default-src 'none'; sandbox"];
        $range = $request->header('Range');
        if (! $range || ! preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $m) || ($m[1] === '' && $m[2] === '')) {
            return response($bytes, 200, $headers + ['Content-Length' => (string) $size]);
        }
        $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
        $end = $m[1] === '' || $m[2] === '' ? $size - 1 : min($size - 1, (int) $m[2]);
        if ($start > $end) {
            return response('', 416, $headers + ['Content-Range' => "bytes */{$size}"]);
        }

        return response(substr($bytes, $start, $end - $start + 1), 206, $headers + ['Content-Length' => (string) ($end - $start + 1), 'Content-Range' => "bytes {$start}-{$end}/{$size}"]);
    }

    public function destroy(Request $request, int $recording): Response
    {
        $clip = CoachRecording::where('user_id', $request->user()->id)->findOrFail($recording);
        $clip->delete();

        return response('',204);
    }
}
