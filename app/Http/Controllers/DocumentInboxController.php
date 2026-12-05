<?php

namespace App\Http\Controllers;

use App\Models\ControlledDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Inertia;
use Inertia\Response;

class DocumentInboxController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $notifications = $user->notifications()->paginate(25)->through(fn (DatabaseNotification $notification): array => [
            'id' => $notification->id,
            'message' => $notification->data['message'],
            'document_id' => $notification->data['document_id'],
            'created_at' => $notification->created_at,
            'read_at' => $notification->read_at,
        ]);
        $visibleIds = ControlledDocument::query()->visibleTo($user)
            ->whereKey($notifications->getCollection()->pluck('document_id')->all())->pluck('id');

        return Inertia::render('documents/Inbox', [
            'notifications' => $notifications->through(function (array $notification) use ($visibleIds): array {
                if (! $visibleIds->contains($notification['document_id'])) {
                    $notification['document_id'] = null;
                }

                return $notification;
            }),
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
