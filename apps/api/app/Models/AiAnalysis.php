<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AiAnalysis extends Model
{
    protected $fillable = [
        'ticket_id',
        'requested_by',
        'active_ticket_id',
        'status',
        'summary',
        'suggested_category',
        'suggested_priority',
        'error_code',
        'completed_at',
        'request_key',
        'provenance',
    ];

    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
            'provenance' => 'array',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
