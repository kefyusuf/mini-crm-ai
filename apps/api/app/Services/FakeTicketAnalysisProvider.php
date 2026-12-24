<?php

namespace App\Services;

use App\Contracts\TicketAnalysisProvider;

/**
 * Explicitly synthetic: validates the queue/API/UI pipeline without calling any
 * model, external network, or paid provider. Does not store prompt inputs.
 */
final class FakeTicketAnalysisProvider implements TicketAnalysisProvider
{
    public function analyze(string $subject, string $description): array
    {
        return [
            'summary' => 'Synthetic analysis only. Operator review required.',
            'suggested_category' => 'general',
            'suggested_priority' => 'normal',
        ];
    }
}
