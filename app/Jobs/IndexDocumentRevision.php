<?php

namespace App\Jobs;

use App\Actions\DocumentSearch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class IndexDocumentRevision implements ShouldQueue
{
    use Queueable;

    public int $timeout = 75;

    public function __construct(public int $revisionId, public bool $rebuild = false) {}

    public function handle(DocumentSearch $search): void
    {
        $search->index($this->revisionId, $this->rebuild);
    }
}
