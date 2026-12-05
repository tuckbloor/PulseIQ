<?php

namespace App\Policies;

use App\Actions\WorkflowSettings;
use App\Models\ControlledDocument;
use App\Models\DocumentRevision;
use App\Models\User;

class ControlledDocumentPolicy
{
    public function __construct(private WorkflowSettings $settings) {}

    public function viewAny(User $user): bool
    {
        return in_array($user->quality_role, User::QUALITY_ROLES, true);
    }

    public function create(User $user): bool
    {
        return in_array($user->quality_role, ['manager', 'author'], true);
    }

    public function manage(User $user, ControlledDocument $document): bool
    {
        return $user->quality_role === 'manager'
            || ($user->quality_role === 'author' && $user->id === $document->owner_id);
    }

    public function viewRevision(User $user, ControlledDocument $document, DocumentRevision $revision): bool
    {
        return $this->viewAny($user) && (
            $this->viewHistory($user, $document, $revision)
            || ($revision->status === 'published' && $revision->distributions->contains('recipient_id', $user->id))
        );
    }

    public function viewHistory(User $user, ControlledDocument $document, DocumentRevision $revision): bool
    {
        return $this->manage($user, $document)
            || ($user->quality_role === 'reviewer' && $user->id === $revision->reviewer_id);
    }

    public function reviewOwn(User $user): bool
    {
        if ($user->quality_role !== 'manager') {
            return false;
        }

        $settings = $this->settings->values();

        return $settings['allow_admin_self_approval'] && $settings['document_review_role'] !== 'reviewer';
    }

    public function review(User $user, ControlledDocument $document, DocumentRevision $revision): bool
    {
        return in_array($user->quality_role, ['manager', 'reviewer'], true)
            && $user->id === $revision->reviewer_id
            && ((! in_array($user->id, [$document->owner_id, $revision->author_id], true)) || $this->reviewOwn($user));
    }
}
