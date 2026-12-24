<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTicketRequest;
use App\Http\Requests\UpdateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TicketController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'customer_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'resolved'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Ticket::query()->with('customer');

        if (isset($filters['customer_id'])) {
            $query->where('customer_id', $filters['customer_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return TicketResource::collection(
            $query->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 15)
                ->withQueryString()
        );
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = Ticket::create($request->validated());

        return (new TicketResource($ticket->refresh()->load('customer')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Ticket $ticket): TicketResource
    {
        return new TicketResource($ticket->load('customer'));
    }

    public function update(UpdateTicketRequest $request, Ticket $ticket): TicketResource
    {
        return DB::transaction(function () use ($request, $ticket): TicketResource {
            $updated = Ticket::query()->whereKey($ticket->getKey())
                ->where('version', $request->validated('version'))
                ->increment('version', 1, $request->safe()->only(['status', 'priority']));

            abort_if($updated !== 1, 409, 'The ticket has changed. Reload it before updating.');

            return new TicketResource($ticket->refresh()->load('customer'));
        });
    }
}
