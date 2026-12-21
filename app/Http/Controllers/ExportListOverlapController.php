<?php

namespace App\Http\Controllers;

use App\Actions\Lists\ExportListOverlap;
use App\Models\ContactList;
use App\Models\Team;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads as a CSV file the contacts on a list that are also on another, so
 * the overlap can be reviewed in full before it is removed.
 */
class ExportListOverlapController extends Controller
{
    public function __invoke(Team $current_team, ContactList $contactList, ContactList $reference, ExportListOverlap $exporter): StreamedResponse
    {
        Gate::authorize('view', $contactList);
        Gate::authorize('view', $reference);

        abort_if($contactList->is($reference) || $contactList->team_id !== $reference->team_id, 404);

        return response()->streamDownload(
            function () use ($exporter, $contactList, $reference): void {
                $stream = fopen('php://output', 'w');

                $exporter->handle($contactList, $reference, $stream);

                fclose($stream);
            },
            $exporter->fileName($contactList, $reference),
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }
}
