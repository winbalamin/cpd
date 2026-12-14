<?php

namespace App\Services;

use App\Models\Attendee;
use App\Models\ContactList;
use App\Models\Seminar;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns an audience choice from the campaign form into recipient rows.
 *
 * Audience scopes:
 *   issued      — attendees whose certificate has been issued
 *   with_email  — every attendee that has an email address
 *   public      — people who registered through the public form
 *   manual      — a pasted list of addresses
 */
class CampaignAudience
{
    public function query(string $scope, ?Seminar $seminar): Builder
    {
        $query = Attendee::query()
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if ($seminar) {
            $query->where('seminar_id', $seminar->id);
        }

        match ($scope) {
            'issued' => $query->where('status', 'issued'),
            'public' => $query->where('source', 'public'),
            default => null,
        };

        return $query;
    }

    public function count(string $scope, ?Seminar $seminar): int
    {
        if ($scope === 'manual') {
            return 0;
        }

        return $this->query($scope, $seminar)->distinct()->count('email');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rows(string $scope, ?Seminar $seminar): array
    {
        if ($scope === 'manual') {
            return [];
        }

        $rows = [];

        foreach ($this->query($scope, $seminar)->orderBy('serial')->get(['id', 'email', 'name', 'serial']) as $attendee) {
            $email = strtolower(trim((string) $attendee->email));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                continue;
            }

            $rows[$email] = [
                'attendee_id' => $attendee->id,
                'email' => $email,
                'name' => $attendee->name,
                'serial' => $attendee->serial,
                'status' => 'pending',
                'attempts' => 0,
            ];
        }

        return array_values($rows);
    }

    /**
     * Parse a comma / newline / semicolon separated address list.
     *
     * @return array<int, array<string, mixed>>
     */
    public function manual(string $text): array
    {
        $rows = [];

        foreach (preg_split('/[\s,;]+/', $text) ?: [] as $email) {
            $email = strtolower(trim($email));

            if ($email === '' || strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                continue;
            }

            $rows[$email] = [
                'attendee_id' => null,
                'email' => $email,
                'name' => null,
                'serial' => null,
                'status' => 'pending',
                'attempts' => 0,
            ];
        }

        return array_values($rows);
    }

    public function contactCount(?ContactList $list): int
    {
        return $list ? $list->contacts()->count() : 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function contactRows(?ContactList $list): array
    {
        if (! $list) {
            return [];
        }

        $rows = [];

        foreach ($list->contacts()->orderBy('email')->get(['email', 'name']) as $contact) {
            $email = strtolower(trim((string) $contact->email));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || isset($rows[$email])) {
                continue;
            }

            $rows[$email] = [
                'attendee_id' => null,
                'email' => $email,
                'name' => $contact->name,
                'serial' => null,
                'status' => 'pending',
                'attempts' => 0,
            ];
        }

        return array_values($rows);
    }
}
