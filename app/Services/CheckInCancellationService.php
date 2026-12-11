<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class CheckInCancellationService
{
    /**
     * Cancel check-in for a primary or companion guest atomically and restore companion quota when applicable.
     *
     * @return array{success: bool, message: string}
     *
     * @throws AuthorizationException
     */
    public function cancel(Guest $guest, User $actor, string $mode = 'single'): array
    {
        if (! in_array($actor->role, ['admin', 'register'], true)) {
            throw new AuthorizationException('Role Anda tidak memiliki akses untuk membatalkan check-in.');
        }

        return DB::transaction(function () use ($guest, $actor, $mode): array {
            $lockedGuest = Guest::with(['attendance', 'parentGuest'])
                ->lockForUpdate()
                ->findOrFail($guest->id);

            if ($lockedGuest->isCompanion()) {
                $companionName = $lockedGuest->name;
                $parentName = $lockedGuest->parentGuest?->name ?? '-';
                $restoredAdults = (int) $lockedGuest->adult_pax;
                $restoredChildren = (int) $lockedGuest->child_pax;
                $eventId = $lockedGuest->event_id;
                $parentId = $lockedGuest->parent_guest_id;

                Attendance::where('guest_id', $lockedGuest->id)->delete();
                $lockedGuest->delete();

                ActivityLog::record(
                    'undo_check_in',
                    "Membatalkan check-in pendamping {$companionName} oleh {$actor->name} (kuota +{$restoredAdults} Dewasa, +{$restoredChildren} Anak dikembalikan ke {$parentName})",
                    null,
                    [
                        'event_id' => $eventId,
                        'parent_guest_id' => $parentId,
                        'mode' => 'companion',
                        'restored_adults' => $restoredAdults,
                        'restored_children' => $restoredChildren,
                        'actor_id' => $actor->id,
                    ]
                );

                return [
                    'success' => true,
                    'message' => "Check-in pendamping {$companionName} dibatalkan dan kuota dikembalikan ke {$parentName}.",
                ];
            }

            $companions = $lockedGuest->companions()->lockForUpdate()->get();

            if (! $lockedGuest->attendance && ! $lockedGuest->is_attended && ! ($mode === 'with_companions' && $companions->isNotEmpty())) {
                return [
                    'success' => false,
                    'message' => "Tamu {$lockedGuest->name} belum berstatus check-in.",
                ];
            }

            if ($mode === 'with_companions' && $companions->isNotEmpty()) {
                $companionCount = $companions->count();
                $restoredAdults = (int) $companions->sum('adult_pax');
                $restoredChildren = (int) $companions->sum('child_pax');

                Attendance::where('guest_id', $lockedGuest->id)->delete();
                $lockedGuest->update(['is_attended' => false]);

                foreach ($companions as $companion) {
                    Attendance::where('guest_id', $companion->id)->delete();
                    $companion->delete();
                }

                ActivityLog::record(
                    'undo_check_in',
                    "Membatalkan check-in {$lockedGuest->name} beserta {$companionCount} pendamping oleh {$actor->name} (kuota +{$restoredAdults} Dewasa, +{$restoredChildren} Anak dipulihkan)",
                    $lockedGuest,
                    [
                        'event_id' => $lockedGuest->event_id,
                        'mode' => 'with_companions',
                        'companions_removed' => $companionCount,
                        'restored_adults' => $restoredAdults,
                        'restored_children' => $restoredChildren,
                        'actor_id' => $actor->id,
                    ]
                );

                return [
                    'success' => true,
                    'message' => "Check-in {$lockedGuest->name} dan {$companionCount} pendamping berhasil dibatalkan.",
                ];
            }

            Attendance::where('guest_id', $lockedGuest->id)->delete();
            $lockedGuest->update(['is_attended' => false]);

            ActivityLog::record(
                'undo_check_in',
                "Membatalkan check-in tamu utama {$lockedGuest->name} oleh {$actor->name}",
                $lockedGuest,
                [
                    'event_id' => $lockedGuest->event_id,
                    'mode' => 'single',
                    'companions_kept' => $companions->count(),
                    'actor_id' => $actor->id,
                ]
            );

            return [
                'success' => true,
                'message' => "Status check-in {$lockedGuest->name} berhasil dibatalkan.",
            ];
        });
    }
}
