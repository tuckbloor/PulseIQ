<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

class WorkflowSettings
{
    public const DEFAULTS = [
        'document_review_role' => 'either',
        'allow_admin_self_approval' => false,
        'document_publish_role' => 'owner_or_admin',
        'capa_verification_role' => 'either',
        'document_review_days' => 7,
        'document_acknowledgment_days' => 14,
        'capa_action_days' => 30,
        'capa_verification_days' => 14,
        'reminder_days' => 3,
        'escalation_days' => 3,
    ];

    /** @return array<string, bool|int|string> */
    public function values(): array
    {
        $settings = DB::table('quality_workflow_settings')->where('id', 1)->value('settings');

        return array_replace(self::DEFAULTS, $settings === null ? [] : json_decode($settings, true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return list<string> */
    public function roles(string $field): array
    {
        $role = (string) $this->values()[$field];

        return $role === 'either' ? ['manager', 'reviewer'] : [$role];
    }

    /** @param array<string, bool|int|string> $settings */
    public function save(array $settings): void
    {
        DB::table('quality_workflow_settings')->upsert([
            'id' => 1,
            'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
        ], ['id'], ['settings']);
    }
}
