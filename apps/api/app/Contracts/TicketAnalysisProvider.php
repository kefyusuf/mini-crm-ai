<?php

namespace App\Contracts;

interface TicketAnalysisProvider
{
    /**
     * Accept only ticket subject and description. No user, customer record,
     * contact information, notes, passwords or full Eloquent objects.
     *
     * @return array{summary: string, suggested_category: string, suggested_priority: string, provenance?: array}
     */
    public function analyze(string $subject, string $description): array;
}
