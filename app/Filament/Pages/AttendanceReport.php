<?php

namespace App\Filament\Pages;

use App\Models\Event;
use App\Models\Guest;
use App\Models\Table;
use App\Models\Tenant;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

class AttendanceReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'Laporan Kehadiran';

    protected static ?string $navigationGroup = 'Operasional Acara';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Laporan Kehadiran';

    protected static ?string $slug = 'laporan-kehadiran';

    protected static string $view = 'filament.pages.attendance-report';

    public ?int $eventId = null;

    public ?int $tenantId = null;

    public ?int $tableId = null;

    public string $attendanceStatus = 'all';

    public string $guestType = 'all';

    public string $search = '';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['admin', 'tenant'], true);
    }

    public function mount(): void
    {
        $this->eventId = Event::where('is_active', true)->latest()->first()?->id
            ?? Event::latest()->first()?->id;

        if (auth()->user()?->role === 'tenant') {
            $this->tenantId = auth()->user()->tenant?->id;
        }
    }

    public function updatedEventId(): void
    {
        $this->tableId = null;
    }

    public function getEventsProperty(): Collection
    {
        return Event::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active']);
    }

    public function getTenantsProperty(): Collection
    {
        if (auth()->user()?->role === 'tenant') {
            return Tenant::where('id', auth()->user()->tenant?->id)->get(['id', 'name']);
        }

        return Tenant::orderBy('name')->get(['id', 'name']);
    }

    public function getTablesProperty(): Collection
    {
        if (! $this->eventId) {
            return collect();
        }

        return Table::where('event_id', $this->eventId)->orderBy('name')->get(['id', 'name']);
    }

    public function getFilteredGuestsQuery(): Builder
    {
        $query = Guest::query()
            ->with(['tenant', 'table', 'attendance.scanner', 'parentGuest', 'companions']);

        if ($this->eventId) {
            $query->where('event_id', $this->eventId);
        }

        if (auth()->user()?->role === 'tenant') {
            $query->where('tenant_id', auth()->user()->tenant?->id);
        } elseif ($this->tenantId) {
            $query->where('tenant_id', $this->tenantId);
        }

        if ($this->tableId) {
            $query->where('table_id', $this->tableId);
        }

        if ($this->attendanceStatus === 'attended') {
            $query->where('is_attended', true);
        } elseif ($this->attendanceStatus === 'unattended') {
            $query->where('is_attended', false);
        }

        if ($this->guestType === 'primary') {
            $query->whereNull('parent_guest_id');
        } elseif ($this->guestType === 'companion') {
            $query->whereNotNull('parent_guest_id');
        }

        $keyword = trim($this->search);
        if ($keyword !== '') {
            $query->where(function (Builder $sub) use ($keyword): void {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('notes', 'like', "%{$keyword}%")
                    ->orWhereHas('parentGuest', function (Builder $pq) use ($keyword): void {
                        $pq->where('name', 'like', "%{$keyword}%");
                    });
            });
        }

        return $query->orderByRaw('COALESCE(parent_guest_id, id) ASC')->orderByRaw('parent_guest_id IS NOT NULL ASC')->orderBy('id');
    }

    public function getGuestsProperty(): Collection
    {
        return $this->getFilteredGuestsQuery()->get();
    }

    /**
     * @return array{total_primary: int, total_companion: int, total_pax_attended: int, total_pax_pending: int}
     */
    public function getKpiSummaryProperty(): array
    {
        $guests = $this->guests;

        $totalPrimary = 0;
        $totalCompanion = 0;
        $totalPaxAttended = 0;
        $totalPaxPending = 0;

        foreach ($guests as $guest) {
            if ($guest->isCompanion()) {
                $totalCompanion++;
            } else {
                $totalPrimary++;
            }

            $planned = (int) $guest->adult_pax + (int) $guest->child_pax;
            $attended = ($guest->is_attended && $guest->attendance)
                ? ((int) $guest->attendance->adult_count + (int) $guest->attendance->child_count)
                : 0;

            $totalPaxAttended += $attended;
            $totalPaxPending += max(0, $planned - $attended);
        }

        return [
            'total_primary' => $totalPrimary,
            'total_companion' => $totalCompanion,
            'total_pax_attended' => $totalPaxAttended,
            'total_pax_pending' => $totalPaxPending,
        ];
    }

    public function exportExcel()
    {
        $event = $this->eventId ? Event::find($this->eventId) : null;
        $eventSlug = $event ? Str::slug($event->name) : 'semua-acara';
        $guests = $this->guests;

        $jsonData = $guests->map(function (Guest $g): array {
            $displayName = $g->isCompanion()
                ? "{$g->name} (Pendamping: ".($g->parentGuest?->name ?? '-').')'
                : $g->name;

            return [
                'Guest ID' => 'G-'.str_pad((string) $g->id, 3, '0', STR_PAD_LEFT),
                'Name' => $displayName,
                'Phone' => $g->phone ?? '-',
                'Gender' => $g->getGenderLabel(),
                'Job Type' => $g->job_type ?? '-',
                'Tenant' => $g->tenant ? $g->tenant->name : 'Tanpa Pengundang',
                'Status' => $g->is_attended ? 'Attended' : 'No Show',
                'Check-In Time' => $g->attendance && $g->attendance->scanned_at
                    ? Carbon::parse($g->attendance->scanned_at)->format('Y-m-d H:i:s')
                    : 'N/A',
                'Table Plot' => $g->table ? $g->table->name : '-',
                'RSVP Adult' => $g->adult_pax ?? 0,
                'RSVP Child' => $g->child_pax ?? 0,
                'Actual Adult' => $g->attendance ? $g->attendance->adult_count : 0,
                'Actual Child' => $g->attendance ? $g->attendance->child_count : 0,
                'Jenis Tamu' => $g->isCompanion() ? 'Tamu Pendamping' : 'Tamu Utama',
                'Keterangan Pendamping' => $g->getReportDescription(),
            ];
        });

        $uniqueId = uniqid();
        $jsonPath = storage_path("app/temp_report_{$uniqueId}.json");
        $fileName = 'Laporan_Kehadiran_'.$eventSlug.'_'.date('Ymd_His').'.xlsx';
        $excelPath = storage_path("app/{$fileName}");

        file_put_contents($jsonPath, $jsonData->toJson());

        $scriptPath = storage_path('app/scripts/generate_report.py');
        $result = Process::run("python3 \"{$scriptPath}\" \"{$jsonPath}\" \"{$excelPath}\"");

        @unlink($jsonPath);

        if ($result->successful()) {
            return response()->download($excelPath)->deleteFileAfterSend(true);
        }

        Notification::make()
            ->title('Gagal Membuat Laporan Excel')
            ->body('Pesan Error Python: '.$result->errorOutput())
            ->danger()
            ->duration(10000)
            ->send();

        return null;
    }
}
