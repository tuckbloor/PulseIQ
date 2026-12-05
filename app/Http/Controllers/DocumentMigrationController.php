<?php

namespace App\Http\Controllers;

use App\Actions\DocumentMigrationPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DocumentMigrationController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('DocumentMigration');
    }

    public function preview(Request $request, DocumentMigrationPreview $preview): JsonResponse
    {
        $data = $request->validate([
            'register' => ['required', File::types(['csv', 'txt'])->max('256kb'), 'extensions:csv'],
            'files' => ['sometimes', 'array', 'list', 'max:8'],
            'files.*' => ['required', File::types(['pdf', 'docx', 'xlsx', 'pptx', 'csv', 'txt'])->max('2mb'), 'extensions:pdf,docx,xlsx,pptx,csv,txt'],
        ]);

        $files = $data['files'] ?? [];
        if (array_sum(array_map(fn ($file): int => $file->getSize(), $files)) > 6_000_000) {
            throw ValidationException::withMessages(['files' => 'Choose up to 6 MB of original files per preview.']);
        }
        set_time_limit(130);

        return response()->json($preview->inspect($data['register'], $files), headers: ['Cache-Control' => 'private, no-store']);
    }
}
