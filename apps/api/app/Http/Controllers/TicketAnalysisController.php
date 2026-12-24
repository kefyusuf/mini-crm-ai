<?php

namespace App\Http\Controllers;

use App\Http\Resources\TicketAnalysisResource;
use App\Jobs\ProcessTicketAnalysis;
use App\Models\AiAnalysis;
use App\Models\Ticket;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TicketAnalysisController extends Controller
{
    public function store(Request $request, Ticket $ticket): JsonResponse
    {
        $request->validate(['request_key' => ['sometimes', 'required', 'uuid']]);
        if ($request->filled('request_key')) {
            $request->merge(['request_key' => strtolower($request->input('request_key'))]);
        }
        // Lock the ticket row on PostgreSQL to serialize competing requests.
        // The unique active_ticket_id constraint remains the final DB gate.
        try {
            $analysis = DB::transaction(function () use ($request, $ticket): AiAnalysis {
                Ticket::query()->whereKey($ticket->getKey())->lockForUpdate()->firstOrFail();

                if ($request->filled('request_key')) {
                    $replay = AiAnalysis::query()->where('ticket_id', $ticket->getKey())
                        ->where('requested_by', $request->user()->getAuthIdentifier())
                        ->where('request_key', $request->input('request_key'))->first();
                    if ($replay !== null) {
                        return $replay;
                    }
                }

                $active = AiAnalysis::query()
                    ->where('active_ticket_id', $ticket->getKey())
                    ->first();

                if ($active !== null) {
                    abort_if($request->filled('request_key') && ($active->request_key !== $request->input('request_key')
                        || (int) $active->requested_by !== (int) $request->user()->getAuthIdentifier()),
                        409, 'Another analysis is active. Read its status before starting a new request.');

                    return $active;
                }

                $analysis = AiAnalysis::create([
                    'ticket_id' => $ticket->getKey(),
                    'requested_by' => $request->user()->getAuthIdentifier(),
                    'active_ticket_id' => $ticket->getKey(),
                    'status' => 'pending',
                    'request_key' => $request->input('request_key'),
                ]);

                // Redis after_commit=true AND explicit afterCommit(): never
                // consume an analysis row before the PostgreSQL commit.
                ProcessTicketAnalysis::dispatch($analysis->id)
                    ->onConnection('redis')
                    ->onQueue('default')
                    ->afterCommit();

                return $analysis;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            // A different request won the DB unique-index race. Do not enqueue
            // twice. Re-read only the surviving active analysis.
            $analysis = AiAnalysis::query()
                ->where('active_ticket_id', $ticket->getKey())
                ->first();

            if ($analysis === null) {
                throw $exception;
            }
        }

        return response()->json([
            'data' => [
                'id' => $analysis->id,
                'status' => $analysis->status,
            ],
        ], 202);
    }

    public function show(Ticket $ticket, AiAnalysis $analysis): TicketAnalysisResource
    {
        abort_unless((int) $analysis->ticket_id === (int) $ticket->getKey(), 404);

        return new TicketAnalysisResource($analysis);
    }

    public function latest(Ticket $ticket): TicketAnalysisResource|JsonResponse
    {
        $analysis = AiAnalysis::query()->where('ticket_id', $ticket->getKey())->latest('id')->first();

        return $analysis === null ? response()->json(['data' => null]) : new TicketAnalysisResource($analysis);
    }
}
