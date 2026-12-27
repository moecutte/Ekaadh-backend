<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffManager
{
    public function prepare(Request $request): void
    {
        $phone = trim((string) $request->input('phone', ''));
        $request->merge([
            'phone' => $phone === '' ? null : (Phone::normalize($phone) ?: $phone),
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(?User $staff = null, bool $requirePassword = true): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff?->id)],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('users', 'phone')->ignore($staff?->id)],
            'password' => [$requirePassword ? 'required' : 'nullable', 'string', 'min:8', 'max:72'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'event_ids' => ['nullable', 'array'],
            'event_ids.*' => ['integer', 'exists:events,id'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $allowedEventIds
     */
    public function create(array $data, User $actor, array $allowedEventIds): User
    {
        $phone = $this->normalizedPhone($data['phone'] ?? null);

        $staff = User::query()->create([
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => $phone,
            'password' => $data['password'],
            'role' => User::ROLE_STAFF,
            'status' => $data['status'] ?? 'active',
            'managed_by_user_id' => $actor->id,
        ]);

        $this->syncScopedEvents($staff, $data['event_ids'] ?? [], $allowedEventIds);

        return $staff;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int>  $allowedEventIds
     */
    public function update(User $staff, array $data, array $allowedEventIds): User
    {
        $phone = $this->normalizedPhone($data['phone'] ?? null);

        $payload = [
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'phone' => $phone,
            'status' => $data['status'] ?? $staff->status,
        ];

        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $staff->update($payload);
        $this->syncScopedEvents($staff, $data['event_ids'] ?? [], $allowedEventIds);

        return $staff->fresh();
    }

    /**
     * Replace assignments only for events the actor is allowed to manage.
     *
     * @param  list<int|string>  $eventIds
     * @param  list<int>  $allowedEventIds
     */
    public function syncScopedEvents(User $staff, array $eventIds, array $allowedEventIds): void
    {
        $allowedEventIds = array_map('intval', $allowedEventIds);

        $wanted = collect($eventIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => in_array($id, $allowedEventIds, true))
            ->unique()
            ->values();

        $keep = $staff->assignedEvents()
            ->whereNotIn('events.id', $allowedEventIds)
            ->pluck('events.id');

        $staff->assignedEvents()->sync($keep->merge($wanted)->unique()->all());
    }

    public function assignableEvents(?int $organizerProfileId = null): Collection
    {
        return Event::query()
            ->when($organizerProfileId, fn ($q) => $q->where('organizer_id', $organizerProfileId))
            ->whereIn('status', ['published', 'invite_only', 'completed', 'pending_review', 'draft'])
            ->orderByDesc('event_date')
            ->orderBy('title')
            ->get(['id', 'title', 'venue', 'event_date', 'status', 'is_private', 'organizer_id']);
    }

    private function normalizedPhone(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        $normalized = Phone::normalize($phone);
        if ($normalized === '') {
            throw ValidationException::withMessages([
                'phone' => ['Enter a valid phone number.'],
            ]);
        }

        return $normalized;
    }
}
