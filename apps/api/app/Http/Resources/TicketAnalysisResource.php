<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TicketAnalysisResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'summary' => $this->summary,
            'suggested_category' => $this->suggested_category,
            'suggested_priority' => $this->suggested_priority,
            'error_code' => $this->error_code,
            'created_at' => $this->created_at?->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            // Completed rows without provenance predate the external provider.
            // Other states have no result, so no provider is claimed.
            'provenance' => $this->provenance ?? ($this->status === 'completed'
                ? ['kind' => 'synthetic', 'provider' => 'fake', 'prompt_revision' => 'fake-v1']
                : null),
        ];
    }
}
