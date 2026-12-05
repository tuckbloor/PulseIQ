<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class DocumentUpdate extends Notification
{
    public function __construct(public readonly int $documentId, public readonly string $message) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{document_id: int, message: string} */
    public function toArray(object $notifiable): array
    {
        return ['document_id' => $this->documentId, 'message' => $this->message];
    }
}
