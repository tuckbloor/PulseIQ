<?php

namespace App\Http\Controllers;

use App\Actions\AskPulseIq;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class AskPulseIqController extends Controller
{
    public function index(AskPulseIq $assistant): Response
    {
        return Inertia::render('documents/Ask', ['ready' => $assistant->ready()]);
    }

    public function answer(Request $request, AskPulseIq $assistant): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:3', 'max:500']]);
        if (! $assistant->ready()) {
            return response()->json(['message' => 'Choose a chat model and an embedding model in AI settings first.'], 503);
        }

        try {
            set_time_limit(165);
            $points = $assistant->answer($request->user(), $data['question']);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['message' => 'Ask PulseIQ is temporarily unavailable.'], 503);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json(['points' => $points], headers: ['Cache-Control' => 'private, no-store']);
    }
}
