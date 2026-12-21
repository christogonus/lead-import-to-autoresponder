<?php

namespace App\Actions\Lists;

use App\Models\Contact;
use App\Models\ContactList;

/**
 * Writes out as CSV the contacts on one list whose email is also on another:
 * exactly the contacts removing the overlap would delete. The columns match the
 * list export, so the file can be imported straight back into a list.
 */
class ExportListOverlap
{
    /**
     * How many contacts to hold in memory at a time.
     */
    private const CHUNK = 1000;

    public function __construct(
        private RemoveListOverlap $overlap,
        private ExportContactList $contactExporter,
    ) {}

    /**
     * Write the overlapping contacts to the given stream.
     *
     * @param  resource  $stream
     */
    public function handle(ContactList $target, ContactList $reference, $stream): void
    {
        fputcsv($stream, array_values(ExportContactList::COLUMNS), escape: '');

        $this->overlap->query($target, $reference)
            ->lazyById(self::CHUNK)
            ->each(fn (Contact $contact) => fputcsv($stream, $this->contactExporter->row($contact), escape: ''));
    }

    /**
     * The download's file name, taken from both list names.
     */
    public function fileName(ContactList $target, ContactList $reference): string
    {
        $name = str($target->name.' '.$reference->name)->slug()->value();

        return ($name !== '' ? $name : 'list-'.$target->id.'-'.$reference->id).'-overlap.csv';
    }
}
