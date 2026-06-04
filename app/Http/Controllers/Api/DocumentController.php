<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DocumentExtractor;
use App\Services\DocumentSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Document upload + extraction endpoint.
 *
 * Phase A of planning/implementation-plan.md. Subsequent phases will
 * add /extract (Phase C), /candidates (Phase D), and /output (Phase E).
 */
final class DocumentController extends Controller
{
    public function __construct(private readonly DocumentExtractor $extractor) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'document' => [
                'required',
                'file',
                // `extensions:docx` checks the user-provided extension.
                // We avoid `mimes:docx` because Windows fileinfo often
                // resolves .docx (a zip-backed format) to octet-stream;
                // server-side content sniffing is added later.
                'extensions:docx',
                'max:10240', // 10 MB
            ],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('document');

        $id = (string) Str::uuid();
        $path = $file->storeAs('uploads', "{$id}.docx");

        $extracted = $this->extractor->extract(Storage::path($path));

        (new DocumentSession($id))->storeExtraction(
            path: $path,
            paragraphs: $extracted['paragraphs'],
            outline: $extracted['outline'],
            htmlScaffold: $extracted['html_scaffold'],
        );

        return new JsonResponse([
            'id' => $id,
            'path' => $path,
            'paragraph_count' => count($extracted['paragraphs']),
            'outline' => $extracted['outline'],
        ], 201);
    }
}
